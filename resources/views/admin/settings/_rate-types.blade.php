{{-- Settings → Leads → Rate types: the discounts a proposal is offered at (Public rate, Corporate rate −15%…).
     Lives in the Leads pane, which sits inside the settings form, so it has no <form> and its fields have no name: every change is
     sent on its own (AJAX, App\Http\Controllers\Admin\RateTypeController) and never marks the settings form as changed.
     Shown only to users with the "Manage rate types" extra. --}}
@php
    $rtRows = \App\Models\RateType::ordered();
    $rtOrgs = \App\Models\Lead::ORGANIZATION_TYPES;
    $rtPct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp

<style>
    #rateTypes .rt-head, #rateTypes .rt-row { display:grid; grid-template-columns:minmax(150px,1.4fr) 110px minmax(190px,1.6fr) 44px; gap:10px; align-items:center; }
    #rateTypes .rt-head { font-size:.7rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--ink3); padding:0 2px 6px; }
    #rateTypes .rt-row { padding:6px 0; border-top:1px solid var(--line, #E5E7EB); }
    #rateTypes .rt-row.saved { background:#F0FBF4; }
    #rateTypes .rt-add { display:grid; grid-template-columns:minmax(150px,1.4fr) 110px auto; gap:10px; align-items:center; margin-top:12px; padding-top:12px; border-top:1px dashed #B8C0CA; }
    #rateTypes .rt-pct { position:relative; }
    #rateTypes .rt-pct input { padding-right:26px; }
    #rateTypes .rt-pct::after { content:'%'; position:absolute; right:10px; top:50%; transform:translateY(-50%); color:var(--ink3); font-size:.84rem; pointer-events:none; }
    #rateTypes .rt-sug { width:100%; text-align:left; display:flex; justify-content:space-between; align-items:center; gap:8px; font-weight:400; }
    #rateTypes .rt-sug span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    #rateTypes .dropdown-menu { max-height:280px; overflow:auto; padding:8px 4px; min-width:230px; }
    #rateTypes .dropdown-menu label { display:flex; align-items:center; gap:8px; padding:4px 12px; font-size:.84rem; cursor:pointer; margin:0; }
    @media (max-width:760px) {
        #rateTypes .rt-head { display:none; }
        #rateTypes .rt-row, #rateTypes .rt-add { grid-template-columns:1fr 100px; }
    }
</style>

<div class="st-card" id="rateTypes" data-store="{{ route('admin.settings.rate-types.store') }}" data-base="{{ url('admin/settings/rate-types') }}">
    <div class="st-ch"><h3>Rate types</h3><span class="sub">Saved as soon as you change it</span></div>
    <div class="st-cb">
        <p class="st-desc">The discounts a proposal can be offered at, such as the public rate or a corporate rate. Choose one when you generate a proforma and its discount becomes that percentage of the lines; the Proposal tab of a lead then records which rate went to the client. “Suggested for” picks the rate by itself for leads of those organization types. Changing or deleting a rate type never changes a proforma or proposal that already used it.</p>

        <div class="rt-head"><span>Name</span><span>Discount</span><span>Suggested for</span><span></span></div>
        <div id="rtList">
            @foreach($rtRows as $r)
                <div class="rt-row" data-id="{{ $r->id }}">
                    <input type="text" class="form-control" data-f="name" maxlength="80" value="{{ $r->name }}" aria-label="Name of the rate type">
                    <div class="rt-pct"><input type="number" class="form-control" data-f="pct" min="0" max="100" step="0.01" value="{{ $rtPct($r->discount_percent) }}" aria-label="Discount in percent"></div>
                    <div class="dropdown">
                        <button type="button" class="st-btn sm rt-sug" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Organization types this rate is suggested for"><span data-sum></span><i class="bi bi-chevron-down"></i></button>
                        <div class="dropdown-menu">
                            @foreach($rtOrgs as $k => $label)<label><input type="checkbox" class="form-check-input m-0" value="{{ $k }}" @checked(in_array($k, $r->suggested_for ?? [], true))>{{ $label }}</label>@endforeach
                        </div>
                    </div>
                    <button type="button" class="st-btn icon danger sm" data-del title="Delete" aria-label="Delete {{ $r->name }}"><i class="bi bi-trash"></i></button>
                </div>
            @endforeach
        </div>

        <div class="rt-add">
            <input type="text" class="form-control" id="rtNewName" maxlength="80" placeholder="New rate type, e.g. Tour operator rate" aria-label="Name of the new rate type">
            <div class="rt-pct"><input type="number" class="form-control" id="rtNewPct" min="0" max="100" step="0.01" placeholder="0" aria-label="Discount in percent of the new rate type"></div>
            <button type="button" class="st-btn gold" id="rtAdd"><i class="bi bi-plus-lg"></i> Add rate type</button>
        </div>
        <div id="rtErr" hidden></div>{{-- gets the st-err look only when it has something to say: the Settings page marks any section that already contains an .st-err --}}
    </div>
