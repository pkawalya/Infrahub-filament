@php
    $process = app(\App\Services\Documents\DocumentReview::class);
    $user = auth()->user();
    $status = \App\Models\CdeDocument::normalizeStatus($doc->status);
    $review = $doc->reviews()->first();
    $workflow = $review?->status === 'pending' ? null : $process->workflowFor($doc);
    $timeline = $doc->getWorkflowTimeline();
    $reviewer = $this->canOnProject('approve_document');
    $marks = ['approved' => '✓', 'returned' => '✕', 'rejected' => '✕', 'cancelled' => '–', 'active' => '●'];
    $words = ['approved' => 'Approved', 'returned' => 'Returned', 'rejected' => 'Returned', 'cancelled' => 'Stopped', 'active' => 'Waiting', 'pending' => 'Not started'];
@endphp
<section class="cde-review" aria-label="Approval">
    <h4>Approval</h4>

    @if($timeline)
        <ol class="cde-review-steps">
            @foreach($timeline as $step)
                <li class="is-{{ $step['status'] }}">
                    <span class="cde-review-mark" aria-hidden="true">{{ $marks[$step['status']] ?? $step['sequence'] }}</span>
                    <div>
                        <div class="cde-review-name">{{ $step['name'] }}</div>
                        <div class="cde-review-info">
                            {{ $words[$step['status']] ?? $step['status'] }}{{ $step['actor_name'] ? ' by '.$step['actor_name'].' on '.\Illuminate\Support\Carbon::parse($step['timestamp'])->format('j M Y') : ': '.$step['approver'] }}{{ $step['status'] === 'active' && $review->due_date ? ', due '.$review->due_date->format('j M Y') : '' }}
                        </div>
                        @if($step['comment'])<div class="cde-review-note">{{ $step['comment'] }}</div>@endif
                    </div>
                </li>
            @endforeach
        </ol>
    @elseif($status === 'under_review')
        <p class="cde-form-hint">Waiting for a document reviewer on this project.</p>
    @endif
    @if(in_array($status, ['wip', 'draft', 'revision'], true))
        <p class="cde-form-hint">
            @if($workflow)
                Goes through “{{ $workflow->name }}”: {{ $workflow->steps->pluck('name')->join(' → ') }}.
            @else
                Needs one approval by a document reviewer on this project.
            @endif
        </p>
    @endif

    <div class="cde-review-actions">
        @if($process->canSubmit($doc, $user))
            <button type="button" class="cde-btn-primary" wire:click="mountAction('submitReview', { doc: {{ $doc->id }} })">{{ $status === 'revision' || $review ? 'Submit again' : 'Submit for review' }}</button>
        @endif
        @if($process->canAct($doc, $user))
            <button type="button" class="cde-btn-primary" wire:click="mountAction('approveReview', { doc: {{ $doc->id }} })">Approve</button>
            <button type="button" class="cde-btn-secondary" wire:click="mountAction('returnReview', { doc: {{ $doc->id }} })">Return for changes</button>
        @endif
        @if($process->canWithdraw($doc, $user))
            <button type="button" class="cde-btn-secondary" wire:click="withdrawReview({{ $doc->id }})" wire:confirm="Take this document back from review?">Take back</button>
        @endif
        @if($reviewer && $status === 'approved')
            <button type="button" class="cde-btn-primary" wire:click="updateDocumentStatus({{ $doc->id }}, 'published')" wire:confirm="Publish this document?">Publish</button>
        @endif
        @if($reviewer && in_array($status, ['approved', 'published'], true))
            <button type="button" class="cde-btn-secondary" wire:click="updateDocumentStatus({{ $doc->id }}, 'archived')" wire:confirm="Archive this document?">Archive</button>
        @endif
    </div>
</section>
