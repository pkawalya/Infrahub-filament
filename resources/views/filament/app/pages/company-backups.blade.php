<x-filament-panels::page>
    <x-filament::section compact>
        <div class="text-sm text-gray-600 dark:text-gray-300 space-y-1">
            <p>
                A backup contains <strong>all of your company's records and uploaded files</strong> — projects, documents,
                BOQs, contracts, inventory, schedules, SHEQ and more. Download a copy to keep your own archive.
            </p>
            <p>
                Automatic backups run every night and the last {{ config('company_backups.retention.scheduled') }} are kept.
                Restoring rolls your whole company back to the chosen backup; a safety backup is always taken first.
            </p>
        </div>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
