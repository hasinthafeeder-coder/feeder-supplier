@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-2 mt-1">
            <div>
                <h3 class="mb-1">Reorder Desk Users</h3>
                <p class="fs-15 text-body mb-0">Create restricted Manufacturer Reorder Desk accounts and assign products.</p>
            </div>
            <a href="{{ route('reorder-desk-users.create') }}" class="btn btn-primary text-white">Add Reorder Desk User</a>
        </div>

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        <div class="card bg-white rounded-10 border border-white mb-4">
            <div class="p-20 border-bottom">
                <form method="GET" action="{{ route('reorder-desk-users.index') }}" class="row g-3 align-items-end">
                    <div class="col-12 col-md-6 col-lg-4">
                        <label class="label fs-14 mb-2" for="deskUserSearch">Search</label>
                        <input type="text" class="form-control" id="deskUserSearch" name="search" value="{{ $filters['search'] }}"
                            placeholder="Search by name or phone">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="label fs-14 mb-2" for="deskUserStatus">Status</label>
                        <select class="form-select form-control" id="deskUserStatus" name="status">
                            <option value="">All statuses</option>
                            <option value="active" @selected($filters['status'] === 'active')>Active</option>
                            <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary text-white">Search</button>
                        <a href="{{ route('reorder-desk-users.index') }}" class="btn btn-light border">Clear</a>
                    </div>
                </form>
            </div>

            @if ($accounts->total() === 0)
                <div class="p-20 text-center py-5">
                    <h4 class="fs-18 fw-medium mb-2">No Reorder Desk users yet</h4>
                    <p class="fs-15 text-body mb-4">Create a restricted account for manufacturer staff.</p>
                    <a href="{{ route('reorder-desk-users.create') }}" class="btn btn-primary text-white">Add Reorder Desk User</a>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Phone</th>
                                <th>Products</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($accounts as $account)
                                <tr>
                                    <td>{{ trim(($account->user?->profile?->first_name ?? '').' '.($account->user?->profile?->last_name ?? '')) }}</td>
                                    <td>{{ $account->user?->phone }}</td>
                                    <td>{{ $account->products->count() }}</td>
                                    <td>{{ $account->user?->status?->value ?? $account->user?->status }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('reorder-desk-users.show', $account->user->uuid) }}" class="btn btn-sm btn-light border">View</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-20">{{ $accounts->links() }}</div>
            @endif
        </div>
    </div>
@endsection
