<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * The next reference number for a record: PO-00012, GRN-00004, ...
 *
 * Counts on from the highest number in use, deleted records included, so
 * deleting a record never makes a number repeat. Inside a database transaction
 * the company row is locked until commit, so two people saving at the same
 * moment get different numbers. Outside one it is only a suggestion (use it
 * that way to pre-fill a form).
 */
class RecordNumber
{
    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    public static function next(string $model, string $column, string $prefix, int $companyId, ?int $projectId = null, int $pad = 5): string
    {
        $locking = DB::transactionLevel() > 0;

        if ($locking) {
            Company::withoutGlobalScopes()->whereKey($companyId)->lockForUpdate()->value('id');
        }

        $highest = $model::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->when($projectId, fn ($q) => $q->where('cde_project_id', $projectId))
            ->where($column, 'like', $prefix.'%')
            // A locking read sees numbers committed after this transaction began.
            ->when($locking, fn ($q) => $q->lockForUpdate())
            ->pluck($column)
            ->map(fn ($number) => substr((string) $number, strlen($prefix)))
            ->filter(fn ($rest) => ctype_digit($rest))
            ->max(fn ($rest) => (int) $rest) ?? 0;

        return $prefix.str_pad((string) ($highest + 1), $pad, '0', STR_PAD_LEFT);
    }
}
