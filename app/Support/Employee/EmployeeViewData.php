<?php

namespace App\Support\Employee;

use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Models\User;
use Illuminate\Support\Str;

class EmployeeViewData
{
    /**
     * @var list<string>
     */
    private const AVATAR_COLORS = [
        '#EF4923', '#0F766E', '#2563EB', '#64748B',
        '#7C3AED', '#DB2777', '#B45309', '#047857',
    ];

    /**
     * @return array<string, mixed>
     */
    public function forListItem(User $employee): array
    {
        $base = $this->baseEmployeeArray($employee);
        $access = $this->accessSummary($employee);

        return array_merge($base, $access);
    }

    /**
     * @param  array{
     *     catalog: array<string, array{label: string, description: string, permissions: array<string, string>}>,
     *     assigned: list<string>,
     *     states?: array<string, 'granted'|'denied'|'inherited'>
     * }  $permissionState
     * @return array<string, mixed>
     */
    public function forProfile(User $employee, array $permissionState): array
    {
        return [
            'employee' => $this->baseEmployeeArray($employee),
            'permissionCatalog' => $permissionState['catalog'],
            'assignedPermissions' => $permissionState['assigned'],
            'permissionStates' => $permissionState['states'] ?? [],
        ];
    }

    /**
     * @param  array{
     *     catalog: array<string, array{label: string, description: string, permissions: array<string, string>}>,
     *     assigned: list<string>,
     *     states?: array<string, 'granted'|'denied'|'inherited'>
     * }  $permissionState
     * @return array<string, mixed>
     */
    public function forEdit(User $employee, array $permissionState): array
    {
        return [
            'employee' => $this->baseEmployeeArray($employee),
            'permissionCatalog' => $permissionState['catalog'],
            'assignedPermissions' => $permissionState['assigned'],
            'permissionStates' => $permissionState['states'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function baseEmployeeArray(User $employee): array
    {
        $employee->loadMissing(['profile', 'role']);

        $firstName = trim((string) ($employee->profile?->first_name ?? ''));
        $lastName = trim((string) ($employee->profile?->last_name ?? ''));
        $fullName = trim($firstName.' '.$lastName);
        $status = $this->uiStatus($employee);
        $email = (string) ($employee->email ?? '');

        return [
            'uuid' => $employee->uuid,
            'slug' => $employee->uuid,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'full_name' => $fullName !== '' ? $fullName : 'Employee',
            'phone' => (string) ($employee->phone ?? ''),
            'email' => $email,
            'nic' => (string) ($employee->profile?->nic ?? ''),
            'username' => $this->displayUsername($email, $firstName, $lastName),
            'status' => $status,
            'status_label' => $status === 'active' ? 'Active' : 'Inactive',
            'joined_label' => $employee->created_at
                ? $employee->created_at->format('d M Y')
                : '—',
            'initials' => $this->initials($firstName, $lastName),
            'avatar_color' => $this->avatarColor($employee->uuid ?? (string) $employee->id),
            'role_label' => $employee->role?->name ?? 'Employee',
        ];
    }

    /**
     * @return array{access_count: int, access_summary: string}
     */
    private function accessSummary(User $employee): array
    {
        $employee->loadMissing(['role.permissions', 'directPermissions']);

        $nameBySlug = collect()
            ->merge($employee->role?->permissions ?? [])
            ->merge($employee->directPermissions ?? [])
            ->mapWithKeys(fn ($permission) => [(string) $permission->slug => (string) $permission->name]);

        $labels = $employee->effectivePermissions()
            ->reject(fn (string $slug): bool => str_starts_with($slug, 'employees.')
                || str_starts_with($slug, 'roles.')
                || str_starts_with($slug, 'permissions.'))
            ->map(fn (string $slug): string => $nameBySlug->get($slug, $slug))
            ->values();

        $count = $labels->count();

        if ($count === 0) {
            return [
                'access_count' => 0,
                'access_summary' => 'No operational access',
            ];
        }

        $preview = $labels->take(3)->implode(', ');

        return [
            'access_count' => $count,
            'access_summary' => $count > 3
                ? $preview.' +'.($count - 3).' more'
                : $preview,
        ];
    }

    private function uiStatus(User $employee): string
    {
        $status = $employee->status;
        if ($status instanceof UserStatus) {
            return $status === UserStatus::ACTIVE ? 'active' : 'inactive';
        }

        return (string) $status === UserStatus::ACTIVE->value ? 'active' : 'inactive';
    }

    private function displayUsername(string $email, string $firstName, string $lastName): string
    {
        if ($email !== '' && str_contains($email, '@')) {
            return Str::before($email, '@');
        }

        $first = Str::slug($firstName);
        $last = Str::slug($lastName);
        if ($first !== '' && $last !== '') {
            return 'emp.'.$first.'.'.$last;
        }

        return $first !== '' ? 'emp.'.$first : 'employee';
    }

    private function initials(string $firstName, string $lastName): string
    {
        $first = $firstName !== '' ? mb_substr($firstName, 0, 1) : '';
        $last = $lastName !== '' ? mb_substr($lastName, 0, 1) : '';
        $initials = strtoupper($first.$last);

        return $initials !== '' ? $initials : 'EM';
    }

    private function avatarColor(string $seed): string
    {
        return self::AVATAR_COLORS[abs(crc32($seed)) % count(self::AVATAR_COLORS)];
    }
}
