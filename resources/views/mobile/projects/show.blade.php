@extends('mobile.layout', ['active' => 'home'])
@section('title', 'Project')
@section('back', '/mobile/projects')
@section('content')
    <div id="view"><div class="empty">Loading…</div></div>
@endsection
@push('scripts')
<script>
Field.start(() => Field.load('view', async (el) => {
    const { esc, bars, day } = Field, p = (await Field.get('/field/projects/{{ $id }}')).data;
    const left = p.days_left === null ? '' : p.days_left >= 0 ? `${p.days_left} days left` : `${-p.days_left} days over`;
    el.innerHTML = `
        <div class="row"><div class="grow"><div class="big">${esc(p.name)}</div><div class="soft">${esc([p.place ?? p.code, p.manager && 'Manager: ' + p.manager].filter(Boolean).join(' · '))}</div></div><span class="tag ${p.late ? 'late' : ''}">${esc(p.status_label)}</span></div>
        <img class="hero" src="/images/site.svg" alt="">
        <div class="card"><div class="row"><span>Progress</span><span>${p.progress}%</span></div><div class="row soft" style="margin-bottom:10px"><span>${left}</span><span>${p.end_date ? 'Ends ' + day(p.end_date) : ''}</span></div>${bars(p.progress, { bad: p.late })}</div>
        ${p.budget ? `<div class="card"><div class="row"><span>Budget used</span><span>${p.budget.percent}%</span></div><div class="row soft" style="margin-bottom:10px"><span>Spent ${esc(p.budget.spent)}</span><span>of ${esc(p.budget.total)}</span></div>${bars(Math.min(100, p.budget.percent), { bad: p.budget.percent > 100 })}</div>` : ''}
        ${p.tasks ? `<a class="card row" href="/mobile/tasks?project_id=${p.id}"><span>Tasks<br><span class="soft">${p.tasks.done} of ${p.tasks.total} done</span></span><span class="${p.tasks.overdue ? 'late' : 'soft'}">${p.tasks.overdue ? p.tasks.overdue + ' overdue' : 'None overdue'} ›</span></a>` : ''}
        <div class="two"><a class="btn go" href="/mobile/report?project_id=${p.id}" style="display:grid;place-items:center">Send site report</a><a class="btn outline" href="/mobile/attendance?project_id=${p.id}" style="display:grid;place-items:center">Attendance</a></div>
        ${p.timeline.length ? `<h2>Project timeline</h2><div class="steps" tabindex="0" aria-label="Milestones">${p.timeline.map((m) => `<div class="${m.status} ${m.late ? 'is-late' : ''}">${esc(m.name)}<span class="soft" style="position:absolute;top:100%;left:0">${day(m.date)}</span></div>`).join('')}</div><div style="height:26px"></div>` : ''}`;
}));
</script>
@endpush
