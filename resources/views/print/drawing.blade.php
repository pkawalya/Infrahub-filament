@php
    $brandColor = $company?->primary_color ?: '#1d4ed8';
    $pageCss = match ($paper) {
        'a3-landscape' => 'A3 landscape',
        'a4-portrait' => 'A4 portrait',
        default => 'A4 landscape',
    };
    $statusLabel = \App\Models\Drawing::$statuses[$drawing->status] ?? ucfirst((string) $drawing->status);
    $disciplineLabel = \App\Models\Drawing::$disciplines[$drawing->discipline] ?? ucfirst((string) ($drawing->discipline ?: 'General'));
    $typeLabel = \App\Models\Drawing::$drawingTypes[$drawing->drawing_type] ?? ucfirst((string) ($drawing->drawing_type ?: 'Drawing'));
    $pinColors = ['rfi' => '#2563eb', 'ncr' => '#dc2626', 'snag' => '#d97706', 'note' => '#475569'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $drawing->drawing_number }} — {{ $drawing->title }}</title>
    <style>
        @page { size: {{ $pageCss }}; margin: 10mm; }
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #0f172a;
            background: #e2e8f0;
            margin: 0;
            padding: 20px;
            font-size: 11px;
            line-height: 1.4;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .no-print {
            max-width: 1180px;
            margin: 0 auto 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 10px 14px;
        }
        .no-print-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .btn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 7px 13px; border-radius: 7px; font-size: 12px; font-weight: 600;
            cursor: pointer; text-decoration: none; border: 1px solid #cbd5e1;
            background: #ffffff; color: #334155;
        }
        .btn.primary { background: {{ $brandColor }}; border-color: {{ $brandColor }}; color: #ffffff; }
        .btn.active { background: #eff6ff; border-color: {{ $brandColor }}; color: {{ $brandColor }}; }

        .sheet {
            max-width: 1180px;
            margin: 0 auto;
            background: #ffffff;
            border: 2px solid #0f172a;
            padding: 14px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12);
        }

        /* Architectural Canvas */
        .canvas-wrap {
            position: relative;
            border: 1.5px solid #334155;
            background: #f8fafc;
            min-height: 360px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            margin-bottom: 12px;
        }
        .canvas-grid {
            background-image:
                linear-gradient(to right, rgba(29, 78, 216, 0.08) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(29, 78, 216, 0.08) 1px, transparent 1px);
            background-size: 24px 24px;
        }
        .canvas-wrap img { max-width: 100%; max-height: 480px; display: block; }
        .canvas-placeholder { text-align: center; padding: 48px 24px; color: #475569; }
        .canvas-placeholder strong { display: block; font-size: 15px; color: #0f172a; margin-bottom: 4px; }

        .pin-dot {
            position: absolute;
            transform: translate(-50%, -50%);
            width: 22px; height: 22px; border-radius: 999px;
            color: #ffffff; font-size: 10px; font-weight: 800;
            display: inline-flex; align-items: center; justify-content: center;
            border: 2px solid #ffffff;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
        }

        /* ISO 19650 Title Block */
        .title-block {
            border: 1.5px solid #0f172a;
            display: grid;
            grid-template-columns: 1.4fr 2fr 1.1fr;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .tb-cell { padding: 8px 10px; border-right: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1; }
        .tb-cell:last-child { border-right: 0; }
        .tb-lbl { font-size: 8.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b; }
        .tb-val { font-size: 11.5px; font-weight: 700; color: #0f172a; margin-top: 2px; word-break: break-word; }
        .tb-meta-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            border-left: 1.5px solid #0f172a;
            border-right: 1.5px solid #0f172a;
            border-bottom: 1.5px solid #0f172a;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .tb-meta-grid .tb-cell { border-bottom: 0; }

        .badge {
            display: inline-block; padding: 2px 7px; border-radius: 4px;
            font-size: 10px; font-weight: 700; background: #eff6ff; color: {{ $brandColor }};
            border: 1px solid #bfdbfe;
        }
        .badge.ok { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .badge.warn { background: #fffbeb; color: #b45309; border-color: #fde68a; }

        h2 {
            margin: 16px 0 6px;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #334155;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 3px;
            break-after: avoid;
            page-break-after: avoid;
        }
        table { width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 10px; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; vertical-align: top; word-break: break-word; }
        th { background: #f8fafc; font-weight: 700; color: #334155; }
        .muted { color: #64748b; }

        @media print {
            body { background: #ffffff; padding: 0; }
            .no-print { display: none !important; }
            .sheet { max-width: none; width: 100%; box-shadow: none; margin: 0; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div>
            <strong>Design Sheet Printout</strong> — {{ $drawing->drawing_number }} (Rev {{ $drawing->current_revision ?: '—' }})
        </div>
        <div class="no-print-actions">
            <a href="{{ route('drawings.print', ['drawing' => $drawing, 'paper' => 'a4-landscape']) }}" class="btn {{ $paper === 'a4-landscape' ? 'active' : '' }}">A4 Landscape</a>
            <a href="{{ route('drawings.print', ['drawing' => $drawing, 'paper' => 'a3-landscape']) }}" class="btn {{ $paper === 'a3-landscape' ? 'active' : '' }}">A3 Landscape</a>
            <a href="{{ route('drawings.print', ['drawing' => $drawing, 'paper' => 'a4-portrait']) }}" class="btn {{ $paper === 'a4-portrait' ? 'active' : '' }}">A4 Portrait</a>
            <button type="button" class="btn primary" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn" onclick="window.close() || history.back()">Close</button>
        </div>
    </div>

    <div class="sheet">
        {{-- Drawing Sheet & Spatial Pins Overlay --}}
        <div class="canvas-wrap {{ $previewUrl ? '' : 'canvas-grid' }}">
            @if($previewUrl)
                <img src="{{ $previewUrl }}" alt="{{ $drawing->title }}">
            @else
                <div class="canvas-placeholder">
                    <strong>{{ $drawing->drawing_number }} — {{ $drawing->title }}</strong>
                    <div>{{ $disciplineLabel }} · {{ $typeLabel }} · Scale {{ $drawing->scale ?: 'NTS' }} · {{ $drawing->sheet_size ?: 'A1' }}</div>
                    @if($currentRev?->file_path)
                        <div class="muted" style="margin-top:6px;">Attached sheet file: {{ basename((string) $currentRev->file_path) }} (non-image CAD/PDF — printed with title block &amp; pin register below)</div>
                    @endif
                </div>
            @endif

            @foreach($drawing->pins->where('page_number', 1)->values() as $idx => $pin)
                <span class="pin-dot"
                    style="left:{{ $pin->x_percent }}%;top:{{ $pin->y_percent }}%;background:{{ $pinColors[$pin->pin_type] ?? '#475569' }};">
                    {{ $idx + 1 }}
                </span>
            @endforeach
        </div>

        {{-- ISO 19650 Engineering Title Block --}}
        <div class="title-block">
            <div class="tb-cell" style="border-bottom:0;">
                <div class="tb-lbl">Company / Originator</div>
                <div class="tb-val">{{ $company?->name ?? config('app.name') }}</div>
                <div class="muted" style="margin-top:3px;">Project: <strong>{{ $project?->name ?? '—' }}</strong>{{ $project?->code ? ' ('.$project->code.')' : '' }}</div>
            </div>
            <div class="tb-cell" style="border-bottom:0;">
                <div class="tb-lbl">Drawing Title</div>
                <div class="tb-val" style="font-size:13.5px;">{{ $drawing->title }}</div>
                @if($drawing->description)
                    <div class="muted" style="margin-top:3px;">{{ \Illuminate\Support\Str::limit(strip_tags((string) $drawing->description), 140) }}</div>
                @endif
            </div>
            <div class="tb-cell" style="border-bottom:0;">
                <div class="tb-lbl">Drawing Number &amp; Status</div>
                <div class="tb-val" style="font-size:13px;color:{{ $brandColor }};">{{ $drawing->drawing_number }}</div>
                <div style="margin-top:4px;display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <span class="badge {{ in_array($drawing->status, ['approved', 'ifc', 'as_built']) ? 'ok' : 'warn' }}">{{ $statusLabel }}</span>
                    @if($drawing->suitability_code)<span class="badge">{{ $drawing->suitability_code }}</span>@endif
                </div>
            </div>
        </div>
        <div class="tb-meta-grid">
            <div class="tb-cell"><div class="tb-lbl">Revision</div><div class="tb-val">{{ $drawing->current_revision ?: '—' }}</div></div>
            <div class="tb-cell"><div class="tb-lbl">Discipline</div><div class="tb-val">{{ $disciplineLabel }}</div></div>
            <div class="tb-cell"><div class="tb-lbl">Scale / Size</div><div class="tb-val">{{ $drawing->scale ?: 'NTS' }} · {{ $drawing->sheet_size ?: '—' }}</div></div>
            <div class="tb-cell"><div class="tb-lbl">Drawn By</div><div class="tb-val">{{ $drawing->drawnByUser?->name ?? '—' }}</div><div class="muted">{{ $drawing->drawn_date?->format('j M Y') ?? '' }}</div></div>
            <div class="tb-cell"><div class="tb-lbl">Checked By</div><div class="tb-val">{{ $drawing->checkedByUser?->name ?? '—' }}</div><div class="muted">{{ $drawing->checked_date?->format('j M Y') ?? '' }}</div></div>
            <div class="tb-cell"><div class="tb-lbl">Approved By</div><div class="tb-val">{{ $drawing->approvedByUser?->name ?? '—' }}</div><div class="muted">{{ $drawing->approved_date?->format('j M Y') ?? '' }}</div></div>
        </div>

        {{-- Spatial Pins Register --}}
        @if($drawing->pins->isNotEmpty())
            <h2>Spatial Pins &amp; Field Markups ({{ $drawing->pins->count() }})</h2>
            <table>
                <thead>
                    <tr><th style="width:36px;">#</th><th>Page</th><th>Type</th><th>Title &amp; Notes</th><th>Linked Record</th><th>Coords (X, Y)</th><th>Status</th><th>By</th></tr>
                </thead>
                <tbody>
                    @foreach($drawing->pins as $idx => $pin)
                        <tr>
                            <td><strong>{{ $idx + 1 }}</strong></td>
                            <td>P{{ $pin->page_number }}</td>
                            <td>{{ \App\Models\DrawingPin::$types[$pin->pin_type] ?? ucfirst((string) $pin->pin_type) }}</td>
                            <td><strong>{{ $pin->title }}</strong>@if($pin->notes)<div class="muted">{{ $pin->notes }}</div>@endif</td>
                            <td>{{ $pin->linkedLabel() ?? '—' }}</td>
                            <td>{{ number_format((float) $pin->x_percent, 1) }}%, {{ number_format((float) $pin->y_percent, 1) }}%</td>
                            <td>{{ ucfirst((string) $pin->status) }}</td>
                            <td>{{ $pin->creator?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        {{-- Revision History --}}
        @if($drawing->revisions->isNotEmpty())
            <h2>Revision History</h2>
            <table>
                <thead><tr><th>Rev</th><th>Status</th><th>Description</th><th>Date</th></tr></thead>
                <tbody>
                    @foreach($drawing->revisions->take(10) as $rev)
                        <tr>
                            <td><strong>{{ $rev->revision_code }}</strong></td>
                            <td>{{ ucfirst((string) $rev->status) }}</td>
                            <td>{{ $rev->revision_description ?: '—' }}</td>
                            <td>{{ $rev->created_at?->format('j M Y') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="muted" style="display:flex;justify-content:space-between;margin-top:10px;font-size:9.5px;">
            <span>Printed by {{ $generatedBy }} on {{ now()->format('j M Y, H:i') }}</span>
            <span>Zone: {{ $drawing->zone ?: '—' }} · Level: {{ $drawing->level ?: '—' }}</span>
        </div>
    </div>
</body>
</html>
