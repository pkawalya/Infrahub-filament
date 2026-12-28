@extends('mobile.layout', ['active' => 'report'])
@section('title', 'Site reports')
@section('action')<a class="tag" href="/mobile/report" style="background:var(--lime);color:var(--ink);padding:12px 14px">New</a>@endsection
@section('content')
    <div id="view"><div class="empty">Loading…</div></div>
@endsection
@push('scripts')
<script>
Field.start(() => {
    const { esc } = Field;
    const paint = () => Field.load('view', async (el) => {
        el.innerHTML = (await Field.get('/field/reports')).data.map((r) => `<article class="card">
            <div class="row"><b style="font-weight:500">${Field.day(r.date)}</b><span class="${r.approved ? 'ok' : 'soft'}">${r.approved ? 'Approved' : 'Waiting for approval'}</span></div>
            <div class="soft">${esc([r.project, r.by, r.weather, r.workers ? r.workers + ' workers' : ''].filter(Boolean).join(' · '))}</div>
            <p style="margin:8px 0;white-space:pre-line">${esc(r.notes)}</p>${r.issue ? `<p class="late" style="white-space:pre-line">Issue: ${esc(r.issue)}</p>` : ''}
            ${r.photos.length ? `<div class="photos" style="margin-top:10px">${r.photos.map((u) => `<a href="${esc(u)}" target="_blank" rel="noopener"><img src="${esc(u)}" alt="Site photo" loading="lazy"></a>`).join('')}</div>` : ''}
        </article>`).join('') || '<div class="empty">No site reports yet.</div>';
    });
    paint(); addEventListener('field:sent', paint);
});
</script>
@endpush
