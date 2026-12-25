<x-filament-panels::page>
    <x-filament::section
        heading="Waiting on you"
        description="Records where it is your turn — assigned to you, or your party holds the ball. Most urgent first.">
        @if ($items->isEmpty())
            <div class="py-6 text-center">
                <x-filament::icon icon="heroicon-o-check-circle" class="mx-auto h-8 w-8 text-success-500" />
                <p class="mt-2 text-sm font-medium text-gray-900 dark:text-white">Nothing is waiting on you.</p>
                @unless ($hasParty)
                    <p class="mt-1 text-xs text-gray-500">You are not linked to a party on this project yet, so only records assigned to you personally appear here.</p>
                @endunless
                @if ($dataHealthUrl)
                    <p class="mt-1 text-xs text-gray-500"><a href="{{ $dataHealthUrl }}" class="text-primary-600 hover:underline">See every open hand-off on Data health</a></p>
                @endif
            </div>
        @else
            <div class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($items as $item)
                    <a href="{{ $item['url'] }}" class="flex flex-wrap items-center justify-between gap-3 py-3 -mx-2 px-2 rounded-lg hover:bg-gray-50 dark:hover:bg-white/5">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-gray-900 dark:text-white">
                                <span class="mr-1.5 text-xs uppercase tracking-wide text-gray-500">{{ $item['type_label'] }}</span>
                                {{ $item['reference'] }} — {{ \Illuminate\Support\Str::limit($item['title'], 70) }}
                            </div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">
                                {{ ucfirst(str_replace('_', ' ', $item['status'])) }}
                                · {{ (int) $item['user_id'] === (int) auth()->id() ? 'Assigned to you' : ($item['group_id'] ? 'Your group: ' : 'Your party: ').$item['party_name'] }}
                                @if ($item['due_date']) · Due {{ $item['due_date']->format('d M Y') }}@endif
                            </div>
                        </div>
                        <span @class([
                            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold',
                            'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' => $item['badge_color'] === 'danger',
                            'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' => $item['badge_color'] === 'warning',
                            'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300' => ! in_array($item['badge_color'], ['danger', 'warning']),
                        ])>{{ $item['badge_label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
