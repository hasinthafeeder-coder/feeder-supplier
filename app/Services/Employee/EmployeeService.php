<?php

namespace App\Services\Employee;

use Feeder\Core\Authorization\Services\PermissionService;
use Feeder\Core\Authorization\Services\UserPermissionService;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Feeder\Core\Services\UuidService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Supplier Employee domain service.
 *
 * Employees are company-scoped SUPPLIER users with the employee role.
 * company_id is always derived from the actor and never client-supplied.
 */
class EmployeeService
{
    public const PERMISSION_VIEW = 'employees.view';

    public const PERMISSION_CREATE = 'employees.create';

    public const PERMISSION_UPDATE = 'employees.update';

    public const PERMISSION_ACTIVATE = 'employees.activate';

    public const PERMISSION_DEACTIVATE = 'employees.deactivate';

    public const PERMISSION_PERMISSIONS_UPDATE = 'employees.permissions.update';

    public const ROLE_SLUG = 'employee';

    /**
     * @var list<string>
     */
    public const MANAGEMENT_PERMISSION_SLUGS = [
        self::PERMISSION_VIEW,
        self::PERMISSION_CREATE,
        self::PERMISSION_UPDATE,
        self::PERMISSION_ACTIVATE,
        self::PERMISSION_DEACTIVATE,
        self::PERMISSION_PERMISSIONS_UPDATE,
    ];

    /**
     * @var list<string>
     */
    private const OPERATIONAL_PERMISSION_ALLOWLIST = [
        'dashboard.view',
        'finance.overview.view',
        'products.view',
        'products.create',
        'products.update',
        'products.delete',
        'grns.view',
        'grns.create',
        'grns.update',
        'grns.delete',
        'stock.view',
        'orders.view',
        'orders.send-to-print',
        'orders.print',
        'orders.send-to-packing',
        'orders.pack',
        'orders.return',
        'orders.cancel',
        'notifications.view',
        'notifications.create',
    ];

    /**
     * @var Collection<int, Permission>|null
     */
    private ?Collection $assignablePermissionsMemo = null;

    private const LIST_PER_PAGE = 15;

    public function __construct(
        private readonly PermissionService $permissionService,
        private readonly UserPermissionService $userPermissionService,
    ) {}

    public function listForCompany(
        User $actor,
        ?string $search = null,
        ?string $statusFilter = null,
    ): Builder {
        $this->assertActorCan($actor, self::PERMISSION_VIEW);

        return $this->applyListFilters(
            $this->employeeQueryForCompany((int) $actor->company_id)
                ->with(['profile', 'role.permissions', 'directPermissions'])
                ->orderBy('users.id'),
            $search,
            $statusFilter,
        );
    }

