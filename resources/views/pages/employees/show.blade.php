@extends('layout_main.app')

@php
    $employee = $employee ?? [];
    $permissionCatalog = $permissionCatalog ?? [];
    $assignedPermissions = $assignedPermissions ?? [];
    $permissionStates = $permissionStates ?? [];
@endphp

@push('styles')
    <style>@include('pages.employees.partials.styles')</style>
@endpush

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <a href="{{ route('ui.employees.index') }}" class="text-decoration-none fs-14">Back to Employees</a>
                <h3 class="mb-1 mt-2">{{ $employee['full_name'] ?? 'Employee' }}</h3>
                <div class="d-flex align-items-center gap-2">
                    <span class="fs-14 text-body">{{ $employee['role_label'] ?? 'Employee' }}</span>
                    @include('pages.employees.partials.status-badge', ['status' => $employee['status'] ?? 'inactive'])
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('ui.employees.edit', $employee['slug']) }}" class="btn btn-primary text-white">Edit</a>
                @if (($employee['status'] ?? '') === 'active')
                    <form method="POST" action="{{ route('ui.employees.deactivate', $employee['slug']) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger">Deactivate</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('ui.employees.activate', $employee['slug']) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-success">Activate</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="card bg-white border border-white rounded-10 p-20 mb-4">
            <h4 class="mb-3">Account</h4>
            <ul class="list-unstyled mb-0">
                <li class="mb-2"><span class="text-body">Phone:</span> {{ ($employee['phone'] ?? '') !== '' ? $employee['phone'] : '—' }}</li>
                <li class="mb-2"><span class="text-body">Login email:</span> {{ $employee['email'] ?? '—' }}</li>
                <li class="mb-2"><span class="text-body">NIC:</span> {{ ($employee['nic'] ?? '') !== '' ? $employee['nic'] : '—' }}</li>
                <li class="mb-0"><span class="text-body">Joined:</span> {{ $employee['joined_label'] ?? '—' }}</li>
            </ul>
        </div>

        <div class="card bg-white border border-white rounded-10 p-20 mb-4">
            <h4 class="mb-2">Permissions</h4>
            <p class="fs-14 text-body mb-3">Effective operational permissions. Management permissions are never shown here.</p>
            @include('pages.employees.partials.permission-display', [
                'permissionCatalog' => $permissionCatalog,
                'assignedPermissions' => $assignedPermissions,
                'permissionStates' => $permissionStates,
            ])
        </div>
    </div>
@endsection
