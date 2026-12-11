<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\IndexEmployeeRequest;
use App\Http\Requests\Employee\StoreEmployeeRequest;
use App\Http\Requests\Employee\UpdateEmployeePermissionsRequest;
use App\Http\Requests\Employee\UpdateEmployeeRequest;
use App\Services\Employee\EmployeeService;
use App\Support\Employee\EmployeeViewData;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeUiController extends Controller
{
    public function __construct(
        private readonly EmployeeService $employeeService,
        private readonly EmployeeViewData $employeeViewData,
    ) {}

    public function index(IndexEmployeeRequest $request): View
    {
        $actor = Auth::user();
        $search = $request->search();
        $status = $request->statusFilter();
        $paginator = $this->employeeService->paginateForCompany($actor, $search, $status);
        $employees = $paginator->getCollection()
            ->map(fn ($employee) => $this->employeeViewData->forListItem($employee))
            ->all();

        return view('pages.employees.index', [
            'employees' => $employees,
            'employeesPaginator' => $paginator,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function create(): View
    {
        $actor = Auth::user();

        return view('pages.employees.create', [
            'employee' => null,
            'permissionCatalog' => $this->employeeService->operationalPermissionCatalog(),
            'assignedPermissions' => old('permissions', []),
            'canManagePermissions' => $actor?->hasPermission(EmployeeService::PERMISSION_PERMISSIONS_UPDATE) ?? false,
        ]);
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        $employee = $this->employeeService->create(Auth::user(), $request->employeePayload());

        return redirect()
            ->route('ui.employees.show', $employee->uuid)
            ->with('success', 'Employee created successfully.');
    }

    public function edit(string $employee): View
    {
        $actor = Auth::user();

        try {
            $managed = $this->employeeService->findForManagement($actor, $employee);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        $permissionState = $this->employeeService->profilePermissionDisplay($actor, $managed);
        $canManagePermissions = $actor->hasPermission(EmployeeService::PERMISSION_PERMISSIONS_UPDATE);

        return view(
            'pages.employees.edit',
            array_merge($this->employeeViewData->forEdit($managed, $permissionState), [
                'canManagePermissions' => $canManagePermissions,
                'permissionFormId' => $canManagePermissions ? 'employee-permissions-form' : null,
            ]),
        );
    }

    public function update(UpdateEmployeeRequest $request, string $employee): RedirectResponse
    {
        $actor = Auth::user();

        try {
            $managed = $this->employeeService->findForManagement($actor, $employee);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        $updated = $this->employeeService->update($actor, $managed, $request->employeePayload());

        return redirect()
            ->route('ui.employees.show', $updated->uuid)
            ->with('success', 'Employee updated successfully.');
    }

    public function show(string $employee): View
    {
        $actor = Auth::user();

        try {
            $managed = $this->employeeService->findForManagement($actor, $employee);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        $permissionState = $this->employeeService->profilePermissionDisplay($actor, $managed);

        return view(
            'pages.employees.show',
            $this->employeeViewData->forProfile($managed, $permissionState),
        );
    }

    public function activate(string $employee): RedirectResponse
    {
        $actor = Auth::user();

        try {
            $managed = $this->employeeService->findForManagement($actor, $employee);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        $updated = $this->employeeService->activate($actor, $managed);

        return redirect()
            ->route('ui.employees.show', $updated->uuid)
            ->with('success', 'Employee activated successfully.');
    }

    public function deactivate(string $employee): RedirectResponse
    {
        $actor = Auth::user();

        try {
            $managed = $this->employeeService->findForManagement($actor, $employee);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        $updated = $this->employeeService->deactivate($actor, $managed);

        return redirect()
            ->route('ui.employees.show', $updated->uuid)
            ->with('success', 'Employee deactivated successfully.');
    }

    public function updatePermissions(UpdateEmployeePermissionsRequest $request, string $employee): RedirectResponse
    {
        $actor = Auth::user();

        try {
            $managed = $this->employeeService->findForManagement($actor, $employee);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        $updated = $this->employeeService->syncPermissionSelections(
            $actor,
            $managed,
            $request->grantedIdentifiers(),
            $request->deniedIdentifiers(),
        );

        return redirect()
            ->route('ui.employees.show', $updated->uuid)
            ->with('success', 'Employee permissions updated successfully.');
    }
}
