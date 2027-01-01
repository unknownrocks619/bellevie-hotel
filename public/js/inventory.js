/*
 * Inventory line editor (no build step, plain JS).
 *
 * ivLines.init(table) wires a <table class="iv-lines" data-items='[...]' data-mode="issue|purchase|wastage|...">:
 *   - "Add item" (button[data-add-line]) clones the <template> row and renumbers names lines[n][...]
 *   - picking an item fills its unit <select> from the item's unit choices (base / count / purchase)
 *   - each change recomputes the base quantity, the amount (qty × price) and the total in [data-total]
 *   - when data-available is set on the item (stock at the From location), a red "only X available" note shows
 *   - the remove button (button[data-remove-line]) drops the row
 *
 * Items JSON (per item): {id, name, units: {key: {label, factor}}, available: base qty|null, price: per purchase unit|null}
 * With data-narrow-by-department the item search asks only for the items of the line's department, and a new line
 * starts with the department of the line above.
 *
 * data-items holds only the items already on the lines. With data-search-url the item box is a Select2 search that
 * asks the server (ItemSearchController: ?q, ?page, ?location = data-location) and adds each result to the item map.
 */
(function () {
    'use strict';

    function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function fmt(n, d) {
        return n.toLocaleString('en-IN', { minimumFractionDigits: d === undefined ? 2 : d, maximumFractionDigits: d === undefined ? 2 : d });
    }
    function fmtQty(n) { return n.toLocaleString('en-IN', { maximumFractionDigits: 3 }); }

    function Lines(table) {
        this.table = table;
        this.body = table.querySelector('tbody');
        this.tpl = table.parentNode.querySelector('template[data-line-template]') || document.querySelector('template[data-line-template]');
        this.items = {};
        var list = JSON.parse(table.getAttribute('data-items') || '[]');
        for (var i = 0; i < list.length; i++) { this.items[list[i].id] = list[i]; }
        this.counter = this.body.querySelectorAll('tr[data-line]').length;
        this.totalEl = document.querySelector(table.getAttribute('data-total') || '[data-lines-total]');
        this.bind();
        var rows = this.body.querySelectorAll('tr[data-line]');
        for (var r = 0; r < rows.length; r++) { this.search(rows[r]); this.refreshUnits(rows[r], true); this.recalc(rows[r]); }
        this.total();
    }

    Lines.prototype.bind = function () {
        var self = this;
        var add = document.querySelectorAll('[data-add-line]');
        for (var i = 0; i < add.length; i++) {
            add[i].addEventListener('click', function (e) { e.preventDefault(); self.add(); });
        }
        this.body.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-remove-line]');
            if (btn) { e.preventDefault(); btn.closest('tr').remove(); self.total(); }
        });
        this.body.addEventListener('change', function (e) {
            var row = e.target.closest('tr[data-line]');
            if (!row) { return; }
            if (e.target.matches('[data-item]')) { self.refreshUnits(row, false); }
            self.recalc(row); self.total();
        });
        this.body.addEventListener('input', function (e) {
            var row = e.target.closest('tr[data-line]');
            if (row) { self.recalc(row); self.total(); }
        });
        // Fired on the table when something outside the rows changes the maths (e.g. prices include VAT).
        this.table.addEventListener('iv:recalc', function () {
            self.body.querySelectorAll('tr[data-line]').forEach(function (r) { self.recalc(r); });
            self.total();
        });
    };

    Lines.prototype.add = function () {
        if (!this.tpl) { return; }
        var html = this.tpl.innerHTML.replace(/__N__/g, 'n' + (this.counter++));
        var holder = document.createElement('tbody');
        holder.innerHTML = html.trim();
        var row = holder.firstElementChild;
        var before = this.department(this.body.querySelector('tr[data-line]:last-of-type'));
        this.body.appendChild(row);
        if (before && before.value) { this.department(row).value = before.value; }
        var sel = row.querySelector('[data-item]');
        if (this.search(row)) { window.jQuery(sel).select2('open'); } else if (sel) { sel.focus(); }
    };

    /** The row's "For department" box, where it narrows the item search. */
    Lines.prototype.department = function (row) {
        return row && this.table.hasAttribute('data-narrow-by-department') ? row.querySelector('[data-department]') : null;
    };

    /** Turn the row's item <select> into a server-side search (Select2). False when Select2 isn't available. */
    Lines.prototype.search = function (row) {
        var self = this, sel = row.querySelector('[data-item]'), url = this.table.getAttribute('data-search-url');
        var $ = window.jQuery;
        if (!sel || !url || !$ || !$.fn || !$.fn.select2) { return false; }
        $(sel).select2({
            width: '100%',
            placeholder: sel.getAttribute('data-placeholder') || 'Search item…',
            dropdownCssClass: 'iv-s2-drop',
            selectionCssClass: 'iv-s2',
            language: {
                noResults: function () {
                    var d = self.department(row);
                    if (!d || !d.value) { return 'No results found'; }
                    var store = d.options[0] && d.options[0].value === '';
                    return 'Nothing set up for ' + d.options[d.selectedIndex].text + ' matches. Departments are ticked on each item'
                        + (store ? ', or choose Store to see every item.' : '.');
                }
            },
            ajax: {
                url: url, dataType: 'json', delay: 250,
                data: function (p) {
                    var d = self.department(row);
                    return { q: p.term || '', page: p.page || 1, location: self.table.getAttribute('data-location') || undefined,
                        department: (d && d.value) || undefined };
                },
                processResults: function (data) {
                    (data.results || []).forEach(function (it) { self.items[it.id] = it; });
                    return {
                        results: (data.results || []).map(function (it) { return { id: it.id, text: it.name, item: it }; }),
                        pagination: { more: !!data.more }
                    };
                }
            },
            templateResult: function (r) {
                if (!r.item) { return r.text; }
                var el = document.createElement('div'), name = document.createElement('div'), meta = document.createElement('div');
                name.className = 'iv-s2-name'; name.textContent = r.item.name;
                meta.className = 'iv-s2-meta';
                var bits = [r.item.category, r.item.sku].filter(Boolean);
                if (r.item.available !== null && r.item.available !== undefined) { bits.push(fmtQty(r.item.available) + ' ' + r.item.units.base.label + ' here'); }
                meta.textContent = bits.join(' · ');
                el.appendChild(name); if (bits.length) { el.appendChild(meta); }
                return el;
            }
        });
        // Select2 fires jQuery events only: pass the choice on as a native change for the editor's listeners.
        $(sel).on('select2:select', function () { sel.dispatchEvent(new Event('change', { bubbles: true })); });
        return true;
    };

    // With jQuery 3.6+ Select2 opens without focusing its search box, so typing goes nowhere.
    if (window.jQuery) {
        window.jQuery(document).on('select2:open', function () {
            setTimeout(function () {
                var box = document.querySelector('.select2-container--open .select2-search__field');
                if (box) { box.focus(); }
            }, 0);
        });
    }

    /** Searchable supplier box; with data-add-url, a name that isn't in the list can be added on the spot. */
    function supplierPicker(sel) {
        var $ = window.jQuery, url = sel.getAttribute('data-add-url');
        if (!$ || !$.fn || !$.fn.select2) { return; }
        function norm(s) { return String(s || '').trim().replace(/\s+/g, ' ').toLowerCase(); }
        var last = sel.value;
        $(sel).select2({
            width: '100%',
            placeholder: 'Search supplier…',
            dropdownCssClass: 'iv-s2-drop',
            selectionCssClass: 'iv-s2',
            tags: !!url,
            createTag: function (p) {
                var term = String(p.term || '').trim().replace(/\s+/g, ' ');
                var taken = Array.prototype.some.call(sel.options, function (o) { return norm(o.text) === norm(term); });
                return term && !taken ? { id: '__new__', text: term, isNew: true } : null;
            },
            insertTag: function (data, tag) { data.push(tag); },
            templateResult: function (r) {
                if (!r.isNew) { return r.text; }
                var el = document.createElement('div');
                el.textContent = '+ Add “' + r.text + '” as a new supplier';
                el.style.fontWeight = '600';
                return el;
            }
        });
        function pick(value) {
            sel.value = value;
            $(sel).trigger('change.select2');
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
        $(sel).on('select2:select', function (e) {
            var data = e.params.data;
            if (data.id !== '__new__') { last = sel.value; sel.dispatchEvent(new Event('change', { bubbles: true })); return; }
            $(sel).find('option[value="__new__"]').remove();
            pick(last);
            var token = document.querySelector('meta[name="csrf-token"]');
            fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' },
                body: JSON.stringify({ name: data.text })
            }).then(function (res) {
                return res.json().then(function (j) { if (!res.ok) { throw new Error(j.message || 'Could not add the supplier.'); } return j; });
            }).then(function (s) {
                if (!sel.querySelector('option[value="' + s.id + '"]')) {
                    var o = new Option(s.name, s.id);
                    o.setAttribute('data-currency', s.currency);
                    sel.appendChild(o);
                }
                last = String(s.id);
                pick(last);
            }).catch(function (err) {
                var msg = err.message || 'Could not add the supplier.';
                if (window.appAlert) { window.appAlert(msg); } else { window.alert(msg); }
            });
        });
    }

    /** Fill the unit <select> for the chosen item; keep the current choice when it still exists. */
    Lines.prototype.refreshUnits = function (row, keep) {
        var item = this.items[(row.querySelector('[data-item]') || {}).value];
        var unit = row.querySelector('[data-unit]');
        if (!unit || !item) { return; }
        var current = unit.value || unit.getAttribute('data-value');
        var preferred = this.table.getAttribute('data-unit') || 'count';
        unit.innerHTML = '';
        Object.keys(item.units).forEach(function (k) {
            var o = document.createElement('option');
            o.value = k; o.textContent = item.units[k].label;
            unit.appendChild(o);
        });
        if (keep && current && item.units[current]) { unit.value = current; }
        else if (item.units[preferred]) { unit.value = preferred; }
        var price = row.querySelector('[data-price]');
        var tbl = row.closest('table');
        var foreign = tbl && tbl.dataset.home && tbl.dataset.currency && tbl.dataset.currency !== tbl.dataset.home;
        if (price && !keep && !price.value && item.price && !foreign) { // last cost is in the hotel currency
            var f = item.units[unit.value] ? item.units[unit.value].factor : 1;
            price.value = (item.price / (item.units.purchase ? item.units.purchase.factor : 1) * f).toFixed(2);
        }
    };

    Lines.prototype.recalc = function (row) {
        var item = this.items[(row.querySelector('[data-item]') || {}).value];
        var qtyEl = row.querySelector('[data-qty]');
        var unitEl = row.querySelector('[data-unit]');
        var priceEl = row.querySelector('[data-price]');
        var baseEl = row.querySelector('[data-base]');
        var amountEl = row.querySelector('[data-amount]');
        var warnEl = row.querySelector('[data-warn]');
        // Purchase orders: machine details under an item Engineering keeps a warranty record for.
        var recordEl = row.querySelector('[data-record-fields]');
        if (recordEl) { recordEl.hidden = !(item && item.keeps_record); }
        if (!item || !qtyEl) { if (baseEl) { baseEl.textContent = ''; } return; }
        var factor = item.units[unitEl ? unitEl.value : 'base'] ? item.units[unitEl.value].factor : 1;
        var base = num(qtyEl.value) * factor;
        if (baseEl) { baseEl.textContent = base ? '= ' + fmtQty(base) + ' ' + item.units.base.label : ''; }
        var gross = priceEl ? num(qtyEl.value) * num(priceEl.value) : (item.cost ? base * item.cost : 0);
        // Purchase orders: discount % and tax per line; the amount shown is the line total with tax.
        var discEl = row.querySelector('[data-disc]');
        var taxEl = row.querySelector('[data-tax]');
        var disc = discEl ? Math.round(gross * Math.min(100, num(discEl.value))) / 100 : 0;
        // data-tax-inclusive="1": the price already holds the VAT, so it is taken out rather than added.
        var inclusive = this.table.getAttribute('data-tax-inclusive') === '1';
        var rate = taxEl ? num(taxEl.value) : 0;
        var tax = inclusive
            ? Math.round(((gross - disc) - (gross - disc) / (1 + rate / 100)) * 100) / 100
            : Math.round((gross - disc) * rate) / 100;
        var amount = inclusive ? gross - disc : gross - disc + tax;
        row.setAttribute('data-gross', gross);
        row.setAttribute('data-disc-value', disc);
        row.setAttribute('data-tax-value', tax);
        row.setAttribute('data-value', amount);
        if (amountEl) {
            amountEl.textContent = amount ? fmt(amount) : '';
            if (amount && (disc || tax)) {
                var note = document.createElement('div');
                note.className = 'muted';
                note.textContent = (disc ? '−' + fmt(disc) + ' disc.' : '') + (disc && tax ? ' · ' : '')
                    + (tax ? (inclusive ? 'incl. ' + fmt(tax) + ' ' + (window.ivTaxLabel || 'VAT') : '+' + fmt(tax) + ' tax') : '');
                amountEl.appendChild(note);
            }
        }
        if (warnEl) {
            var avail = item.available;
            warnEl.textContent = (avail !== null && avail !== undefined && base > avail + 0.0005)
                ? 'Only ' + fmtQty(avail) + ' ' + item.units.base.label + ' available' : '';
        }
    };

    Lines.prototype.total = function () {
        if (!this.totalEl) { return; }
        var sum = 0;
        var rows = this.body.querySelectorAll('tr[data-line]');
        for (var i = 0; i < rows.length; i++) { sum += num(rows[i].getAttribute('data-value')); }
        this.totalEl.textContent = fmt(sum);
        var box = document.querySelector(this.table.getAttribute('data-breakdown') || '[data-no-breakdown]');
        if (box) {
            var self = this;
            ['gross', 'disc', 'tax'].forEach(function (k) {
                var t = 0;
                var attr = k === 'gross' ? 'data-gross' : (k === 'disc' ? 'data-disc-value' : 'data-tax-value');
                self.body.querySelectorAll('tr[data-line]').forEach(function (r) { t += num(r.getAttribute(attr)); });
                var el = box.querySelector('[data-sum="' + k + '"]');
                if (el) { el.textContent = (k === 'disc' && t ? '−' : '') + fmt(t); }
            });
        }
    };

    /**
     * Bar closing sheet: recompute sold, counted, expected and variance live for every row
     * (same formulas as App\Services\Inventory\BarMath). Rows carry data-* numbers from the server.
     */
    function barSheet(table) {
        function row(tr) {
            var d = tr.dataset;
            var v = function (name) { var el = tr.querySelector('[name$="[' + name + ']"]'); return el && el.value !== '' ? num(el.value) : null; };
            var small = v('sold_small') || 0, large = v('sold_large') || 0, comp = v('comp_qty') || 0;
            var full = v('full_bottles'), open = v('open_ml'), weight = v('open_weight_g');
            var bottle = num(d.bottle), factor = num(d.factor) || 1;
            var sold = d.peg === '1' ? small * num(d.pegSmall) + large * num(d.pegLarge) : large * factor;
            var counted = null;
            if (full !== null || open !== null || weight !== null) {
                if (bottle > 0) {
                    var openMl = open || 0;
                    if (weight !== null && num(d.full) > num(d.empty)) {
                        openMl = Math.max(0, Math.min(bottle, (weight - num(d.empty)) / (num(d.full) - num(d.empty)) * bottle));
                    }
                    counted = (full || 0) * bottle + openMl;
                } else {
                    counted = (full || 0) * factor;
                }
            }
            var expected = num(d.balance) - sold - comp;
            var out = function (k, t) { var el = tr.querySelector('[data-out="' + k + '"]'); if (el) { el.textContent = t; } };
            out('sold', sold ? fmtQty(sold) : '');
            out('expected', fmtQty(expected));
            if (counted === null) { out('variance', ''); tr.classList.remove('red', 'amber'); return; }
            var variance = counted - expected;
            var allowance = sold * num(d.spill) / 100;
            out('variance', (variance > 0 ? '+' : '') + fmtQty(Math.round(variance * 10) / 10));
            var red = variance < 0 && Math.abs(variance) > Math.max(2 * allowance, 5);
            tr.classList.toggle('red', red);
            tr.classList.toggle('amber', !red && variance < -0.5);
            var note = tr.querySelector('[name$="[note]"]');
            if (note) { note.required = red; note.placeholder = red ? 'Required: explain the shortage' : 'Note'; }
        }
        var rows = table.querySelectorAll('tbody tr[data-bar]');
        for (var i = 0; i < rows.length; i++) { row(rows[i]); }
        table.addEventListener('input', function (e) { var tr = e.target.closest('tr[data-bar]'); if (tr) { row(tr); } });
    }


    /* ---------- Report charts ----------
     * <canvas data-iv-chart='{"type":"bar|line","horizontal":false,"stacked":false,"unit":"money","symbol":"$",
     *   "labels":[...],"series":[{"label":"…","data":[…],"color":"#…","colors":[per-bar colours]}]}'>
     * Recessive grid, one value axis, 4px rounded data ends, hover tooltips, legend only for 2+ series.
     */
    var C = { ink: '#191919', muted: '#666666', grid: '#e7e7e7', axis: '#c2c2c2', surface: '#ffffff' };

    function chartFmt(v, spec, compact) {
        if (v === null || v === undefined || isNaN(v)) { return '—'; }
        var n = Number(v);
        var s = compact && Math.abs(n) >= 1000
            ? (Math.abs(n) >= 100000 ? (n / 100000).toFixed(1).replace(/\.0$/, '') + 'L' : (n / 1000).toFixed(1).replace(/\.0$/, '') + 'k')
            : n.toLocaleString(undefined, { maximumFractionDigits: spec.decimals === undefined ? 0 : spec.decimals });
        if (spec.unit === 'money') { var c = spec.symbol || ''; return n < 0 ? '−' + c + s.replace('-', '') : c + s; }
        return spec.unit ? s + ' ' + spec.unit : s;
    }

    function chart(el) {
        if (typeof Chart === 'undefined') { return; }
        var spec = JSON.parse(el.getAttribute('data-iv-chart'));
        var isBar = spec.type !== 'line';
        var horizontal = !!spec.horizontal;

        // Stacked bars: round only the outermost segment of each bar.
        function radius(ctx) {
            if (!spec.stacked) { return 4; }
            var sets = ctx.chart.data.datasets, top = -1;
            for (var i = 0; i < sets.length; i++) {
                if (ctx.chart.isDatasetVisible(i) && Number(sets[i].data[ctx.dataIndex]) > 0) { top = i; }
            }
            if (ctx.datasetIndex !== top) { return 0; }
            return horizontal ? { topRight: 4, bottomRight: 4 } : { topLeft: 4, topRight: 4 };
        }

        var datasets = spec.series.map(function (s) {
            var d = { label: s.label, data: s.data };
            if (isBar) {
                d.backgroundColor = s.colors || s.color;
                d.borderColor = C.surface;
                d.borderWidth = spec.stacked ? (horizontal ? { right: 2 } : { top: 2 }) : 0;
                d.borderRadius = radius;
                d.borderSkipped = 'start';
                d.maxBarThickness = horizontal ? 18 : 32;
            } else {
                d.borderColor = s.color;
                d.backgroundColor = s.color;
                d.borderWidth = 2;
                d.pointRadius = 0;
                d.pointHoverRadius = 5;
                d.pointHoverBorderColor = C.surface;
                d.pointHoverBorderWidth = 2;
                d.tension = 0;
            }
            return d;
        });

        var valueAxis = {
            stacked: !!spec.stacked, beginAtZero: isBar,
            grid: { color: C.grid, lineWidth: 1, drawTicks: false },
            border: { display: false },
            ticks: { color: C.muted, padding: 6, maxTicksLimit: 6, callback: function (v) { return chartFmt(v, spec, true); } }
        };
        var categoryAxis = {
            stacked: !!spec.stacked,
            grid: { display: false },
            border: { color: C.axis },
            ticks: { color: C.muted, autoSkip: true, maxRotation: 0, autoSkipPadding: 12 }
        };

        new Chart(el, {
            type: isBar ? 'bar' : 'line',
            data: { labels: spec.labels, datasets: datasets },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', intersect: false, axis: horizontal ? 'y' : 'x' },
                plugins: {
                    legend: {
                        display: spec.series.length > 1, position: 'bottom', align: 'start',
                        labels: { color: C.muted, boxWidth: 10, boxHeight: 10, padding: 14 }
                    },
                    tooltip: {
                        backgroundColor: C.surface, titleColor: C.ink, bodyColor: C.ink, borderColor: C.axis, borderWidth: 1,
                        padding: 10, boxWidth: 10, boxHeight: 10, usePointStyle: false,
                        filter: function (item) { return item.raw !== null && Number(item.raw) !== 0 || spec.series.length === 1; },
                        callbacks: {
                            label: function (ctx) { return ' ' + (spec.series.length > 1 ? ctx.dataset.label + ': ' : '') + chartFmt(ctx.raw, spec); },
                            footer: function (items) {
                                if (!spec.stacked || items.length < 2) { return ''; }
                                var t = 0; items.forEach(function (i) { t += Number(i.raw) || 0; });
                                return 'Total: ' + chartFmt(t, spec);
                            }
                        },
                        footerColor: C.ink
                    }
                },
                scales: horizontal ? { x: valueAxis, y: categoryAxis } : { x: categoryAxis, y: valueAxis }
            }
        });
    }

    window.ivChart = { init: chart };

    window.ivLines = { init: function (table) { return new Lines(table); } };
    window.ivBarSheet = { init: barSheet };

    document.addEventListener('DOMContentLoaded', function () {
        var t = document.querySelectorAll('table.iv-lines[data-items]');
        for (var i = 0; i < t.length; i++) { window.ivLines.init(t[i]); }
        var b = document.querySelectorAll('table[data-bar-sheet]');
        for (var j = 0; j < b.length; j++) { barSheet(b[j]); }
        document.querySelectorAll('canvas[data-iv-chart]').forEach(chart);
        // "Prices include VAT" on a purchase order: recompute every line the other way.
        document.querySelectorAll('[data-vat-mode]').forEach(function (sel) {
            sel.addEventListener('change', function () {
                sel.form.querySelectorAll('table.iv-lines').forEach(function (t) {
                    t.setAttribute('data-tax-inclusive', sel.value === '1' ? '1' : '0');
                    t.dispatchEvent(new Event('iv:recalc'));
                });
                sel.form.querySelectorAll('[data-tax-heading]').forEach(function (el) { el.textContent = sel.value === '1' ? (window.ivTaxLabel || 'VAT') + ' included' : 'Tax'; });
            });
        });

        document.querySelectorAll('select[data-supplier-picker]').forEach(supplierPicker);

        // Supplier pickers: prices follow the supplier's currency
        document.querySelectorAll('select[name="supplier_id"]').forEach(function (sel) {
            function apply() {
                var opt = sel.options[sel.selectedIndex];
                var code = opt && opt.getAttribute('data-currency');
                if (!code || !sel.form) { return; }
                sel.form.querySelectorAll('[data-currency-label]').forEach(function (el) { el.textContent = code; });
                sel.form.querySelectorAll('table.iv-lines').forEach(function (t) { t.dataset.currency = code; });
            }
            sel.addEventListener('change', apply);
            apply();
        });
        // Selects / checkboxes with data-autosubmit submit their filter form
        document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
            el.addEventListener('change', function () {
                if (el.form) { el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit(); }
            });
        });
    });
})();
