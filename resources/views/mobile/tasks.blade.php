@extends('mobile.layout', ['active' => 'tasks'])
@section('title', 'Tasks')
@section('content')
    <div class="chips" id="status"></div>
    <div class="chips" id="whose"></div>
    <div id="view"><div class="empty">Loading…</div></div>
    <button class="btn" id="more" hidden>Show more</button>
    <dialog class="sheet" id="sheet"></dialog>
@endsection
@push('scripts')
<script>
Field.start(() => {
    const { esc, bars, day } = Field, q = new URLSearchParams(location.search), sheet = document.getElementById('sheet'), more = document.getElementById('more');
    let status = q.get('status') ?? '', mine = status === 'overdue' ? '1' : '', page = 1, tasks = [], can = {};
    const project = q.get('project_id') ?? '';
    const first = (list, v) => [...list.filter((x) => x[0] === v), ...list.filter((x) => x[0] !== v)];
    const paint = (el) => {
        el.innerHTML = tasks.map((t) => `<button class="card" data-id="${t.id}">
            <div class="row"><span class="${esc(t.priority)}" style="font-size:14px">${esc(t.priority[0].toUpperCase() + t.priority.slice(1))} priority</span><span class="soft">${t.status === 'done' || t.progress ? `Completed ${t.progress}%` : esc(t.status_label)}</span></div>
            <div class="row" style="margin:6px 0 12px"><span class="grow" style="font-size:17px">${esc(t.title)}</span><span style="width:38%">${bars(t.progress, { n: 18 })}</span></div>
            <div class="row"><span class="row"><span class="avatar">${t.assignee ? Field.initials(t.assignee) : '–'}</span><span>${esc(t.assignee ?? 'No one yet')}<br><span class="soft">${esc(t.assignee_role ?? t.project ?? '')}</span></span></span><span class="date ${t.overdue ? 'late' : 'soft'}">${t.due_date ? (t.overdue ? 'Late: ' : '') + (t.due_date === Field.today() ? 'Today' : day(t.due_date)) : 'No date'}</span></div>
        </button>`).join('') || '<div class="empty">No tasks here.</div>';
    };
    const fetchPage = () => Field.load('view', async (el) => {
        const body = await Field.get(`/field/tasks?${new URLSearchParams({ status, mine, project_id: project, page })}`);
        tasks = page > 1 ? [...tasks, ...body.data] : body.data;
        more.hidden = body.meta.current_page >= body.meta.last_page;
        paint(el);
    });
    const reload = () => { page = 1; fetchPage(); };
    Field.chips(document.getElementById('status'), first([['', 'All'], ['pending', 'Pending'], ['in_progress', 'In progress'], ['done', 'Completed'], ['overdue', 'Overdue']], status), (v) => { status = v; reload(); });
    Field.chips(document.getElementById('whose'), first([['', 'Everyone'], ['1', 'Mine']], mine), (v) => { mine = v; reload(); });
    more.onclick = () => { page++; fetchPage(); };
    Field.get('/field/home').then((b) => { can = b.data.can; }).catch(() => {});
    document.getElementById('view').onclick = (e) => {
        const t = tasks.find((x) => x.id === Number(e.target.closest('[data-id]')?.dataset.id));
        if (!t) return;
        sheet.innerHTML = `<h2 style="margin-top:0">${esc(t.title)}</h2><p class="soft">${esc([t.project, t.due_date && 'Due ' + day(t.due_date)].filter(Boolean).join(' · '))}</p><p style="margin-top:10px;white-space:pre-line">${esc(t.description ?? '')}</p>
            ${can.update_tasks ? `<label for="progress">Progress: <output>${t.progress}</output>%</label><input id="progress" type="range" min="0" max="100" step="5" value="${t.progress}"><button class="btn go" id="save">Save progress</button>` : ''}
            <form method="dialog" style="margin-top:10px"><button class="btn">Close</button></form>`;
        const range = sheet.querySelector('#progress'), save = sheet.querySelector('#save');
        if (range) range.oninput = () => { sheet.querySelector('output').textContent = range.value; };
        if (save) save.onclick = async () => {
            save.disabled = true;
            try {
                const r = await Field.send(`/field/tasks/${t.id}/progress`, { progress: range.value }, { label: `Progress on “${t.title}”` });
                Object.assign(t, r.sent ? r.body.data : { progress: Number(range.value) });
                paint(document.getElementById('view')); sheet.close();
                Field.toast(r.sent ? 'Progress saved.' : 'No connection: kept on this phone.');
            } catch (err) { Field.toast(err.message, true); save.disabled = false; }
        };
        sheet.showModal();
    };
    fetchPage();
});
</script>
@endpush
