@extends('mobile.layout', ['active' => 'home'])
@section('title', 'Materials')
@section('content')
    <div id="view"><div class="empty">Loading…</div></div>
    <dialog class="sheet" id="sheet">
        <form id="form"><h2 style="margin-top:0" id="what"></h2>
            <label for="project">For project</label><select class="input" id="project" required></select>
            <div class="two"><div><label for="quantity">Quantity</label><input class="input" id="quantity" type="number" inputmode="numeric" min="1" step="1" required></div><div><label for="date">Needed by</label><input class="input" id="date" type="date"></div></div>
            <label for="purpose">What is it for?</label><input class="input" id="purpose" maxlength="255" placeholder="e.g. Slab, Block B" required>
            <button class="btn go" style="margin-top:20px">Send request</button><button type="button" class="btn" id="close" style="margin-top:10px">Cancel</button></form>
    </dialog>
@endsection
@push('scripts')
<script>
Field.start(() => {
    const { esc } = Field, $ = (id) => document.getElementById(id), sheet = $('sheet');
    let items = [], item = null;
    Field.load('view', async (el) => {
        const [m, h] = [(await Field.get('/field/materials')).data, (await Field.get('/field/home')).data];
        items = m.items;
        el.innerHTML = `<div class="two"><div class="card"><div class="soft">Total items</div><div class="big">${m.total_items}</div></div><div class="card"><div class="soft">${m.total_value ? 'Total value' : 'Low on stock'}</div><div class="big" style="font-size:18px;overflow-wrap:anywhere">${esc(m.total_value ?? m.low_stock)}</div></div></div>
            <h2>Inventory list</h2>${items.map((i) => {
                const full = Math.max(i.in_stock, i.reorder_level * 2, 1);
                return `<div class="card"><div class="row"><span class="grow" style="font-size:17px">${esc(i.name)}<br><span class="soft">${esc(i.supplier ?? '')}</span></span><span class="${i.low ? 'late' : 'ok'}">${i.low ? 'Low stock' : 'In stock'}</span></div>
                <div class="row soft" style="margin:10px 0 6px"><span>${i.in_stock} ${esc(i.unit)}${i.reserved ? `, ${i.reserved} reserved` : ''}</span><span>${i.unit_cost ? `${esc(i.unit_cost)} each` : ''}</span></div>${Field.bars(i.in_stock / full * 100, { bad: i.low, label: `${i.in_stock} in stock` })}
                ${h.can.request_material ? `<button class="btn outline" data-id="${i.id}" style="margin-top:12px">Request more</button>` : ''}</div>`;
            }).join('') || '<div class="empty">No materials in stock lists yet.</div>'}`;
        if (h.can.request_material) await Field.projects($('project'));
    });
    $('view').onclick = (e) => { item = items.find((i) => i.id === Number(e.target.dataset.id)); if (item) { $('what').textContent = `Request ${item.name}`; sheet.showModal(); } };
    $('close').onclick = () => sheet.close();
    $('form').onsubmit = async (e) => {
        e.preventDefault();
        const b = e.target.querySelector('.go'); b.disabled = true;
        try {
            const r = await Field.send('/field/requisitions', { project_id: $('project').value, product_id: item.id, quantity: $('quantity').value, purpose: $('purpose').value, required_date: $('date').value }, { label: `Request for ${item.name}` });
            sheet.close(); $('quantity').value = $('purpose').value = $('date').value = '';
            Field.toast(r.sent ? r.body.message + '.' : 'No connection: kept on this phone.');
        } catch (err) { sheet.close(); Field.toast(err.message, true); }
        b.disabled = false;
    };
});
</script>
@endpush
