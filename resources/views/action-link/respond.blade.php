<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Respond — {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; min-height: 100vh; background: #f1f5f9; padding: 24px 16px; color: #0f172a; }
        .card { background: #fff; border-radius: 14px; box-shadow: 0 12px 32px -12px rgba(15, 23, 42, .25); max-width: 640px; margin: 0 auto; overflow: hidden; border-top: 4px solid #1d4ed8; }
        .hdr { padding: 20px 24px 14px; border-bottom: 1px solid #e2e8f0; }
        .hdr small { color: #475569; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
        .hdr h1 { font-size: 19px; margin-top: 4px; }
        .body { padding: 20px 24px 24px; font-size: 14px; line-height: 1.55; }
        .meta { display: flex; flex-wrap: wrap; gap: 8px 18px; color: #475569; font-size: 13px; margin-bottom: 14px; }
        .meta b { color: #0f172a; }
        .question { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin-bottom: 18px; white-space: pre-line; }
        label { display: block; font-weight: 600; font-size: 13px; margin: 14px 0 6px; }
        textarea { width: 100%; min-height: 140px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; font: inherit; }
        textarea:focus-visible, .btn:focus-visible, a:focus-visible { outline: 2px solid #1d4ed8; outline-offset: 2px; }
        .codes { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .codes label { margin: 0; font-weight: 500; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; cursor: pointer; display: flex; gap: 8px; align-items: center; }
        .codes input:checked + span { font-weight: 700; color: #1d4ed8; }
        input[type=file] { font-size: 13px; max-width: 100%; }
        .btn { margin-top: 18px; background: #1d4ed8; color: #fff; border: 0; border-radius: 8px; padding: 11px 20px; font-size: 14px; font-weight: 600; cursor: pointer; font-family: inherit; }
        .note { margin-top: 14px; color: #475569; font-size: 12px; }
        .ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; border-radius: 8px; padding: 12px 14px; margin-bottom: 14px; }
        .warn { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; border-radius: 8px; padding: 12px 14px; margin-bottom: 14px; }
        .err { color: #b91c1c; font-size: 13px; margin-top: 6px; }
        a { color: #1d4ed8; }
        @media (max-width: 480px) {
            body { padding: 14px 10px; }
            .hdr { padding: 16px 16px 12px; }
            .body { padding: 16px; }
            .codes { grid-template-columns: 1fr; }
            .btn { width: 100%; }
        }
    </style>
</head>
<body>
<div class="card">
    @php
        $record = $item instanceof \App\Models\SubmittalReview ? $item->submittal : $item;
        $d = $record ? \App\Services\Collaboration\ActionNotifier::describe($record) : null;
    @endphp
    <div class="hdr">
        <small>{{ $project?->name ?? config('app.name') }}</small>
        <h1>{{ $d ? $d['type'].' '.$d['reference'].' — '.$d['title'] : 'Respond' }}</h1>
    </div>
    <div class="body">
        @if($done)
            <div class="ok">{{ $done }}</div>
            <p><a href="{{ $openUrl }}">Open it in InfraHub</a> to see the full record.</p>
        @elseif($blocked)
            <div class="warn">{{ $blocked }}</div>
            <p><a href="{{ $openUrl }}">Open in InfraHub</a> (you may need to sign in).</p>
        @else
            <div class="meta">
                <span>Responding as <b>{{ $actor->name }}</b></span>
                @if($kind === 'review')
                    <span>Revision <b>{{ $item->revision }}</b></span>
                    @if($item->due_date)<span>Due <b>{{ $item->due_date->format('D d M Y') }}</b></span>@endif
                @elseif($kind === 'rfi' && $item->due_date)
                    <span>Due <b>{{ $item->due_date->format('D d M Y') }}</b></span>
                @elseif($kind === 'transmittal')
                    <span>Purpose <b>{{ \App\Models\Transmittal::$purposes[$item->purpose] ?? $item->purpose }}</b></span>
                    @if($item->response_due_date)<span>Reply by <b>{{ $item->response_due_date->format('D d M Y') }}</b></span>@endif
                @endif
            </div>

            @if($kind === 'rfi')
                <div class="question">{{ trim(strip_tags((string) $item->question)) }}</div>
            @elseif($kind === 'review' && $record->description)
                <div class="question">{{ trim(strip_tags((string) $record->description)) }}</div>
            @elseif($kind === 'transmittal')
                <div class="question">@foreach($item->items()->with('document:id,document_number,title,revision')->get() as $line)• {{ $line->document?->document_number }} {{ $line->document?->title }} (Rev {{ $line->document?->revision }})
@endforeach</div>
            @endif

            <form method="POST" action="{{ request()->fullUrl() }}" enctype="multipart/form-data">
                @csrf
                @if($kind === 'rfi')
                    <label for="answer">Your answer</label>
                    <textarea id="answer" name="answer" required>{{ old('answer') }}</textarea>
                    @error('answer')<div class="err">{{ $message }}</div>@enderror
                @elseif($kind === 'review')
                    <label>Your review code</label>
                    <div class="codes">
                        @foreach(\App\Models\SubmittalReview::CODES as $code => $c)
                            <label><input type="radio" name="code" value="{{ $code }}" @checked(old('code') === $code) required><span>{{ $c['label'] }}</span></label>
                        @endforeach
                    </div>
                    @error('code')<div class="err">{{ $message }}</div>@enderror
                    <label for="comments">Comments</label>
                    <textarea id="comments" name="comments">{{ old('comments') }}</textarea>
                @else
                    <label for="comments">Note (optional)</label>
                    <textarea id="comments" name="comments" style="min-height:80px">{{ old('comments') }}</textarea>
                @endif

                @if($kind !== 'transmittal')
                    <label for="attachment">Attach a file (optional, up to 20 MB)</label>
                    <input id="attachment" type="file" name="attachment">
                    @error('attachment')<div class="err">{{ $message }}</div>@enderror
                @endif

                <button class="btn" type="submit">
                    {{ ['rfi' => 'Send answer', 'review' => 'Send review', 'transmittal' => 'Acknowledge receipt'][$kind] }}
                </button>
            </form>
            <p class="note">This page was sent only to you and stops working once you have responded. <a href="{{ $openUrl }}">Open the full record in InfraHub</a>.</p>
        @endif
    </div>
</div>
</body>
</html>
