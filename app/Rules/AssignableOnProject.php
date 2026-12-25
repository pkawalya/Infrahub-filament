<?php

namespace App\Rules;

use App\Services\ProjectVisibility;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The person can open the project the record is on (or, without a project, works in the company). */
class AssignableOnProject implements ValidationRule
{
    /** @param  int|null  $current  the person already on the record, who may stay */
    public function __construct(private int $companyId, private ?int $projectId, private ?int $current = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ((int) $value !== $this->current
            && ! app(ProjectVisibility::class)->assignable($this->companyId, $this->projectId)->whereKey($value)->exists()) {
            $fail($this->projectId ? 'Choose someone who is on this project.' : 'Choose an active person from your own company.');
        }
    }
}
