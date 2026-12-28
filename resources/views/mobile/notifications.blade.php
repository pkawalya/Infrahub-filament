@extends('mobile.layout', ['active' => 'home'])
@section('title', 'Notifications')
@section('content')
    <div id="view"><div class="empty">Loading…</div></div>
@endsection
@push('scripts')
<script>
Field.start(() => Field.load('view', async (el) => {
    const { esc } = Field, body = await Field.get('/field/notifications');
    el.innerHTML = body.data.map((n) => `<div class="card"><div class="row"><span class="grow" style="font-size:16px">${esc(n.title)}</span>${n.read ? '' : '<span class="low" style="font-size:13px">New</span>'}</div><p style="white-space:pre-line">${esc(n.body)}</p><div class="soft">${n.at ? new Date(n.at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : ''}</div></div>`).join('') || '<div class="empty">No notifications.</div>';
    if (!body.offline && body.data.some((n) => !n.read)) fetch('/api/v1/field/notifications/read', { method: 'POST', headers: { Accept: 'application/json', Authorization: `Bearer ${localStorage.getItem('m_token')}` } }).catch(() => {});
}));
</script>
@endpush
