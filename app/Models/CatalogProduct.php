<?php

namespace App\Models;

use App\Enums\CatalogUnit;
use Database\Factories\CatalogProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Normalizer;

/**
 * A product of the shared catalog, identified by its name key and unit (R5).
 *
 * The computed properties are only present on rows selected through {@see self::scopeWithPricesFor()}.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $name_key
 * @property CatalogUnit $unit
 * @property string|null $category
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $override_price
 * @property string|null $catalog_price
 * @property string|null $catalog_price_min
 * @property string|null $catalog_price_max
 * @property string|null $effective_price
 * @property Carbon|null $catalog_reference_month
 * @property string|null $catalog_source_name
 * @property bool $is_roma_price
 */
#[Fillable(['name', 'unit', 'category'])]
class CatalogProduct extends Model
{
    /** @use HasFactory<CatalogProductFactory> */
    use HasFactory, HasUlids;

    /**
     * The only normalisation behind product identity (R5): squish, Unicode NFC (not NFKC),
     * case folding, squish. Accents are kept.
     */
    public static function nameKey(string $name): string
    {
        $composed = Normalizer::normalize(Str::squish($name), Normalizer::FORM_C);

        return Str::squish(mb_convert_case($composed === false ? $name : $composed, MB_CASE_FOLD, 'UTF-8'));
    }

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit' => CatalogUnit::class,
            'override_price' => 'decimal:4',
            'catalog_price' => 'decimal:4',
            'catalog_price_min' => 'decimal:4',
            'catalog_price_max' => 'decimal:4',
            'effective_price' => 'decimal:4',
            'catalog_reference_month' => 'date',
            'is_roma_price' => 'boolean',
        ];
    }

    /**
     * Store the name squished and derive the name key from it.
     *
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::set(fn (string $value): array => [
            'name' => Str::squish($value),
            'name_key' => self::nameKey($value),
        ]);
    }

    /**
     * @return HasMany<ReferencePrice, $this>
     */
    public function referencePrices(): HasMany
    {
        return $this->hasMany(ReferencePrice::class);
    }

    /**
     * @return HasMany<PriceOverride, $this>
     */
    public function priceOverrides(): HasMany
    {
        return $this->hasMany(PriceOverride::class);
    }

    /**
     * The single source of truth for the Effective reference price (R1): one statement joining the
     * user's Override, the price of the user's Province and the Roma price. Products without any of
     * the three are left out.
     *
     * Apply it at most once per query: it joins the aliases `o`, `up` and `rr`. When the query has no
     * columns yet it selects `catalog_products.*`; select columns before calling it to narrow the list
     * (the computed columns are always appended). Qualify every column you add to `where` or `order`
     * (`catalog_products.id`): the joined tables have their own `id`.
     *
     * @param  Builder<CatalogProduct>  $query
     * @return Builder<CatalogProduct>
     */
    public function scopeWithPricesFor(Builder $query, User $user): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('catalog_products.*');
        }

        return $query
            ->selectRaw('o.price AS override_price')
            ->selectRaw('COALESCE(up.price_avg, rr.price_avg) AS catalog_price')
            ->selectRaw('CASE WHEN up.id IS NOT NULL THEN up.price_min ELSE rr.price_min END AS catalog_price_min')
            ->selectRaw('CASE WHEN up.id IS NOT NULL THEN up.price_max ELSE rr.price_max END AS catalog_price_max')
            ->selectRaw('CASE WHEN up.id IS NOT NULL THEN up.reference_month ELSE rr.reference_month END AS catalog_reference_month')
            ->selectRaw('CASE WHEN up.id IS NOT NULL THEN up.source_name ELSE rr.source_name END AS catalog_source_name')
            ->selectRaw('(up.id IS NULL AND rr.id IS NOT NULL) AS is_roma_price')
            ->selectRaw('COALESCE(o.price, up.price_avg, rr.price_avg) AS effective_price')
            ->leftJoin('price_overrides as o', function (JoinClause $join) use ($user): void {
                $join->on('o.catalog_product_id', '=', 'catalog_products.id')
                    ->where('o.user_id', '=', $user->id);
            })
            ->leftJoin('reference_prices as up', function (JoinClause $join) use ($user): void {
                $join->on('up.catalog_product_id', '=', 'catalog_products.id')
                    ->where('up.province_id', '=', $user->province_id);
            })
            ->leftJoin('reference_prices as rr', function (JoinClause $join): void {
                $join->on('rr.catalog_product_id', '=', 'catalog_products.id')
                    ->whereRaw('rr.province_id = (SELECT id FROM provinces WHERE istat_code = ?)', [Province::ROMA_ISTAT_CODE]);
            })
            ->whereRaw('(o.id IS NOT NULL OR up.id IS NOT NULL OR rr.id IS NOT NULL)');
    }

    /**
     * Products the user may see: they have an Override, or a price exists for their Province or Roma.
     *
     * @param  Builder<CatalogProduct>  $query
     * @return Builder<CatalogProduct>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereRaw(
            '(EXISTS (SELECT 1 FROM price_overrides vo WHERE vo.catalog_product_id = catalog_products.id AND vo.user_id = ?)'
            .' OR EXISTS (SELECT 1 FROM reference_prices vr WHERE vr.catalog_product_id = catalog_products.id'
            .' AND (vr.province_id = ? OR vr.province_id = (SELECT id FROM provinces WHERE istat_code = ?))))',
            [$user->id, $user->province_id, Province::ROMA_ISTAT_CODE],
        );
    }

    public function isVisibleTo(User $user): bool
    {
        return static::query()->visibleTo($user)->whereKey($this->getKey())->exists();
    }
}