    public function paginateForCompany(
        User $actor,
        ?string $search = null,
        ?string $statusFilter = null,
        int $perPage = self::LIST_PER_PAGE,
    ): LengthAwarePaginator {
        return $this->listForCompany($actor, $search, $statusFilter)
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findForManagement(User $actor, string $uuid): User
    {
        $this->assertActorCan($actor, self::PERMISSION_VIEW);

        $employee = $this->employeeQueryForCompany((int) $actor->company_id)
            ->where('users.uuid', $uuid)
            ->with(['profile', 'role', 'directPermissions'])
            ->first();

        if ($employee === null) {
            throw (new ModelNotFoundException)->setModel(User::class, [$uuid]);
        }

        return $employee;
    }

    /**
     * @return array{
     *     catalog: array<string, array{label: string, description: string, permissions: array<string, string>}>,
     *     assigned: list<string>,
     *     states: array<string, 'granted'|'denied'|'inherited'>
     * }
     */
    public function profilePermissionDisplay(User $actor, User $employee): array
    {
        $this->assertActorCan($actor, self::PERMISSION_VIEW);

        $managed = $this->resolveManagedEmployee($actor, $employee);
        $assignable = $this->assignablePermissions();
        $overrides = $managed->directPermissions()->get()->keyBy('slug');

        $assigned = [];
        $states = [];

        foreach ($assignable as $permission) {
            $override = $overrides->get($permission->slug);

            if ($override !== null) {
                $allowed = (bool) $override->pivot->allowed;
                $states[$permission->slug] = $allowed ? 'granted' : 'denied';
                if ($allowed) {
                    $assigned[] = $permission->slug;
                }

                continue;
            }

            $states[$permission->slug] = 'inherited';
            if ($this->permissionService->hasPermission($managed, $permission->slug)) {
                $assigned[] = $permission->slug;
            }
        }

        return [
            'catalog' => $this->buildOperationalCatalog($assignable),
            'assigned' => $assigned,
            'states' => $states,
        ];
    }

    public function operationalPermissionCatalog(): array
    {
        return $this->buildOperationalCatalog($this->assignablePermissions());
    }

    /**
     * @param  array{
     *     first_name: string,
     *     last_name: string,
     *     phone: string,
     *     password: string,
     *     nic?: string|null,
     *     permissions?: list<int|string>
     * }  $data
     */
    public function create(User $actor, array $data): User
    {
        $this->assertActorCan($actor, self::PERMISSION_CREATE);
        $this->assertActorHasCompany($actor);

        $companyId = (int) $actor->company_id;
        $phone = $this->normalizeRequiredString($data['phone'] ?? null, 'phone');
        $firstName = $this->normalizeRequiredString($data['first_name'] ?? null, 'first_name');
        $lastName = $this->normalizeRequiredString($data['last_name'] ?? null, 'last_name');
        $password = $this->normalizeRequiredString($data['password'] ?? null, 'password');
        $nic = $this->normalizeOptionalString($data['nic'] ?? null);
        $createPermissionGrants = $this->filterCreatePermissionGrants($data['permissions'] ?? []);

        $this->assertPhoneAvailable($phone);
        $this->assertNicAvailable($nic);

        $role = $this->resolveEmployeeRole();
        $email = $this->generatedSupplierEmail($phone);
        $canAssignPermissions = $this->permissionService->hasPermission(
            $actor,
            self::PERMISSION_PERMISSIONS_UPDATE
        );

        return DB::transaction(function () use (
            $companyId,
            $phone,
            $email,
            $password,
            $role,
            $firstName,
            $lastName,
            $nic,
            $createPermissionGrants,
            $canAssignPermissions,
        ): User {
            /** @var User $user */
            $user = User::query()->create([
                'uuid' => UuidService::generate(),
                'company_id' => $companyId,
                'role_id' => $role->id,
                'email' => $email,
                'phone' => $phone,
                'password' => Hash::make($password),
                'user_type' => UserType::EMPLOYEE->value,
                'status' => UserStatus::ACTIVE->value,
                'phone_verified_at' => now(),
                'is_master_reseller' => false,
            ]);

            $profile = $user->profile ?? new UserProfile;
            if ($profile->user_id === null) {
                $profile->uuid = UuidService::generate();
                $profile->user_id = $user->id;
            }
            $profile->first_name = $firstName;
            $profile->last_name = $lastName;
            $profile->nic = $nic;
            $profile->save();

            if ($createPermissionGrants !== [] && $canAssignPermissions) {
                $this->userPermissionService->syncOverrides($user, $createPermissionGrants);
            }

            return $user->fresh(['profile', 'role', 'directPermissions']);
        });
    }

    /**
     * @param  array{
     *     first_name?: string,
     *     last_name?: string,
     *     phone?: string,
     *     nic?: string|null,
     *     password?: string|null
     * }  $data
     */
    public function update(User $actor, User $employee, array $data): User
    {
        $this->assertActorCan($actor, self::PERMISSION_UPDATE);
        $managed = $this->resolveManagedEmployee($actor, $employee);
        $this->assertNotSelf($actor, $managed);

        $firstName = array_key_exists('first_name', $data)
            ? $this->normalizeRequiredString($data['first_name'], 'first_name')
            : null;
        $lastName = array_key_exists('last_name', $data)
            ? $this->normalizeRequiredString($data['last_name'], 'last_name')
            : null;
        $phone = array_key_exists('phone', $data)
            ? $this->normalizeRequiredString($data['phone'], 'phone')
            : null;
        $nicProvided = array_key_exists('nic', $data);
        $nic = $nicProvided ? $this->normalizeOptionalString($data['nic']) : null;
        $password = array_key_exists('password', $data) && $data['password'] !== null && $data['password'] !== ''
            ? $this->normalizeRequiredString($data['password'], 'password')
            : null;

        if ($phone !== null) {
            $this->assertPhoneAvailable($phone, $managed->id);
        }
        if ($nicProvided) {
            $this->assertNicAvailable($nic, $managed->profile?->id);
        }

        return DB::transaction(function () use (
            $managed,
            $firstName,
            $lastName,
            $phone,
            $nicProvided,
            $nic,
            $password,
        ): User {
            if ($phone !== null) {
                $managed->phone = $phone;
                $managed->email = $this->generatedSupplierEmail($phone);
            }
            if ($password !== null) {
                $managed->password = Hash::make($password);
            }
            $managed->save();

            $profile = $managed->profile ?? new UserProfile;
            if ($profile->user_id === null) {
                $profile->uuid = UuidService::generate();
                $profile->user_id = $managed->id;
            }
            if ($firstName !== null) {
                $profile->first_name = $firstName;
            }
            if ($lastName !== null) {
                $profile->last_name = $lastName;
            }
            if ($nicProvided) {
                $profile->nic = $nic;
            }
            $profile->save();

            return $managed->fresh(['profile', 'role']);
        });
    }

    public function activate(User $actor, User $employee): User
    {
        $this->assertActorCan($actor, self::PERMISSION_ACTIVATE);
        $managed = $this->resolveManagedEmployee($actor, $employee);
        $this->assertNotSelf($actor, $managed);
        $managed->status = UserStatus::ACTIVE;
        $managed->save();

        return $managed->fresh(['profile', 'role']);
    }

    public function deactivate(User $actor, User $employee): User
    {
        $this->assertActorCan($actor, self::PERMISSION_DEACTIVATE);
        $managed = $this->resolveManagedEmployee($actor, $employee);
        $this->assertNotSelf($actor, $managed);
        $managed->status = UserStatus::SUSPENDED;
        $managed->save();

        return $managed->fresh(['profile', 'role']);
    }

    /**
     * @param  array<int|string, bool>  $permissionOverrides
     */
    public function syncPermissions(User $actor, User $employee, array $permissionOverrides): User
    {
        $this->assertActorCan($actor, self::PERMISSION_PERMISSIONS_UPDATE);
        $managed = $this->resolveManagedEmployee($actor, $employee);
        $this->assertNotSelf($actor, $managed);
        $payload = $this->resolveAssignableOverridePayload($permissionOverrides);

        DB::transaction(function () use ($managed, $payload): void {
            $this->userPermissionService->syncOverrides($managed, $payload);
        });

        return $managed->fresh(['profile', 'role', 'directPermissions']);
    }

    /**
     * @param  list<int|string>  $grantedIdentifiers
     * @param  list<int|string>  $deniedIdentifiers
     */
    public function syncPermissionSelections(
        User $actor,
        User $employee,
        array $grantedIdentifiers,
        array $deniedIdentifiers = [],
    ): User {
        $grantedPayload = $grantedIdentifiers === []
            ? []
            : $this->resolveAssignableOverridePayload(array_fill_keys(array_values($grantedIdentifiers), true));
        $deniedPayload = $deniedIdentifiers === []
            ? []
            : $this->resolveAssignableOverridePayload(array_fill_keys(array_values($deniedIdentifiers), false));

        if (array_intersect_key($grantedPayload, $deniedPayload) !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'A permission cannot be both granted and denied in the same request.',
            ]);
        }

