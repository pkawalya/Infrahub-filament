@extends('mobile.layout', ['active' => 'profile'])
@section('title', 'Me')
@section('content')
    <div id="view"><div class="empty">Loading…</div></div>
    <a class="card row" href="/mobile/notifications"><span>Notifications</span><span aria-hidden="true">›</span></a>
    <a class="card row" href="/mobile/reports"><span>Site reports</span><span aria-hidden="true">›</span></a>
    <a class="card row" href="/app"><span>Full site</span><span aria-hidden="true">›</span></a>
    <button class="btn dark" id="out" style="margin-top:12px">Log out</button>
@endsection
@push('scripts')
<script>
Field.start(() => {
    document.getElementById('out').onclick = async () => {
        const n = (await Field.mine().catch(() => [])).length;
        if (!n || confirm(`${n} item(s) on this phone have not been sent. They stay here and are sent the next time you log in on this phone. Log out?`)) Field.signOut();
    };
    Field.load('view', async (el) => {
        const { esc } = Field, u = (await Field.get('/field/home')).data.user;
        el.innerHTML = `<div class="card row"><span class="avatar">${Field.initials(u.name)}</span><span class="grow"><span style="font-size:18px">${esc(u.name)}</span><br><span class="soft">${esc([u.job_title, u.company].filter(Boolean).join(' · '))}<br>${esc(u.email)}</span></span></div>`;
    });
});
</script>
@endpush
