@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden">
        <div class="card bg-white rounded-10 border border-white mb-4">
            <div class="p-4 p-md-5 text-center">
                <h3 class="mb-2">No Accessible Pages</h3>
                <p class="fs-15 text-body mb-4">
                    Your account does not currently have permission to access any pages in this portal.
                    Please contact your company administrator to update your permissions.
                </p>
                <form method="POST" action="{{ route('logout') }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-primary text-white">Sign Out</button>
                </form>
            </div>
        </div>
    </div>
@endsection
