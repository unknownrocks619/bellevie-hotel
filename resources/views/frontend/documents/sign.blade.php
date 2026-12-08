@extends('frontend.documents.layout')
@section('title', $doc->title)
@section('content')
@php $boxes = $req->version?->boxes() ?? []; @endphp

<div class="mb-3">
    <div class="sg-muted small mb-1">{{ $brand['name'] }} asks you to sign</div>
    <h1 class="sg-title">{{ $doc->title }}</h1>
    @if($doc->description)<div class="sg-muted mt-1">{{ $doc->description }}</div>@endif
</div>

@if($step === 'code')
    <div class="sg-card" style="max-width:520px;">
        <h2 class="h5 mb-2"><i class="bi bi-shield-lock me-1" style="color:var(--gold);"></i>Enter your 6-digit code</h2>
        <p class="sg-muted small">We sent the code to <strong>{{ $req->to_email }}</strong> in a separate email. It keeps this document private.</p>
        @if(session('error'))<div class="alert alert-danger py-2 small">{{ session('error') }}</div>@endif
        <form method="POST" action="{{ route('documents.sign.verify', request()->route('token')) }}">
            @csrf
            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus
                class="form-control form-control-lg text-center mb-3" placeholder="••••••"
                style="font-size:2rem;letter-spacing:.5em;font-family:Consolas,Menlo,monospace;" aria-label="6-digit code">
            <button class="btn btn-gold w-100 py-2">Open the document</button>
        </form>
        <p class="sg-muted small mt-3 mb-0">Can't find the code? Check your spam folder, or ask {{ $brand['name'] }} to send the link again.</p>
    </div>
