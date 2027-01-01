@extends('layout_main.app')

@php
    $user = $account->user;
    $status = $user?->status?->value ?? (string) $user?->status;
@endphp

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <h3 class="mb-1">{{ trim(($user?->profile?->first_name ?? '').' '.($user?->profile?->last_name ?? '')) }}</h3>
                <p class="fs-15 text-body mb-0">Restricted Manufacturer Reorder Desk account.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('reorder-desk-users.edit', $user->uuid) }}" class="btn btn-outline-secondary">Edit</a>
                @if ($status === 'ACTIVE')
                    <form method="POST" action="{{ route('reorder-desk-users.deactivate', $user->uuid) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger">Deactivate</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('reorder-desk-users.activate', $user->uuid) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-success">Reactivate</button>
                    </form>
                @endif
            </div>
        </div>

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        <div class="card bg-white border border-white rounded-10 p-20 mb-4">
            <dl class="row mb-0">
                <dt class="col-sm-3">Phone</dt>
                <dd class="col-sm-9">{{ $user?->phone }}</dd>
                <dt class="col-sm-3">Status</dt>
                <dd class="col-sm-9">{{ $status }}</dd>
                <dt class="col-sm-3">Assigned products</dt>
                <dd class="col-sm-9">
                    @forelse ($account->products as $product)
                        <div>{{ $product->name }}</div>
                    @empty
                        None
                    @endforelse
                </dd>
            </dl>
        </div>
    </div>
@endsection
