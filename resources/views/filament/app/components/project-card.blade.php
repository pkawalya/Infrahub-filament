@php
    /** Project card at the top of the project menu: which project, its state, who I am on it, and what is waiting on me. */
    $page = \Livewire\Livewire::current();
    $project = $page && method_exists($page, 'getRecord') ? $page->getRecord() : null;
@endphp
@if ($project instanceof \App\Models\CdeProject)
    @php
        $user = auth()->user();
        $nav = \App\Filament\App\Support\ProjectNavigation::class;
        $accent = $nav::ACCENTS[$nav::groupOf($page) ?? ''] ?? $nav::ACCENTS[''];
        $partyIds = app(\App\Services\HandOff\HandOffTracker::class)->userPartyIds($project, $user);
        $party = $partyIds ? \App\Models\ProjectParty::withoutGlobalScopes()->find($partyIds[0]) : null;
        $you = $party
            ? $party->name.' · '.app(\App\Services\ProjectStandards::class)->roleLabel($party->role, $project).($party->role === 'auditor' ? ' · read-only' : '')
            : ((int) $project->manager_id === (int) $user->id ? 'Project manager' : ($user->canManageCompany() ? 'Company admin' : 'Team member'));
        $waiting = $nav::badges($project, $user)['my-actions'] ?? null;
        $statusColor = ['active' => '#16a34a', 'planning' => '#2563eb', 'on_hold' => '#d97706', 'completed' => '#64748b', 'cancelled' => '#dc2626'][$project->status] ?? '#64748b';
    @endphp
    <div class="ih-project-card" style="--ih-from: {{ $accent[1] }}; --ih-to: {{ $accent[2] }};">
        <div class="ih-project-card__meta">
            <span class="ih-project-card__code">{{ $project->code }}</span>
            <span class="ih-project-card__status"><i style="background: {{ $statusColor }}"></i>{{ \App\Models\CdeProject::$statuses[$project->status] ?? ucfirst((string) $project->status) }}</span>
        </div>
        <div class="ih-project-card__name" title="{{ $project->name }}">{{ $project->name }}</div>
        <div class="ih-project-card__you" title="Your role on this project">{{ $you }}</div>
        <a href="{{ \App\Filament\App\Resources\CdeProjectResource::getUrl('my-actions', ['record' => $project]) }}"
           class="ih-project-card__actions {{ $waiting ? ($waiting[1] === 'danger' ? 'is-overdue' : 'is-waiting') : '' }}">
            @if ($waiting)
                <b>{{ $waiting[0] }}</b> waiting on you{{ $waiting[1] === 'danger' ? ' · '.$waiting[2] : '' }}
            @else
                Nothing waiting on you
            @endif
        </a>
    </div>
@endif
