@extends('layouts.admin')
@section('page-title', 'Email Design')
@section('content')
<style>
    .ed-tabs { display:flex; flex-wrap:wrap; gap:8px; }
    .ed-tab { display:flex; align-items:center; gap:10px; border:1px solid #e5e7eb; background:#fff; border-radius:8px; padding:10px 14px; text-align:left; min-width:200px; color:#1f2937; }
    .ed-tab:hover { border-color:#C9A22780; }
    .ed-tab.active { border-color:#C9A227; background:#C9A2270f; box-shadow:0 0 0 1px #C9A227 inset; }
    .ed-tab i { font-size:1.15rem; color:#8A6D12; }
    .ed-tab small { display:block; color:#6b7280; font-size:.75rem; }
    .ed-frame-wrap { background:#EFEBE3; border-radius:10px; padding:0; overflow:hidden; border:1px solid #e5e7eb; }
    .ed-frame { width:100%; height:78vh; min-height:640px; border:0; display:block; background:#EFEBE3; }
    .ed-frame-wrap.mobile .ed-frame { width:390px; margin:0 auto; border-left:1px solid #ddd; border-right:1px solid #ddd; }
</style>

<div class="row g-4">
    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-palette me-2"></i>Brand in emails</div>
            <div class="card-body">
                <p class="text-muted small">Every email the app sends uses the same layout: navy header with your logo, gold accents and the hotel's contact details in the footer. The hotel name, address, phone and email come from <strong>Settings › General</strong>.</p>

                @canroute('admin.email-design.update')
                <form action="{{ route('admin.email-design.update') }}" method="POST">
                    @csrf @method('PUT')
                    <div class="mb-3">
                        <x-image-picker name="email_logo_image_id" label="Email logo" type="logo" folder="bellevie_hotel/settings" :value="$emailLogo" />
                        <div class="form-text">Use a light (white or gold) version on a transparent background: it sits on the navy header. PNG or JPG, not SVG (most email apps don't show SVG). Without one, the site logo is used if it's an image, otherwise the hotel name as a wordmark.</div>
                        @if($ownLogo)
                        <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_email_logo" value="1" id="edRemoveLogo"><label class="form-check-label small" for="edRemoveLogo">Remove the email logo</label></div>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="edFooter">Footer line <span class="text-muted small">(optional)</span></label>
                        <input type="text" name="email_footer_note" id="edFooter" class="form-control" maxlength="200" value="{{ old('email_footer_note', \App\Models\Setting::get('email_footer_note')) }}" placeholder="e.g. Free airport pickup for every stay">
                        @error('email_footer_note')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        <div class="form-text">Shown in the footer of guest emails, under the contact details.</div>
                    </div>
                    <button type="submit" class="btn text-white" style="background:#C9A227;border:none;"><i class="bi bi-check-circle me-1"></i>Save</button>
                </form>
                @else
                <div class="small"><span class="text-muted">Logo:</span> {{ $brand['logo'] ? 'Image logo' : 'Wordmark (' . $brand['wordmark'] . ')' }}</div>
                @if($brand['footerNote'])<div class="small mt-1"><span class="text-muted">Footer line:</span> {{ $brand['footerNote'] }}</div>@endif
                @endcanroute
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-info-circle me-2"></i>What you can change where</div>
            <div class="card-body small">
                <ul class="mb-0 ps-3">
                    <li class="mb-1"><strong>Message text</strong> of booking and lead emails: @if(auth()->user()->canRoute('admin.email-templates.index'))<a href="{{ route('admin.email-templates.index') }}">Email Templates</a>@else Email Templates @endif. Staff can also edit it before sending.</li>
                    <li class="mb-1"><strong>Booking details card</strong> (dates, room, guests, price) in the confirmation: filled in from the booking automatically.</li>
                    <li class="mb-1"><strong>Hotel name, address, phone, email, check-in and check-out times, currency</strong>: Settings.</li>
                    <li><strong>Sender and signature</strong>: the account and the staff member who sends it (Settings › Email / SMTP, My Account).</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-xl-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span><i class="bi bi-eye me-2"></i>Preview <span class="text-muted small">· sample data, not a real guest</span></span>
                <div class="btn-group btn-group-sm" role="group" aria-label="Preview width">
                    <button type="button" class="btn btn-outline-secondary active" data-ed-width="desktop"><i class="bi bi-display"></i> Desktop</button>
                    <button type="button" class="btn btn-outline-secondary" data-ed-width="mobile"><i class="bi bi-phone"></i> Phone</button>
                </div>
            </div>
            <div class="card-body">
                <div class="ed-tabs mb-3" role="tablist">
                    @foreach($designs as $key => [$label, $who, $icon])
                    <button type="button" class="ed-tab {{ $loop->first ? 'active' : '' }}" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-ed-src="{{ route('admin.email-design.preview', $key) }}">
                        <i class="bi {{ $icon }}"></i><span>{{ $label }}<small>{{ $who }}</small></span>
                    </button>
                    @endforeach
                </div>
                <div class="ed-frame-wrap" id="edWrap">
                    <iframe class="ed-frame" id="edFrame" title="Email preview" sandbox="allow-same-origin allow-popups" src="{{ route('admin.email-design.preview', array_key_first($designs)) }}"></iframe>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var frame = document.getElementById('edFrame'), wrap = document.getElementById('edWrap');
    document.querySelectorAll('[data-ed-src]').forEach(function (tab) {
        tab.addEventListener('click', function () {
            document.querySelectorAll('[data-ed-src]').forEach(function (t) { t.classList.remove('active'); t.setAttribute('aria-selected', 'false'); });
            tab.classList.add('active'); tab.setAttribute('aria-selected', 'true');
            frame.src = tab.dataset.edSrc;
        });
    });
    document.querySelectorAll('[data-ed-width]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-ed-width]').forEach(function (x) { x.classList.remove('active'); });
            b.classList.add('active');
            wrap.classList.toggle('mobile', b.dataset.edWidth === 'mobile');
        });
    });
});
</script>
@endsection
