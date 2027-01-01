@extends('layout_main.app')

@php
    $permissionCatalog = $permissionCatalog ?? [];
    $assignedPermissions = old('permissions', $assignedPermissions ?? []);
    $canManagePermissions = (bool) ($canManagePermissions ?? true);
@endphp

@push('styles')
    <style>@include('pages.employees.partials.styles')</style>
@endpush

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <h3 class="mb-1">Add Employee</h3>
        <p class="fs-15 text-body mb-4">Create a supplier company employee with phone login.</p>

        <form action="{{ route('ui.employees.store') }}" method="POST" novalidate>
            @csrf
            @include('pages.employees.partials.form-fields', [
                'mode' => 'create',
                'employee' => null,
                'permissionCatalog' => $permissionCatalog,
                'assignedPermissions' => $assignedPermissions,
                'canManagePermissions' => $canManagePermissions,
            ])
        </form>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/password-confirmation-feedback.js') }}"></script>
    <script>@include('pages.employees.partials.form-scripts')</script>
@endpush
