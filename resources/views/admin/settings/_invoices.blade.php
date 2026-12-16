{{-- Settings → Invoices: how invoice numbers are written and counted (App\Support\InvoiceNumbering). --}}
@php
    use App\Support\InvoiceNumbering;
    $inv = InvoiceNumbering::config();
    $year = (int) now()->year;
    $v = fn (string $key, $saved) => old('invoice_' . $key, $saved);
    $withYear = old('invoice_settings_present') ? (bool) old('invoice_include_year') : $inv['include_year'];
    $state = [
        'year' => $year, 'usedYear' => InvoiceNumbering::used($year), 'usedEver' => InvoiceNumbering::used(null),
        'savedLast' => $inv['last'], 'savedLastYear' => $inv['last_year'],
        'formats' => InvoiceNumbering::FORMATS, 'withoutYear' => InvoiceNumbering::WITHOUT_YEAR,
    ];
@endphp
<input type="hidden" name="invoice_settings_present" value="1">
<h6 class="mb-1">Invoice numbers</h6>
<p class="text-muted small mb-3">One series for every invoice: bookings, leads, daily-sheet guests and companies. A number is never used twice in a year, and a deleted invoice keeps its number. Invoices already issued don't change. Proformas and Normalisée numbers are not affected.</p>

<div id="invNumbering" data-state='@json($state)' style="max-width:760px;">
    <div class="row">
        <div class="col-md-4 mb-3">
            <label class="form-label">Prefix</label>
            <input type="text" name="invoice_prefix" class="form-control @error('invoice_prefix') is-invalid @enderror" value="{{ $v('prefix', $inv['prefix']) }}" maxlength="12" required>
            @error('invoice_prefix')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-8 mb-3">
            <label class="form-label">Numbering</label>
            <select name="invoice_numbering" class="form-select">
                @foreach(InvoiceNumbering::MODES as $key => $label)<option value="{{ $key }}" @selected($v('numbering', $inv['numbering']) === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
    </div>

    <div class="form-check form-switch mb-2">
        <input class="form-check-input" type="checkbox" name="invoice_include_year" value="1" id="invoice_include_year" @checked($withYear)>
        <label class="form-check-label" for="invoice_include_year">Include the year in the number</label>
    </div>
    <div class="row">
        <div class="col-md-8 mb-3" id="invFormatBox">
            <label class="form-label">Format</label>
            <select name="invoice_format" class="form-select @error('invoice_format') is-invalid @enderror">
                @foreach(InvoiceNumbering::FORMATS as $key => $template)<option value="{{ $key }}" data-template="{{ $template }}" @selected($v('format', $inv['format']) === $key)>{{ InvoiceNumbering::format(36, $year, ['include_year' => true, 'format' => $key] + $inv) }}</option>@endforeach
            </select>
            @error('invoice_format')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4 mb-3">
            <label class="form-label">Digits in the number</label>
            <select name="invoice_digits" class="form-select">
                @foreach(InvoiceNumbering::DIGITS as $d)<option value="{{ $d }}" @selected((int) $v('digits', $inv['digits']) === $d)>{{ str_pad('36', $d, '0', STR_PAD_LEFT) }}</option>@endforeach
            </select>
        </div>
    </div>

    <div class="mb-3" style="max-width:320px;">
        <label class="form-label">Last number used in the old system</label>
        <input type="number" name="invoice_last_number" class="form-control @error('invoice_last_number') is-invalid @enderror" value="{{ $v('last_number', $inv['last'] ?: '') }}" min="0" max="9999999" step="1" placeholder="e.g. 35">
        @error('invoice_last_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="form-text mb-3" style="margin-top:-8px;">Enter 35 and the next invoice is 36, unless a higher number is already used here. With yearly numbering it applies to the year you enter it in{{ $inv['last'] && $inv['last_year'] ? " (saved for {$inv['last_year']})" : '' }}.</div>

    <div class="alert alert-light border mb-3">
        <div>Next invoice: <b id="invNext" class="ms-1"></b></div>
        <div class="small text-muted">First invoice of {{ $year + 1 }}: <span id="invNextYear"></span></div>
        <div class="small mt-1" id="invRepeat" style="color:#92400E;" hidden><i class="bi bi-exclamation-triangle me-1"></i>Without the year, {{ $year + 1 }} starts with the same numbers as {{ $year }}. Each number is unique within its year only.</div>
    </div>
</div>

@canroute('admin.settings.update')
<button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save Invoice Settings</button>
@endcanroute

<script>
document.addEventListener('DOMContentLoaded', function () {
    var root = document.getElementById('invNumbering'); if (!root) return;
    var s = JSON.parse(root.dataset.state);
    var el = function (n) { return root.querySelector('[name=invoice_' + n + ']'); };
    function write(seq, year, format) {
        var template = el('include_year').checked ? s.formats[format || el('format').value] : s.withoutYear;
        var parts = { '{P}': el('prefix').value.replace(/[-\/._]+$/, '') || 'INV', '{YYYY}': year, '{YY}': String(year).slice(-2), '{N}': String(seq).padStart(+el('digits').value, '0') };
        return template.replace(/\{(P|YYYY|YY|N)\}/g, function (k) { return parts[k]; });
    }
    function show() {
        var yearly = el('numbering').value === 'yearly', withYear = el('include_year').checked, last = +el('last_number').value || 0;
        // the old system's figure counts for this year when it is new, or was saved this year
        var floor = !yearly || last !== s.savedLast || s.savedLastYear === s.year ? last : 0;
        var next = Math.max(yearly ? s.usedYear : s.usedEver, floor) + 1;
        document.getElementById('invNext').textContent = write(next, s.year);
        document.getElementById('invNextYear').textContent = write(yearly ? 1 : next + 1, s.year + 1) + (yearly ? '' : ' or higher');
        document.getElementById('invFormatBox').hidden = !withYear;
        document.getElementById('invRepeat').hidden = withYear || !yearly;
        Array.prototype.forEach.call(el('format').options, function (o) {
            var p = { '{P}': el('prefix').value.replace(/[-\/._]+$/, '') || 'INV', '{YYYY}': s.year, '{YY}': String(s.year).slice(-2), '{N}': '36'.padStart(+el('digits').value, '0') };
            o.textContent = o.dataset.template.replace(/\{(P|YYYY|YY|N)\}/g, function (k) { return p[k]; });
        });
    }
    root.addEventListener('input', show); root.addEventListener('change', show); show();
});
</script>
