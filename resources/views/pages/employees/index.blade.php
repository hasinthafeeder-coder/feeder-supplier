@extends('layout_main.app')

@php
    $employees = $employees ?? [];
    $employeesPaginator = $employeesPaginator ?? null;
    $filters = $filters ?? ['search' => '', 'status' => ''];
    $isEmpty = $employeesPaginator ? $employeesPaginator->total() === 0 : $employees === [];
@endphp

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-2 mt-1">
            <div>
                <h3 class="mb-1">Employees</h3>
                <p class="fs-15 text-body mb-0">Manage employees for this supplier company, login access, and assigned permissions.</p>
            </div>
            <a href="{{ route('ui.employees.create') }}" class="btn btn-primary text-white">Add Employee</a>
        </div>

        <div class="card bg-white rounded-10 border border-white mb-4">
            <div class="p-20 border-bottom">
                <form method="GET" action="{{ route('ui.employees.index') }}" class="row g-3 align-items-end">
                    <div class="col-12 col-md-6 col-lg-4">
                        <label class="label fs-14 mb-2" for="employeeSearch">Search</label>
                        <input type="text" class="form-control" id="employeeSearch" name="search" value="{{ $filters['search'] }}"
                            placeholder="Search by name or phone">
                    </div>
                    <div class="col-12 col-md-3 col-lg-3">
                        <label class="label fs-14 mb-2" for="employeeStatusFilter">Status</label>
                        <select class="form-select form-control" id="employeeStatusFilter" name="status">
                            <option value="">All statuses</option>
                            <option value="active" @selected($filters['status'] === 'active')>Active</option>
                            <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3 col-lg-5 d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary text-white">Search</button>
                        <a href="{{ route('ui.employees.index') }}" class="btn btn-light border">Clear</a>
                    </div>
                </form>
            </div>

            @if ($isEmpty)
                <div class="p-20 text-center py-5">
                    <h4 class="fs-18 fw-medium mb-2">No employees yet</h4>
                    <p class="fs-15 text-body mb-4">Create the first supplier employee and assign operational permissions.</p>
                    <a href="{{ route('ui.employees.create') }}" class="btn btn-primary text-white">Add Employee</a>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Login</th>
                                <th>Role</th>
                                <th>Access</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($employees as $employee)
                                <tr>
                                    <td>
                                        <a href="{{ route('ui.employees.show', $employee['slug']) }}" class="fw-medium text-decoration-none">
                                            {{ $employee['full_name'] }}
                                        </a>
                                    </td>
                                    <td>
                                        <div>{{ $employee['phone'] ?: '—' }}</div>
                                        <div class="fs-13 text-body">{{ $employee['username'] }}</div>
                                    </td>
                                    <td>{{ $employee['role_label'] }}</td>
                                    <td>
                                        <span class="fs-14 text-secondary">{{ $employee['access_summary'] ?? 'No operational access' }}</span>
                                    </td>
                                    <td>@include('pages.employees.partials.status-badge', ['status' => $employee['status']])</td>
                                    <td>{{ $employee['joined_label'] }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('ui.employees.show', $employee['slug']) }}" class="me-2">View</a>
                                        <a href="{{ route('ui.employees.edit', $employee['slug']) }}">Edit</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($employeesPaginator)
                    <div class="px-20">
                        @include('partials.pagination', [
                            'paginator' => $employeesPaginator,
                            'ariaLabel' => 'Employees pagination',
                        ])
                    </div>
                @endif
            @endif
        </div>
    </div>
@endsection
