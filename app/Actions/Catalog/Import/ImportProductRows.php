<?php

namespace App\Actions\Catalog\Import;

use App\Models\CatalogProduct;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Inserts the catalog products that the winning rows need and do not exist yet (spec 001 AC-13, R5).
 * Existing products (same name key and unit) are never changed; the first row of a product gives its
 * name and category.
 */
class ImportProductRows
{
    /**
     * @param  list<ParsedRow>  $rows
     * @return int the number of products created
     */
    public function __invoke(array $rows): int
    {
        $products = [];
        $now = now()->format('Y-m-d H:i:s.uP');

        foreach ($rows as $row) {
            $nameKey = CatalogProduct::nameKey($row->name);
            $products[$nameKey.'|'.$row->unit->value] ??= [
                'public_id' => Str::lower((string) Str::ulid()),
                'name' => Str::squish($row->name),
                'name_key' => $nameKey,
                'unit' => $row->unit->value,
                'category' => $row->category,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $created = 0;

        foreach (array_chunk(array_values($products), max(1, (int) config('catalog.import_chunk_size'))) as $chunk) {
            $created += DB::table('catalog_products')->insertOrIgnore($chunk);
        }

        return $created;
    }
}
