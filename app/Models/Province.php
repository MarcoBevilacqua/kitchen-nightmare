<?php

namespace App\Models;

use Database\Factories\ProvinceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An Italian Province, identified by its three-digit ISTAT code (R6).
 *
 * @property int $id
 * @property string $istat_code
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['istat_code', 'name'])]
class Province extends Model
{
    /** @use HasFactory<ProvinceFactory> */
    use HasFactory;

    /** Roma: the fallback of the Effective reference price (R11). */
    public const ROMA_ISTAT_CODE = '058';

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * The Roma row, or null when the list has none.
     */
    public static function roma(): ?self
    {
        return static::query()->where('istat_code', self::ROMA_ISTAT_CODE)->first();
    }
}
