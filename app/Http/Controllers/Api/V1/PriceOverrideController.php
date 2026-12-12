<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\RemovePriceOverride;
use App\Actions\Catalog\SetPriceOverride;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SetPriceOverrideRequest;
use App\Http\Resources\Api\V1\CatalogProductResource;
use App\Models\CatalogProduct;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The caller's own Override on a product: always `$request->user()`, so no Override id is in any URL (AC-16).
 */
class PriceOverrideController extends Controller
{
    /**
     * Authorisation (404 for a product the User cannot see) happens in the Form Request, before validation.
     */
    public function update(SetPriceOverrideRequest $request, CatalogProduct $catalogProduct, SetPriceOverride $setPriceOverride): CatalogProductResource
    {
        /** @var User $user */
        $user = $request->user();

        return new CatalogProductResource($setPriceOverride($user, $catalogProduct, $request->price()));
    }

    public function destroy(Request $request, CatalogProduct $catalogProduct, RemovePriceOverride $removePriceOverride): Response
    {
        $this->authorize('manageOverride', $catalogProduct);

        /** @var User $user */
        $user = $request->user();

        $removePriceOverride($user, $catalogProduct);

        return response()->noContent();
    }
}
