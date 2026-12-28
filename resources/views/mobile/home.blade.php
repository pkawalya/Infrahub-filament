@extends('mobile.layout', ['active' => 'home'])
@section('title', 'Home')
@section('top')
    <header class="top">
        <a class="avatar" id="me" href="/mobile/profile" aria-label="Your profile"></a>
        <div class="grow"><div class="soft" id="hello">&nbsp;</div><h1 id="company">&nbsp;</h1></div>
        <a class="sq" href="/mobile/notifications" aria-label="Notifications"><svg viewBox="0 0 24 24"><path d="M6 16V10.5a6 6 0 0112 0V16l1.5 2.5h-15zM10 21h4"/></svg><span class="dot" id="unread" hidden></span></a>
    </header>
@endsection
@section('content')
    <div id="view"><div class="empty">Loading…</div></div>
@endsection
@push('scripts')
<script>
Field.start(() => {
    const { esc, bars } = Field;
    const paint = () => Field.load('view', async (el) => {
        const d = (await Field.get('/field/home')).data, hour = new Date().getHours();
        document.getElementById('me').textContent = Field.initials(d.user.name).replace(/&#\d+;/g, '');
        document.getElementById('hello').textContent = `${hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening'}, ${d.user.name.split(' ')[0]}`;
        document.getElementById('company').textContent = d.user.company ?? 'InfraHub';
        document.getElementById('unread').hidden = !d.unread;
        const active = d.projects.filter((p) => p.status === 'active');
        const shown = (active.length ? active : d.projects).slice(0, 3);
        const link = (href, title, value, text) => `<a class="card" href="${href}"><div>${title}</div><div class="big">${value}</div><div class="soft">${text}</div></a>`;
        el.innerHTML = `
            <div class="row"><h2 style="margin-top:4px">Active projects</h2>${d.projects.length > shown.length ? '<a class="soft" href="/mobile/projects" style="padding:10px 0">See more</a>' : ''}</div>
            ${shown.length ? '<img class="hero" src="/images/site.svg" alt="">' : '<div class="card empty">You are not on a project yet. Your administrator can add you to one.</div>'}
            ${shown.map((p) => `<a class="card" href="/mobile/projects/${p.id}">
                <div class="row"><div class="grow"><div class="big" style="font-size:19px">${esc(p.name)}</div><div class="soft">${esc(p.place ?? p.code ?? '')}</div></div><span class="tag ${p.late ? 'late' : ''}">${esc(p.status_label)}</span></div>
                <div class="row soft" style="margin:12px 0 6px"><span>Progress</span><span>${p.progress}%</span></div>${bars(p.progress, { bad: p.late })}</a>`).join('')}
            ${d.alerts.map((a) => `<a class="card row" href="/mobile/${a.kind === 'tasks' ? 'tasks?status=overdue' : a.kind}"><span class="late">${esc(a.text)}</span><span aria-hidden="true">›</span></a>`).join('')}
            <div class="two">
                ${d.can.tasks ? link('/mobile/tasks', 'My tasks', d.my_open_tasks, 'still open') : ''}
                ${d.attendance ? link('/mobile/attendance', 'On site today', d.attendance.present, 'checked in') : ''}
                ${d.can.materials ? link('/mobile/materials', 'Materials', '›', 'stock and requests') : ''}
                ${d.can.safety ? link('/mobile/safety', 'Safety', '›', 'report a hazard') : ''}
                ${d.can.reports ? link('/mobile/reports', 'Site reports', '›', 'sent so far') : ''}
                ${link('/app', 'Full site', '›', 'everything else')}
            </div>`;
    });
    paint();
    addEventListener('field:sent', paint);
});
</script>
@endpush
