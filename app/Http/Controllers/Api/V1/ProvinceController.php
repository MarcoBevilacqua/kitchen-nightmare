<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ProvinceResource;
use App\Models\Province;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProvinceController extends Controller
{
    /**
     * The public Province list (AC-29), in Italian alphabetical order. About 110 rows: not paginated.
     */
    public function index(): AnonymousResourceCollection
    {
        return ProvinceResource::collection(
            Province::query()
                ->orderByRaw('name COLLATE "it-x-icu"')
                ->orderBy('istat_code')
                ->get(),
        );
    }
}
