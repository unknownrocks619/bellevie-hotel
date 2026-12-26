@extends('layouts.admin')
@section('page-title', 'Settings')

{{-- Settings: one form, eleven sections, plus the Statuses tab (outside the form: it saves by itself). A side menu (chips on phones) switches
     the sections; a sticky bar saves the form's sections together.
     Section ids (#general #appearance #social #pricing #payments #invoices #bookings #documents #leads #statuses #email #security) are linked from
     other pages (Settings#email, #payments, #bookings, #statuses), so keep them. Notes: AGENTS.md → "Settings page layout". --}}
@push('page_styles')
<style>
    .st{--line:#ECEEF1;--line2:#E3E6EA;--ink:#111827;--ink2:#4B5563;--ink3:#9CA3AF;--gold:var(--admin-gold,#C9A227);--gold7:#8A6D12;--navy:#0D1B2A;color:var(--ink);font-size:.875rem}

    /* Menu */
    .st-layout{display:grid;grid-template-columns:232px minmax(0,1fr);gap:28px;align-items:start}
    .st-nav{position:sticky;top:calc(var(--topbar-h) + var(--ph-nav-h) + 12px);background:#fff;border:1px solid var(--line);border-radius:12px;padding:8px;max-height:calc(100vh - var(--topbar-h) - var(--ph-nav-h) - 28px);overflow-y:auto}
    .st-nav .grp{font-size:.66rem;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:var(--ink3);padding:14px 10px 5px}
    .st-nav .grp:first-child{padding-top:6px}
    .st-link{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;color:var(--ink2);text-decoration:none;font-weight:500;line-height:1.3;cursor:pointer}
    .st-link i{font-size:1rem;color:var(--ink3);width:18px;text-align:center;flex:none}
    .st-link:hover{background:#F8FAFC;color:var(--ink)}
    .st-link.active{background:#FBF6E6;color:var(--gold7);font-weight:600}
    .st-link.active i{color:var(--gold)}
    .st-link:focus-visible{outline:2px solid var(--gold);outline-offset:-2px}
    .st-link.has-error::after{content:'';width:8px;height:8px;border-radius:50%;background:#DC2626;margin-left:auto;flex:none}

    /* Sections and cards */
    .st-pane{max-width:860px}
    .st-ph{margin-bottom:16px}
    .st-ph h2{font-size:1.2rem;font-weight:700;margin:0}
    .st-ph p{margin:3px 0 0;color:var(--ink2)}
    .st-card{background:#fff;border:1px solid #CBD2DA;border-radius:12px;margin-bottom:16px;box-shadow:0 1px 2px rgba(13,27,42,.06)}
    .st-ch{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:13px 18px;border-bottom:1px solid #DDE2E8;flex-wrap:wrap}
    .st-ch h3{font-family:'Inter',sans-serif;font-size:.95rem;font-weight:700;letter-spacing:0;text-transform:none;line-height:1.25;font-variant-numeric:lining-nums tabular-nums;color:#0D1B2A;margin:0;padding-left:10px;border-left:3px solid var(--gold)}
    .st-ch .sub{color:var(--ink3);font-size:.78rem}
    .st-cb{padding:18px}
    .st-cb.p0{padding:0}
    .st-desc{color:var(--ink2);font-size:.82rem;margin:0 0 14px}

    /* Fields */
    .st .form-label{font-size:.78rem;font-weight:600;color:var(--ink2);margin-bottom:5px}
    .st .form-control,.st .form-select{border-color:var(--line2);border-radius:8px;font-size:.875rem;min-height:38px}
    .st textarea.form-control{min-height:0}
    .st .form-control:focus,.st .form-select:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(201,162,39,.15)}
    .st .form-control.is-invalid,.st .form-select.is-invalid{border-color:#DC2626}
    .st .form-control-color{padding:4px;min-height:38px;width:56px;flex:none}
    .st .form-text{font-size:.76rem;color:var(--ink3);margin-top:5px}
    .st .form-text a,.st .st-desc a{color:var(--gold7)}
    .st .req{color:#DC2626}
    .st .input-group-text{border-color:var(--line2);background:#F8FAFC;color:var(--ink2);font-size:.85rem}
    .st-err{color:#B91C1C;font-size:.78rem;margin-top:6px}

    /* Switch rows */
    .st .st-sr{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;padding:14px 0;border-top:1px solid var(--line)}
    .st .st-sr:first-child{border-top:0;padding-top:0}
    .st .st-sr:last-child{padding-bottom:0}
    .st .st-sr .t{font-weight:600;color:var(--ink);cursor:pointer;display:block;margin:0}
    .st .st-sr .d{color:var(--ink2);font-size:.8rem;margin-top:2px;max-width:640px}
    .st .st-sr .form-check{padding:0;margin:0;min-height:0;flex:none}
    .st .st-sr .form-check .form-check-input{margin:0;float:none;width:2.5em;height:1.35em;cursor:pointer}
    .st .form-check-input:checked{background-color:var(--gold);border-color:var(--gold)}
    .st .form-check-input:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(201,162,39,.2)}

    /* Logo type */
    .st-seg{display:inline-flex;gap:2px;padding:3px;border:1px solid var(--line2);border-radius:10px;background:#F8FAFC}
    .st-seg label{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;border-radius:8px;color:var(--ink2);font-weight:500;cursor:pointer;margin:0}
    .st-seg .btn-check:checked + label{background:#fff;color:var(--ink);font-weight:600;box-shadow:0 1px 2px rgba(13,27,42,.12)}
    .st-seg .btn-check:focus-visible + label{outline:2px solid var(--gold);outline-offset:1px}

    /* Buttons, notes, pills */
    .st-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:36px;padding:0 14px;border-radius:8px;border:1px solid var(--line2);background:#fff;color:var(--ink);font-size:.84rem;font-weight:500;text-decoration:none;white-space:nowrap;cursor:pointer}
    .st-btn[hidden]{display:none}
    .st-btn:hover{border-color:#cfd4da;background:#FCFCFD;color:var(--ink)}
    .st-btn:focus-visible{outline:2px solid var(--gold);outline-offset:2px}
    .st-btn.gold{background:var(--gold);border-color:var(--gold);color:#fff;font-weight:600}
    .st-btn.gold:hover{background:#b8931f;border-color:#b8931f;color:#fff}
    .st-btn.sm{height:32px;padding:0 11px;font-size:.8rem}
    .st-btn.icon{width:36px;padding:0;flex:none}
    .st-btn.sm.icon{width:32px}
    .st-btn.danger{color:#B91C1C}
    .st-btn.danger:hover{background:#FEF2F2;border-color:#FECACA;color:#B91C1C}
    .st-note{display:flex;gap:10px;padding:12px 14px;border-radius:10px;background:#F8FAFC;border:1px solid var(--line);color:var(--ink2);font-size:.82rem}
    .st-note i{color:var(--ink3);font-size:1rem;line-height:1.3}
    .st-note.warn{background:#FEF5E7;border-color:#F8DDB0;color:#92400E}.st-note.warn i{color:#B45309}
    .st-pill{display:inline-flex;align-items:center;gap:5px;height:20px;padding:0 8px;border-radius:999px;font-size:.7rem;font-weight:600;background:#F3F4F6;color:var(--ink2);vertical-align:middle;white-space:nowrap}
    .st-pill.gold{background:#FBF6E6;color:var(--gold7)}
    .st-pill.green{background:#ECFDF3;color:#15803D}

    /* List editors (no-show reasons, document categories, banks) */
    .st-list{display:flex;flex-direction:column;gap:8px}
    .st-list.narrow{max-width:640px}
    .st-item{display:flex;align-items:center;gap:8px}
    .st-item .ic{color:var(--ink3);font-size:1rem;width:20px;text-align:center;flex:none}
    .st-item .form-control{flex:1;min-width:0}
    .st-bhead,.st-bank{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,2fr) minmax(0,2fr) minmax(0,1.2fr) 36px;gap:8px;align-items:center}
    .st-bhead{font-size:.7rem;font-weight:600;color:var(--ink3);text-transform:uppercase;letter-spacing:.05em;margin-bottom:6px}
    .st-add{margin-top:12px}

    /* Mail accounts */
    .st-acc{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1.2fr) minmax(0,1.5fr) auto;gap:6px 18px;align-items:start;padding:14px 18px;border-top:1px solid var(--line)}
    .st-acc:first-child{border-top:0}
    .st-acc.off{background:#FAFAFB}
    .st-acc .cap{font-size:.68rem;font-weight:600;color:var(--ink3);text-transform:uppercase;letter-spacing:.05em;margin-bottom:2px}
    .st-acc .nm{font-weight:600}
    .st-acc .sub{color:var(--ink2);font-size:.8rem;overflow-wrap:anywhere}
    .st-acc .ok{color:#15803D;font-size:.8rem}
    .st-acc .bad{color:#B91C1C;font-size:.8rem}
    .st-acts{display:flex;gap:6px;flex-wrap:wrap}
    .st-empty{padding:28px 18px;text-align:center;color:var(--ink2)}
    .st-linkcard{display:flex;align-items:center;gap:14px;padding:14px 18px}
    .st-linkcard .ic{width:40px;height:40px;border-radius:10px;background:#FBF6E6;color:var(--gold7);display:flex;align-items:center;justify-content:center;font-size:1.15rem;flex:none}

    /* Invoice number preview */
    .st-prev{background:#F8FAFC;border:1px solid var(--line);border-radius:10px;padding:12px 14px}
    .st-prev .big{font-size:1.15rem;font-weight:700;letter-spacing:.01em}

    /* Sticky save bar */
    .st-save{position:sticky;bottom:14px;z-index:20;display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 16px;margin-top:8px;max-width:860px;background:rgba(255,255,255,.97);border:1px solid var(--line);border-radius:12px;box-shadow:0 6px 24px rgba(13,27,42,.10)}
    .st-status{display:flex;align-items:center;gap:8px;color:var(--ink2);font-size:.82rem}
    .st-status .dot{width:8px;height:8px;border-radius:50%;background:#16A34A;flex:none}
    .st-save.dirty .dot{background:#F59E0B}
    .st-save.dirty .st-status{color:var(--ink);font-weight:600}

    /* Phones: the closed admin menu is 0 wide but keeps its side padding, which leaves a 48px dark strip over the page. */
    @media (max-width:768px){ .sidebar:not(.show){padding-left:0;padding-right:0} }

    /* Narrow windows: the menu becomes a row of chips under the top bar */
    @media (max-width:1099.98px){
        .st-layout{display:block}
        .st-nav{top:calc(var(--topbar-h) + var(--ph-nav-h));z-index:30;display:flex;gap:6px;overflow-x:auto;overflow-y:hidden;max-height:none;margin:0 -2rem 16px;padding:10px 2rem;background:#f5f5f5;border:0;border-bottom:1px solid var(--line2);border-radius:0;scrollbar-width:none}
        .st-nav::-webkit-scrollbar{display:none}
        .st-nav .grp{display:none}
        .st-link{flex:none;white-space:nowrap;background:#fff;border:1px solid var(--line2);border-radius:999px;padding:6px 13px}
        .st-link i{display:none}
        .st-link.active{background:var(--navy);border-color:var(--navy);color:#fff}
        .st-link.has-error::after{margin-left:2px}
    }
    @media (max-width:767.98px){
        .st-acc{grid-template-columns:minmax(0,1fr)}
        .st-bhead{display:none}
        .st-bank{grid-template-columns:minmax(0,1fr) minmax(0,1fr);padding:12px;border:1px solid var(--line);border-radius:10px;background:#FAFBFC}
        .st-bank > :nth-child(1),.st-bank > :nth-child(2){grid-column:1 / -1}
        .st-bank > :nth-child(5){grid-column:1 / -1;justify-self:end}
        .st-save{bottom:8px}
    }
    @media (max-width:575.98px){
        .main-content{padding:1rem}
        .main-content .ph-nav{margin:-1rem -1rem 0}
        .st-nav{margin:0 -1rem 14px;padding:10px 1rem}
        .st-cb{padding:14px}
        .st-ch{padding:11px 14px}
        .st-acc{padding:12px 14px}
        .st-linkcard{padding:12px 14px}
        .st .st-sr{gap:12px}
        .st-save{flex-direction:column;align-items:stretch;gap:8px;padding:10px 12px}
        .st-save .d-flex .st-btn{flex:1}
    }
</style>
@endpush

@section('content')
    @php
        // $sections = the sections this person may open (a View tick each; Statuses opens for whoever sees one of its cards), in menu order.
        // The first one is open when the page loads, so someone who has only one lands straight on it.
        $has = fn (string ...$keys) => (bool) array_intersect($keys, $sections);
        $first = $sections[0] ?? null;
        $formSections = array_values(array_diff($sections, ['statuses']));   // the sections saved by the Save button
    @endphp
    <div class="st">
@section('page-heading', 'Hotel settings')
@section('page-sub')
    Profile, pricing, payments, emails and security in one place. Every section is saved together with the Save button.
@endsection
        @if($sections)
        <div class="st-layout" id="stLayout">
            <nav class="st-nav" id="stNav" role="tablist" aria-orientation="vertical" aria-label="Settings sections">
                @foreach(collect(\App\Support\SettingsSections::SECTIONS)->groupBy(fn ($d) => $d[1], true) as $group => $items)
                    @if($has(...$items->keys()->all()))
                        <div class="grp" role="presentation">{{ $group }}</div>
                        @foreach($items as $key => $d)
                            @if($has($key))<a href="#{{ $key }}" class="st-link{{ $first === $key ? ' active' : '' }}" id="{{ $key }}-tab" data-bs-toggle="pill" data-bs-target="#{{ $key }}" role="tab" aria-controls="{{ $key }}" aria-selected="{{ $first === $key ? 'true' : 'false' }}"><i class="bi {{ $d[2] }}"></i>{{ $d[0] }}</a>@endif
                        @endforeach
                    @endif
                @endforeach
            </nav>

            <div>
                @if($formSections)
                <form action="{{ route('admin.settings.update') }}" method="POST" id="settingsForm">
                    @csrf
                    <div class="tab-content">

                        @if($has('general'))
                        {{-- ───────── General ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'general' ? ' active' : '' }}" id="general" role="tabpanel" aria-labelledby="general-tab">
                            <div class="st-ph"><h2>General</h2><p>How the hotel appears on the website, in emails and on invoices.</p></div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Hotel profile</h3></div>
                                <div class="st-cb"><div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="hotel_name">Hotel name <span class="req">*</span></label>
                                        <input type="text" name="hotel_name" id="hotel_name" class="form-control @error('hotel_name') is-invalid @enderror"
                                            value="{{ old('hotel_name', $settings['hotel_name'] ?? '') }}" required>
                                        @error('hotel_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="hotel_tagline">Tagline</label>
                                        <input type="text" name="hotel_tagline" id="hotel_tagline" class="form-control @error('hotel_tagline') is-invalid @enderror"
                                            value="{{ old('hotel_tagline', $settings['hotel_tagline'] ?? '') }}" placeholder="e.g., Luxury Beachfront Resort">
                                        @error('hotel_tagline')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="hotel_description">Description</label>
                                        <textarea name="hotel_description" id="hotel_description" class="form-control @error('hotel_description') is-invalid @enderror" rows="4"
                                            placeholder="Brief description of your hotel...">{{ old('hotel_description', $settings['hotel_description'] ?? '') }}</textarea>
                                        @error('hotel_description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div></div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Contact and address</h3></div>
                                <div class="st-cb"><div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="hotel_email">Email <span class="req">*</span></label>
                                        <input type="email" name="hotel_email" id="hotel_email" class="form-control @error('hotel_email') is-invalid @enderror"
                                            value="{{ old('hotel_email', $settings['hotel_email'] ?? '') }}" required>
                                        @error('hotel_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="hotel_phone">Phone</label>
                                        <input type="tel" name="hotel_phone" id="hotel_phone" class="form-control @error('hotel_phone') is-invalid @enderror"
                                            value="{{ old('hotel_phone', $settings['hotel_phone'] ?? '') }}">
                                        @error('hotel_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="hotel_address">Address</label>
                                        <input type="text" name="hotel_address" id="hotel_address" class="form-control @error('hotel_address') is-invalid @enderror"
                                            value="{{ old('hotel_address', $settings['hotel_address'] ?? '') }}">
                                        @error('hotel_address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="hotel_city">City</label>
                                        <input type="text" name="hotel_city" id="hotel_city" class="form-control @error('hotel_city') is-invalid @enderror"
                                            value="{{ old('hotel_city', $settings['hotel_city'] ?? '') }}">
                                        @error('hotel_city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="hotel_country">Country</label>
                                        <input type="text" name="hotel_country" id="hotel_country" class="form-control @error('hotel_country') is-invalid @enderror"
                                            value="{{ old('hotel_country', $settings['hotel_country'] ?? '') }}">
                                        @error('hotel_country')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div></div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Map</h3></div>
                                <div class="st-cb">
                                    <label class="form-label" for="map_embed">Google Maps embed code</label>
                                    <textarea name="map_embed" id="map_embed" class="form-control" rows="4"
                                        placeholder='Paste the full &lt;iframe ...&gt; embed code from Google Maps here'>{{ old('map_embed', $settings['map_embed'] ?? '') }}</textarea>
                                    <div class="form-text">In Google Maps → Share → Embed a map → Copy HTML. This appears on the Contact page.</div>
                                </div>
                            </div>
                        </section>
                        @endif

                        @if($has('appearance'))
                        {{-- ───────── Appearance ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'appearance' ? ' active' : '' }}" id="appearance" role="tabpanel" aria-labelledby="appearance-tab">
                            <div class="st-ph"><h2>Appearance</h2><p>Logo, brand colour and what the home page shows.</p></div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Logo</h3></div>
                                <div class="st-cb">
                                    <label class="form-label d-block">Logo type</label>
                                    <div class="st-seg mb-4" role="radiogroup" aria-label="Logo type">
                                        <input class="btn-check" type="radio" name="site_logo_type" value="text" id="logo_text"
                                            {{ ($settings['site_logo_type'] ?? 'text') == 'text' ? 'checked' : '' }}>
                                        <label for="logo_text"><i class="bi bi-fonts"></i>Text logo</label>
                                        <input class="btn-check" type="radio" name="site_logo_type" value="image" id="logo_image"
                                            {{ ($settings['site_logo_type'] ?? '') == 'image' ? 'checked' : '' }}>
                                        <label for="logo_image"><i class="bi bi-image"></i>Image logo</label>
                                    </div>

                                    <x-image-picker name="logo_image_id" label="Logo image" type="logo" folder="bellevie_hotel/settings" :value="$logoImage ?? null" />
                                    @error('logo_image_id')<div class="st-err">{{ $message }}</div>@enderror
                                    <div class="form-text">Select or upload a logo image (leave empty to keep the current one).</div>
                                </div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Colour and fonts</h3></div>
                                <div class="st-cb">
                                    <label class="form-label" for="primary_color">Primary colour</label>
                                    <div class="input-group has-validation" style="max-width:320px;">
                                        <input type="color" name="primary_color" id="primary_color"
                                            class="form-control form-control-color @error('primary_color') is-invalid @enderror"
                                            value="{{ old('primary_color', $settings['primary_color'] ?? '#C9A227') }}">
                                        <input type="text" class="form-control @error('primary_color') is-invalid @enderror"
                                            value="{{ old('primary_color', $settings['primary_color'] ?? '#C9A227') }}"
                                            id="colorHex" placeholder="#C9A227" readonly aria-label="Colour code">
                                        @error('primary_color')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="form-text">Default gold colour: #C9A227</div>
                                    <div class="st-note mt-3"><i class="bi bi-fonts"></i><div>The website uses system fonts for optimal performance.</div></div>
                                </div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Featured rooms display</h3></div>
                                <div class="st-cb">
                                    <div class="st-sr">
                                        <div>
                                            <label class="t" for="show_featured_room_price">Show price on featured room cards</label>
                                            <div class="d">Controls whether the room price is visible on the homepage featured rooms section. When off, only the room name and details are displayed.</div>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="show_featured_room_price" value="1" id="show_featured_room_price"
                                                {{ (\App\Models\Setting::get('show_featured_room_price', '1') === '1') ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                        @endif

                        @if($has('social'))
                        {{-- ───────── Social Media ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'social' ? ' active' : '' }}" id="social" role="tabpanel" aria-labelledby="social-tab">
                            <div class="st-ph"><h2>Social Media</h2><p>Links shown on the website. Leave a link empty to hide it.</p></div>
                            <div class="st-card">
                                <div class="st-ch"><h3>Profiles</h3></div>
                                <div class="st-cb"><div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label" for="facebook_url">Facebook URL</label>
                                        <div class="input-group has-validation">
                                            <span class="input-group-text"><i class="bi bi-facebook"></i></span>
                                            <input type="url" name="facebook_url" id="facebook_url" class="form-control @error('facebook_url') is-invalid @enderror"
                                                value="{{ old('facebook_url', $settings['facebook_url'] ?? '') }}" placeholder="https://facebook.com/belleviehotel">
                                            @error('facebook_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="instagram_url">Instagram URL</label>
                                        <div class="input-group has-validation">
                                            <span class="input-group-text"><i class="bi bi-instagram"></i></span>
                                            <input type="url" name="instagram_url" id="instagram_url" class="form-control @error('instagram_url') is-invalid @enderror"
                                                value="{{ old('instagram_url', $settings['instagram_url'] ?? '') }}" placeholder="https://instagram.com/belleviehotel">
                                            @error('instagram_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="twitter_url">Twitter/X URL</label>
                                        <div class="input-group has-validation">
                                            <span class="input-group-text"><i class="bi bi-twitter-x"></i></span>
                                            <input type="url" name="twitter_url" id="twitter_url" class="form-control @error('twitter_url') is-invalid @enderror"
                                                value="{{ old('twitter_url', $settings['twitter_url'] ?? '') }}" placeholder="https://twitter.com/belleviehotel">
                                            @error('twitter_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                    </div>
                                </div></div>
                            </div>
                        </section>
                        @endif

                        @if($has('pricing'))
                        {{-- ───────── Pricing ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'pricing' ? ' active' : '' }}" id="pricing" role="tabpanel" aria-labelledby="pricing-tab">
                            <div class="st-ph"><h2>Pricing</h2><p>Currency, tax and the standard check-in and check-out times.</p></div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Currency and tax</h3></div>
                                <div class="st-cb"><div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="currency">Currency</label>
                                        <input type="text" name="currency" id="currency" class="form-control @error('currency') is-invalid @enderror"
                                            value="{{ old('currency', $settings['currency'] ?? 'USD') }}" placeholder="e.g., USD">
                                        @error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="currency_symbol">Currency symbol</label>
                                        <input type="text" name="currency_symbol" id="currency_symbol" class="form-control @error('currency_symbol') is-invalid @enderror"
                                            value="{{ old('currency_symbol', $settings['currency_symbol'] ?? '$') }}" placeholder="e.g., $">
                                        @error('currency_symbol')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="tax_rate">Tax rate (%)</label>
                                        <input type="number" step="0.01" name="tax_rate" id="tax_rate" class="form-control @error('tax_rate') is-invalid @enderror"
                                            value="{{ old('tax_rate', $settings['tax_rate'] ?? '10') }}">
                                        @error('tax_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="vatLabel">Tax label</label>
                                        <input type="text" name="vat_label" id="vatLabel" maxlength="40" class="form-control @error('vat_label') is-invalid @enderror"
                                            value="{{ old('vat_label', $settings['vat_label'] ?? '') }}" placeholder="VAT">
                                        @error('vat_label')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <div class="form-text">Name of the tax on proforma invoices, e.g. "VAT" or "GST". Leave empty to use VAT.</div>
                                    </div>
                                </div></div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Stay times</h3></div>
                                <div class="st-cb"><div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="check_in_time">Check-in time</label>
                                        <input type="time" name="check_in_time" id="check_in_time" class="form-control @error('check_in_time') is-invalid @enderror"
                                            value="{{ old('check_in_time', $settings['check_in_time'] ?? '15:00') }}">
                                        @error('check_in_time')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="check_out_time">Check-out time</label>
                                        <input type="time" name="check_out_time" id="check_out_time" class="form-control @error('check_out_time') is-invalid @enderror"
                                            value="{{ old('check_out_time', $settings['check_out_time'] ?? '11:00') }}">
                                        @error('check_out_time')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <div class="form-text">A check-out after this time counts as late on the Daily Sheet.</div>
                                    </div>
                                    <div class="col-12"><div class="form-text mt-0">Both times are shown on the website's contact page and in booking emails.</div></div>
                                    <div class="col-12">
                                        <input type="hidden" name="sheet_stay_times_present" value="1">
                                        <div class="st-sr pt-3 border-top">
                                            <div>
                                                <label class="t" for="sheet_auto_continue">Daily Sheet: show guests who are still in after check-out time as CONTINUE</label>
                                                <div class="d">When on, a guest due out today who is still in the house after the check-out time plus the grace ({{ \App\Services\Sheet\DoorCards::graceMinutes() }} minutes, set under Door cards → Set up) shows CONTINUE on the Daily Sheet by itself and is listed under "Auto continued". Nothing about the stay is changed: the planned departure stays, so they show OVERDUE the next day unless someone checks them out or changes the date. When off, they stay CHECKOUT until they are checked out. Open sheets pick the change up within a few seconds, so turn it on in a quiet hour.</div>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="sheet_auto_continue" value="1" id="sheet_auto_continue"
                                                    {{ (old('sheet_auto_continue', \App\Services\Sheet\StayService::autoContinueOn() ? '1' : '0') == '1') ? 'checked' : '' }}>
                                            </div>
                                        </div>
                                    </div>
                                </div></div>
                            </div>
                        </section>
                        @endif

                        @if($has('payments'))
                        {{-- ───────── Payments ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'payments' ? ' active' : '' }}" id="payments" role="tabpanel" aria-labelledby="payments-tab">
                            @php $__banks = old('payment_banks', \App\Models\BookingPayment::banks()); @endphp
                            <input type="hidden" name="payment_settings_present" value="1">
                            <div class="st-ph"><h2>Payments</h2><p>The hotel's bank accounts and the official invoice site.</p></div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Banks</h3><button type="button" class="st-btn gold sm" id="pbAdd"><i class="bi bi-plus-lg"></i> Add bank</button></div>
                                <div class="st-cb">
                                    <p class="st-desc">Card payments name the bank that processed them, and bank transfers the hotel account they were received into. Add the hotel's accounts here; the account number helps staff pick the right one.</p>
                                    <div class="st-bhead"><span>Bank name *</span><span>Account name</span><span>Account number</span><span>SWIFT</span><span></span></div>
                                    <div id="pbList" class="st-list">
                                        @foreach($__banks as $i => $bk)
                                            <div class="st-bank ns-row">
                                                <input type="text" name="payment_banks[{{ $i }}][name]" class="form-control" value="{{ $bk['name'] ?? '' }}" maxlength="120" placeholder="Bank name, e.g. Rawbank" aria-label="Bank name">
                                                <input type="text" name="payment_banks[{{ $i }}][account_name]" class="form-control" value="{{ $bk['account_name'] ?? '' }}" maxlength="160" placeholder="Account name" aria-label="Account name">
                                                <input type="text" name="payment_banks[{{ $i }}][account_number]" class="form-control" value="{{ $bk['account_number'] ?? '' }}" maxlength="60" placeholder="Account number" aria-label="Account number">
                                                <input type="text" name="payment_banks[{{ $i }}][swift]" class="form-control" value="{{ $bk['swift'] ?? '' }}" maxlength="20" placeholder="SWIFT" aria-label="SWIFT">
                                                <button type="button" class="st-btn icon danger ns-del" title="Remove" aria-label="Remove bank"><i class="bi bi-x-lg"></i></button>
                                            </div>
                                        @endforeach
                                    </div>
                                    @error('payment_banks.*.name')<div class="st-err">{{ $message }}</div>@enderror
                                    <template id="pbTpl">
                                        <div class="st-bank ns-row">
                                            <input type="text" data-f="name" class="form-control" maxlength="120" placeholder="Bank name, e.g. Rawbank" aria-label="Bank name">
                                            <input type="text" data-f="account_name" class="form-control" maxlength="160" placeholder="Account name" aria-label="Account name">
                                            <input type="text" data-f="account_number" class="form-control" maxlength="60" placeholder="Account number" aria-label="Account number">
                                            <input type="text" data-f="swift" class="form-control" maxlength="20" placeholder="SWIFT" aria-label="SWIFT">
                                            <button type="button" class="st-btn icon danger ns-del" title="Remove" aria-label="Remove bank"><i class="bi bi-x-lg"></i></button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Normalisée (DGI)</h3></div>
                                <div class="st-cb">
                                    <p class="st-desc">"Send to Normalisée" opens this page in a new tab, where staff create the official invoice, then type its number back here.</p>
                                    <label class="form-label" for="normalisee_url">Normalisée site address</label>
                                    <input type="url" name="normalisee_url" id="normalisee_url" class="form-control @error('normalisee_url') is-invalid @enderror"
                                        value="{{ old('normalisee_url', \App\Http\Controllers\Admin\InvoiceController::normaliseeUrl()) }}">
                                    @error('normalisee_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </section>
                        @endif

                        @if($has('invoices'))
                        {{-- ───────── Invoices ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'invoices' ? ' active' : '' }}" id="invoices" role="tabpanel" aria-labelledby="invoices-tab">
                            @include('admin.settings._invoices')
                        </section>
                        @endif

                        @if($has('bookings'))
                        {{-- ───────── Bookings ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'bookings' ? ' active' : '' }}" id="bookings" role="tabpanel" aria-labelledby="bookings-tab">
                            @php $__reasons = old('no_show_reasons', \App\Models\Booking::noShowReasons()); @endphp
                            <input type="hidden" name="no_show_reasons_present" value="1">
                            <div class="st-ph"><h2>Bookings</h2><p>Choices staff pick from while handling bookings.</p></div>
                            <div class="st-card">
                                <div class="st-ch"><h3>No-show reasons</h3><button type="button" class="st-btn gold sm" id="nsReasonAdd"><i class="bi bi-plus-lg"></i> Add reason</button></div>
                                <div class="st-cb">
                                    <p class="st-desc">Staff pick one of these when they mark a booking as a no-show (they can also choose “Other” and type one). The reason is kept on the booking.</p>
                                    <div id="nsReasonList" class="st-list narrow">
                                        @foreach($__reasons as $r)
                                            <div class="st-item ns-row">
                                                <i class="bi bi-person-x ic"></i>
                                                <input type="text" name="no_show_reasons[]" class="form-control" value="{{ $r }}" maxlength="255" aria-label="No-show reason">
                                                <button type="button" class="st-btn icon danger ns-del" title="Remove" aria-label="Remove reason"><i class="bi bi-x-lg"></i></button>
                                            </div>
                                        @endforeach
                                    </div>
                                    @error('no_show_reasons.*')<div class="st-err">{{ $message }}</div>@enderror
                                    <template id="nsReasonTpl">
                                        <div class="st-item ns-row">
                                            <i class="bi bi-person-x ic"></i>
                                            <input type="text" name="no_show_reasons[]" class="form-control" maxlength="255" placeholder="e.g. Guest did not arrive" aria-label="No-show reason">
                                            <button type="button" class="st-btn icon danger ns-del" title="Remove" aria-label="Remove reason"><i class="bi bi-x-lg"></i></button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </section>
                        @endif

                        @if($has('documents'))
                        {{-- ───────── Documents ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'documents' ? ' active' : '' }}" id="documents" role="tabpanel" aria-labelledby="documents-tab">
                            @php $__dcats = old('document_categories', \App\Models\Document::categories()); @endphp
                            <input type="hidden" name="document_settings_present" value="1">
                            <div class="st-ph"><h2>Documents</h2><p>Contracts and agreements sent for signature.</p></div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Signing links</h3></div>
                                <div class="st-cb">
                                    <p class="st-desc">A link emailed for signature stops working after this many days. Staff then resend it, which sends a new link and a new 6-digit code.</p>
                                    <label class="form-label" for="document_link_days">Links last for</label>
                                    <div class="input-group has-validation" style="max-width:220px;">
                                        <input type="number" name="document_link_days" id="document_link_days" min="1" max="90" class="form-control @error('document_link_days') is-invalid @enderror"
                                            value="{{ old('document_link_days', \App\Models\Document::linkDays()) }}">
                                        <span class="input-group-text">days</span>
                                    </div>
                                    @error('document_link_days')<div class="st-err">{{ $message }}</div>@enderror
                                </div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Categories</h3><button type="button" class="st-btn gold sm" id="docCatAdd"><i class="bi bi-plus-lg"></i> Add category</button></div>
                                <div class="st-cb">
                                    <p class="st-desc">Staff pick one of these when they add a document.</p>
                                    <div id="docCatList" class="st-list narrow">
                                        @foreach($__dcats as $c)
                                            <div class="st-item ns-row">
                                                <i class="bi bi-tag ic"></i>
                                                <input type="text" name="document_categories[]" class="form-control" value="{{ $c }}" maxlength="120" aria-label="Category">
                                                <button type="button" class="st-btn icon danger ns-del" title="Remove" aria-label="Remove category"><i class="bi bi-x-lg"></i></button>
                                            </div>
                                        @endforeach
                                    </div>
                                    @error('document_categories.*')<div class="st-err">{{ $message }}</div>@enderror
                                    <template id="docCatTpl">
                                        <div class="st-item ns-row">
                                            <i class="bi bi-tag ic"></i>
                                            <input type="text" name="document_categories[]" class="form-control" maxlength="120" placeholder="e.g. Conference contract" aria-label="Category">
                                            <button type="button" class="st-btn icon danger ns-del" title="Remove" aria-label="Remove category"><i class="bi bi-x-lg"></i></button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </section>
                        @endif

                        @if($has('leads'))
                        {{-- ───────── Leads & Analytics ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'leads' ? ' active' : '' }}" id="leads" role="tabpanel" aria-labelledby="leads-tab">
                            <div class="st-ph"><h2>Leads &amp; Analytics</h2><p>Enquiry alerts, proforma invoice defaults and website tracking.</p></div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Lead alerts</h3></div>
                                <div class="st-cb">
                                    <label class="form-label" for="lead_alert_email">Lead alert email</label>
                                    <input type="email" name="lead_alert_email" id="lead_alert_email" class="form-control @error('lead_alert_email') is-invalid @enderror"
                                        value="{{ old('lead_alert_email', $settings['lead_alert_email'] ?? '') }}"
                                        placeholder="sales@yourhotel.com — falls back to the Booking Enquiry Email">
                                    @error('lead_alert_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Receives new-enquiry alerts, deal confirmed / lost alerts and the daily 9:00 follow-up reminder.
                                        The reminder needs the Laravel scheduler running (<code>* * * * * php artisan schedule:run</code> in cron).</div>
                                </div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Proforma invoice</h3></div>
                                <div class="st-cb"><div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="hotel_pan_number">Hotel PAN / {{ \App\Models\Setting::vatLabel() }} number</label>
                                        <input type="text" name="hotel_pan_number" id="hotel_pan_number" class="form-control @error('hotel_pan_number') is-invalid @enderror"
                                            value="{{ old('hotel_pan_number', $settings['hotel_pan_number'] ?? '') }}">
                                        @error('hotel_pan_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="service_charge_rate">Default service charge (%)</label>
                                        <input type="number" step="0.01" min="0" name="service_charge_rate" id="service_charge_rate" class="form-control @error('service_charge_rate') is-invalid @enderror"
                                            value="{{ old('service_charge_rate', $settings['service_charge_rate'] ?? '0') }}">
                                        @error('service_charge_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <div class="form-text">{{ \App\Models\Setting::vatLabel() }} uses the Tax Rate and Tax Label from the Pricing section and is skipped for tax-exempt clients.</div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="proforma_bank_details">Bank details (printed on proforma)</label>
                                        <textarea name="proforma_bank_details" id="proforma_bank_details" rows="3" class="form-control @error('proforma_bank_details') is-invalid @enderror"
                                            placeholder="Bank: …&#10;Account name: …&#10;Account no: …">{{ old('proforma_bank_details', $settings['proforma_bank_details'] ?? '') }}</textarea>
                                        @error('proforma_bank_details')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="proforma_terms">Default terms &amp; conditions</label>
                                        <textarea name="proforma_terms" id="proforma_terms" rows="4" class="form-control @error('proforma_terms') is-invalid @enderror">{{ old('proforma_terms', $settings['proforma_terms'] ?? '') }}</textarea>
                                        @error('proforma_terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div></div>
                            </div>

                            @if(auth()->user()->canRoute('admin.settings.rate-types.update'))
                                @include('admin.settings._rate-types')
                            @endif

                            <div class="st-card">
                                <div class="st-ch"><h3>Website analytics</h3></div>
                                <div class="st-cb">
                                    <div class="st-sr">
                                        <div><label class="t" for="analytics_enabled">Track visitor sessions and page views</label></div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="analytics_enabled" value="1" id="analytics_enabled"
                                                {{ (old('analytics_enabled', $settings['analytics_enabled'] ?? '1') == '1') ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <div class="st-sr">
                                        <div><label class="t" for="analytics_respect_dnt">Skip visitors whose browser sends “Do Not Track”</label></div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="analytics_respect_dnt" value="1" id="analytics_respect_dnt"
                                                {{ (old('analytics_respect_dnt', $settings['analytics_respect_dnt'] ?? '0') == '1') ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                        @endif

                        @if($has('email'))
                        {{-- ───────── Email / SMTP ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'email' ? ' active' : '' }}" id="email" role="tabpanel" aria-labelledby="email-tab">
                            <div class="st-ph"><h2>Email / SMTP</h2><p>Where enquiries go and which mailboxes send the system's emails (booking confirmations and so on).</p></div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Enquiries and copies</h3></div>
                                <div class="st-cb"><div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label" for="booking_enquiry_email">Booking enquiry email</label>
                                        <input type="email" name="booking_enquiry_email" id="booking_enquiry_email" class="form-control @error('booking_enquiry_email') is-invalid @enderror"
                                            value="{{ old('booking_enquiry_email', $settings['booking_enquiry_email'] ?? '') }}" placeholder="Where to send booking inquiries">
                                        @error('booking_enquiry_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="mailCcAll">CC every outgoing email</label>
                                        <input type="text" name="mail_cc_all" id="mailCcAll" class="form-control @error('mail_cc_all') is-invalid @enderror"
                                            value="{{ old('mail_cc_all', $settings['mail_cc_all'] ?? '') }}" placeholder="e.g. records@yourhotel.com">
                                        @error('mail_cc_all')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <div class="form-text">Every email the system sends (booking confirmations, lead replies, alerts, review requests…) is copied to this address, except a document's signing link and code, which go to the signer only. Separate several with commas. Leave empty to turn it off.</div>
                                    </div>
                                </div></div>
                            </div>

                            @canroute('admin.email-design.index')
                            <div class="st-card">
                                <div class="st-linkcard">
                                    <div class="ic"><i class="bi bi-palette"></i></div>
                                    <div class="flex-grow-1"><div class="fw-semibold">Email design</div><div class="small text-muted">Logo and footer of every email, and a preview of each email guests, clients and staff receive.</div></div>
                                    <a href="{{ route('admin.email-design.index') }}" class="st-btn sm">Open <i class="bi bi-arrow-right"></i></a>
                                </div>
                            </div>
                            @endcanroute

                            <div class="st-card">
                                <div class="st-ch">
                                    <h3>Sending accounts (SMTP)</h3>
                                    @canroute('admin.settings.mail-accounts.store')
                                    <button type="button" class="st-btn gold sm" data-mail-account="new"><i class="bi bi-plus-lg"></i> Add account</button>
                                    @endcanroute
                                </div>
                                <div class="st-cb pb-0">
                                    <p class="st-desc mb-3">Add one account per mailbox (e.g. reservations@, sales@). The default account sends system emails; each staff member can be given their own under Staffs. Accounts save on their own, straight away; the fields above are saved with the Save button.</p>
                                </div>
                                <div class="st-cb p0">
                                    @forelse($mailAccounts as $acc)
                                        <div class="st-acc {{ $acc->is_active ? '' : 'off' }}">
                                            <div>
                                                <div class="nm">{{ $acc->name }}
                                                    @if($acc->is_default)<span class="st-pill gold">Default</span>@endif
                                                    @unless($acc->is_active)<span class="st-pill">Off</span>@endunless
                                                </div>
                                                <div class="sub">{{ $acc->users_count ? $acc->users_count . ($acc->users_count === 1 ? ' staff member' : ' staff') : 'No staff yet' }}</div>
                                            </div>
                                            <div>
                                                <div class="cap">Sends as</div>
                                                {{ $acc->from_name ?: '—' }}
                                                <div class="sub">{{ $acc->from_address }}</div>
                                            </div>
                                            <div>
                                                <div class="cap">Server</div>
                                                {{ $acc->host }}:{{ $acc->port }}
                                                <div class="sub">{{ $acc->encryption ? strtoupper($acc->encryption) : 'No encryption' }}{{ $acc->username ? ' · ' . $acc->username : '' }}</div>
                                                @if($acc->save_to_sent)
                                                    @if($acc->sent_copy_error)
                                                        <div class="bad" title="{{ $acc->sent_copy_error }}"><i class="bi bi-exclamation-triangle"></i> Sent copy failed — {{ \Illuminate\Support\Str::limit($acc->sent_copy_error, 70) }}</div>
                                                    @else
                                                        <div class="ok"><i class="bi bi-folder-check"></i> Copies to {{ $acc->sent_folder ?: 'Sent folder' }}{{ $acc->sent_copy_at ? ' · last ' . $acc->sent_copy_at->diffForHumans() : '' }}</div>
                                                    @endif
                                                @endif
                                            </div>
                                            <div class="st-acts">
                                                @canroute('admin.settings.mail-accounts.test')
                                                <button type="button" class="st-btn sm" title="Send a test email" data-mail-test="{{ route('admin.settings.mail-accounts.test', $acc) }}" data-mail-test-name="{{ $acc->name }}" data-mail-test-sent="{{ $acc->save_to_sent ? 1 : 0 }}"><i class="bi bi-send"></i> Test</button>
                                                @endcanroute
                                                @canroute('admin.settings.mail-accounts.update')
                                                <button type="button" class="st-btn sm icon" title="Edit" aria-label="Edit {{ $acc->name }}" data-mail-account="{{ json_encode($acc->formData()) }}"><i class="bi bi-pencil"></i></button>
                                                @endcanroute
                                                @canroute('admin.settings.mail-accounts.destroy')
                                                <button type="submit" form="mailDel{{ $acc->id }}" class="st-btn sm icon danger" title="Remove" aria-label="Remove {{ $acc->name }}" data-confirm="Remove the {{ $acc->name }} account?{{ $acc->users_count ? ' Staff using it will send from the default account.' : '' }}"><i class="bi bi-trash"></i></button>
                                                @endcanroute
                                            </div>
                                        </div>
                                    @empty
                                        <div class="st-empty">No accounts yet — emails use the server's default mail settings. Add an account to send from your own mailbox.</div>
                                    @endforelse
                                </div>
                            </div>
                        </section>
                        @endif

                        @if($has('security'))
                        {{-- ───────── Security ───────── --}}
                        <section class="tab-pane st-pane{{ $first === 'security' ? ' active' : '' }}" id="security" role="tabpanel" aria-labelledby="security-tab">
                            @php
                                $__tf = app(\App\Services\TwoFactor::class);
                                $__tfAdmins = \App\Models\User::query()->where('is_active', true)->whereIn('role', ['super_admin', 'manager', 'staff']);
                                $__tfTotal = (clone $__tfAdmins)->count();
                                $__tfReady = (clone $__tfAdmins)->whereNotNull('two_factor_confirmed_at')->count();
                            @endphp
                            <div class="st-ph"><h2>Security</h2><p>Keep bots out, protect sign-ins and guest data.</p></div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Google reCAPTCHA</h3></div>
                                <div class="st-cb">
                                    <div class="st-sr">
                                        <div>
                                            <label class="t" for="recaptcha_enabled">Enable Google reCAPTCHA</label>
                                            <div class="d">Protect the Booking, Contact and Admin Login forms from bots with Google reCAPTCHA (the "I'm not a robot" checkbox).</div>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="recaptcha_enabled" value="1" id="recaptcha_enabled"
                                                {{ (old('recaptcha_enabled', \App\Models\Setting::get('recaptcha_enabled', '0')) == '1') ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <div id="recaptchaFields" style="{{ (\App\Models\Setting::get('recaptcha_enabled', '0') == '1') ? '' : 'display:none;' }}">
                                        <div class="row g-3 pt-3 mt-3 border-top">
                                            <div class="col-md-6">
                                                <label class="form-label" for="recaptcha_site_key">Site key (public key)</label>
                                                <input type="text" name="recaptcha_site_key" id="recaptcha_site_key" class="form-control @error('recaptcha_site_key') is-invalid @enderror"
                                                    value="{{ old('recaptcha_site_key', $settings['recaptcha_site_key'] ?? '') }}" placeholder="6Lc...">
                                                @error('recaptcha_site_key')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="recaptcha_secret_key">Secret key (client secret)</label>
                                                <input type="password" name="recaptcha_secret_key" id="recaptcha_secret_key" class="form-control @error('recaptcha_secret_key') is-invalid @enderror"
                                                    value="{{ old('recaptcha_secret_key', $settings['recaptcha_secret_key'] ?? '') }}" placeholder="6Lc...">
                                                @error('recaptcha_secret_key')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            </div>
                                            <div class="col-12"><div class="form-text mt-0">Get your keys from the
                                                <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener">Google reCAPTCHA Admin Console</a>
                                                — choose reCAPTCHA v2, "I'm not a robot" Checkbox.</div></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch">
                                    <h3>Two-factor sign-in</h3>
                                    @if($__tf->enabled())<span class="st-pill green">On · {{ $__tfReady }} of {{ $__tfTotal }} set up</span>@else<span class="st-pill">Off</span>@endif
                                </div>
                                <div class="st-cb">
                                    <p class="st-desc">Signing in to the admin panel needs the password <em>and</em> a 6-digit code from an authenticator app on the person's phone (Google Authenticator, Microsoft Authenticator…). Applies to everyone, super admins included.</p>
                                    <input type="hidden" name="two_factor_present" value="1">
                                    <div class="st-sr">
                                        <div>
                                            <label class="t" for="two_factor_enabled">Ask for a code from an authenticator app</label>
                                            <div class="d">
                                                @if($__tf->enabled())
                                                    On. {{ $__tfReady }} of {{ $__tfTotal }} active {{ \Illuminate\Support\Str::plural('user', $__tfTotal) }} have set up the app; the rest are asked to at their next admin page.
                                                @else
                                                    When you save with this on, everyone signed in (you too) is asked to scan a QR code with their phone on their next admin page. Lost phone: a super admin resets it under Staffs.
                                                @endif
                                            </div>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="two_factor_enabled" value="1" id="two_factor_enabled" @checked($__tf->enabled())>
                                        </div>
                                    </div>
                                    <div class="st-sr">
                                        <div class="w-100">
                                            <label class="form-label" for="two_factor_remember_days">Remember a device for</label>
                                            <div class="input-group has-validation" style="max-width:240px;">
                                                <input type="number" name="two_factor_remember_days" id="two_factor_remember_days" min="0" max="{{ \App\Services\TwoFactor::MAX_REMEMBER_DAYS }}"
                                                    class="form-control @error('two_factor_remember_days') is-invalid @enderror" value="{{ old('two_factor_remember_days', $__tf->rememberDays()) }}">
                                                <span class="input-group-text">days</span>
                                                @error('two_factor_remember_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            </div>
                                            <div class="form-text">People can tick “Remember this device” when they enter a code; that browser then skips the code for this many days. 0 = always ask. Changing a password, or “Forget remembered devices” under My Account, ends it.</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="st-card">
                                <div class="st-ch"><h3>Protect guest data in the admin panel</h3><span class="sub">Applies to staff only, never to super admins</span></div>
                                <div class="st-cb">
                                    <input type="hidden" name="protect_present" value="1">
                                    <div class="st-sr">
                                        <div>
                                            <label class="t" for="admin_block_copy">Block copying</label>
                                            <div class="d">No text selection, copy, right-click or printing on admin pages (form fields still work). Staff with “Copy, print &amp; screenshot” (Staffs → Guests) are not blocked.</div>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="admin_block_copy" value="1" id="admin_block_copy"
                                                {{ \App\Models\Setting::get('admin_block_copy', '1') === '1' ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <div class="st-sr">
                                        <div>
                                            <label class="t" for="admin_blur_screenshots">Blur the page</label>
                                            <div class="d">Blurs admin pages for staff when a screenshot shortcut starts (Cmd+Shift on a Mac, the Windows key, Alt, PrintScreen; until clicked), when the tab or window isn't active (until they come back), and while developer tools are open (F12 / Inspect shortcuts are blocked too). A plain PrintScreen key, screen recorders and phone cameras can't be detected by a website.</div>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="admin_blur_screenshots" value="1" id="admin_blur_screenshots"
                                                {{ \App\Models\Setting::get('admin_blur_screenshots', '1') === '1' ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                        @endif
                    </div>

                    @canroute('admin.settings.update')
                    <div class="st-save" id="stSave">
                        <div class="st-status"><span class="dot"></span><span id="stStatus">All sections are saved together.</span></div>
                        <div class="d-flex gap-2">
                            <button type="button" class="st-btn" id="stDiscard" hidden>Discard<span class="d-none d-sm-inline"> changes</span></button>
                            <button type="submit" class="st-btn gold"><i class="bi bi-check2"></i> Save settings</button>
                        </div>
                    </div>
                    @endcanroute
                </form>
                @endif

                {{-- Statuses: its own forms and AJAX, so it sits outside the settings form (forms can't be nested) and saves by itself. --}}
                @if($has('statuses'))
                    <div class="tab-content">@include('admin.settings._statuses')</div>
                @endif
            </div>
        </div>
        @else
        <div class="st-card"><div class="st-cb">
            <h2 class="h5 mb-2">Nothing to show yet</h2>
            <p class="mb-0">None of the Settings sections is switched on for you yet. Ask an administrator to tick the sections you need under your permissions.</p>
        </div></div>
        @endif
    </div>

    {{-- Mail account forms live outside the settings form (forms can't be nested). --}}
    @foreach($mailAccounts as $acc)
        <form id="mailDel{{ $acc->id }}" action="{{ route('admin.settings.mail-accounts.destroy', $acc) }}" method="POST" class="d-none">@csrf @method('DELETE')</form>
    @endforeach
    <div class="modal fade" id="mailTestModal" tabindex="-1" aria-labelledby="mailTestTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" id="mailTestForm">
                @csrf
                <div class="modal-header"><h5 class="modal-title" id="mailTestTitle">Send test email</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <label class="form-label" for="mailTestTo">Send the test to <span class="text-danger">*</span></label>
                    <input type="email" name="to" id="mailTestTo" class="form-control" value="{{ old('to', session('mail_test_to', auth()->user()->email ?? '')) }}" required maxlength="255">
                    <div class="d-flex flex-wrap gap-2 mt-2" id="mailTestQuick">
                        @if(auth()->user()->email)<button type="button" class="btn btn-sm btn-light border" data-to="{{ auth()->user()->email }}"><i class="bi bi-person"></i> Me ({{ auth()->user()->email }})</button>@endif
                        @if(session('mail_test_to') && strcasecmp(session('mail_test_to'), (string) auth()->user()->email) !== 0)
                            <button type="button" class="btn btn-sm btn-light border" data-to="{{ session('mail_test_to') }}"><i class="bi bi-clock-history"></i> {{ session('mail_test_to') }}</button>
                        @endif
                    </div>
                    <div class="form-text mt-2">Any address works, such as a Gmail inbox, to check that the email arrives and doesn't land in spam.<span id="mailTestSentNote" class="d-none"> A copy is also saved in this account's Sent folder.</span></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn text-white" style="background:#C9A227;border:none;"><i class="bi bi-send"></i> Send test</button></div>
            </form>
        </div>
    </div>
    <div class="modal fade" id="mailAccountModal" tabindex="-1" aria-labelledby="mailAccountTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form class="modal-content" method="POST" id="mailAccountForm" data-store="{{ route('admin.settings.mail-accounts.store') }}" data-update="{{ route('admin.settings.mail-accounts.update', '__ID__') }}">
                @csrf
                <input type="hidden" name="_method" value="POST" id="maMethod">
                <input type="hidden" name="_account_id" id="maId" value="{{ old('_account_id') }}">
                <div class="modal-header"><h5 class="modal-title" id="mailAccountTitle">Mail account</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Account name <span class="text-danger">*</span></label><input name="name" class="form-control" placeholder="e.g. Reservations" required maxlength="100"></div>
                        <div class="col-md-6"></div>
                        <div class="col-md-6"><label class="form-label">From name</label><input name="from_name" class="form-control" placeholder="e.g. Bellevie Reservations"></div>
                        <div class="col-md-6"><label class="form-label">From email <span class="text-danger">*</span></label><input type="email" name="from_address" class="form-control" placeholder="reservations@yourhotel.com" required></div>
                        <div class="col-md-6"><label class="form-label">Replies go to</label><input type="email" name="reply_to" class="form-control" placeholder="Same as from email"></div>
                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-md-6"><label class="form-label">SMTP host <span class="text-danger">*</span></label><input name="host" class="form-control" placeholder="smtp.gmail.com" required></div>
                        <div class="col-md-3"><label class="form-label">Port <span class="text-danger">*</span></label><input type="number" name="port" class="form-control" value="587" required min="1" max="65535"></div>
                        <div class="col-md-3"><label class="form-label">Encryption</label>
                            <select name="encryption" class="form-select">@foreach(\App\Models\MailAccount::ENCRYPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">Username</label><input name="username" class="form-control" autocomplete="off"></div>
                        <div class="col-md-6"><label class="form-label">Password</label><input type="password" name="password" class="form-control" autocomplete="new-password"><div class="form-text" id="maPwHint"></div></div>
                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-12">
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="save_to_sent" value="1" id="maSaveSent"><label class="form-check-label" for="maSaveSent">Save a copy in the mailbox's Sent folder</label></div>
                            <div class="form-text">SMTP only delivers the email. With this on, the app also puts a copy in the Sent folder over IMAP (same username and password), so it shows in webmail and on phones. Use Test to check it.</div>
                        </div>
                        <div class="col-12" id="maImap">
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label">IMAP host</label><input name="imap_host" class="form-control" placeholder="Same as SMTP host"></div>
                                <div class="col-md-3"><label class="form-label">IMAP port</label><input type="number" name="imap_port" class="form-control" value="993" min="1" max="65535"></div>
                                <div class="col-md-3"><label class="form-label">Encryption</label>
                                    <select name="imap_encryption" class="form-select">@foreach(\App\Models\MailAccount::IMAP_ENCRYPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                                <div class="col-md-6"><label class="form-label">Sent folder</label><input name="sent_folder" class="form-control" placeholder="Find automatically (e.g. INBOX.Sent)"></div>
                            </div>
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-4">
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="maActive" checked><label class="form-check-label" for="maActive">Active</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="maDefault"><label class="form-check-label" for="maDefault">Default account (system emails, staff without their own)</label></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn text-white" style="background:#C9A227;border:none;">Save account</button></div>
            </form>
        </div>
    </div>
@endsection

@push('page_script')
    <script>
        // Mail accounts: add / edit / test modals.
        document.addEventListener('DOMContentLoaded', function () {
            const modalEl = document.getElementById('mailAccountModal');
            if (!modalEl) return;
            const form = document.getElementById('mailAccountForm');
            const modal = new bootstrap.Modal(modalEl);
            const open = (acc) => {
                form.reset();
                const isNew = !acc;
                form.action = isNew ? form.dataset.store : form.dataset.update.replace('__ID__', acc.id);
                document.getElementById('maMethod').value = isNew ? 'POST' : 'PUT';
                document.getElementById('maId').value = isNew ? '' : acc.id;
                document.getElementById('mailAccountTitle').textContent = isNew ? 'Add mail account' : 'Edit ' + acc.name;
                document.getElementById('maPwHint').textContent = !isNew && acc.has_password ? 'Leave blank to keep the saved password.' : '';
                if (acc) {
                    ['name', 'host', 'port', 'username', 'from_address', 'from_name', 'reply_to'].forEach(k => form.elements[k].value = acc[k] ?? '');
                    form.elements.encryption.value = acc.encryption ?? '';
                    document.getElementById('maActive').checked = !!acc.is_active;
                    document.getElementById('maDefault').checked = !!acc.is_default;
                    ['imap_host', 'sent_folder'].forEach(k => form.elements[k].value = acc[k] ?? '');
                    form.elements.imap_port.value = acc.imap_port ?? 993;
                    form.elements.imap_encryption.value = acc.imap_encryption ?? '';
                    document.getElementById('maSaveSent').checked = !!acc.save_to_sent;
                }
                toggleImap();
                modal.show();
            };
            const testModalEl = document.getElementById('mailTestModal');
            const testForm = document.getElementById('mailTestForm');
            const testModal = new bootstrap.Modal(testModalEl);
            document.querySelectorAll('[data-mail-test]').forEach(b => b.addEventListener('click', () => {
                testForm.action = b.dataset.mailTest;
                document.getElementById('mailTestTitle').textContent = 'Send test email — ' + b.dataset.mailTestName;
                document.getElementById('mailTestSentNote').classList.toggle('d-none', b.dataset.mailTestSent !== '1');
                testModal.show();
                testModalEl.addEventListener('shown.bs.modal', () => document.getElementById('mailTestTo').select(), { once: true });
            }));
            document.querySelectorAll('#mailTestQuick [data-to]').forEach(b => b.addEventListener('click', () => {
                document.getElementById('mailTestTo').value = b.dataset.to;
            }));
            testForm.addEventListener('submit', () => testForm.querySelector('[type=submit]').disabled = true);

            const saveSent = document.getElementById('maSaveSent');
            const toggleImap = () => document.getElementById('maImap').classList.toggle('d-none', !saveSent.checked);
            saveSent.addEventListener('change', toggleImap);
            form.elements.imap_encryption.addEventListener('change', e => {
                const port = form.elements.imap_port;
                if (e.target.value === 'ssl' && port.value === '143') port.value = 993;
                if (e.target.value !== 'ssl' && port.value === '993') port.value = 143;
            });
            document.querySelectorAll('[data-mail-account]').forEach(b => b.addEventListener('click', () => {
                open(b.dataset.mailAccount === 'new' ? null : JSON.parse(b.dataset.mailAccount));
            }));
            form.elements.encryption.addEventListener('change', e => {
                const port = form.elements.port;
                if (e.target.value === 'ssl' && port.value === '587') port.value = 465;
                if (e.target.value === 'tls' && port.value === '465') port.value = 587;
            });
        });
    </script>

    <script>
        // List editors: no-show reasons, banks (new rows get the next index) and document categories.
        document.addEventListener('DOMContentLoaded', function () {
            const editors = [
                ['nsReasonList', 'nsReasonAdd', 'nsReasonTpl', null],
                ['pbList', 'pbAdd', 'pbTpl', (row, n) => row.querySelectorAll('[data-f]').forEach(el => el.name = 'payment_banks[' + n + '][' + el.dataset.f + ']')],
                ['docCatList', 'docCatAdd', 'docCatTpl', null],
            ];
            editors.forEach(function ([listId, addId, tplId, name]) {
                const list = document.getElementById(listId);
                if (!list) return;
                let n = list.children.length + 1000;
                document.getElementById(addId).addEventListener('click', () => {
                    const row = document.getElementById(tplId).content.cloneNode(true);
                    if (name) name(row, n++);
                    list.appendChild(row);
                    list.lastElementChild.querySelector('input').focus();
                });
                list.addEventListener('click', e => { const b = e.target.closest('.ns-del'); if (b) b.closest('.ns-row').remove(); });
            });
        });
    </script>

    <script>
        // Menu, saving and small helpers of the settings form.
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('settingsForm');
            const nav = document.getElementById('stNav');
            if (!form || !nav) return;
            const layout = document.getElementById('stLayout');
            const chips = window.matchMedia('(max-width: 1099.98px)');
            let ready = false;

            const linkFor = id => nav.querySelector('[data-bs-target="' + id + '"]');
            const showPane = id => { const l = /^#[\w-]+$/.test(id) ? linkFor(id) : null; if (!l) return false; bootstrap.Tab.getOrCreateInstance(l).show(); return true; };

            nav.addEventListener('shown.bs.tab', function (e) {
                const link = e.target;
                if (history.replaceState) history.replaceState(null, '', window.location.pathname + window.location.search + link.getAttribute('data-bs-target'));
                if (chips.matches && nav.scrollWidth > nav.clientWidth) nav.scrollLeft = link.offsetLeft - (nav.clientWidth - link.offsetWidth) / 2;
                if (ready && layout) {
                    const top = layout.getBoundingClientRect().top + window.scrollY - 76;
                    if (window.scrollY > top) window.scrollTo({ top: Math.max(top, 0) });
                }
            });
            // A section with a problem gets a red dot; open the first one after a failed save, else the one in the address (#email …).
            let firstBad = null;
            form.querySelectorAll('.tab-pane').forEach(p => {
                if (!p.querySelector('.is-invalid, .st-err')) return;
                const l = linkFor('#' + p.id);
                if (l) l.classList.add('has-error');
                firstBad = firstBad || p.id;
            });
            if (firstBad) showPane('#' + firstBad); else showPane(window.location.hash);
            window.addEventListener('hashchange', () => showPane(window.location.hash));   // a link to Settings#email while already here
            setTimeout(() => { ready = true; }, 0);

            // A required field in a hidden section: open that section so the browser can point at it.
            form.addEventListener('invalid', e => {
                const p = e.target.closest('.tab-pane');
                if (p && !p.classList.contains('active')) showPane('#' + p.id);
            }, true);

            // After saving, come back to the same section (the address fragment survives the redirect).
            form.addEventListener('submit', () => { form.action = form.action.split('#')[0] + (window.location.hash || ''); });

            // Save bar: says when something changed.
            const bar = document.getElementById('stSave');
            if (bar) {
                const status = document.getElementById('stStatus');
                const discard = document.getElementById('stDiscard');
                const dirty = () => {
                    if (bar.classList.contains('dirty')) return;
                    bar.classList.add('dirty');
                    status.textContent = 'You have unsaved changes.';
                    discard.hidden = false;
                };
                form.addEventListener('input', dirty);
                form.addEventListener('change', dirty);
                form.addEventListener('click', e => { if (e.target.closest('.ns-del, #nsReasonAdd, #pbAdd, #docCatAdd')) dirty(); });
                document.querySelectorAll('.image-picker-wrap .ip-preview-grid').forEach(g => new MutationObserver(dirty).observe(g, { childList: true }));
                discard.addEventListener('click', () => window.location.reload());
            }

            // Colour picker and its hex text.
            const colorInput = document.querySelector('input[name="primary_color"][type="color"]');
            const hexInput = document.getElementById('colorHex');
            if (colorInput && hexInput) colorInput.addEventListener('input', () => { hexInput.value = colorInput.value; });

            // reCAPTCHA keys only show while it is switched on.
            const rc = document.getElementById('recaptcha_enabled');
            const rcFields = document.getElementById('recaptchaFields');
            if (rc && rcFields) rc.addEventListener('change', () => { rcFields.style.display = rc.checked ? '' : 'none'; });
        });
    </script>
@endpush
