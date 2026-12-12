<x-filament-panels::page>
    @php
        $s = $this->subject();
        $isRfi = $this->type === 'rfi';
        $statusLabel = $isRfi ? (\App\Models\Rfi::$statuses[$s->status] ?? ucfirst($s->status)) : (\App\Models\Submittal::$statuses[$s->status] ?? ucfirst($s->status));
        $turnColor = $s->handOffBadgeColor();
        $rounds = $this->getReviewRounds();
        $messages = $this->getThread();
        $turns = $this->getTurns();
        $revisions = $this->getRevisions();
        $activity = $this->getActivity();
        $step = $isRfi ? $s->workflowInstance?->currentStep() : null;
    @endphp

    <div class="ih-rec">
        {{-- Summary strip --}}
        <div class="ih-rec__strip">
            <span class="ih-rec__chip">{{ $isRfi ? 'RFI' : (\App\Models\Submittal::$types[$s->type] ?? 'Submittal') }}</span>
            <span class="ih-rec__chip ih-rec__chip--status">{{ $statusLabel }}</span>
            @if(! $isRfi && $s->review_code)
                <span class="ih-rec__chip ih-rec__chip--{{ \App\Models\SubmittalReview::CODES[$s->review_code]['color'] }}">{{ \App\Models\SubmittalReview::CODES[$s->review_code]['label'] }}</span>
            @endif
            <span class="ih-rec__chip ih-rec__chip--{{ $turnColor }}" title="Whose turn it is">{{ $s->handOffBadgeLabel() }}</span>
            @if($s->due_date)
                <span class="ih-rec__meta">Due <b>{{ $s->due_date->format('d M Y') }}</b></span>
            @endif
            @if(! $isRfi)
                <span class="ih-rec__meta">Revision <b>{{ $s->current_revision ?: '0' }}</b></span>
            @else
                <span class="ih-rec__meta">Priority <b>{{ ucfirst($s->priority) }}</b></span>
            @endif
            @if($s->isLocked())
                <span class="ih-rec__chip ih-rec__chip--success">Locked ({{ $s->getRevisionLabel() }})</span>
            @endif
        </div>

        <div class="ih-rec__grid">
            <div class="ih-rec__main">
                {{-- Question / submission --}}
                <section class="ih-rec__card">
                    <h3>{{ $isRfi ? 'Question' : 'Submission' }}</h3>
                    <div class="ih-rec__prose">{!! $isRfi ? str($s->question)->sanitizeHtml() : str($s->description ?: '—')->sanitizeHtml() !!}</div>
                    @if($s->document)
                        <p class="ih-rec__linked">Linked document: <b>{{ $s->document->document_number }}</b> {{ $s->document->title }} (Rev {{ $s->document->revision }})
                            · <a href="{{ \App\Filament\App\Resources\CdeProjectResource::getUrl('module-cde', ['record' => $this->record]) }}">open Documents</a></p>
                    @endif
                    @if($isRfi && ($s->cost_impact || $s->schedule_impact))
                        <p class="ih-rec__linked">Impact: {{ $s->cost_impact ? 'cost' : '' }}{{ $s->cost_impact && $s->schedule_impact ? ' and ' : '' }}{{ $s->schedule_impact ? 'schedule' : '' }}</p>
                    @endif
                </section>

                {{-- Response --}}
                @if($isRfi && $s->answer)
                    <section class="ih-rec__card ih-rec__card--answer">
                        <h3>Answer @if($s->answered_at)<small>{{ $s->answered_at->format('d M Y H:i') }}</small>@endif</h3>
                        <div class="ih-rec__prose">{!! str($s->answer)->sanitizeHtml() !!}</div>
                    </section>
                @elseif(! $isRfi && $s->review_comments)
                    <section class="ih-rec__card ih-rec__card--answer">
                        <h3>Formal response @if($s->reviewed_at)<small>{{ $s->reviewed_at->format('d M Y') }}</small>@endif</h3>
                        <div class="ih-rec__prose">{!! str($s->review_comments)->sanitizeHtml() !!}</div>
                    </section>
                @endif

                {{-- Parallel reviews --}}
                @if(! $isRfi)
                    <section class="ih-rec__card">
                        <h3>Reviews by party</h3>
                        @forelse($rounds as $revision => $reviews)
                            <div class="ih-rec__round">
                                <div class="ih-rec__round-title">Revision {{ $revision }}
                                    · {{ $reviews->where('status', 'responded')->count() }} of {{ $reviews->where('status', '!=', 'cancelled')->count() }} responded</div>
                                <table class="ih-rec__table">
                                    <thead><tr><th>Party</th><th>Code</th><th>Comments</th><th>Due</th><th>Responded</th></tr></thead>
                                    <tbody>
                                    @foreach($reviews as $r)
                                        <tr class="{{ $r->status === 'cancelled' ? 'is-muted' : '' }}">
                                            <td>{{ $r->party?->name ?? '—' }}</td>
                                            <td>
                                                @if($r->code)
                                                    <span class="ih-rec__chip ih-rec__chip--{{ \App\Models\SubmittalReview::CODES[$r->code]['color'] }}">{{ \App\Models\SubmittalReview::CODES[$r->code]['label'] }}</span>
                                                @elseif($r->status === 'cancelled')
                                                    Cancelled
                                                @else
                                                    <span class="ih-rec__chip ih-rec__chip--{{ $r->isOverdue() ? 'danger' : 'warning' }}">Waiting</span>
                                                @endif
                                            </td>
                                            <td>{{ \Illuminate\Support\Str::limit(strip_tags((string) $r->comments), 160) ?: '—' }}</td>
                                            <td>{{ $r->due_date?->format('d M') ?? '—' }}</td>
                                            <td>{{ $r->responded_at ? $r->responded_at->format('d M').' · '.($r->responder?->name ?? '') : '—' }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @empty
                            <p class="ih-rec__empty">Not sent for parallel review yet. Use <b>Send for review</b> to ask several parties at once; each gives a code (A–D) and the codes combine into the formal response.</p>
                        @endforelse
                    </section>
                @endif

                {{-- Discussion thread --}}
                <section class="ih-rec__card">
                    <h3>Discussion <small>{{ $messages->count() }}</small></h3>
                    <div class="ih-rec__thread">
                        @forelse($messages as $m)
                            <div class="ih-rec__msg ih-rec__msg--{{ $m->kind }}">
                                <div class="ih-rec__msg-head">
                                    <b>{{ $m->user?->name ?? 'System' }}</b>
                                    @if($m->party)<span>· {{ $m->party->name }}</span>@endif
                                    @if($m->kind !== 'comment')<span class="ih-rec__msg-kind">{{ \App\Models\RecordMessage::KINDS[$m->kind] ?? $m->kind }}</span>@endif
                                    <time>{{ $m->created_at->format('d M Y H:i') }}</time>
                                </div>
                                <div class="ih-rec__msg-body">{{ $m->body }}</div>
                                @if($m->attachments)
                                    <div class="ih-rec__files">
                                        @foreach($m->attachments as $i => $f)
                                            <a href="{{ $this->fileUrl($m, $i) }}">📎 {{ $f['name'] ?? 'file' }}</a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @empty
                            <p class="ih-rec__empty">No discussion yet.</p>
                        @endforelse
                    </div>
                    @if($this->canPost())
                        <form wire:submit="postMessage" class="ih-rec__post">
                            {{ $this->form }}
                            <x-filament::button type="submit" size="sm" icon="heroicon-o-paper-airplane">Post</x-filament::button>
                        </form>
                    @endif
                </section>
            </div>

            <aside class="ih-rec__side">
                <section class="ih-rec__card">
                    <h3>Details</h3>
                    <dl class="ih-rec__dl">
                        @if($isRfi)
                            <dt>Raised by</dt><dd>{{ $s->raisedBy?->name ?? '—' }}</dd>
                            <dt>Assigned to</dt><dd>{{ $s->assignee?->name ?? 'Unassigned' }}</dd>
                            <dt>Raised</dt><dd>{{ $s->created_at?->format('d M Y') }}</dd>
                            @if($step)<dt>Approval step</dt><dd>{{ $step->name }}</dd>@endif
                        @else
                            <dt>Submitted by</dt><dd>{{ $s->submitter?->name ?? '—' }}</dd>
                            <dt>Reviewer</dt><dd>{{ $s->reviewer?->name ?? '—' }}</dd>
                            <dt>Submitted</dt><dd>{{ $s->created_at?->format('d M Y') }}</dd>
                        @endif
                        <dt>Waiting on</dt><dd>{{ ! $isRfi && $s->pendingReviewParties() ? implode(', ', $s->pendingReviewParties()) : $s->handOffBadgeLabel() }}</dd>
                    </dl>
                </section>

                <section class="ih-rec__card">
                    <h3>Hand-off history</h3>
                    @forelse($turns as $t)
                        <div class="ih-rec__turn {{ $t->ended_at ? '' : 'is-open' }}">
                            <div><b>{{ $t->group?->name ?? $t->party?->name ?? $t->user?->name ?? '—' }}</b>
                                <span class="ih-rec__muted">{{ $t->record_type === 'submittal_review' ? 'review' : str_replace('_', ' ', (string) $t->status) }}</span></div>
                            <div class="ih-rec__muted">
                                {{ $t->started_at->format('d M') }} → {{ $t->ended_at ? $t->ended_at->format('d M') : 'now' }}
                                · {{ $t->daysHeld() }} d
                                @if($t->due_date && ($t->ended_at ?? now())->startOfDay()->gt($t->due_date))
                                    · <span class="ih-rec__late">late</span>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="ih-rec__empty">No hand-offs recorded yet.</p>
                    @endforelse
                </section>

                @if($revisions->isNotEmpty())
                    <section class="ih-rec__card">
                        <h3>Formal revisions</h3>
                        @foreach($revisions as $rev)
                            <div class="ih-rec__turn"><b>{{ $rev->revision_label }}</b> <span class="ih-rec__muted">{{ $rev->revised_at?->format('d M Y') }} · {{ $rev->reviser?->name }}</span>
                                <div class="ih-rec__muted">{{ $rev->reason }}</div></div>
                        @endforeach
                    </section>
                @endif

                <section class="ih-rec__card">
                    <h3>Activity</h3>
                    @forelse($activity as $a)
                        <div class="ih-rec__turn"><span>{{ $a->description }}</span>
                            <div class="ih-rec__muted">{{ $a->created_at->format('d M H:i') }}{{ $a->user ? ' · '.$a->user->name : '' }}</div></div>
                    @empty
                        <p class="ih-rec__empty">No activity yet.</p>
                    @endforelse
                </section>
            </aside>
        </div>
    </div>
</x-filament-panels::page>
