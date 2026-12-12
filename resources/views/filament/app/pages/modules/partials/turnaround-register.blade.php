@php
    $parties = $reg['parties'];
    $ageing = $reg['ageing'];
    $open = $reg['open'];
    $holding = $parties->sum('open_now');
    $overdue = $parties->sum('overdue_now');
    $completed = $parties->sum('completed');
    $withDue = $parties->filter(fn ($p) => $p['on_time_pct'] !== null);
    $maxAvg = max(1, (float) $parties->max('avg_days'));
    $typeLabels = \App\Services\Collaboration\TurnaroundRegister::TYPES;
    $buckets = array_keys(\App\Services\Collaboration\TurnaroundRegister::BUCKETS);
@endphp

<div class="ih-rec" style="margin-top: .5rem;">
    <div style="display:flex;flex-wrap:wrap;gap:.75rem;justify-content:space-between;align-items:center;">
        <div class="ih-reg__filters">
            @foreach(\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\RfiSubmittalPage::REGISTER_TYPES as $key => $t)
                <button type="button" wire:click="setRegisterFilter('type', '{{ $key }}')" class="{{ $this->registerType === $key ? 'is-on' : '' }}">{{ $t['label'] }}</button>
            @endforeach
            <span style="width:.75rem"></span>
            @foreach(\App\Filament\App\Resources\CdeProjectResource\Pages\Modules\RfiSubmittalPage::REGISTER_PERIODS as $key => $label)
                <button type="button" wire:click="setRegisterFilter('period', '{{ $key }}')" class="{{ $this->registerPeriod === $key ? 'is-on' : '' }}">{{ $label }}</button>
            @endforeach
        </div>
        <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="exportRegister">Export CSV</x-filament::button>
    </div>

    <div class="ih-reg__kpis">
        <div class="ih-reg__kpi"><b>{{ $holding }}</b><span>Items waiting on someone now</span></div>
        <div class="ih-reg__kpi"><b style="{{ $overdue ? 'color:#b91c1c' : '' }}">{{ $overdue }}</b><span>Of those, overdue</span></div>
        <div class="ih-reg__kpi"><b>{{ $completed }}</b><span>Hand-offs passed on{{ $this->registerPeriod !== 'all' ? ' (period)' : '' }}</span></div>
        <div class="ih-reg__kpi"><b>{{ $withDue->isNotEmpty() ? round($withDue->avg('on_time_pct')).'%' : '—' }}</b><span>Average on time, across parties</span></div>
    </div>

    <section class="ih-rec__card">
        <h3>By party <small>Who is holding things up — time each party takes to pass items on</small></h3>
        @if($parties->isEmpty())
            <p class="ih-rec__empty">No hand-offs recorded yet. They are recorded from now on, each time an RFI, submittal or review reaches a party.</p>
        @else
            <table class="ih-rec__table">
                <thead><tr>
                    <th>Party</th><th>Role</th><th class="num">Holding now</th><th class="num">Overdue now</th>
                    <th class="num">Passed on</th><th>Average days to pass on</th><th class="num">On time</th><th class="num">Oldest open</th>
                </tr></thead>
                <tbody>
                @foreach($parties as $p)
                    <tr>
                        <td><a href="#" wire:click.prevent="setRegisterFilter('party', '{{ $p['party_id'] ?? 0 }}')" style="color:#0f766e;font-weight:600;">{{ $p['party'] }}</a></td>
                        <td>{{ $p['role'] }}</td>
                        <td class="num">{{ $p['open_now'] }}</td>
                        <td class="num" style="{{ $p['overdue_now'] ? 'color:#b91c1c;font-weight:700' : '' }}">{{ $p['overdue_now'] }}</td>
                        <td class="num">{{ $p['completed'] }}</td>
                        <td>
                            @if($p['avg_days'] !== null)
                                <span class="ih-reg__bar" style="width: {{ max(4, round($p['avg_days'] / $maxAvg * 120)) }}px"></span>{{ $p['avg_days'] }} d
                            @else — @endif
                        </td>
                        <td class="num" style="{{ $p['on_time_pct'] !== null && $p['on_time_pct'] < 70 ? 'color:#b91c1c;font-weight:600' : '' }}">{{ $p['on_time_pct'] !== null ? $p['on_time_pct'].'%' : '—' }}</td>
                        <td class="num">{{ $p['oldest_open_days'] !== null ? $p['oldest_open_days'].' d' : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <div class="ih-rec__grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);">
        <section class="ih-rec__card">
            <h3>Ageing <small>Open items by how long they have waited</small></h3>
            @if(! $ageing)
                <p class="ih-rec__empty">Nothing is waiting.</p>
            @else
                <table class="ih-rec__table">
                    <thead><tr><th>Type</th>@foreach($buckets as $b)<th class="num">{{ $b }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach($ageing as $type => $counts)
                        <tr><td>{{ $typeLabels[$type] ?? $type }}</td>
                            @foreach($buckets as $i => $b)
                                <td class="num" style="{{ $i >= 2 && $counts[$b] ? 'color:#b91c1c;font-weight:600' : '' }}">{{ $counts[$b] }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="ih-rec__card">
            <h3>Waiting now
                <small>
                    @if($this->registerParty !== null)
                        {{ $parties->firstWhere('party_id', (int) $this->registerParty ?: null)['party'] ?? 'Selected party' }}
                        · <a href="#" wire:click.prevent="setRegisterFilter('party', '')" style="color:#0f766e">show all</a>
                    @else
                        oldest first — click a party to filter
                    @endif
                </small>
            </h3>
            @forelse($open as $t)
                @php
                    $rec = $t->turnable instanceof \App\Models\SubmittalReview ? $t->turnable->submittal : $t->turnable;
                    $d = $rec ? \App\Services\Collaboration\ActionNotifier::describe($rec) : null;
                    $late = $t->due_date && $t->due_date->lt(now()->startOfDay());
                @endphp
                @if($rec)
                    <div class="ih-rec__turn">
                        <a href="{{ \App\Support\RecordUrl::for($rec) }}" style="color:#0f766e;font-weight:600;">{{ $d['reference'] }}</a>
                        {{ \Illuminate\Support\Str::limit($d['title'], 50) }}
                        <div class="ih-rec__muted">
                            {{ $typeLabels[$t->record_type] ?? $t->record_type }} · {{ $t->group?->name ?? $t->party?->name ?? $t->user?->name ?? '—' }}
                            · waiting {{ $t->daysHeld() }} d
                            @if($t->due_date) · due {{ $t->due_date->format('d M') }}@endif
                            @if($late) · <span class="ih-rec__late">overdue</span>@endif
                        </div>
                    </div>
                @endif
            @empty
                <p class="ih-rec__empty">Nothing is waiting.</p>
            @endforelse
        </section>
    </div>
</div>
