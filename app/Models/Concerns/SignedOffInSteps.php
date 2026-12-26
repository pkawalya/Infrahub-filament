<?php

namespace App\Models\Concerns;

use App\Services\Sheq\SheqSignOff;

/** A safety or quality record that a company workflow may have to close (see SheqSignOff). */
trait SignedOffInSteps
{
    use ReviewedInSteps;

    public static function bootSignedOffInSteps(): void
    {
        static::saving(fn ($record) => app(SheqSignOff::class)->guard($record));
        static::saved(fn ($record) => app(SheqSignOff::class)->startWhenReady($record));
        static::deleting(fn ($record) => app(SheqSignOff::class)->guardDelete($record));
    }
}