@else
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger small mb-3">{{ $errors->first() }}</div>@endif

    <div class="sg-card mb-3 py-3">
        <ol class="mb-0 small ps-3">
            <li>Read the document below.</li>
            <li>Tap a <span style="background:rgba(201,162,39,.25);padding:0 4px;border-radius:3px;">highlighted box</span> to add your signature ({{ count($boxes) }} {{ Str::plural('place', count($boxes)) }}).</li>
            <li>Check your details at the bottom and press <strong>Sign the document</strong>.</li>
        </ol>
    </div>

    <div class="dx-pages mb-3" id="sgPages" data-file="{{ route('documents.sign.file', request()->route('token')) }}" data-boxes='@json($boxes)'></div>

    <form method="POST" action="{{ route('documents.sign.store', request()->route('token')) }}" id="sgForm" class="sg-card" novalidate>
        @csrf
        <input type="hidden" name="signature" id="sgSignature">
        <h2 class="h5 mb-3">Your details</h2>
        <p class="sg-muted small">These print under your signature in every box.</p>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="sgName">Full name</label>
                <input type="text" name="name" id="sgName" class="form-control @error('name') is-invalid @enderror" maxlength="120" required value="{{ old('name', $doc->signer_name) }}">
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="sgCompany">Company name</label>
                <input type="text" name="company" id="sgCompany" class="form-control @error('company') is-invalid @enderror" maxlength="120" required value="{{ old('company', $doc->signer_company) }}">
                @error('company')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="sgTitle">Title / position</label>
                <input type="text" name="title" id="sgTitle" class="form-control @error('title') is-invalid @enderror" maxlength="120" required value="{{ old('title', $doc->signer_title) }}" placeholder="e.g. Director">
                @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="sgDate">Date</label>
                <input type="date" name="date" id="sgDate" class="form-control @error('date') is-invalid @enderror" required value="{{ old('date', today()->toDateString()) }}" max="{{ today()->addDay()->toDateString() }}">
                @error('date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" name="agree" value="1" id="sgAgree" required @checked(old('agree'))>
            <label class="form-check-label small" for="sgAgree">I agree that this electronic signature is my signature on this document.</label>
        </div>
        <div class="sg-error text-danger small mt-2" aria-live="polite"></div>
    </form>

    {{-- Sticky action bar --}}
    <div class="position-fixed bottom-0 start-0 end-0 bg-white border-top shadow-sm" style="z-index:1030;">
        <div class="d-flex align-items-center gap-2 px-3 py-2" style="max-width:980px;margin:0 auto;">
            <span class="small flex-grow-1" id="sgProgress"><i class="bi bi-pen"></i> Add your signature</span>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="sgNext">Next box</button>
            <button type="button" class="btn btn-gold" id="sgSubmit">Sign the document</button>
        </div>
    </div>

    {{-- Signature pad --}}
    <div class="modal fade" id="sgModal" tabindex="-1" aria-labelledby="sgModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="sgModalLabel">Your signature</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-pills mb-3" role="tablist">
                        <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#sgDraw" type="button" id="sgDrawTab">Draw</button></li>
                        <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#sgType" type="button" id="sgTypeTab">Type</button></li>
                    </ul>
                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="sgDraw">
                            <div style="border:1px dashed #cbd5e1;border-radius:8px;background:#fff;position:relative;">
                                <canvas id="sgCanvas" style="width:100%;height:200px;touch-action:none;display:block;"></canvas>
                                <div style="position:absolute;left:16px;right:16px;bottom:44px;border-bottom:1px solid #e5e7eb;pointer-events:none;"></div>
                            </div>
                            <div class="d-flex justify-content-between mt-2 small sg-muted"><span>Sign with your finger, a pen or the mouse.</span><button type="button" class="btn btn-link btn-sm p-0" id="sgClear">Clear</button></div>
                        </div>
                        <div class="tab-pane fade" id="sgType">
                            <input type="text" class="form-control form-control-lg mb-2" id="sgTyped" maxlength="60" placeholder="Type your name">
                            <div style="border:1px dashed #cbd5e1;border-radius:8px;background:#fff;"><canvas id="sgTypeCanvas" style="width:100%;height:140px;display:block;"></canvas></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-gold" id="sgUse">Use this signature</button>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@if($step === 'sign')
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>
<script src="{{ asset('js/documents.js') }}?v={{ @filemtime(public_path('js/documents.js')) }}"></script>
<script>
(function () {
    var holder = document.getElementById('sgPages');
    var boxes = JSON.parse(holder.dataset.boxes || '[]');
    var form = document.getElementById('sgForm');
    var sigInput = document.getElementById('sgSignature');
    var progress = document.getElementById('sgProgress');
    var err = form.querySelector('.sg-error');
    var fields = { name: document.getElementById('sgName'), company: document.getElementById('sgCompany'), title: document.getElementById('sgTitle'), date: document.getElementById('sgDate') };
    var modalEl = document.getElementById('sgModal');
    var modal = new bootstrap.Modal(modalEl);
    var els = [], current = -1, signature = null, pad = null;

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function fmtDate(v) {
        if (!v) return '';
        var d = new Date(v + 'T00:00:00');
        return isNaN(d) ? v : d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }
    function paint() {
        var lines = '<div class="dx-box-lines">' + esc(fields.name.value) + (fields.title.value ? ' · ' + esc(fields.title.value) : '')
            + '<br>' + esc(fields.company.value) + '<br>Date: ' + esc(fmtDate(fields.date.value)) + '</div>';
        els.forEach(function (el) {
            if (signature) {
                el.className = 'dx-box dx-signed';
                el.innerHTML = '<img alt="Your signature" src="' + signature + '">' + lines;
            } else {
                el.className = 'dx-box dx-sign' + (els.indexOf(el) === current ? ' dx-current' : '');
                el.innerHTML = '<span class="dx-box-label"><i class="bi bi-pen"></i> Sign here</span>';
            }
        });
        progress.innerHTML = signature
            ? '<i class="bi bi-check-circle-fill text-success"></i> Signature added to ' + els.length + (els.length === 1 ? ' box' : ' boxes') + ' · <a href="#" id="sgRedo">change</a>'
            : '<i class="bi bi-pen"></i> Add your signature (' + els.length + (els.length === 1 ? ' box' : ' boxes') + ')';
        var redo = document.getElementById('sgRedo');
        if (redo) redo.addEventListener('click', function (e) { e.preventDefault(); modal.show(); });
    }
    function goTo(i) {
        if (!els.length) return;
        current = (i + els.length) % els.length;
        els[current].scrollIntoView({ behavior: 'smooth', block: 'center' });
        paint();
    }

    dxRenderPdf(holder, holder.dataset.file, { maxWidth: 940 }).then(function (pages) {
        boxes.forEach(function (f) {
            var p = pages[f.page - 1];
            if (!p) return;
            var el = document.createElement('div');
            dxPlace(el, f);
            el.setAttribute('role', 'button');
            el.setAttribute('tabindex', '0');
            el.addEventListener('click', function () { current = els.indexOf(el); modal.show(); });
            el.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); el.click(); } });
            p.overlay.appendChild(el);
            els.push(el);
        });
        paint();
    }).catch(function () {
        holder.innerHTML = '<div class="text-danger p-3 text-center">The document could not be shown. Please reload the page.</div>';
    });

    // Drawing
    var canvas = document.getElementById('sgCanvas');
    function sizeCanvas(c, h) {
        var ratio = Math.max(window.devicePixelRatio || 1, 1);
        c.width = c.offsetWidth * ratio;
        c.height = h * ratio;
        c.getContext('2d').scale(ratio, ratio);
    }
    modalEl.addEventListener('shown.bs.modal', function () {
        var data = pad ? pad.toData() : null;
        sizeCanvas(canvas, 200);
        if (!pad) pad = new SignaturePad(canvas, { penColor: '#0b1f4d', minWidth: 0.8, maxWidth: 2.6 });
        pad.clear();
        if (data) pad.fromData(data);
        if (!document.getElementById('sgTyped').value) document.getElementById('sgTyped').value = fields.name.value;
        drawTyped();
    });
    document.getElementById('sgClear').addEventListener('click', function () { pad && pad.clear(); });

    // Typing
    var tCanvas = document.getElementById('sgTypeCanvas');
    function drawTyped() {
        sizeCanvas(tCanvas, 140);
        var ctx = tCanvas.getContext('2d');
        ctx.clearRect(0, 0, tCanvas.width, tCanvas.height);
        ctx.fillStyle = '#0b1f4d';
        var w = tCanvas.offsetWidth, text = document.getElementById('sgTyped').value.trim(), size = 56;
        ctx.font = '600 ' + size + 'px "Dancing Script", cursive';
        while (size > 18 && ctx.measureText(text).width > w - 30) { size -= 2; ctx.font = '600 ' + size + 'px "Dancing Script", cursive'; }
        ctx.textBaseline = 'middle';
        ctx.fillText(text, 15, 70);
    }
    document.getElementById('sgTyped').addEventListener('input', drawTyped);
    document.getElementById('sgTypeTab').addEventListener('shown.bs.tab', drawTyped);
    if (document.fonts && document.fonts.load) document.fonts.load('600 40px "Dancing Script"').then(drawTyped).catch(function () {});

    /** PNG of the canvas cropped to the ink, or null when empty. */
    function trimmed(c) {
        var ctx = c.getContext('2d'), w = c.width, h = c.height, d = ctx.getImageData(0, 0, w, h).data;
        var top = h, left = w, right = -1, bottom = -1;
        for (var y = 0; y < h; y++) for (var x = 0; x < w; x++) {
            if (d[(y * w + x) * 4 + 3] > 10) { if (x < left) left = x; if (x > right) right = x; if (y < top) top = y; if (y > bottom) bottom = y; }
        }
        if (right < 0) return null;
        var pad2 = 6, cw = right - left + 1 + pad2 * 2, ch = bottom - top + 1 + pad2 * 2;
        var out = document.createElement('canvas');
        out.width = cw; out.height = ch;
        out.getContext('2d').drawImage(c, left - pad2, top - pad2, cw, ch, 0, 0, cw, ch);
        return out.toDataURL('image/png');
    }

    document.getElementById('sgUse').addEventListener('click', function () {
        var typing = document.getElementById('sgType').classList.contains('active');
        var url = typing ? trimmed(tCanvas) : (pad && !pad.isEmpty() ? trimmed(canvas) : null);
        if (!url) return;
        signature = url;
        sigInput.value = url;
        modal.hide();
        paint();
    });

    Object.keys(fields).forEach(function (k) { fields[k].addEventListener('input', paint); });
    document.getElementById('sgNext').addEventListener('click', function () { goTo(current + 1); });

    document.getElementById('sgSubmit').addEventListener('click', function () {
        err.textContent = '';
        if (!signature) { goTo(0); modal.show(); return; }
        var missing = Object.keys(fields).filter(function (k) { return !fields[k].value.trim(); });
        if (missing.length) { fields[missing[0]].focus(); err.textContent = 'Please fill in your name, company, title and the date.'; return; }
        if (!document.getElementById('sgAgree').checked) { document.getElementById('sgAgree').focus(); err.textContent = 'Please confirm that this is your signature.'; return; }
        var btn = this;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Signing…';
        form.submit();
    });
})();
</script>
@endpush
@endif
