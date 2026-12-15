<?php

namespace App\Models;

use App\Enums\ReceiptFailureReason;
use App\Enums\ReceiptLineKind;
use App\Enums\ReceiptStatus;
use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A grocery receipt uploaded by a User, extracted and reviewed.
 *
 * `items_count` and `computed_total` are only present on rows selected through {@see self::scopeForListing()}.
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property ReceiptStatus $status
 * @property ReceiptFailureReason|null $failure_reason
 * @property string|null $store_name
 * @property Carbon|null $purchase_date
 * @property string|null $printed_total
 * @property string|null $file_path
 * @property string $file_mime_type
 * @property int $file_size
 * @property Carbon|null $file_deleted_at
 * @property Carbon|null $extracted_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $items_count
 * @property string|null $computed_total
 */
#[Fillable([
    'user_id', 'status', 'failure_reason', 'store_name', 'purchase_date', 'printed_total',
    'file_path', 'file_mime_type', 'file_size', 'file_deleted_at', 'extracted_at', 'confirmed_at',
])]
class Receipt extends Model
{
    /** @use HasFactory<ReceiptFactory> */
    use HasFactory, HasUlids;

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
            'status' => ReceiptStatus::class,
            'failure_reason' => ReceiptFailureReason::class,
            'purchase_date' => 'date',
            'printed_total' => 'decimal:2',
            'file_deleted_at' => 'immutable_datetime',
            'extracted_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'computed_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class)->orderBy('position');
    }

    /**
     * Add `items_count` and `computed_total` (item lines only, sum of net prices, '0.00' when none) and
     * the list order of AC-42: purchase date, else the upload day in Europe/Rome, newest first, then
     * upload time, then id.
     *
     * @param  Builder<Receipt>  $query
     * @return Builder<Receipt>
     */
    public function scopeForListing(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('receipts.*');
        }

        return $query
            ->withComputedTotal()
            ->orderByRaw("COALESCE(receipts.purchase_date, (receipts.created_at AT TIME ZONE 'Europe/Rome')::date) DESC")
            ->orderByDesc('receipts.created_at')
            ->orderByDesc('receipts.id');
    }

    /**
     * Add `items_count` and `computed_total` (item lines only, sum of net prices, '0.00' when none).
     *
     * @param  Builder<Receipt>  $query
     * @return Builder<Receipt>
     */
    public function scopeWithComputedTotal(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('receipts.*');
        }

        return $query
            ->withCount(['lines as items_count' => fn (Builder $lines) => $lines->where('kind', ReceiptLineKind::Item->value)])
            ->selectRaw(
                'COALESCE((SELECT SUM(net_price) FROM receipt_lines WHERE receipt_lines.receipt_id = receipts.id AND receipt_lines.kind = ?), 0)::numeric(12,2) AS computed_total',
                [ReceiptLineKind::Item->value],
            );
    }

    /**
     * Other Receipts of the same User with the same store (ignoring case), purchase date and printed total (R11, AC-63).
     * Nothing matches unless the Receipt has all three, and failed Receipts never count.
     *
     * @param  Builder<Receipt>  $query
     * @return Builder<Receipt>
     */
    public function scopePossibleDuplicatesOf(Builder $query, Receipt $receipt): Builder
    {
        if ($receipt->store_name === null || $receipt->purchase_date === null || $receipt->printed_total === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('receipts.user_id', $receipt->user_id)
            ->where('receipts.id', '<>', $receipt->id)
            ->where('receipts.status', '<>', ReceiptStatus::Failed->value)
            ->whereRaw('lower(receipts.store_name) = lower(?)', [$receipt->store_name])
            ->whereDate('receipts.purchase_date', $receipt->purchase_date->toDateString())
            ->where('receipts.printed_total', $receipt->printed_total);
    }

    /**
     * The detail shape of the API: the listing columns plus the lines and their linked products.
     *
     * @param  Builder<Receipt>  $query
     * @return Builder<Receipt>
     */
    public function scopeForDetail(Builder $query): Builder
    {
        return $query->forListing()->with('lines.catalogProduct');
    }

    public function isEditable(): bool
    {
        return $this->status === ReceiptStatus::ToReview;
    }

    public function hasFile(): bool
    {
        return $this->file_path !== null;
    }
}