</div>

<template id="rtTpl">
    <div class="rt-row" data-id="">
        <input type="text" class="form-control" data-f="name" maxlength="80" aria-label="Name of the rate type">
        <div class="rt-pct"><input type="number" class="form-control" data-f="pct" min="0" max="100" step="0.01" aria-label="Discount in percent"></div>
        <div class="dropdown">
            <button type="button" class="st-btn sm rt-sug" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Organization types this rate is suggested for"><span data-sum></span><i class="bi bi-chevron-down"></i></button>
            <div class="dropdown-menu">
                @foreach($rtOrgs as $k => $label)<label><input type="checkbox" class="form-check-input m-0" value="{{ $k }}">{{ $label }}</label>@endforeach
            </div>
        </div>
        <button type="button" class="st-btn icon danger sm" data-del title="Delete" aria-label="Delete this rate type"><i class="bi bi-trash"></i></button>
    </div>
</template>

<script>
(function () {
    var card = document.getElementById('rateTypes');
    if (!card) return;
    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var list = document.getElementById('rtList'), err = document.getElementById('rtErr');
    var orgs = @json($rtOrgs);

    // Typing here must not mark the settings form as changed: nothing in this card is part of it.
    ['input', 'change'].forEach(function (ev) { card.addEventListener(ev, function (e) { e.stopPropagation(); }); });
    card.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); e.target.blur(); if (e.target.id === 'rtNewName' || e.target.id === 'rtNewPct') add(); } });

    function api(method, url, body) {
        return fetch(url, { method: method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: body === undefined ? undefined : JSON.stringify(body) })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); });
    }
    function problem(res) {
        var m = (res.j && res.j.errors) ? Object.keys(res.j.errors).map(function (k) { return res.j.errors[k][0]; })[0] : (res.j && res.j.message) || 'It could not be saved.';
        err.textContent = m; err.className = 'st-err'; err.hidden = false;
    }
    function summary(row) {
        var on = Array.prototype.filter.call(row.querySelectorAll('.dropdown-menu input:checked'), function (c) { return c; }).map(function (c) { return orgs[c.value]; });
        row.querySelector('[data-sum]').textContent = on.length ? (on.length > 2 ? on.slice(0, 2).join(', ') + ' +' + (on.length - 2) : on.join(', ')) : 'Nobody in particular';
    }
    function payload(row) {
        return {
            name: row.querySelector('[data-f=name]').value,
            discount_percent: row.querySelector('[data-f=pct]').value === '' ? 0 : row.querySelector('[data-f=pct]').value,
            suggested_for: Array.prototype.map.call(row.querySelectorAll('.dropdown-menu input:checked'), function (c) { return c.value; }),
        };
    }
    function flash(row) { row.classList.add('saved'); setTimeout(function () { row.classList.remove('saved'); }, 1200); }
    function save(row) {
        err.hidden = true;
        api('PATCH', card.dataset.base + '/' + row.dataset.id, payload(row)).then(function (res) { if (res.ok) flash(row); else problem(res); });
    }

    list.addEventListener('change', function (e) { var row = e.target.closest('.rt-row'); if (!row) return; summary(row); save(row); });
    list.addEventListener('click', function (e) {
        var b = e.target.closest('[data-del]');
        if (!b) return;
        var row = b.closest('.rt-row'), name = row.querySelector('[data-f=name]').value;
        var go = function () { api('DELETE', card.dataset.base + '/' + row.dataset.id).then(function (res) { if (res.ok) row.remove(); else problem(res); }); };
        var msg = 'Delete the rate type “' + name + '”? Proformas and proposals that used it keep their own copy of it.';
        if (window.appConfirm) appConfirm(msg).then(function (yes) { if (yes) go(); });
        else if (window.confirm(msg)) go();
    });
    Array.prototype.forEach.call(list.querySelectorAll('.rt-row'), summary);

    function add() {
        var name = document.getElementById('rtNewName'), pct = document.getElementById('rtNewPct');
        err.hidden = true;
        api('POST', card.dataset.store, { name: name.value, discount_percent: pct.value === '' ? 0 : pct.value, suggested_for: [] }).then(function (res) {
            if (!res.ok) return problem(res);
            var row = document.getElementById('rtTpl').content.firstElementChild.cloneNode(true);
            row.dataset.id = res.j.row.id;
            row.querySelector('[data-f=name]').value = res.j.row.name;
            row.querySelector('[data-f=pct]').value = res.j.row.percent;
            summary(row);
            list.appendChild(row);
            name.value = ''; pct.value = '';
            flash(row);
        });
    }
    document.getElementById('rtAdd').addEventListener('click', add);
})();
</script>
