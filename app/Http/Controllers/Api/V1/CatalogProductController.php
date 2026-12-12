<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CatalogProductResource;
use App\Models\CatalogProduct;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogProductController extends Controller
{
    /**
     * Every product available to the User, in Italian order (AC-5, AC-39). A few hundred rows: not paginated.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return CatalogProductResource::collection(
            CatalogProduct::query()
                ->withPricesFor($user)
                ->orderByRaw('catalog_products.name_key COLLATE "it-x-icu"')
                ->orderBy('catalog_products.unit')
                ->orderBy('catalog_products.id')
                ->get(),
        );
    }

    public function show(Request $request, CatalogProduct $catalogProduct): CatalogProductResource
    {
        $this->authorize('view', $catalogProduct);

        /** @var User $user */
        $user = $request->user();

        return new CatalogProductResource(
            CatalogProduct::query()->withPricesFor($user)->whereKey($catalogProduct->getKey())->firstOrFail(),
        );
    }
}
