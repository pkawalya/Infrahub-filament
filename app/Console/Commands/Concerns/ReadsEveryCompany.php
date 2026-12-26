<?php

namespace App\Console\Commands\Concerns;

use App\Models\User;
use App\Services\ProjectVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

trait ReadsEveryCompany
{
    /** @var array<string, array<int, User>> */
    private array $canOpen = [];

    /** The person, if they are still active in the company and may still open the project. */
    protected function reachable(?int $userId, ?int $companyId, ?int $projectId): ?User
    {
        if (! $userId || ! $companyId) {
            return null;
        }

        return ($this->canOpen["{$companyId}-{$projectId}"] ??= app(ProjectVisibility::class)
            ->assignable($companyId, $projectId)->get()->keyBy('id')->all())[$userId] ?? null;
    }

    /** Records of all companies, without deleted ones (not every table has them). */
    protected function every(string $class): Builder
    {
        return $class::withoutGlobalScopes()
            ->when(in_array(SoftDeletes::class, class_uses_recursive($class), true), fn ($q) => $q->whereNull('deleted_at'));
    }
}
