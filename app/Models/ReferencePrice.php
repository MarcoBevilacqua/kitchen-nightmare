<?php

namespace App\Models;

use Database\Factories\ReferencePriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The reference price of one catalog product in one Province.
 *
 * @property int $id
 * @property int $catalog_product_id
 * @property int $province_id
 * @property string $price_avg
 * @property string|null $price_min
 * @property string|null $price_max
 * @property Carbon $reference_month
 * @property string $source_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['catalog_product_id', 'province_id', 'price_avg', 'price_min', 'price_max', 'reference_month', 'source_name'])]
class ReferencePrice extends Model
{
    /** @use HasFactory<ReferencePriceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_avg' => 'decimal:4',
            'price_min' => 'decimal:4',
            'price_max' => 'decimal:4',
            'reference_month' => 'date',
        ];
    }

    /**
     * @return BelongsTo<CatalogProduct, $this>
     */
    public function catalogProduct(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class);
    }

    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }
}
