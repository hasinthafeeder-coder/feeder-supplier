@extends('layout_main.app')

@php
    $employee = $employee ?? [];
    $permissionCatalog = $permissionCatalog ?? [];
    $assignedPermissions = $assignedPermissions ?? [];
    $canManagePermissions = (bool) ($canManagePermissions ?? false);
    $permissionFormId = $permissionFormId ?? null;
@endphp

@push('styles')
    <style>@include('pages.employees.partials.styles')</style>
@endpush

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <h3 class="mb-1">Edit Employee</h3>
                <p class="fs-15 text-body mb-0">Update {{ $employee['full_name'] ?? 'this employee' }}.</p>
            </div>
            <a href="{{ route('ui.employees.show', $employee['slug']) }}" class="btn btn-outline-secondary">View profile</a>
        </div>

        <form action="{{ route('ui.employees.update', $employee['slug']) }}" method="POST" novalidate>
            @csrf
            @method('PUT')
            @include('pages.employees.partials.form-fields', [
                'mode' => 'edit',
                'employee' => $employee,
                'permissionCatalog' => $permissionCatalog,
                'assignedPermissions' => $assignedPermissions,
                'canManagePermissions' => $canManagePermissions,
                'permissionFormId' => $permissionFormId,
            ])
        </form>

        @if ($permissionFormId)
            <form id="{{ $permissionFormId }}" method="POST"
                action="{{ route('ui.employees.permissions.update', $employee['slug']) }}" class="d-none">
                @csrf
            </form>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/password-confirmation-feedback.js') }}"></script>
    <script>@include('pages.employees.partials.form-scripts')</script>
@endpush
