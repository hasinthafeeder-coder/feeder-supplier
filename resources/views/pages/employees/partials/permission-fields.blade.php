@php
    $assignedPermissions = $assignedPermissions ?? [];
    $permissionsDisabled = (bool) ($permissionsDisabled ?? false);
    $permissionFormId = $permissionFormId ?? null;
    $permissionCatalog = $permissionCatalog ?? [];
    $allPermissionLabels = [];
    foreach ($permissionCatalog as $group) {
        foreach (($group['permissions'] ?? []) as $slug => $label) {
            $allPermissionLabels[$slug] = $label;
        }
    }
    $initialSelectedLabels = [];
    foreach ($assignedPermissions as $slug) {
        if (isset($allPermissionLabels[$slug])) {
            $initialSelectedLabels[] = $allPermissionLabels[$slug];
        }
    }
@endphp

@if ($permissionCatalog === [] || $permissionCatalog === null)
    <p class="fs-14 text-muted mb-0">
        No operational permissions are defined for employees yet.
        Grantable permissions appear here once they are allowlisted for employees.
    </p>
@else
    <div class="employee-permission-panel" data-permission-panel>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div class="fs-13 text-body" data-permission-summary>
                @if ($initialSelectedLabels === [])
                    No permissions selected. The employee will have no operational access until permissions are granted.
                @else
                    {{ count($initialSelectedLabels) }} selected:
                    {{ implode(', ', array_slice($initialSelectedLabels, 0, 6)) }}{{ count($initialSelectedLabels) > 6 ? '…' : '' }}
                @endif
            </div>
            @unless ($permissionsDisabled)
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-permission-select-all>
                        Select All
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-permission-clear-all>
                        Clear All
                    </button>
                </div>
            @endunless
        </div>

        <div class="row g-3">
            @foreach ($permissionCatalog as $groupKey => $group)
                @php
                    $groupPermissionKeys = array_keys($group['permissions']);
                    $checkedCount = count(array_intersect($groupPermissionKeys, $assignedPermissions));
                    $allChecked = $checkedCount === count($groupPermissionKeys) && $checkedCount > 0;
                @endphp
                <div class="col-12 col-lg-4">
                    <div class="employee-permission-card h-100">
                        <div class="d-flex align-items-start justify-content-between gap-2 mb-12">
                            <div>
                                <h5 class="fs-16 fw-medium mb-1">{{ $group['label'] }}</h5>
                                <p class="fs-13 text-body mb-0">{{ $group['description'] }}</p>
                            </div>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox"
                                    id="permission-group-{{ $groupKey }}"
                                    data-permission-group-toggle="{{ $groupKey }}"
                                    @checked($allChecked)
                                    @disabled($permissionsDisabled)
                                    aria-label="Select all {{ $group['label'] }} permissions">
                            </div>
                        </div>
                        <ul class="list-unstyled mb-0 last-child-none">
                            @foreach ($group['permissions'] as $key => $label)
                                <li class="mb-10">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox"
                                            @if ($permissionFormId)
                                                form="{{ $permissionFormId }}"
                                                name="permissions[]"
                                            @elseif (! $permissionsDisabled)
                                                name="permissions[]"
                                            @endif
                                            value="{{ $key }}"
                                            id="permission-{{ $key }}"
                                            data-permission-group="{{ $groupKey }}"
                                            data-permission-label="{{ $label }}"
                                            @checked(in_array($key, $assignedPermissions, true))
                                            @disabled($permissionsDisabled)>
                                        <label class="form-check-label fs-14 text-secondary" for="permission-{{ $key }}">
                                            {{ $label }}
                                        </label>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
