{{-- Settings → Invoices: how invoice numbers are written and counted (App\Support\InvoiceNumbering). Cards use the .st-* styles of settings/index. --}}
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
<div class="st-ph"><h2>Invoices</h2><p>One series for every invoice: bookings, leads, daily-sheet guests and companies. A number is never used twice in a year, and a deleted invoice keeps its number. Invoices already issued don't change. Proformas and Normalisée numbers are not affected.</p></div>

<div id="invNumbering" data-state='@json($state)'>
    <div class="st-card">
        <div class="st-ch"><h3>Invoice numbers</h3></div>
        <div class="st-cb">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="invoice_prefix">Prefix</label>
                    <input type="text" name="invoice_prefix" id="invoice_prefix" class="form-control @error('invoice_prefix') is-invalid @enderror" value="{{ $v('prefix', $inv['prefix']) }}" maxlength="12" required>
                    @error('invoice_prefix')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="invoice_numbering">Numbering</label>
                    <select name="invoice_numbering" id="invoice_numbering" class="form-select @error('invoice_numbering') is-invalid @enderror">
                        @foreach(InvoiceNumbering::MODES as $key => $label)<option value="{{ $key }}" @selected($v('numbering', $inv['numbering']) === $key)>{{ $label }}</option>@endforeach
                    </select>
                    @error('invoice_numbering')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="st-sr mt-3">
                <div><label class="t" for="invoice_include_year">Include the year in the number</label></div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="invoice_include_year" value="1" id="invoice_include_year" @checked($withYear)>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-8" id="invFormatBox">
                    <label class="form-label" for="invoice_format">Format</label>
                    <select name="invoice_format" id="invoice_format" class="form-select @error('invoice_format') is-invalid @enderror">
                        @foreach(InvoiceNumbering::FORMATS as $key => $template)<option value="{{ $key }}" data-template="{{ $template }}" @selected($v('format', $inv['format']) === $key)>{{ InvoiceNumbering::format(36, $year, ['include_year' => true, 'format' => $key] + $inv) }}</option>@endforeach
                    </select>
                    @error('invoice_format')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="invoice_digits">Digits in the number</label>
                    <select name="invoice_digits" id="invoice_digits" class="form-select @error('invoice_digits') is-invalid @enderror">
                        @foreach(InvoiceNumbering::DIGITS as $d)<option value="{{ $d }}" @selected((int) $v('digits', $inv['digits']) === $d)>{{ str_pad('36', $d, '0', STR_PAD_LEFT) }}</option>@endforeach
                    </select>
                    @error('invoice_digits')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="st-card">
        <div class="st-ch"><h3>Moving from the old system</h3></div>
        <div class="st-cb">
            <label class="form-label" for="invoice_last_number">Last number used in the old system</label>
            <input type="number" name="invoice_last_number" id="invoice_last_number" class="form-control @error('invoice_last_number') is-invalid @enderror" style="max-width:240px;" value="{{ $v('last_number', $inv['last'] ?: '') }}" min="0" max="9999999" step="1" placeholder="e.g. 35">
            @error('invoice_last_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text">Enter 35 and the next invoice is 36, unless a higher number is already used here. With yearly numbering it applies to the year you enter it in{{ $inv['last'] && $inv['last_year'] ? " (saved for {$inv['last_year']})" : '' }}.</div>

            <div class="st-prev mt-3">
                <div class="small text-muted">Next invoice</div>
                <div class="big" id="invNext"></div>
                <div class="small text-muted mt-1">First invoice of {{ $year + 1 }}: <span id="invNextYear"></span></div>
                <div class="small mt-2" id="invRepeat" style="color:#92400E;" hidden><i class="bi bi-exclamation-triangle me-1"></i>Without the year, {{ $year + 1 }} starts with the same numbers as {{ $year }}. Each number is unique within its year only.</div>
            </div>
        </div>
    </div>
</div>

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
