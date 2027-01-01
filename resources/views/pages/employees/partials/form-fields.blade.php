@php
    $mode = $mode ?? 'create';
    $isEdit = $mode === 'edit';
    $employee = $employee ?? null;
    $assignedPermissions = old('permissions', $assignedPermissions ?? []);
    $firstName = old('first_name', $employee['first_name'] ?? '');
    $lastName = old('last_name', $employee['last_name'] ?? '');
    $phone = old('phone', $employee['phone'] ?? '');
    $nic = old('nic', $employee['nic'] ?? '');
    $canManagePermissions = (bool) ($canManagePermissions ?? ! $isEdit);
    $permissionFormId = $permissionFormId ?? null;
    $permissionsDisabled = ! $canManagePermissions;
@endphp

<div class="row g-4">
    <div class="{{ $isEdit ? 'col-lg-8' : 'col-lg-12' }}">
        <div class="card bg-white border border-white rounded-10 p-20 mb-4">
            <h3 class="mb-2">Personal information</h3>
            <p class="fs-14 text-body mb-20">These details identify the employee on the supplier portal.</p>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="label fs-16 mb-2" for="employeeFirstName">First Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('first_name') is-invalid @enderror" id="employeeFirstName"
                        name="first_name" value="{{ $firstName }}" required>
                    @error('first_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="label fs-16 mb-2" for="employeeLastName">Last Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('last_name') is-invalid @enderror" id="employeeLastName"
                        name="last_name" value="{{ $lastName }}" required>
                    @error('last_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="label fs-16 mb-2" for="employeePhone">Phone Number <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('phone') is-invalid @enderror" id="employeePhone"
                        name="phone" value="{{ $phone }}" required>
                    <div class="form-text">Used for supplier portal login.</div>
                    @error('phone')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="label fs-16 mb-2" for="employeeNic">NIC</label>
                    <input type="text" class="form-control @error('nic') is-invalid @enderror" id="employeeNic"
                        name="nic" value="{{ $nic }}" maxlength="12">
                    @error('nic')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        @unless ($isEdit)
            <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                <h3 class="mb-2">Password</h3>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="label fs-16 mb-2" for="employeePassword">Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control @error('password') is-invalid @enderror" id="employeePassword"
                            name="password" autocomplete="new-password" required
                            data-password-match-password="employeePasswordMatchFeedback">
                        @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="label fs-16 mb-2" for="employeePasswordConfirmation">Confirm Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="employeePasswordConfirmation"
                            name="password_confirmation" autocomplete="new-password" required
                            data-password-match-confirmation="employeePasswordMatchFeedback">
                        <div id="employeePasswordMatchFeedback" class="password-match-feedback"
                            data-password-match-feedback="employeePasswordMatchFeedback"
                            hidden aria-live="polite"></div>
                    </div>
                </div>
            </div>
        @endunless

        <div class="card bg-white border border-white rounded-10 p-20 mb-4">
            <div class="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-2">
                <div>
                    <h3 class="mb-2">Permissions</h3>
                    <p class="fs-14 text-body mb-0">
                        Grant operational permissions for this employee. Management permissions cannot be assigned.
                    </p>
                    @error('permissions')<div class="text-danger fs-13 mt-2">{{ $message }}</div>@enderror
                </div>
                @if ($permissionFormId)
                    <button type="submit" class="btn btn-outline-primary" form="{{ $permissionFormId }}">Save Permissions</button>
                @endif
            </div>
            <div class="mt-3">
                @include('pages.employees.partials.permission-fields', [
                    'permissionCatalog' => $permissionCatalog,
                    'assignedPermissions' => $assignedPermissions,
                    'permissionsDisabled' => $permissionsDisabled,
                    'permissionFormId' => $permissionFormId,
                ])
            </div>
        </div>

        <div class="card bg-white border border-white rounded-10 p-20 mb-4">
            <div class="d-flex flex-wrap gap-2">
                @if ($isEdit)
                    <button type="submit" class="btn btn-primary text-white">Save Changes</button>
                    <a href="{{ route('ui.employees.show', $employee['slug']) }}" class="btn btn-outline-secondary">Cancel</a>
                @else
                    <button type="submit" class="btn btn-primary text-white">Create Employee</button>
                    <a href="{{ route('ui.employees.index') }}" class="btn btn-outline-secondary">Cancel</a>
                @endif
            </div>
        </div>
    </div>

    @if ($isEdit)
        <div class="col-lg-4">
            <div class="card bg-white border border-white rounded-10 p-20 mb-4">
                <h3 class="mb-2">Password</h3>
                <p class="fs-14 text-body mb-20">Leave blank to keep the current password.</p>
                <input type="password" class="form-control mb-2" id="employeeEditPassword" name="password" autocomplete="new-password" placeholder="New password"
                    data-password-match-password="employeeEditPasswordMatchFeedback">
                <input type="password" class="form-control" id="employeeEditPasswordConfirmation" name="password_confirmation" autocomplete="new-password" placeholder="Confirm password"
                    data-password-match-confirmation="employeeEditPasswordMatchFeedback">
                <div id="employeeEditPasswordMatchFeedback" class="password-match-feedback"
                    data-password-match-feedback="employeeEditPasswordMatchFeedback"
                    hidden aria-live="polite"></div>
                @error('password')<div class="text-danger fs-13 mt-2">{{ $message }}</div>@enderror
            </div>
        </div>
    @endif
</div>
