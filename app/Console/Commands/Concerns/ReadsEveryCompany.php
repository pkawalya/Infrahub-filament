<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

trait ReadsEveryCompany
{
    /** Records of all companies, without deleted ones (not every table has them). */
    protected function every(string $class): Builder
    {
        return $class::withoutGlobalScopes()
            ->when(in_array(SoftDeletes::class, class_uses_recursive($class), true), fn ($q) => $q->whereNull('deleted_at'));
    }
}