        return $this->syncPermissions($actor, $employee, $grantedPayload + $deniedPayload);
    }

    /**
     * @return Collection<int, Permission>
     */
    public function assignablePermissions(): Collection
    {
        if ($this->assignablePermissionsMemo !== null) {
            return $this->assignablePermissionsMemo;
        }

        return $this->assignablePermissionsMemo = Permission::query()
            ->with('portal')
            ->whereNull('deleted_at')
            ->whereHas('portal', fn (Builder $q) => $q->where('code', PortalCode::SUPPLIER->value))
            ->where(function (Builder $query): void {
                $query->where('slug', 'not like', 'employees.%')
                    ->whereNotIn('slug', self::MANAGEMENT_PERMISSION_SLUGS);
            })
            ->whereIn('slug', self::OPERATIONAL_PERMISSION_ALLOWLIST)
            ->orderBy('module')
            ->orderBy('group')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function isSupplierEmployee(User $user, ?int $companyId = null): bool
    {
        if ($user->trashed()) {
            return false;
        }

        $userType = $user->user_type instanceof UserType
            ? $user->user_type->value
            : (string) $user->user_type;

        if ($userType !== UserType::EMPLOYEE->value) {
            return false;
        }

        if ($companyId !== null && (int) $user->company_id !== $companyId) {
            return false;
        }

        $user->loadMissing('role.portal');
        $role = $user->role;

        return $role !== null
            && ! $role->trashed()
            && $role->slug === self::ROLE_SLUG
            && $role->portal?->code === PortalCode::SUPPLIER->value;
    }

    protected function applyListFilters(Builder $query, ?string $search, ?string $statusFilter): Builder
    {
        $search = trim((string) $search);
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('users.phone', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhereHas('profile', function (Builder $profileQuery) use ($like): void {
                        $profileQuery->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhereRaw(
                                "CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?",
                                [$like]
                            );
                    });
            });
        }

        $statusFilter = strtolower(trim((string) $statusFilter));
        if ($statusFilter === 'active') {
            $query->where('users.status', UserStatus::ACTIVE->value);
        } elseif ($statusFilter === 'inactive') {
            $query->where('users.status', UserStatus::SUSPENDED->value);
        }

        return $query;
    }

    protected function employeeQueryForCompany(int $companyId): Builder
    {
        return User::query()
            ->where('users.company_id', $companyId)
            ->where('users.user_type', UserType::EMPLOYEE->value)
            ->whereNull('users.deleted_at')
            ->whereHas('role', function (Builder $roleQuery): void {
                $roleQuery
                    ->where('slug', self::ROLE_SLUG)
                    ->whereNull('deleted_at')
                    ->whereHas('portal', fn (Builder $portalQuery) => $portalQuery->where('code', PortalCode::SUPPLIER->value));
            });
    }

    protected function resolveManagedEmployee(User $actor, User $employee): User
    {
        $this->assertActorHasCompany($actor);

        $managed = $this->employeeQueryForCompany((int) $actor->company_id)
            ->where('users.id', $employee->id)
            ->with(['profile', 'role'])
            ->first();

        if ($managed === null) {
            throw (new ModelNotFoundException)->setModel(User::class, [$employee->uuid ?? $employee->id]);
        }

        return $managed;
    }

    protected function assertActorCan(User $actor, string $permission): void
    {
        $this->assertActorHasCompany($actor);

        if (! $this->permissionService->hasPermission($actor, $permission)) {
            throw new AuthorizationException(
                'You do not have permission to perform this Employee action.'
            );
        }
    }

    protected function assertActorHasCompany(User $actor): void
    {
        if ($actor->company_id === null) {
            throw new AuthorizationException(
                'Employee management requires a supplier company context.'
            );
        }
    }

    protected function assertNotSelf(User $actor, User $employee): void
    {
        if ((int) $actor->id === (int) $employee->id) {
            throw new AuthorizationException(
                'You cannot perform Employee management actions against your own account.'
            );
        }
    }

    protected function resolveEmployeeRole(): Role
    {
        $role = Role::query()
            ->where('slug', self::ROLE_SLUG)
            ->whereNull('deleted_at')
            ->whereHas('portal', fn (Builder $portalQuery) => $portalQuery->where('code', PortalCode::SUPPLIER->value))
            ->first();

        if ($role === null) {
            throw ValidationException::withMessages([
                'role' => 'The supplier employee role could not be resolved.',
            ]);
        }

        return $role;
    }

    protected function generatedSupplierEmail(string $phone): string
    {
        return sprintf('%s@supplier.local', $phone);
    }

    protected function assertPhoneAvailable(string $phone, ?int $ignoreUserId = null): void
    {
        $email = $this->generatedSupplierEmail($phone);

        $phoneTaken = User::query()
            ->where('phone', $phone)
            ->when($ignoreUserId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreUserId))
            ->exists();

        if ($phoneTaken) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number is already registered.',
            ]);
        }

        $emailTaken = User::query()
            ->where('email', $email)
            ->when($ignoreUserId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreUserId))
            ->exists();

        if ($emailTaken) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number is already registered.',
            ]);
        }
    }

    protected function assertNicAvailable(?string $nic, ?int $ignoreProfileId = null): void
    {
        if ($nic === null) {
            return;
        }

        $taken = UserProfile::query()
            ->where('nic', $nic)
            ->when($ignoreProfileId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreProfileId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'nic' => 'This identity document number is already registered.',
            ]);
        }
    }

    protected function normalizeRequiredString(mixed $value, string $field): string
    {
        if ($value === null) {
            throw ValidationException::withMessages([$field => "The {$field} field is required."]);
        }

        $string = trim((string) $value);
        if ($string === '') {
            throw ValidationException::withMessages([$field => "The {$field} field is required."]);
        }

        return $string;
    }

    protected function normalizeOptionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    /**
     * @param  array<int|string, bool>  $permissionOverrides
     * @return array<int, bool>
     */
    protected function resolveAssignableOverridePayload(array $permissionOverrides): array
    {
        if ($permissionOverrides === []) {
            return [];
        }

        $payload = [];
        foreach ($permissionOverrides as $identifier => $allowed) {
            $permission = $this->resolveRequestedPermission($identifier);
            $payload[(int) $permission->id] = (bool) $allowed;
        }

        return $payload;
    }

    /**
     * @return array<int, bool>
     */
    protected function filterCreatePermissionGrants(mixed $identifiers): array
    {
        if (! is_array($identifiers) || $identifiers === []) {
            return [];
        }

        $payload = [];
        foreach ($identifiers as $identifier) {
            if (! is_int($identifier) && ! is_string($identifier)) {
                continue;
            }
            $identifier = is_string($identifier) ? trim($identifier) : $identifier;
            if ($identifier === '' || $identifier === null) {
                continue;
            }
            if (is_string($identifier) && $this->isManagementPermissionSlug($identifier)) {
                throw ValidationException::withMessages([
                    'permissions' => 'Employee management permissions cannot be assigned to employees.',
                ]);
            }
            $permission = $this->findPermissionByIdentifier($identifier);
            if ($permission === null) {
                continue;
            }
            $this->assertPermissionMayBeAssigned($permission);
            $payload[(int) $permission->id] = true;
        }

        return $payload;
    }

    /**
     * @param  Collection<int, Permission>  $permissions
     * @return array<string, array{label: string, description: string, permissions: array<string, string>}>
     */
    protected function buildOperationalCatalog(Collection $permissions): array
    {
        $catalog = [];
        foreach ($permissions as $permission) {
            $groupKey = (string) ($permission->group ?: $permission->module ?: 'general');
            if (! isset($catalog[$groupKey])) {
                $label = (string) ($permission->group ?: $permission->module ?: 'General');
                $catalog[$groupKey] = [
                    'label' => $label,
                    'description' => $this->catalogGroupDescription($label, (string) $permission->module),
                    'permissions' => [],
                ];
            }
            $catalog[$groupKey]['permissions'][$permission->slug] = $permission->name;
        }

        return $catalog;
    }

    protected function catalogGroupDescription(string $label, string $module): string
    {
        $key = strtolower($label !== '' ? $label : $module);

        return match (true) {
            str_contains($key, 'dashboard') => 'Open the supplier dashboard overview.',
            str_contains($key, 'financial') => 'View financial overview only. Separate from dashboard access.',
            str_contains($key, 'product') => 'View or manage the product catalogue.',
            str_contains($key, 'grn') => 'Create or manage goods received notes.',
            str_contains($key, 'stock') || str_contains($key, 'inventory') => 'View inventory and stock levels.',
            str_contains($key, 'order') || str_contains($key, 'pack') || str_contains($key, 'print') => 'View or process packing, printing, and order fulfillment.',
            str_contains($key, 'notification') => 'View or publish product notifications.',
            default => 'Operational permissions for this module.',
        };
    }

    protected function resolveRequestedPermission(int|string $identifier): Permission
    {
        if (is_string($identifier) && $this->isManagementPermissionSlug(trim($identifier))) {
            throw ValidationException::withMessages([
                'permissions' => 'Employee management permissions cannot be assigned to employees.',
            ]);
        }

        $permission = $this->findPermissionByIdentifier($identifier);
        if ($permission === null) {
            throw ValidationException::withMessages([
                'permissions' => 'One or more permissions are invalid.',
            ]);
        }
        $this->assertPermissionMayBeAssigned($permission);

        return $permission;
    }

    protected function findPermissionByIdentifier(int|string $identifier): ?Permission
    {
        if (is_int($identifier) || (is_string($identifier) && ctype_digit($identifier))) {
            return Permission::query()->with('portal')->where('id', (int) $identifier)->first();
        }

        $slug = trim((string) $identifier);
        if ($slug === '') {
            return null;
        }

        return Permission::query()
            ->with('portal')
            ->where('slug', $slug)
            ->whereHas('portal', fn (Builder $portalQuery) => $portalQuery->where('code', PortalCode::SUPPLIER->value))
            ->first();
    }

    protected function assertPermissionMayBeAssigned(Permission $permission): void
    {
        if ($this->isManagementPermissionSlug((string) $permission->slug)) {
            throw ValidationException::withMessages([
                'permissions' => 'Employee management permissions cannot be assigned to employees.',
            ]);
        }

        $code = $permission->portal?->code;
        $portalValue = $code instanceof PortalCode ? $code->value : (string) $code;
        if ($portalValue !== PortalCode::SUPPLIER->value) {
            throw ValidationException::withMessages([
                'permissions' => 'Permissions from another portal cannot be assigned to Supplier employees.',
            ]);
        }

        if ($permission->trashed() || ! $this->assignablePermissions()->contains('id', (int) $permission->id)) {
            throw ValidationException::withMessages([
                'permissions' => "Permission [{$permission->slug}] is not assignable to employees.",
            ]);
        }
    }

    protected function isManagementPermissionSlug(string $slug): bool
    {
        return str_starts_with($slug, 'employees.')
            || in_array($slug, self::MANAGEMENT_PERMISSION_SLUGS, true);
    }
}
