@php
    $process = app(\App\Services\Sheq\SheqSignOff::class);
    $review = $record->reviews()->first();
    $workflow = $review?->status === 'pending' ? null : $process->workflowFor($record);
    $timeline = $record->getWorkflowTimeline();
    $marks = ['approved' => '✓', 'returned' => '✕', 'rejected' => '✕', 'cancelled' => '–', 'active' => '●'];
    $words = ['approved' => 'Signed off', 'returned' => 'Returned', 'rejected' => 'Returned', 'cancelled' => 'Stopped', 'active' => 'Waiting', 'pending' => 'Not started'];
@endphp
<div class="space-y-4 text-sm">
    @if($timeline)
        <ol class="space-y-3">
            @foreach($timeline as $step)
                <li class="flex items-start gap-3">
                    <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold
                        @class([
                            'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' => $step['status'] === 'approved',
                            'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' => in_array($step['status'], ['returned', 'rejected'], true),
                            'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' => $step['status'] === 'active',
                            'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' => ! in_array($step['status'], ['approved', 'returned', 'rejected', 'active'], true),
                        ])" aria-hidden="true">{{ $marks[$step['status']] ?? $step['sequence'] }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="font-medium text-gray-900 dark:text-white">{{ $step['name'] }}</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $words[$step['status']] ?? $step['status'] }}{{ $step['actor_name'] ? ' by '.$step['actor_name'].' on '.\Illuminate\Support\Carbon::parse($step['timestamp'])->format('j M Y') : ': '.$step['approver'] }}{{ $step['status'] === 'active' && $review?->due_date ? ', due '.$review->due_date->format('j M Y') : '' }}
                        </div>
                        @if($step['comment'])
                            <div class="mt-1 rounded bg-gray-50 px-2.5 py-1.5 text-xs text-gray-700 dark:bg-gray-800/70 dark:text-gray-300">{{ $step['comment'] }}</div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @elseif($workflow)
        <p class="text-gray-600 dark:text-gray-300">
            When the work is reported done, this goes through <strong>“{{ $workflow->name }}”</strong>:
            {{ $workflow->steps->pluck('name')->join(' → ') }}.
        </p>
    @else
        <p class="text-gray-500 dark:text-gray-400">No sign-off workflow applies to this record.</p>
    @endif
</div>
