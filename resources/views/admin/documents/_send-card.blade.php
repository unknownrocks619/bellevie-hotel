{{-- "Get it signed": signing link, PDF by email, record a paper copy. Hidden once signed. --}}
@php
    $me = auth()->user();
    $cur = $document->currentVersion;
    $canSend = $me->canRoute('admin.documents.send');
    $canRecord = $me->canRoute('admin.documents.record');
    $hasBoxes = $cur && $cur->boxes();
@endphp
@if(!$document->isLocked() && !$document->isCompleted() && ($canSend || $canRecord))
<div class="dx-card">
    <div class="dx-card-h"><h2><i class="bi bi-pen me-1"></i>Get it signed</h2></div>
    <div class="dx-card-b">
        @if(!$cur)
            <div class="dx-muted dx-small">Upload the PDF first.</div>
        @elseif($document->status === 'cancelled')
            <div class="dx-muted dx-small">This document is cancelled. Reopen it to send it.</div>
        @else
        <div class="d-grid gap-2">
            @if($canSend)
                <button type="button" class="btn dx-btn-gold text-start" data-bs-toggle="modal" data-bs-target="#dxSendLink" data-dx-needs-boxes @disabled(!$hasBoxes)>
                    <i class="bi bi-link-45deg me-1"></i>Send signing link
                    <div class="small fw-normal" style="opacity:.9;">They sign online after entering a 6-digit code.</div>
                </button>
                <div class="text-danger small" data-dx-no-boxes @if($hasBoxes) hidden @endif>Mark at least one signature box first.</div>
                <button type="button" class="btn btn-outline-secondary text-start" data-bs-toggle="modal" data-bs-target="#dxSendAttachment">
                    <i class="bi bi-paperclip me-1"></i>Email the PDF
                    <div class="small fw-normal dx-muted">They print, sign and send it back.</div>
                </button>
            @endif
            @if($canRecord)
                <button type="button" class="btn btn-outline-secondary text-start" data-bs-toggle="modal" data-bs-target="#dxRecordModal">
                    <i class="bi bi-upload me-1"></i>Record signed copy
                    <div class="small fw-normal dx-muted">Signed on paper: returned by email or at the office.</div>
                </button>
                <a href="{{ route('admin.documents.versions.show', [$document, $cur]) }}" target="_blank" class="btn btn-link btn-sm text-decoration-none text-start px-0"><i class="bi bi-printer me-1"></i>Open the PDF to print</a>
            @endif
        </div>
        @endif
    </div>
</div>

@if($cur && $document->status !== 'cancelled')
@push('modals')
    @if($canSend)
        @include('admin.documents._composer', \App\Http\Controllers\Admin\Documents\DocumentSendController::composerData(request(), $document, 'link'))
        @include('admin.documents._composer', \App\Http\Controllers\Admin\Documents\DocumentSendController::composerData(request(), $document, 'attachment'))
    @endif
    @if($canRecord)@includeIf('admin.documents._record-modal')@endif
@endpush
@once
@push('page_script')
<script>
// Composer: live preview of the email (link / code / attachment) in the iframe.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form.dx-composer').forEach(function (form) {
        var frame = form.querySelector('.dx-preview'), status = form.querySelector('.dx-status'), kind = form.dataset.kind, timer = null, seq = 0;
        var token = form.querySelector('[name=_token]').value;
        function load() {
            var my = ++seq;
            status.textContent = 'Updating…';
            fetch(form.dataset.preview, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ kind: kind, subject: form.querySelector('[name=subject]').value, body: form.querySelector('[name=body]').value }) })
                .then(function (r) { return r.json(); })
                .then(function (j) { if (my === seq) { frame.srcdoc = j.html || ''; status.textContent = ''; } })
                .catch(function () { status.textContent = 'Preview unavailable'; });
        }
        form.querySelectorAll('[data-dx-preview]').forEach(function (el) {
            el.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 400); });
        });
        form.querySelectorAll('[data-dx-kind]').forEach(function (b) {
            b.addEventListener('click', function () {
                form.querySelectorAll('[data-dx-kind]').forEach(function (x) { x.classList.toggle('active', x === b); });
                kind = b.dataset.dxKind;
                load();
            });
        });
        form.closest('.modal').addEventListener('shown.bs.modal', load);
    });
});
</script>
@endpush
@endonce
@endif
@endif
