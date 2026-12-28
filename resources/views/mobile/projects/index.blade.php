@extends('mobile.layout', ['active' => 'home'])
@section('title', 'Projects')
@section('content')
    <input class="input" id="search" type="search" placeholder="Search by name or code" aria-label="Search projects" style="margin-bottom:14px">
    <div id="view"><div class="empty">Loading…</div></div>
@endsection
@push('scripts')
<script>
Field.start(() => Field.load('view', async (el) => {
    const { esc, bars } = Field, list = (await Field.get('/field/home')).data.projects, search = document.getElementById('search');
    const paint = () => {
        const q = search.value.toLowerCase();
        el.innerHTML = list.filter((p) => `${p.name} ${p.code}`.toLowerCase().includes(q)).map((p) => `<a class="card" href="/mobile/projects/${p.id}">
            <div class="row"><div class="grow"><div style="font-size:18px">${esc(p.name)}</div><div class="soft">${esc(p.place ?? p.code ?? '')}</div></div><span class="tag ${p.late ? 'late' : ''}">${esc(p.status_label)}</span></div>
            <div class="row" style="margin-top:12px"><div class="grow">${bars(p.progress, { bad: p.late })}</div><span>${p.progress}%</span></div></a>`).join('') || '<div class="empty">No projects found.</div>';
    };
    search.oninput = paint; paint();
}));
</script>
@endpush
