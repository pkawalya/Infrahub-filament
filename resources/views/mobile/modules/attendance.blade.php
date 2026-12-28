@extends('mobile.layout', ['active' => 'team'])
@section('title', 'Daily Attendance')
@section('content')
    <select class="input" id="project" aria-label="Project" style="margin-bottom:12px"></select>
    <div id="summary"></div>
    <div class="chips" id="roles"></div>
    <div id="view"><div class="empty">Loading…</div></div>
@endsection
@push('scripts')
<script>
Field.start(() => {
    const { esc } = Field, view = document.getElementById('view'), select = document.getElementById('project');
    let d = null, role = '', can = {};
    const label = (p) => p.clock_out ? 'Checked out' : p.clock_in ? 'Present' : p.status ? p.status.replace('_', ' ') : 'Not arrived';
    const paint = () => {
        const angle = Math.PI * (1 - d.rate / 100), x = 60 + 50 * Math.cos(angle), y = 60 - 50 * Math.sin(angle);
        document.getElementById('summary').innerHTML = `<div class="card row"><div><div>${new Date(d.date + 'T12:00').toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' })}</div><div class="soft" style="margin-top:12px">Not here</div><div class="big">${d.absent}</div></div>
            <div style="text-align:center"><svg width="150" viewBox="0 0 120 66" role="img" aria-label="${d.rate}% here"><path d="M10 60A50 50 0 01110 60" fill="none" stroke="#ffffff55" stroke-width="6"/>${d.rate ? `<path d="M10 60A50 50 0 01${x} ${y}" fill="none" stroke="#d9e08f" stroke-width="6"/>` : ''}<text x="60" y="54" text-anchor="middle" fill="#fff" font-size="20">${d.rate}%</text></svg><div class="soft">Attendance</div></div>
            <div style="text-align:right"><div class="soft">On site</div><div class="big">${d.present}</div></div></div>`;
        view.innerHTML = d.people.filter((p) => !role || p.job_title === role).map((p) => `<div class="card">
            <div class="row"><span class="avatar">${Field.initials(p.name)}</span><span class="grow">${esc(p.name)}<br><span class="soft">${esc(p.job_title)}</span></span><span class="tag">${esc(label(p))}</span></div>
            <div class="two" style="margin-top:12px">
                ${p.clock_in ? `<button class="btn go" disabled style="opacity:1">In ${p.clock_in}</button>` : `<button class="btn outline" data-id="${p.id}" data-way="in" ${can.clock ? '' : 'disabled'}>Check in</button>`}
                ${p.clock_out ? `<button class="btn go" disabled style="opacity:1">Out ${p.clock_out}</button>` : `<button class="btn" data-id="${p.id}" data-way="out" ${can.clock && p.clock_in ? '' : 'disabled'}>Check out</button>`}
            </div></div>`).join('') || '<div class="empty">No one is on this project yet.</div>';
    };
    const fetchDay = () => Field.load('view', async () => {
        d = (await Field.get(`/field/attendance?project_id=${select.value}&date=${Field.today()}`)).data;
        const roles = [...new Set(d.people.map((p) => p.job_title))].sort(); role = '';
        Field.chips(document.getElementById('roles'), [['', 'Everyone'], ...roles.map((r) => [r, r])], (v) => { role = v; paint(); });
        paint();
    });
    view.onclick = async (e) => {
        const b = e.target.closest('[data-way]');
        if (!b) return;
        b.disabled = true;
        const p = d.people.find((x) => x.id === Number(b.dataset.id)), way = b.dataset.way, time = Field.now();
        try {
            const r = await Field.send('/field/attendance/clock', { project_id: select.value, user_id: p.id, direction: way, date: d.date, time }, { label: `Check-${way} of ${p.name}` });
            const was = !!p.clock_in;
            Object.assign(p, r.sent ? r.body.data : { [way === 'in' ? 'clock_in' : 'clock_out']: time, status: p.status ?? 'present' }, { id: p.id });
            if (!was && p.clock_in) { d.present++; d.absent = Math.max(0, d.absent - 1); d.rate = Math.round(d.present / Math.max(1, d.present + d.absent) * 100); }
            Field.toast(r.sent ? `${p.name} checked ${way} at ${way === 'in' ? p.clock_in : p.clock_out}.` : 'No connection: kept on this phone.');
        } catch (err) { Field.toast(err.message, true); }
        paint();
    };
    Field.load('view', async (el) => {
        can = (await Field.get('/field/home')).data.can;
        if (!can.attendance) { el.innerHTML = '<div class="empty">Attendance is not open to you. Your administrator can change that.</div>'; select.hidden = true; return; }
        if (!(await Field.projects(select, fetchDay)).length) { el.innerHTML = '<div class="empty">You are not on an open project yet.</div>'; select.hidden = true; }
    });
});
</script>
@endpush
