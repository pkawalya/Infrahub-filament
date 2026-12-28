@extends('mobile.layout', ['active' => 'report'])
@section('title', 'Daily Site Report')
@section('action')<a class="tag" href="/mobile/reports" style="padding:12px 14px">Sent</a>@endsection
@section('content')
    <div class="note" id="draft" hidden></div>
    <form id="form">
        <label for="project" style="margin-top:0">Project</label>
        <select class="input" id="project" required></select>
        <div class="row" style="margin-top:20px"><h2 style="margin:0">Site photos</h2><span class="soft" id="count"></span></div>
        <div class="photos" id="photos" style="margin-top:10px"></div>
        <input type="file" id="file" accept="image/*" multiple class="input" style="position:absolute;width:1px;height:1px;opacity:0;padding:0" tabindex="-1" aria-label="Add photos">
        <label for="notes"><h2 style="margin:8px 0 0">Work done today</h2></label>
        <textarea class="input" id="notes" placeholder="Enter your note here…" maxlength="10000" required></textarea>
        <div class="two">
            <div><label for="weather">Weather</label><select class="input" id="weather"><option value="">Not noted</option></select></div>
            <div><label for="workers">Workers on site</label><input class="input" id="workers" type="number" inputmode="numeric" min="0"></div>
        </div>
        <label class="card row" style="margin:16px 0 0"><span>Report an issue or delay</span><input type="checkbox" class="switch" id="has-issue"></label>
        <textarea class="input" id="issue" placeholder="What is the problem?" aria-label="Issue or delay" maxlength="5000" hidden style="margin-top:10px"></textarea>
        <button class="btn go" style="margin-top:22px">Submit</button>
    </form>
@endsection
@push('scripts')
<script>
Field.start(async () => {
    const $ = (id) => document.getElementById(id), form = $('form'), KEY = `m_draft_${Field.user().id}`, texts = ['notes', 'weather', 'workers', 'issue'];
    let photos = [];
    const paint = () => {
        $('count').textContent = photos.length ? `${photos.length} of 10` : '';
        $('photos').innerHTML = photos.map((p, i) => `<div><img src="${p.url}" alt="Photo ${i + 1}"><button type="button" data-i="${i}" aria-label="Remove photo ${i + 1}">✕</button></div>`).join('')
            + (photos.length < 10 ? '<label for="file" class="add"><span>＋<br>Add photos</span></label>' : '');
    };
    $('photos').onclick = (e) => { const i = e.target.dataset.i; if (i !== undefined) { URL.revokeObjectURL(photos[i].url); photos.splice(i, 1); paint(); } };
    $('file').onchange = async (e) => {
        const files = [...e.target.files].slice(0, 10 - photos.length); e.target.value = '';
        for (const f of files) { const blob = await Field.shrink(f); photos.push({ blob, url: URL.createObjectURL(blob) }); }
        paint();
    };
    $('has-issue').onchange = () => { $('issue').hidden = !$('has-issue').checked; $('issue').required = $('has-issue').checked; };
    const keep = () => {
        const d = Object.fromEntries(texts.map((t) => [t, $(t).value]));
        if (!texts.some((t) => d[t])) return localStorage.removeItem(KEY);
        localStorage.setItem(KEY, JSON.stringify({ ...d, at: Field.now(), day: Field.today() }));
    };
    form.oninput = keep;
    try {
        const d = JSON.parse(localStorage.getItem(KEY));
        if (d) {
            texts.forEach((t) => { $(t).value = d[t] ?? ''; });
            $('has-issue').checked = !!d.issue; $('has-issue').onchange();
            $('draft').hidden = false; $('draft').textContent = `Your draft from ${d.day === Field.today() ? d.at : Field.day(d.day)} is back. Photos need to be added again.`;
        }
    } catch { /* unreadable draft */ }
    paint();
    form.onsubmit = async (e) => {
        e.preventDefault();
        const button = form.querySelector('.btn.go'); button.disabled = true; button.textContent = 'Sending…';
        const name = $('project').selectedOptions[0]?.textContent;
        try {
            const r = await Field.send('/field/reports', {
                project_id: $('project').value, date: Field.today(), notes: $('notes').value.trim(), weather: $('weather').value,
                workers: $('workers').value, issue: $('has-issue').checked ? $('issue').value.trim() : '',
            }, { label: `Site report for ${name}`, photos: photos.map((p) => p.blob) });
            const project = $('project').value;
            form.reset(); $('project').value = project; photos = []; paint(); $('has-issue').onchange(); localStorage.removeItem(KEY); $('draft').hidden = true;
            Field.toast(r.sent ? 'Report sent.' : 'No connection: the report is kept on this phone and will be sent later.');
        } catch (err) { Field.toast(err.message, true); }
        button.disabled = false; button.textContent = 'Submit';
    };
    try {
        const { weather } = (await Field.get('/field/home')).data, chosen = JSON.parse(localStorage.getItem(KEY) || '{}').weather ?? '';
        $('weather').insertAdjacentHTML('beforeend', Object.entries(weather).map(([k, v]) => `<option value="${Field.esc(k)}">${Field.esc(v)}</option>`).join(''));
        $('weather').value = chosen;
        const list = await Field.projects($('project'));
        if (!list.length) Field.toast('You are not on an open project yet.', true);
    } catch (e) { Field.toast(e.message, true); }
});
</script>
@endpush
