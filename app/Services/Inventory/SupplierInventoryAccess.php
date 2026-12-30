<?php

namespace App\Services\Inventory;

use Feeder\Core\Models\Company;
use Feeder\Core\Models\GoodsReceivedNote;
use Feeder\Core\Models\User;

class SupplierInventoryAccess
{
    public function company(User $actor): Company
    {
        $company = $actor->company;

        abort_unless($company !== null && $company->isSupplierCompany(), 403);

        return $company;
    }

    public function isOwner(User $actor): bool
    {
        $company = $this->company($actor);

        return $company->isOwnedBy($actor);
    }

    /**
     * @return list<int>
     */
    public function visibleSupplierIds(User $actor): array
    {
        $company = $this->company($actor);

        if (! $this->isOwner($actor)) {
            return [(int) $actor->id];
        }

        return User::withTrashed()
            ->where('company_id', $company->id)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    public function canView(User $actor, GoodsReceivedNote $grn): bool
    {
        return in_array((int) $grn->supplier_id, $this->visibleSupplierIds($actor), true);
    }

    public function canModify(User $actor, ?GoodsReceivedNote $grn = null): bool
    {
        return $this->isOwner($actor) && ($grn === null || $this->canView($actor, $grn));
    }
}
