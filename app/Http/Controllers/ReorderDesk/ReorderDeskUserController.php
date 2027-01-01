<?php

namespace App\Http\Controllers\ReorderDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderDesk\StoreReorderDeskUserRequest;
use App\Http\Requests\ReorderDesk\UpdateReorderDeskUserRequest;
use Feeder\Core\Services\ReorderDesk\ReorderDeskAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ReorderDeskUserController extends Controller
{
    public function __construct(
        private readonly ReorderDeskAccountService $accountService,
    ) {}

    public function index(Request $request): View
    {
        $actor = Auth::user();
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $paginator = $this->accountService->paginateForSupplier($actor, $search, $status);

        return view('pages.reorder-desk-users.index', [
            'accounts' => $paginator,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function create(): View
    {
        $actor = Auth::user();

        return view('pages.reorder-desk-users.create', [
            'products' => $this->accountService->assignableProducts($actor),
        ]);
    }

    public function store(StoreReorderDeskUserRequest $request): RedirectResponse
    {
        $account = $this->accountService->create(Auth::user(), $request->payload());

        return redirect()
            ->route('reorder-desk-users.show', $account->user->uuid)
            ->with('status', 'Reorder Desk user created.');
    }

    public function show(string $user): View
    {
        $account = $this->accountService->findForManagement(Auth::user(), $user);

        return view('pages.reorder-desk-users.show', [
            'account' => $account,
        ]);
    }

    public function edit(string $user): View
    {
        $actor = Auth::user();
        $account = $this->accountService->findForManagement($actor, $user);

        return view('pages.reorder-desk-users.edit', [
            'account' => $account,
            'products' => $this->accountService->assignableProducts($actor),
        ]);
    }

    public function update(UpdateReorderDeskUserRequest $request, string $user): RedirectResponse
    {
        $actor = Auth::user();
        $account = $this->accountService->findForManagement($actor, $user);
        $this->accountService->update($actor, $account, $request->payload());

        return redirect()
            ->route('reorder-desk-users.show', $user)
            ->with('status', 'Reorder Desk user updated.');
    }

    public function activate(string $user): RedirectResponse
    {
        $actor = Auth::user();
        $account = $this->accountService->findForManagement($actor, $user);
        $this->accountService->activate($actor, $account);

        return redirect()
            ->route('reorder-desk-users.show', $user)
            ->with('status', 'Reorder Desk user activated.');
    }

    public function deactivate(string $user): RedirectResponse
    {
        $actor = Auth::user();
        $account = $this->accountService->findForManagement($actor, $user);
        $this->accountService->deactivate($actor, $account);

        return redirect()
            ->route('reorder-desk-users.show', $user)
            ->with('status', 'Reorder Desk user deactivated.');
    }
}
