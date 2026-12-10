<x-filament-panels::page>
    @php
        $s = $summary;
        $stats = [
            ['label' => 'Records complete (30 days)', 'value' => $s['completeness'] === null ? '—' : $s['completeness'].'%',
             'sub' => $s['completeness'] === null ? 'Nothing tracked yet' : "{$s['met']} recorded · {$s['missed']} missing",
             'sub_type' => ($s['completeness'] ?? 100) >= 90 ? 'success' : 'danger', 'icon' => 'heroicon-o-check-badge', 'primary' => true],
            ['label' => 'Missing', 'value' => $s['missed'], 'sub' => $s['missed'] ? 'Need attention' : 'Nothing missing',
             'sub_type' => $s['missed'] ? 'danger' : 'success', 'icon' => 'heroicon-o-exclamation-triangle', 'icon_bg' => '#fee2e2', 'icon_color' => '#dc2626'],
            ['label' => 'Recorded late', 'value' => $s['late'], 'sub' => 'Entered after the due date',
             'sub_type' => $s['late'] ? 'warning' : 'neutral', 'icon' => 'heroicon-o-clock', 'icon_bg' => '#fef3c7', 'icon_color' => '#d97706'],
            ['label' => 'Due now', 'value' => $s['due'], 'sub' => 'Current period, not yet recorded',
             'sub_type' => 'neutral', 'icon' => 'heroicon-o-calendar-days', 'icon_bg' => '#e0f2fe', 'icon_color' => '#0284c7'],
        ];
        $freq = \App\Models\ProjectObligation::FREQUENCIES;
    @endphp

    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $stats])

    @if ($obligations->isEmpty())
        <x-filament::section>
            <div class="text-sm text-gray-600 dark:text-gray-300 space-y-2">
                <p class="font-semibold text-gray-900 dark:text-white">Make missing records impossible to overlook</p>
                <p>1. <b>Add the parties</b> on this project — client, consultant, contractors, auditor — and link their people.<br>
                   2. <b>Require the records</b> each party must produce (or use <b>Standard setup</b>).<br>
                   InfraHub then expects every diary, inspection and certificate on schedule, names anything missing, and tells the responsible party.</p>
            </div>
        </x-filament::section>
    @endif

    {{-- Missing records: named, dated, owned --}}
    @if ($s['missed_items']->isNotEmpty())
        <x-filament::section heading="Missing records" description="Expected but never recorded. Add the record, or mark the period as not needed with a reason.">
            <div class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($s['missed_items']->take(50) as $item)
                    @php $type = \App\Services\Obligations\RecordTypes::get($item->obligation?->record_type ?? ''); @endphp
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ $type['label'] ?? $item->obligation?->record_type }} · {{ $item->periodLabel() }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">{{ $item->obligation?->party?->name ?? 'No party assigned' }} · was due {{ $item->due_date->format('d M Y') }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-filament::button size="xs" tag="a" :href="\App\Services\Obligations\RecordTypes::addUrl($item->obligation->record_type, $record)" icon="heroicon-m-plus">Add it</x-filament::button>
                            @if ($canManage)
                                <x-filament::button size="xs" color="gray" wire:click="mountAction('waive', { item: {{ $item->id }} })">Not needed</x-filament::button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($s['missed_items']->count() > 50)
                <p class="mt-2 text-xs text-gray-500">Showing the 50 most recent of {{ $s['missed_items']->count() }}.</p>
            @endif
        </x-filament::section>
    @endif

    {{-- Open Hand-Offs & Contract Deadlines --}}
    <x-filament::section heading="Open Hand-Offs & Contract Deadlines" description="Whose turn it is across RFIs, Submittals, NCRs, Variations, and Claim Notices.">
        @if ($handOffs->isEmpty())
            <p class="text-sm text-gray-500">All hand-offs are currently closed.</p>
        @else
            <div class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($handOffs->take(25) as $item)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-gray-900 dark:text-white">
                                <span class="text-xs uppercase tracking-wide text-gray-500 mr-1.5">{{ $item['type_label'] }}</span>
                                {{ $item['reference'] }} — {{ \Illuminate\Support\Str::limit($item['title'], 60) }}
                            </div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">
                                Turn: <b>{{ $item['party_name'] }}</b>
                                @if($item['user_name']) ({{ $item['user_name'] }})@endif
                                @if($item['due_date']) · Deadline {{ $item['due_date']->format('d M Y') }}@endif
                            </div>
                        </div>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold
                            {{ $item['badge_color'] === 'danger' ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' :
                               ($item['badge_color'] === 'warning' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' :
                               'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300') }}">
                            {{ $item['badge_label'] }}
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    {{-- Groups --}}
    <x-filament::section heading="Groups" description="Teams inside the project, across parties. Groups can be given extra permissions, chosen as &quot;who acts next&quot; in review routing (Settings → Standards), and named in approval chains.">
        @forelse ($groups as $group)
            <div class="flex items-start justify-between gap-3 py-2.5 border-b border-gray-100 last:border-0 dark:border-white/5">
                <div class="min-w-0">
                    <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ $group->name }}
                        @if ($group->description)<span class="ml-1 text-xs font-normal text-gray-500">{{ $group->description }}</span>@endif
                    </div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        {{ $group->members->isNotEmpty() ? $group->members->pluck('name')->join(', ') : 'No members yet' }}
                        @if ($group->lead) · Lead: {{ $group->lead->name }}@endif
                    </div>
                    @if (! empty($group->capabilities))
                        <div class="mt-1 flex flex-wrap gap-1">
                            @foreach ($group->capabilities as $cap)
                                <span class="inline-flex rounded-full bg-violet-50 px-2 py-0.5 text-[11px] font-medium text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">{{ $capabilityLabels[$cap] ?? $cap }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
                @if ($canManage)
                    <x-filament::link size="sm" wire:click="mountAction('editGroup', { group: {{ $group->id }} })" tag="button">Edit</x-filament::link>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">No groups yet.@if ($canManage) Use <b>Add group</b> to create a team such as a design review panel or QA team.@endif</p>
        @endforelse
    </x-filament::section>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Parties --}}
        <x-filament::section heading="Parties on this project" description="Who each person represents. Missing records are reported to the responsible party.">
            @forelse ($parties as $party)
                @php $p = $s['by_party'][$party->name] ?? null; @endphp
                <div class="flex items-start justify-between gap-3 py-2.5 border-b border-gray-100 last:border-0 dark:border-white/5">
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ $party->name }}
                            <span class="ml-1 text-xs font-normal text-gray-500">{{ $roleLabels[$party->role] ?? $party->role }}</span></div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $party->member_names ? implode(', ', $party->member_names) : 'No people linked yet' }}
                            @if ($party->lead || $party->contact_email)
                                · Lead: {{ $party->lead?->name ?? $party->contact_email }}
                            @endif
                        </div>
                        @if ($p)
                            <div class="mt-1 text-xs"><span class="text-emerald-600 dark:text-emerald-400">{{ $p['met'] }} recorded</span>
                                @if ($p['late']) · <span class="text-amber-600 dark:text-amber-400">{{ $p['late'] }} late</span>@endif
                                @if ($p['missed']) · <span class="text-red-600 dark:text-red-400 font-semibold">{{ $p['missed'] }} missing</span>@endif</div>
                        @endif
                    </div>
                    @if ($canManage)
                        <x-filament::link size="sm" wire:click="mountAction('editParty', { party: {{ $party->id }} })" tag="button">Edit</x-filament::link>
                    @endif
                </div>
            @empty
                <p class="text-sm text-gray-500">No parties yet.</p>
            @endforelse
            @if ($unassignedMembers)
                <p class="mt-3 text-xs text-amber-700 dark:text-amber-400">Not linked to a party: {{ implode(', ', $unassignedMembers) }}</p>
            @endif
        </x-filament::section>

        {{-- Required records --}}
        <x-filament::section heading="Required records" description="What InfraHub expects, from whom and how often.">
            @php $form = \App\Services\ProjectStandards::CONTRACT_FORMS[$standards['contract_form']]['label'] ?? 'Own conditions'; $tl = $standards['time_limits']; @endphp
            <p class="mb-2 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600 dark:bg-white/5 dark:text-gray-300">
                <b>{{ $form }}</b> · RFI {{ $tl['rfi_response'] }}d · Submittal review {{ $tl['submittal_review'] }}d · NCR close-out {{ $tl['ncr_closeout'] }}d · Claim notice {{ $tl['claim_notice'] }}d
                · Working days {{ collect($standards['working_days'])->map(fn ($d) => ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$d] ?? $d)->implode(', ') }}
            </p>
            @forelse ($obligations as $o)
                <div class="flex items-start justify-between gap-3 py-2.5 border-b border-gray-100 last:border-0 dark:border-white/5 {{ $o->is_active ? '' : 'opacity-50' }}">
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ \App\Services\Obligations\RecordTypes::get($o->record_type)['label'] ?? $o->record_type }}</div>
                        <div class="text-xs text-gray-500">{{ $freq[$o->frequency] ?? $o->frequency }} · {{ $o->party?->name ?? 'No party assigned' }} · since {{ $o->starts_on->format('d M Y') }}{{ $o->is_active ? '' : ' · paused' }}</div>
                    </div>
                    @if ($canManage)
                        <x-filament::link size="sm" wire:click="mountAction('editObligation', { obligation: {{ $o->id }} })" tag="button">Edit</x-filament::link>
                    @endif
                </div>
            @empty
                <p class="text-sm text-gray-500">Nothing required yet.</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
