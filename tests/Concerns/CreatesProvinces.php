<?php

namespace Tests\Concerns;

use App\Models\Province;

trait CreatesProvinces
{
    /**
     * Roma (ISTAT 058), the fallback of the Effective reference price. Idempotent.
     */
    protected function roma(): Province
    {
        return Province::query()->firstOrCreate(
            ['istat_code' => Province::ROMA_ISTAT_CODE],
            ['name' => 'Roma'],
        );
    }

    /**
     * Bari (ISTAT 072). Idempotent.
     */
    protected function bari(): Province
    {
        return Province::query()->firstOrCreate(['istat_code' => '072'], ['name' => 'Bari']);
    }
}
