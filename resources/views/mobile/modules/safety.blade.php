@extends('mobile.layout', ['active' => 'home'])
@section('title', 'Safety')
@section('content')
    <form id="form" class="card" hidden>
        <h2 style="margin-top:0">Report a hazard</h2>
        <label for="project">Project</label><select class="input" id="project" required></select>
        <label for="title">What is it?</label><input class="input" id="title" maxlength="255" placeholder="e.g. Loose guardrail" required>
        <div class="two"><div><label for="severity">How serious?</label><select class="input" id="severity"><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option><option value="critical">Critical</option></select></div><div><label for="location">Where?</label><input class="input" id="location" maxlength="255"></div></div>
        <label for="description">Details</label><textarea class="input" id="description" required></textarea>
        <button class="btn go" style="margin-top:16px">Send</button>
    </form>
    <h2>Reported</h2><div id="view"><div class="empty">Loading…</div></div>
@endsection
@push('scripts')
<script>
Field.start(async () => {
    const { esc } = Field, $ = (id) => document.getElementById(id);
    const paint = () => Field.load('view', async (el) => {
        el.innerHTML = (await Field.get('/safety-incidents')).data.map((i) => `<div class="card"><div class="row"><span class="${i.severity === 'critical' ? 'urgent' : esc(i.severity)}" style="font-size:14px">${esc(i.severity)}</span><span class="soft">${esc((i.status ?? '').replace('_', ' '))}</span></div><div style="font-size:17px">${esc(i.title)}</div><div class="soft">${esc([i.incident_number, i.project?.name, i.location, i.incident_date && Field.day(Field.today(i.incident_date))].filter(Boolean).join(' · '))}</div></div>`).join('') || '<div class="empty">Nothing reported.</div>';
    });
    $('form').onsubmit = async (e) => {
        e.preventDefault();
        const b = e.target.querySelector('.go'); b.disabled = true;
        try {
            const r = await Field.send('/offline-sync/safety-incidents', { cde_project_id: $('project').value, title: $('title').value, severity: $('severity').value, location: $('location').value, description: $('description').value, incident_date: Field.today() }, { label: `Hazard “${$('title').value}”` });
            $('title').value = $('location').value = $('description').value = '';
            Field.toast(r.sent ? 'Hazard reported.' : 'No connection: kept on this phone. If anyone is in danger, call now.');
            if (r.sent) paint();
        } catch (err) { Field.toast(err.message, true); }
        b.disabled = false;
    };
    paint(); addEventListener('field:sent', paint);
    try {
        if ((await Field.get('/field/home')).data.can.report_safety && (await Field.projects($('project'))).length) $('form').hidden = false;
    } catch { /* the list shows the problem */ }
});
</script>
@endpush
