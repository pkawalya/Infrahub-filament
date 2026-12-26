<?php

namespace App\Models\Concerns;

use App\Models\WorkflowInstance;
use App\Services\WorkflowExecutionService;

/** A document or drawing whose approval follows the company's document workflow (see App\Services\Documents\DocumentReview). */
trait ReviewedInSteps
{
    /** Every review this record has been through, newest first. */
    public function reviews()
    {
        return $this->morphMany(WorkflowInstance::class, 'approvable')->latest('id');
    }

    /** The review going on now, if a workflow applies. */
    public function openReview()
    {
        return $this->morphOne(WorkflowInstance::class, 'approvable')->where('status', 'pending')->latest('id');
    }

    /** @return list<array<string, mixed>> steps of the latest review */
    public function getWorkflowTimeline(): array
    {
        $review = $this->reviews()->first();

        return $review ? app(WorkflowExecutionService::class)->getStepTimeline($review) : [];
    }
}
