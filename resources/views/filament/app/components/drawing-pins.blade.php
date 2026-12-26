@php
    $pins = $this->getDrawingPins();
    $preview = $this->getPreviewData();
    $canManage = $this->canManagePins();
    $pinnableOptions = $this->showPinForm ? $this->getPinnableOptions() : [];
    $openCount = $pins->where('status', 'open')->count();
    $resolvedCount = $pins->where('status', 'resolved')->count();

    $typeColors = [
        'rfi' => 'bg-amber-500 ring-amber-200 dark:ring-amber-900',
        'ncr' => 'bg-rose-600 ring-rose-200 dark:ring-rose-900',
        'snag' => 'bg-orange-500 ring-orange-200 dark:ring-orange-900',
        'note' => 'bg-sky-600 ring-sky-200 dark:ring-sky-900',
    ];

    $typeBadges = [
        'rfi' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        'ncr' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
        'snag' => 'bg-orange-100 text-orange-800 dark:bg-orange-900/40 dark:text-orange-300',
        'note' => 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300',
    ];
@endphp

<div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
    {{-- Header & Controls --}}
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-200 px-6 py-4 dark:border-white/10">
        <div>
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                Interactive Drawing Viewer &amp; Spatial Pins
            </h2>
            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                @if ($canManage)
                    Click anywhere on the drawing sheet to drop a coordinate pin and link an RFI, NCR, Snag, or Note.
                @else
                    Viewing spatial pins placed on this drawing sheet.
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-900/30 dark:text-amber-300">
                {{ $openCount }} Open
            </span>
            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-1 font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-900/30 dark:text-emerald-300">
                {{ $resolvedCount }} Resolved
            </span>

            {{-- Page Controls --}}
            <div class="inline-flex items-center rounded-lg border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-gray-800">
                <button
                    type="button"
                    wire:click="previousPinPage"
                    @disabled($this->pinPage <= 1)
                    class="px-2 py-1 text-gray-600 hover:text-gray-950 disabled:opacity-40 dark:text-gray-300 dark:hover:text-white"
                    title="Previous page"
                >
                    &larr;
                </button>
                <span class="px-2 py-1 font-medium text-gray-700 dark:text-gray-200">
                    Sheet {{ $this->pinPage }}
                </span>
                <button
                    type="button"
                    wire:click="nextPinPage"
                    class="px-2 py-1 text-gray-600 hover:text-gray-950 dark:text-gray-300 dark:hover:text-white"
                    title="Next page"
                >
                    &rarr;
                </button>
            </div>

            {{-- Type Filter --}}
            <select
                wire:model.live="pinFilterType"
                class="rounded-lg border-gray-300 bg-white py-1 pl-2.5 pr-7 text-xs text-gray-700 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/15 dark:bg-gray-800 dark:text-gray-200"
            >
                <option value="all">All Types</option>
                @foreach (\App\Models\DrawingPin::$types as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>

            {{-- Status Filter --}}
            <select
                wire:model.live="pinFilterStatus"
                class="rounded-lg border-gray-300 bg-white py-1 pl-2.5 pr-7 text-xs text-gray-700 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/15 dark:bg-gray-800 dark:text-gray-200"
            >
                <option value="all">All Statuses</option>
                @foreach (\App\Models\DrawingPin::$statuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- Main Workspace --}}
    <div class="grid grid-cols-1 gap-6 p-6 lg:grid-cols-3">
        {{-- Interactive Canvas (2 cols) --}}
        <div class="lg:col-span-2">
            <div
                x-data="{
                    canManage: @js($canManage),
                    pinMode: true,
                    placePin(event) {
                        if (!this.canManage || !this.pinMode) return;
                        const rect = this.$refs.canvas.getBoundingClientRect();
                        if (!rect.width || !rect.height) return;
                        const x = Math.max(0, Math.min(100, ((event.clientX - rect.left) / rect.width) * 100));
                        const y = Math.max(0, Math.min(100, ((event.clientY - rect.top) / rect.height) * 100));
                        $wire.startPinAt(Number(x.toFixed(2)), Number(y.toFixed(2)));
                    }
                }"
                class="space-y-2"
            >
                @if ($preview['type'] === 'pdf' && $canManage)
                    <div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                        <span>PDF Preview: {{ $preview['filename'] }}</span>
                        <button
                            type="button"
                            x-on:click="pinMode = !pinMode"
                            class="rounded-md border border-gray-300 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:text-gray-200 dark:hover:bg-gray-800"
                            x-text="pinMode ? 'Pin Placement: ON (click sheet to pin)' : 'Pin Placement: OFF (scroll PDF)'"
                        ></button>
                    </div>
                @endif

                <div
                    x-ref="canvas"
                    @click="placePin($event)"
                    @class([
                        'relative w-full overflow-hidden rounded-lg border border-gray-300 bg-slate-50 select-none dark:border-white/15 dark:bg-slate-950',
                        'cursor-crosshair' => $canManage,
                    ])
                    style="min-height: 460px;"
                >
                    @if ($preview['type'] === 'image' && $preview['url'])
                        <img
                            src="{{ $preview['url'] }}"
                            alt="{{ $this->record->drawing_number }} — {{ $this->record->title }}"
                            class="block h-auto w-full object-contain pointer-events-none"
                            draggable="false"
                        />
                    @elseif ($preview['type'] === 'pdf' && $preview['url'])
                        <iframe
                            src="{{ $preview['url'] }}#page={{ $this->pinPage }}"
                            title="{{ $this->record->drawing_number }}"
                            class="h-[540px] w-full border-0"
                        ></iframe>
                        {{-- Transparent click-capture overlay over PDF when pinMode is active --}}
                        <div
                            x-show="canManage && pinMode"
                            class="absolute inset-0 z-10 cursor-crosshair bg-transparent"
                        ></div>
                    @else
                        {{-- Architectural Blueprint Sheet Placeholder --}}
                        <div
                            class="flex h-[460px] w-full flex-col justify-between p-6 pointer-events-none"
                            style="background-image: linear-gradient(to right, rgba(148,163,184,0.18) 1px, transparent 1px), linear-gradient(to bottom, rgba(148,163,184,0.18) 1px, transparent 1px); background-size: 32px 32px;"
                        >
                            <div class="flex items-start justify-between text-xs text-slate-500 dark:text-slate-400">
                                <div>
                                    <div class="font-mono font-semibold text-slate-700 dark:text-slate-200">
                                        {{ $this->record->drawing_number }} · REV {{ $preview['revision'] ?? 'A' }}
                                    </div>
                                    <div class="mt-0.5">{{ $this->record->title }}</div>
                                </div>
                                <div class="text-right font-mono">
                                    <div>SHEET {{ $this->pinPage }}</div>
                                    <div>
                                        {{ $this->record->sheet_size ? 'SIZE '.$this->record->sheet_size : 'SHEET CANVAS' }}
                                        {{ $this->record->scale ? ' · '.$this->record->scale : '' }}
                                    </div>
                                </div>
                            </div>

                            <div class="text-center">
                                <p class="text-sm font-medium text-slate-600 dark:text-slate-300">
                                    @if ($preview['filename'])
                                        Drawing file attached ({{ $preview['filename'] }}) — coordinate overlay active
                                    @else
                                        No drawing image/PDF uploaded yet — interactive coordinate canvas active
                                    @endif
                                </p>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                    Upload a PNG, JPG, or PDF via “New Revision” to display the drawing behind these pins.
                                </p>
                            </div>

                            <div class="flex items-center justify-between border-t border-slate-300/60 pt-2 font-mono text-[11px] text-slate-400 dark:border-slate-700/60">
                                <span>0%, 100%</span>
                                <span>{{ strtoupper($this->record->discipline ?? 'GENERAL') }}</span>
                                <span>100%, 100%</span>
                            </div>
                        </div>
                    @endif

                    {{-- Draft Pin Crosshair Marker --}}
                    @if ($this->showPinForm && $this->draftX !== null && $this->draftY !== null)
                        <div
                            class="pointer-events-none absolute z-30 -translate-x-1/2 -translate-y-1/2"
                            style="left: {{ $this->draftX }}%; top: {{ $this->draftY }}%;"
                        >
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-primary-600 text-xs font-bold text-white shadow-lg ring-4 ring-primary-400/50 animate-pulse">
                                +
                            </span>
                        </div>
                    @endif

                    {{-- Placed Pin Overlays --}}
                    @foreach ($pins as $index => $pin)
                        @php
                            $isSelected = $this->selectedPinId === $pin->id;
                            $pinColor = $pin->isResolved()
                                ? 'bg-emerald-600 ring-emerald-200 dark:ring-emerald-900 opacity-85'
                                : ($typeColors[$pin->pin_type] ?? $typeColors['note']);
                        @endphp
                        <button
                            type="button"
                            wire:key="canvas-pin-{{ $pin->id }}"
                            @click.stop="$wire.selectPin({{ $pin->id }})"
                            title="#{{ $index + 1 }} [{{ strtoupper($pin->pin_type) }}] {{ $pin->title }} ({{ $pin->x_percent }}%, {{ $pin->y_percent }}%)"
                            class="absolute z-20 flex h-7 w-7 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full text-xs font-bold text-white shadow-md transition-transform hover:scale-110 focus:outline-none {{ $pinColor }} {{ $isSelected ? 'scale-125 ring-4' : 'ring-2' }}"
                            style="left: {{ $pin->x_percent }}%; top: {{ $pin->y_percent }}%;"
                        >
                            {{ $index + 1 }}
                        </button>
                    @endforeach
                </div>

                {{-- Legend --}}
                <div class="flex flex-wrap items-center gap-4 pt-1 text-xs text-gray-500 dark:text-gray-400">
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span> RFI</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-rose-600"></span> NCR</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-orange-500"></span> Snag</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-sky-600"></span> Note</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-emerald-600"></span> Resolved</span>
                </div>
            </div>
        </div>

        {{-- Sidebar: New Pin Form & Pin Directory (1 col) --}}
        <div class="space-y-4">
            {{-- Draft Pin Form --}}
            @if ($this->showPinForm && $canManage)
                <form
                    wire:submit="createPin"
                    class="rounded-lg border border-primary-300 bg-primary-50/40 p-4 space-y-3 dark:border-primary-700/60 dark:bg-primary-950/20"
                >
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                            New Pin at ({{ number_format((float) $this->draftX, 2) }}%, {{ number_format((float) $this->draftY, 2) }}%)
                        </h3>
                        <button
                            type="button"
                            wire:click="cancelPinDraft"
                            class="text-xs text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200"
                        >
                            Cancel
                        </button>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Pin Type</label>
                        <select
                            wire:model.live="draftPinType"
                            class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                        >
                            @foreach (\App\Models\DrawingPin::$types as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('draftPinType') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    @if (in_array($this->draftPinType, ['rfi', 'ncr', 'snag'], true))
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">
                                Link Project {{ \App\Models\DrawingPin::$types[$this->draftPinType] }} (optional)
                            </label>
                            <select
                                wire:model="draftPinnableId"
                                class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                            >
                                <option value="">— None —</option>
                                @foreach ($pinnableOptions as $optionId => $optionLabel)
                                    <option value="{{ $optionId }}">{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                            @error('draftPinnableId') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Title *</label>
                        <input
                            type="text"
                            wire:model="draftTitle"
                            placeholder="e.g. Slab penetration clash at Grid B4"
                            class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                        />
                        @error('draftTitle') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Notes</label>
                        <textarea
                            wire:model="draftNotes"
                            rows="2"
                            placeholder="Additional markup details..."
                            class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                        ></textarea>
                        @error('draftNotes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            wire:click="cancelPinDraft"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:bg-gray-800 dark:text-gray-200"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            class="rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-primary-500"
                        >
                            Drop Pin
                        </button>
                    </div>
                </form>
            @endif

            {{-- Pin List --}}
            <div class="space-y-2.5 max-h-[520px] overflow-y-auto pr-1">
                @forelse ($pins as $index => $pin)
                    @php
                        $isSelected = $this->selectedPinId === $pin->id;
                        $linkedLabel = $pin->linkedLabel();
                    @endphp
                    <div
                        wire:key="pin-card-{{ $pin->id }}"
                        wire:click="selectPin({{ $pin->id }})"
                        @class([
                            'cursor-pointer rounded-lg border p-3 transition-colors',
                            'border-primary-500 bg-primary-50/30 dark:border-primary-500 dark:bg-primary-950/20' => $isSelected,
                            'border-gray-200 bg-white hover:border-gray-300 dark:border-white/10 dark:bg-gray-900 dark:hover:border-white/20' => ! $isSelected,
                        ])
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold text-white {{ $pin->isResolved() ? 'bg-emerald-600' : ($typeColors[$pin->pin_type] ?? 'bg-sky-600') }}">
                                    {{ $index + 1 }}
                                </span>
                                <span class="truncate text-sm font-medium text-gray-900 dark:text-white">
                                    {{ $pin->title }}
                                </span>
                            </div>

                            <span class="shrink-0 rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase {{ $typeBadges[$pin->pin_type] ?? $typeBadges['note'] }}">
                                {{ \App\Models\DrawingPin::$types[$pin->pin_type] ?? $pin->pin_type }}
                            </span>
                        </div>

                        <div class="mt-1.5 flex flex-wrap items-center gap-2 text-[11px] text-gray-500 dark:text-gray-400">
                            <span class="font-mono">({{ $pin->x_percent }}%, {{ $pin->y_percent }}%)</span>
                            <span>·</span>
                            <span class="{{ $pin->isResolved() ? 'text-emerald-600 dark:text-emerald-400 font-medium' : 'text-amber-600 dark:text-amber-400 font-medium' }}">
                                {{ \App\Models\DrawingPin::$statuses[$pin->status] ?? $pin->status }}
                            </span>
                            @if ($pin->creator)
                                <span>·</span>
                                <span>{{ $pin->creator->name }}</span>
                            @endif
                        </div>

                        @if ($linkedLabel)
                            <div class="mt-1.5 rounded bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                Linked: {{ $linkedLabel }}
                            </div>
                        @endif

                        @if ($pin->notes)
                            <p class="mt-1.5 text-xs text-gray-600 dark:text-gray-300 whitespace-pre-line">
                                {{ $pin->notes }}
                            </p>
                        @endif

                        @if ($canManage)
                            <div class="mt-2.5 flex items-center justify-end gap-2 border-t border-gray-100 pt-2 dark:border-white/5" @click.stop>
                                <button
                                    type="button"
                                    wire:click="togglePinStatus({{ $pin->id }})"
                                    class="rounded px-2 py-1 text-xs font-medium {{ $pin->isResolved() ? 'text-amber-700 hover:bg-amber-50 dark:text-amber-300 dark:hover:bg-amber-900/30' : 'text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-900/30' }}"
                                >
                                    {{ $pin->isResolved() ? 'Reopen' : 'Resolve' }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="deletePin({{ $pin->id }})"
                                    class="rounded px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-900/30"
                                >
                                    Delete
                                </button>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="rounded-lg border border-dashed border-gray-300 p-6 text-center text-xs text-gray-500 dark:border-white/15 dark:text-gray-400">
                        No pins on Sheet {{ $this->pinPage }} yet.
                        @if ($canManage)
                            Click anywhere on the drawing canvas to add one.
                        @endif
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>
