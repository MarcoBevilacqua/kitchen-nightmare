<?php

namespace App\Models;

use Database\Factories\ReceiptDescriptionLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A remembered link from a printed description to a Catalog product, per User (AC-15, R13).
 *
 * @property int $id
 * @property int $user_id
 * @property string $description_key
 * @property string $description
 * @property int $catalog_product_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['description', 'description_key', 'catalog_product_id'])]
class ReceiptDescriptionLink extends Model
{
    /** @use HasFactory<ReceiptDescriptionLinkFactory> */
    use HasFactory;

    /**
     * The only key function of remembered links (S1): same identity as a product name.
     */
    public static function key(string $printed): string
    {
        return CatalogProduct::nameKey($printed);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<CatalogProduct, $this>
     */
    public function catalogProduct(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class);
    }
}
