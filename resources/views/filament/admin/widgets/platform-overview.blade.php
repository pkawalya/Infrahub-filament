<x-filament-widgets::widget wire:poll.60s.visible>
    @php
        $platformStats = [
            [
                'label'    => 'Total Companies',
                'value'    => $stats['companies']['total'],
                'sub'      => $stats['companies']['active'] . ' active · ' . $stats['companies']['trial'] . ' trial · ' . $stats['companies']['pending'] . ' pending',
                'sub_type' => 'neutral',
                'icon_svg' => \Illuminate\Support\Facades\Blade::render('<x-heroicon-o-building-office-2 class="w-5 h-5 text-indigo-600 dark:text-indigo-400" />'),
                'icon_bg'  => '#e0e7ff',
                'primary'  => true,
                'href'     => route('filament.admin.resources.companies.index'),
            ],
            [
                'label'    => 'Platform Users',
                'value'    => $stats['users']['total'],
                'sub'      => 'Across ' . $stats['companies']['active'] . ' active ' . \Illuminate\Support\Str::plural('company', $stats['companies']['active']),
                'sub_type' => 'neutral',
                'icon_svg' => \Illuminate\Support\Facades\Blade::render('<x-heroicon-o-users class="w-5 h-5 text-emerald-600 dark:text-emerald-400" />'),
                'icon_bg'  => '#d1fae5',
                'primary'  => false,
                'href'     => route('filament.admin.resources.users.index'),
            ],
            [
                'label'    => 'Monthly Revenue (MRR)',
                'value'    => $stats['revenue']['mrr'],
                'sub'      => $stats['revenue']['plans'] . ' active subscription ' . \Illuminate\Support\Str::plural('plan', $stats['revenue']['plans']),
                'sub_type' => 'success',
                'icon_svg' => \Illuminate\Support\Facades\Blade::render('<x-heroicon-o-banknotes class="w-5 h-5 text-amber-600 dark:text-amber-400" />'),
                'icon_bg'  => '#fef3c7',
                'primary'  => false,
                'href'     => route('filament.admin.resources.subscriptions.index'),
            ],
            [
                'label'    => 'Active Projects',
                'value'    => $stats['projects']['active'],
                'sub'      => $stats['projects']['total'] . ' total · ' . $stats['modules']['active'] . '/' . $stats['modules']['total'] . ' modules enabled',
                'sub_type' => 'neutral',
                'icon_svg' => \Illuminate\Support\Facades\Blade::render('<x-heroicon-o-folder-open class="w-5 h-5 text-sky-600 dark:text-sky-400" />'),
                'icon_bg'  => '#e0f2fe',
                'primary'  => false,
                'href'     => route('filament.admin.pages.server-monitor'),
            ],
        ];
    @endphp

    {{-- Section Header --}}
    <div class="db-section-hdr">
        <div class="db-section-hdr__inner">
            <div class="db-section-hdr__dot"></div>
            <span class="db-section-hdr__lbl">Platform Overview</span>
        </div>
        <div class="db-section-hdr__line"></div>
        <span class="db-section-hdr__time">{{ now()->format('D, d M Y · H:i') }}</span>
    </div>

    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $platformStats])
</x-filament-widgets::widget>
