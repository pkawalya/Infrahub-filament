@php
    $user = auth()->user();
    $companies = $user ? app(\App\Services\CompanyMembership::class)->companiesFor($user) : collect();
@endphp
@if ($companies->count() > 1)
    <div x-data="{ open: false }" class="relative mr-2 hidden md:block" @click.outside="open = false">
        <button type="button" @click="open = ! open"
            class="flex items-center gap-1.5 h-9 px-3 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 hover:bg-gray-50 dark:bg-gray-900 dark:border-gray-700 dark:text-gray-100 dark:hover:bg-gray-800"
            title="Switch company">
            <x-filament::icon icon="heroicon-o-building-office-2" class="w-4 h-4 text-primary-600" />
            {{-- Name from 1800px up; icon-only below so the top menu stays on one line. --}}
            <span class="hidden min-[1800px]:inline max-w-[10rem] truncate">{{ $user->company?->name }}</span>
            <x-filament::icon icon="heroicon-m-chevron-down" class="w-4 h-4 text-gray-400" />
        </button>
        <div x-show="open" x-transition.opacity style="display: none"
            class="absolute right-0 z-50 mt-2 w-80 rounded-xl border border-gray-100 bg-white p-1 shadow-xl dark:border-gray-800 dark:bg-gray-900">
            <p class="px-3 pt-2 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-400">Your companies</p>
            @foreach ($companies as $company)
                <form method="POST" action="{{ route('company.switch', $company->id) }}">
                    @csrf
                    <button type="submit" @disabled($company->id === $user->company_id)
                        class="flex w-full flex-col items-start gap-0.5 rounded-lg px-3 py-2 text-left text-sm hover:bg-gray-50 disabled:cursor-default dark:hover:bg-gray-800">
                        <span class="{{ $company->id === $user->company_id ? 'font-semibold text-primary-600' : 'text-gray-800 dark:text-gray-100' }}">{{ $company->name }}@if ($company->id === $user->company_id) <span class="text-xs font-normal text-gray-400">· current</span>@endif</span>
                        <span class="text-xs text-gray-400">{{ \App\Services\CompanyMembership::levelLabel($company->membership_level, $company) }}</span>
                    </button>
                </form>
            @endforeach
        </div>
    </div>
@endif
