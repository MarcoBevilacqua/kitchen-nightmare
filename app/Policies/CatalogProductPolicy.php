<?php

namespace App\Policies;

use App\Models\CatalogProduct;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A product the User cannot see does not exist for them (AC-37, AC-39, AC-40). There are no
 * create, update or delete abilities: the catalog is read-only for Users (AC-17).
 */
class CatalogProductPolicy
{
    public function view(User $user, CatalogProduct $product): Response
    {
        return $this->visibleOrNotFound($user, $product);
    }

    public function manageOverride(User $user, CatalogProduct $product): Response
    {
        return $this->visibleOrNotFound($user, $product);
    }

    private function visibleOrNotFound(User $user, CatalogProduct $product): Response
    {
        return $product->isVisibleTo($user) ? Response::allow() : Response::denyAsNotFound();
    }
}
