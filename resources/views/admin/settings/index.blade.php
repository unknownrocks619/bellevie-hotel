@extends('layouts.admin')
@section('page-title', 'Settings')
@section('content')
    <div class="card">
        <div class="card-header">Hotel Settings</div>
        <div class="card-body">
            <ul class="nav nav-tabs mb-3" role="tablist" id="settingsTabs">
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark active" id="general-tab" data-bs-toggle="tab"
                        data-bs-target="#general" type="button" role="tab">General</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="appearance-tab" data-bs-toggle="tab"
                        data-bs-target="#appearance" type="button" role="tab">Appearance</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="pricing-tab" data-bs-toggle="tab" data-bs-target="#pricing"
                        type="button" role="tab">Pricing</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="bookings-tab" data-bs-toggle="tab" data-bs-target="#bookings"
                        type="button" role="tab">Bookings</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="email-tab" data-bs-toggle="tab" data-bs-target="#email"
                        type="button" role="tab">Email / SMTP</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="social-tab" data-bs-toggle="tab" data-bs-target="#social"
                        type="button" role="tab">Social Media</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="security-tab" data-bs-toggle="tab" data-bs-target="#security"
                        type="button" role="tab">Security</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="payments-tab" data-bs-toggle="tab" data-bs-target="#payments"
                        type="button" role="tab">Payments</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="invoices-tab" data-bs-toggle="tab" data-bs-target="#invoices"
                        type="button" role="tab">Invoices</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="documents-tab" data-bs-toggle="tab" data-bs-target="#documents"
                        type="button" role="tab">Documents</button>
                </li>
                <li class="nav-item px-1" role="presentation">
                    <button class="nav-link px-3 text-dark" id="leads-tab" data-bs-toggle="tab" data-bs-target="#leads"
                        type="button" role="tab">Leads &amp; Analytics</button>
                </li>
            </ul>

            <form action="{{ route('admin.settings.update') }}" method="POST" id="settingsForm">
                @csrf
                <div class="tab-content">
                    <!-- General Tab -->
                    <div class="tab-pane fade show active" id="general" role="tabpanel">
                        <div class="mb-3">
                            <label class="form-label">Hotel Name</label>
                            <input type="text" name="hotel_name"
                                class="form-control @error('hotel_name') is-invalid @enderror"
                                value="{{ old('hotel_name', $settings['hotel_name'] ?? '') }}" required>
                            @error('hotel_name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Hotel Tagline</label>
                            <input type="text" name="hotel_tagline"
                                class="form-control @error('hotel_tagline') is-invalid @enderror"
                                value="{{ old('hotel_tagline', $settings['hotel_tagline'] ?? '') }}"
                                placeholder="e.g., Luxury Beachfront Resort">
                            @error('hotel_tagline')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Hotel Description</label>
                            <textarea name="hotel_description" class="form-control @error('hotel_description') is-invalid @enderror" rows="4"
                                placeholder="Brief description of your hotel...">{{ old('hotel_description', $settings['hotel_description'] ?? '') }}</textarea>
                            @error('hotel_description')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Hotel Email</label>
                                    <input type="email" name="hotel_email"
                                        class="form-control @error('hotel_email') is-invalid @enderror"
                                        value="{{ old('hotel_email', $settings['hotel_email'] ?? '') }}" required>
                                    @error('hotel_email')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Hotel Phone</label>
                                    <input type="tel" name="hotel_phone"
                                        class="form-control @error('hotel_phone') is-invalid @enderror"
                                        value="{{ old('hotel_phone', $settings['hotel_phone'] ?? '') }}">
                                    @error('hotel_phone')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Hotel Address</label>
                            <input type="text" name="hotel_address"
                                class="form-control @error('hotel_address') is-invalid @enderror"
                                value="{{ old('hotel_address', $settings['hotel_address'] ?? '') }}">
                            @error('hotel_address')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Hotel City</label>
                                    <input type="text" name="hotel_city"
                                        class="form-control @error('hotel_city') is-invalid @enderror"
                                        value="{{ old('hotel_city', $settings['hotel_city'] ?? '') }}">
                                    @error('hotel_city')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Hotel Country</label>
                                    <input type="text" name="hotel_country"
                                        class="form-control @error('hotel_country') is-invalid @enderror"
                                        value="{{ old('hotel_country', $settings['hotel_country'] ?? '') }}">
                                    @error('hotel_country')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Google Maps Embed Code</label>
                            <textarea name="map_embed" class="form-control" rows="4"
                                placeholder='Paste the full &lt;iframe ...&gt; embed code from Google Maps here'>{{ old('map_embed', $settings['map_embed'] ?? '') }}</textarea>
                            <small class="text-muted">In Google Maps → Share → Embed a map → Copy HTML. This appears on the Contact page.</small>
                        </div>

                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save
                            General Settings</button>
                        @endcanroute
                    </div>

                    <!-- Appearance Tab -->
                    <div class="tab-pane fade" id="appearance" role="tabpanel">
                        <div class="mb-3">
                            <label class="form-label">Logo Type</label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="site_logo_type" value="text"
                                    id="logo_text"
                                    {{ ($settings['site_logo_type'] ?? 'text') == 'text' ? 'checked' : '' }}>
                                <label class="form-check-label" for="logo_text">Text Logo</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="site_logo_type" value="image"
                                    id="logo_image" {{ ($settings['site_logo_type'] ?? '') == 'image' ? 'checked' : '' }}>
                                <label class="form-check-label" for="logo_image">Image Logo</label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <x-image-picker name="logo_image_id" label="Logo Image" type="logo" folder="bellevie_hotel/settings" :value="$logoImage ?? null" />
                            @error('logo_image_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            <small class="text-muted">Select or upload a logo image (leave empty to keep current)</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Primary Color</label>
                            <div class="input-group">
                                <input type="color" name="primary_color"
                                    class="form-control form-control-color @error('primary_color') is-invalid @enderror"
                                    value="{{ old('primary_color', $settings['primary_color'] ?? '#C9A227') }}"
                                    style="max-width: 60px;">
                                <input type="text" class="form-control @error('primary_color') is-invalid @enderror"
                                    value="{{ old('primary_color', $settings['primary_color'] ?? '#C9A227') }}"
                                    id="colorHex" placeholder="#C9A227" readonly>
                                @error('primary_color')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <small class="text-muted">Default gold color: #C9A227</small>
                        </div>

                        <div class="alert alert-info">
                            <strong>Website Font Preview:</strong> The website uses system fonts for optimal performance.
                        </div>

                        {{-- ── Featured Rooms Display ── --}}
                        <hr class="my-4">
                        <h6 class="fw-bold mb-3" style="color:#0D1B2A;">Featured Rooms Display</h6>

                        <div class="card border-0 shadow-sm p-3 mb-3" style="border-radius:10px;background:#fafafa;">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="fw-semibold mb-1" style="font-size:.9rem;color:#0D1B2A;">
                                        Show Price on Featured Room Cards
                                    </p>
                                    <p class="text-muted mb-0" style="font-size:.8rem;">
                                        Controls whether the room price is visible on the homepage featured rooms section.
                                        When off, only the room name and details are displayed.
                                    </p>
                                </div>
                                <div class="form-check form-switch ms-4" style="flex-shrink:0;">
                                    <input class="form-check-input" type="checkbox"
                                           name="show_featured_room_price" value="1"
                                           id="show_featured_room_price"
                                           style="width:2.4em;height:1.3em;cursor:pointer;"
                                           {{ (\App\Models\Setting::get('show_featured_room_price', '1') === '1') ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold ms-1" for="show_featured_room_price"
                                           style="font-size:.82rem;color:#C9A227;cursor:pointer;">
                                        On
                                    </label>
                                </div>
                            </div>
                        </div>

                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save
                            Appearance Settings</button>
                        @endcanroute
                    </div>

                    <!-- Pricing Tab -->
                    <div class="tab-pane fade" id="pricing" role="tabpanel">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Currency</label>
                                    <input type="text" name="currency"
                                        class="form-control @error('currency') is-invalid @enderror"
                                        value="{{ old('currency', $settings['currency'] ?? 'USD') }}"
                                        placeholder="e.g., USD">
                                    @error('currency')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Currency Symbol</label>
                                    <input type="text" name="currency_symbol"
                                        class="form-control @error('currency_symbol') is-invalid @enderror"
                                        value="{{ old('currency_symbol', $settings['currency_symbol'] ?? '$') }}"
                                        placeholder="e.g., $">
                                    @error('currency_symbol')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Tax Rate (%)</label>
                                <input type="number" step="0.01" name="tax_rate"
                                    class="form-control @error('tax_rate') is-invalid @enderror"
                                    value="{{ old('tax_rate', $settings['tax_rate'] ?? '10') }}">
                                @error('tax_rate')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="vatLabel">Tax Label</label>
                                <input type="text" name="vat_label" id="vatLabel" maxlength="40"
                                    class="form-control @error('vat_label') is-invalid @enderror"
                                    value="{{ old('vat_label', $settings['vat_label'] ?? '') }}" placeholder="VAT">
                                @error('vat_label')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <small class="text-muted">Name of the tax on proforma invoices, e.g. "VAT" or "GST". Leave empty to use VAT.</small>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Check-in Time</label>
                                    <input type="time" name="check_in_time"
                                        class="form-control @error('check_in_time') is-invalid @enderror"
                                        value="{{ old('check_in_time', $settings['check_in_time'] ?? '15:00') }}">
                                    @error('check_in_time')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Check-out Time</label>
                                    <input type="time" name="check_out_time"
                                        class="form-control @error('check_out_time') is-invalid @enderror"
                                        value="{{ old('check_out_time', $settings['check_out_time'] ?? '11:00') }}">
                                    @error('check_out_time')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save
                            Pricing Settings</button>
                        @endcanroute
                    </div>

                    <!-- Email / SMTP Tab -->
                    <div class="tab-pane fade" id="email" role="tabpanel">
                        <div class="alert alert-info mb-3">
                            <i class="bi bi-info-circle"></i> These settings configure transactional emails (booking
                            confirmations, etc.)
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Booking Enquiry Email</label>
                            <input type="email" name="booking_enquiry_email"
                                class="form-control @error('booking_enquiry_email') is-invalid @enderror"
                                value="{{ old('booking_enquiry_email', $settings['booking_enquiry_email'] ?? '') }}"
                                placeholder="Where to send booking inquiries">
                            @error('booking_enquiry_email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="mailCcAll">CC every outgoing email</label>
                            <input type="text" name="mail_cc_all" id="mailCcAll"
                                class="form-control @error('mail_cc_all') is-invalid @enderror"
                                value="{{ old('mail_cc_all', $settings['mail_cc_all'] ?? '') }}"
                                placeholder="e.g. records@yourhotel.com">
                            @error('mail_cc_all')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <small class="text-muted">Every email the system sends (booking confirmations, lead replies, alerts, review requests…) is copied to this address. Separate several with commas. Leave empty to turn it off.</small>
                        </div>

                        @canroute('admin.email-design.index')
                        <div class="d-flex align-items-center gap-3 border rounded p-3 mt-4" style="background:#C9A2270a;">
                            <i class="bi bi-palette fs-4" style="color:#8A6D12;"></i>
                            <div class="flex-grow-1"><div class="fw-semibold">Email design</div><div class="small text-muted">Logo and footer of every email, and a preview of each email guests, clients and staff receive.</div></div>
                            <a href="{{ route('admin.email-design.index') }}" class="btn btn-sm btn-outline-secondary text-nowrap">Open <i class="bi bi-arrow-right"></i></a>
                        </div>
                        @endcanroute
                        <div class="d-flex justify-content-between align-items-end mt-4 mb-2">
                            <div>
                                <h6 class="mb-0">Sending accounts (SMTP)</h6>
                                <div class="text-muted small">Add one account per mailbox (e.g. reservations@, sales@). The default account sends system emails; each staff member can be given their own under Staffs.</div>
                            </div>
                            @canroute('admin.settings.mail-accounts.store')
                            <button type="button" class="btn btn-sm text-white text-nowrap flex-shrink-0" style="background:#C9A227;border:none;" data-mail-account="new"><i class="bi bi-plus-lg"></i> Add account</button>
                            @endcanroute
                        </div>
                        <div class="table-responsive border rounded mb-3">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light"><tr><th class="ps-3">Account</th><th>Sends as</th><th>Server</th><th class="text-center">Staff</th><th class="text-end pe-3"></th></tr></thead>
                                <tbody>
                                @forelse($mailAccounts as $acc)
                                    <tr class="{{ $acc->is_active ? '' : 'text-muted' }}">
                                        <td class="ps-3">
                                            <span class="fw-semibold">{{ $acc->name }}</span>
                                            @if($acc->is_default)<span class="badge ms-1" style="background:#C9A22720;color:#8A6D12;border:1px solid #C9A22740;">Default</span>@endif
                                            @unless($acc->is_active)<span class="badge bg-light text-secondary border ms-1">Off</span>@endunless
                                        </td>
                                        <td>{{ $acc->from_name ?: '—' }}<div class="small text-muted">{{ $acc->from_address }}</div></td>
                                        <td class="small">{{ $acc->host }}:{{ $acc->port }}<div class="text-muted">{{ $acc->encryption ? strtoupper($acc->encryption) : 'No encryption' }}{{ $acc->username ? ' · ' . $acc->username : '' }}</div>
                                            @if($acc->save_to_sent)
                                                @if($acc->sent_copy_error)
                                                    <div class="text-danger" title="{{ $acc->sent_copy_error }}"><i class="bi bi-exclamation-triangle"></i> Sent copy failed — {{ \Illuminate\Support\Str::limit($acc->sent_copy_error, 70) }}</div>
                                                @else
                                                    <div class="text-success"><i class="bi bi-folder-check"></i> Copies to {{ $acc->sent_folder ?: 'Sent folder' }}{{ $acc->sent_copy_at ? ' · last ' . $acc->sent_copy_at->diffForHumans() : '' }}</div>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="text-center">{{ $acc->users_count ?: '—' }}</td>
                                        <td class="text-end pe-3 text-nowrap">
                                            @canroute('admin.settings.mail-accounts.test')
                                            <button type="button" class="btn btn-sm btn-outline-secondary" title="Send a test email" data-mail-test="{{ route('admin.settings.mail-accounts.test', $acc) }}" data-mail-test-name="{{ $acc->name }}" data-mail-test-sent="{{ $acc->save_to_sent ? 1 : 0 }}"><i class="bi bi-send"></i> Test</button>
                                            @endcanroute
                                            @canroute('admin.settings.mail-accounts.update')
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-mail-account="{{ json_encode($acc->formData()) }}"><i class="bi bi-pencil"></i></button>
                                            @endcanroute
                                            @canroute('admin.settings.mail-accounts.destroy')
                                            <button type="submit" form="mailDel{{ $acc->id }}" class="btn btn-sm btn-outline-danger" data-confirm="Remove the {{ $acc->name }} account?{{ $acc->users_count ? ' Staff using it will send from the default account.' : '' }}"><i class="bi bi-trash"></i></button>
                                            @endcanroute
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-4">No accounts yet — emails use the server's default mail settings. Add an account to send from your own mailbox.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>

                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save Email
                            Settings</button>
                        <span class="text-muted small ms-2">Saves the booking enquiry email. Accounts save on their own.</span>
                        @endcanroute
                    </div>

                    <!-- Social Media Tab -->
                    <div class="tab-pane fade" id="social" role="tabpanel">
                        <div class="mb-3">
                            <label class="form-label">Facebook URL</label>
                            <input type="url" name="facebook_url"
                                class="form-control @error('facebook_url') is-invalid @enderror"
                                value="{{ old('facebook_url', $settings['facebook_url'] ?? '') }}"
                                placeholder="https://facebook.com/belleviehotel">
                            @error('facebook_url')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Instagram URL</label>
                            <input type="url" name="instagram_url"
                                class="form-control @error('instagram_url') is-invalid @enderror"
                                value="{{ old('instagram_url', $settings['instagram_url'] ?? '') }}"
                                placeholder="https://instagram.com/belleviehotel">
                            @error('instagram_url')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Twitter/X URL</label>
                            <input type="url" name="twitter_url"
                                class="form-control @error('twitter_url') is-invalid @enderror"
                                value="{{ old('twitter_url', $settings['twitter_url'] ?? '') }}"
                                placeholder="https://twitter.com/belleviehotel">
                            @error('twitter_url')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save
                            Social Media Settings</button>
                        @endcanroute
                    </div>

                    <!-- Security Tab -->
                    <div class="tab-pane fade" id="security" role="tabpanel">
                        <div class="alert alert-info mb-3">
                            <i class="bi bi-shield-lock"></i>
                            Protect the Booking, Contact and Admin Login forms from bots with Google reCAPTCHA
                            (the "I'm not a robot" checkbox).
                        </div>

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox"
                                   name="recaptcha_enabled" value="1" id="recaptcha_enabled"
                                   style="width:2.4em;height:1.3em;cursor:pointer;"
                                   {{ (old('recaptcha_enabled', \App\Models\Setting::get('recaptcha_enabled', '0')) == '1') ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold ms-1" for="recaptcha_enabled">
                                Enable Google reCAPTCHA
                            </label>
                        </div>

                        <div id="recaptchaFields"
                             style="{{ (\App\Models\Setting::get('recaptcha_enabled', '0') == '1') ? '' : 'display:none;' }}">
                            <div class="mb-3">
                                <label class="form-label">Site Key (Public Key)</label>
                                <input type="text" name="recaptcha_site_key"
                                    class="form-control @error('recaptcha_site_key') is-invalid @enderror"
                                    value="{{ old('recaptcha_site_key', $settings['recaptcha_site_key'] ?? '') }}"
                                    placeholder="6Lc...">
                                @error('recaptcha_site_key')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Secret Key (Client Secret)</label>
                                <input type="password" name="recaptcha_secret_key"
                                    class="form-control @error('recaptcha_secret_key') is-invalid @enderror"
                                    value="{{ old('recaptcha_secret_key', $settings['recaptcha_secret_key'] ?? '') }}"
                                    placeholder="6Lc...">
                                @error('recaptcha_secret_key')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <small class="text-muted">
                                    Get your keys from the
                                    <a href="https://www.google.com/recaptcha/admin" target="_blank">Google reCAPTCHA Admin Console</a>
                                    — choose reCAPTCHA v2, "I'm not a robot" Checkbox.
                                </small>
                            </div>
                        </div>

                        <hr class="my-4">
                        @php
                            $__tf = app(\App\Services\TwoFactor::class);
                            $__tfAdmins = \App\Models\User::query()->where('is_active', true)->whereIn('role', ['super_admin', 'manager', 'staff']);
                            $__tfTotal = (clone $__tfAdmins)->count();
                            $__tfReady = (clone $__tfAdmins)->whereNotNull('two_factor_confirmed_at')->count();
                        @endphp
                        <h6 class="fw-semibold mb-1"><i class="bi bi-shield-lock me-1"></i>Two-factor sign-in</h6>
                        <p class="text-muted small mb-3">Signing in to the admin panel needs the password <em>and</em> a 6-digit code from an authenticator app on the person's phone (Google Authenticator, Microsoft Authenticator…). Applies to everyone, super admins included.</p>
                        <input type="hidden" name="two_factor_present" value="1">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="two_factor_enabled" value="1" id="two_factor_enabled" style="width:2.4em;height:1.3em;cursor:pointer;"
                                   @checked($__tf->enabled())>
                            <label class="form-check-label fw-semibold ms-1" for="two_factor_enabled">Ask for a code from an authenticator app</label>
                            <div class="small text-muted ms-1">
                                @if($__tf->enabled())
                                    On. {{ $__tfReady }} of {{ $__tfTotal }} active {{ \Illuminate\Support\Str::plural('user', $__tfTotal) }} have set up the app; the rest are asked to at their next admin page.
                                @else
                                    When you save with this on, everyone signed in (you too) is asked to scan a QR code with their phone on their next admin page. Lost phone: a super admin resets it under Staffs.
                                @endif
                            </div>
                        </div>
                        <div class="mb-4 ms-1" style="max-width:360px;">
                            <label class="form-label fw-semibold mb-1" for="two_factor_remember_days">Remember a device for</label>
                            <div class="input-group">
                                <input type="number" name="two_factor_remember_days" id="two_factor_remember_days" min="0" max="{{ \App\Services\TwoFactor::MAX_REMEMBER_DAYS }}"
                                       class="form-control @error('two_factor_remember_days') is-invalid @enderror" value="{{ old('two_factor_remember_days', $__tf->rememberDays()) }}">
                                <span class="input-group-text">days</span>
                                @error('two_factor_remember_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="form-text">People can tick “Remember this device” when they enter a code; that browser then skips the code for this many days. 0 = always ask. Changing a password, or “Forget remembered devices” under My Account, ends it.</div>
                        </div>

                        <hr class="my-4">
                        <h6 class="fw-semibold mb-1"><i class="bi bi-eye-slash me-1"></i>Protect guest data in the admin panel</h6>
                        <p class="text-muted small mb-3">Applies to staff only, never to super admins.</p>
                        <input type="hidden" name="protect_present" value="1">
                        <div class="form-check form-switch mb-4">
                            <input class="form-check-input" type="checkbox" name="admin_block_copy" value="1" id="admin_block_copy" style="width:2.4em;height:1.3em;cursor:pointer;"
                                   {{ \App\Models\Setting::get('admin_block_copy', '1') === '1' ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold ms-1" for="admin_block_copy">Block copying</label>
                            <div class="small text-muted ms-1">No text selection, copy, right-click or printing on admin pages (form fields still work). Staff with “Copy, print &amp; screenshot” (Staffs → Guests) are not blocked.</div>
                        </div>
                        <div class="form-check form-switch mb-4">
                            <input class="form-check-input" type="checkbox" name="admin_blur_screenshots" value="1" id="admin_blur_screenshots" style="width:2.4em;height:1.3em;cursor:pointer;"
                                   {{ \App\Models\Setting::get('admin_blur_screenshots', '1') === '1' ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold ms-1" for="admin_blur_screenshots">Blur the page</label>
                            <div class="small text-muted ms-1">Blurs admin pages for staff when a screenshot shortcut starts (Cmd+Shift on a Mac, the Windows key, Alt, PrintScreen; until clicked), when the tab or window isn't active (until they come back), and while developer tools are open (F12 / Inspect shortcuts are blocked too). A plain PrintScreen key, screen recorders and phone cameras can't be detected by a website.</div>
                        </div>

                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save
                            Security Settings</button>
                        @endcanroute
                    </div>

                    <!-- Bookings Tab -->
                    <div class="tab-pane fade" id="bookings" role="tabpanel">
                        @php $__reasons = old('no_show_reasons', \App\Models\Booking::noShowReasons()); @endphp
                        <h6 class="mb-1">No-show reasons</h6>
                        <p class="text-muted small mb-3">Staff pick one of these when they mark a booking as a no-show (they can also choose “Other” and type one). The reason is kept on the booking.</p>
                        <input type="hidden" name="no_show_reasons_present" value="1">
                        <div id="nsReasonList" class="d-flex flex-column gap-2 mb-2" style="max-width:640px;">
                            @foreach($__reasons as $r)
                                <div class="input-group input-group-sm ns-row">
                                    <span class="input-group-text bg-white"><i class="bi bi-person-x text-muted"></i></span>
                                    <input type="text" name="no_show_reasons[]" class="form-control" value="{{ $r }}" maxlength="255">
                                    <button type="button" class="btn btn-outline-secondary ns-del" title="Remove"><i class="bi bi-x-lg"></i></button>
                                </div>
                            @endforeach
                        </div>
                        @error('no_show_reasons.*')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        <button type="button" class="btn btn-sm btn-outline-secondary mb-4" id="nsReasonAdd"><i class="bi bi-plus-lg me-1"></i>Add reason</button>
                        <template id="nsReasonTpl">
                            <div class="input-group input-group-sm ns-row">
                                <span class="input-group-text bg-white"><i class="bi bi-person-x text-muted"></i></span>
                                <input type="text" name="no_show_reasons[]" class="form-control" maxlength="255" placeholder="e.g. Guest did not arrive">
                                <button type="button" class="btn btn-outline-secondary ns-del" title="Remove"><i class="bi bi-x-lg"></i></button>
                            </div>
                        </template>
                        <div>
                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save Booking Settings</button>
                        @endcanroute
                        </div>
                    </div>

                    <!-- Payments Tab -->
                    <div class="tab-pane fade" id="payments" role="tabpanel">
                        @php $__banks = old('payment_banks', \App\Models\BookingPayment::banks()); @endphp
                        <input type="hidden" name="payment_settings_present" value="1">
                        <h6 class="mb-1">Banks</h6>
                        <p class="text-muted small mb-3">Card payments name the bank that processed them, and bank transfers the hotel account they were received into. Add the hotel's accounts here; the account number helps staff pick the right one.</p>
                        <div class="d-none d-md-flex gap-2 small text-muted mb-1" style="max-width:900px;"><span style="flex:2;">Bank name *</span><span style="flex:2;">Account name</span><span style="flex:2;">Account number</span><span style="flex:1.3;">SWIFT</span><span style="width:38px;"></span></div>
                        <div id="pbList" class="d-flex flex-column gap-2 mb-2" style="max-width:900px;">
                            @foreach($__banks as $i => $bk)
                                <div class="d-flex flex-wrap flex-md-nowrap gap-2 ns-row">
                                    <input type="text" name="payment_banks[{{ $i }}][name]" class="form-control form-control-sm" style="flex:2;" value="{{ $bk['name'] ?? '' }}" maxlength="120" placeholder="e.g. Rawbank" aria-label="Bank name">
                                    <input type="text" name="payment_banks[{{ $i }}][account_name]" class="form-control form-control-sm" style="flex:2;" value="{{ $bk['account_name'] ?? '' }}" maxlength="160" aria-label="Account name">
                                    <input type="text" name="payment_banks[{{ $i }}][account_number]" class="form-control form-control-sm" style="flex:2;" value="{{ $bk['account_number'] ?? '' }}" maxlength="60" aria-label="Account number">
                                    <input type="text" name="payment_banks[{{ $i }}][swift]" class="form-control form-control-sm" style="flex:1.3;" value="{{ $bk['swift'] ?? '' }}" maxlength="20" aria-label="SWIFT">
                                    <button type="button" class="btn btn-sm btn-outline-secondary ns-del" title="Remove"><i class="bi bi-x-lg"></i></button>
                                </div>
                            @endforeach
                        </div>
                        @error('payment_banks.*.name')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        <button type="button" class="btn btn-sm btn-outline-secondary mb-4" id="pbAdd"><i class="bi bi-plus-lg me-1"></i>Add bank</button>
                        <template id="pbTpl">
                            <div class="d-flex flex-wrap flex-md-nowrap gap-2 ns-row">
                                <input type="text" data-f="name" class="form-control form-control-sm" style="flex:2;" maxlength="120" placeholder="e.g. Rawbank" aria-label="Bank name">
                                <input type="text" data-f="account_name" class="form-control form-control-sm" style="flex:2;" maxlength="160" aria-label="Account name">
                                <input type="text" data-f="account_number" class="form-control form-control-sm" style="flex:2;" maxlength="60" aria-label="Account number">
                                <input type="text" data-f="swift" class="form-control form-control-sm" style="flex:1.3;" maxlength="20" aria-label="SWIFT">
                                <button type="button" class="btn btn-sm btn-outline-secondary ns-del" title="Remove"><i class="bi bi-x-lg"></i></button>
                            </div>
                        </template>

                        <h6 class="mb-1">Normalisée (DGI)</h6>
                        <p class="text-muted small mb-2">"Send to Normalisée" opens this page in a new tab, where staff create the official invoice, then type its number back here.</p>
                        <input type="url" name="normalisee_url" class="form-control form-control-sm mb-4 @error('normalisee_url') is-invalid @enderror" style="max-width:520px;" value="{{ old('normalisee_url', \App\Http\Controllers\Admin\InvoiceController::normaliseeUrl()) }}">
                        <div>
                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save Payment Settings</button>
                        @endcanroute
                        </div>
                    </div>

                    <!-- Documents Tab -->
                    <div class="tab-pane fade" id="documents" role="tabpanel">
                        @php $__dcats = old('document_categories', \App\Models\Document::categories()); @endphp
                        <input type="hidden" name="document_settings_present" value="1">
                        <h6 class="mb-1">Signing links</h6>
                        <p class="text-muted small mb-2">A link emailed for signature stops working after this many days. Staff then resend it, which sends a new link and a new 6-digit code.</p>
                        <div class="input-group input-group-sm mb-1" style="max-width:220px;">
                            <input type="number" name="document_link_days" min="1" max="90" class="form-control @error('document_link_days') is-invalid @enderror"
                                value="{{ old('document_link_days', \App\Models\Document::linkDays()) }}">
                            <span class="input-group-text">days</span>
                        </div>
                        @error('document_link_days')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        <h6 class="mb-1 mt-4">Categories</h6>
                        <p class="text-muted small mb-3">Staff pick one of these when they add a document.</p>
                        <div id="docCatList" class="d-flex flex-column gap-2 mb-2" style="max-width:640px;">
                            @foreach($__dcats as $c)
                                <div class="input-group input-group-sm ns-row">
                                    <span class="input-group-text bg-white"><i class="bi bi-tag text-muted"></i></span>
                                    <input type="text" name="document_categories[]" class="form-control" value="{{ $c }}" maxlength="120">
                                    <button type="button" class="btn btn-outline-secondary ns-del" title="Remove"><i class="bi bi-x-lg"></i></button>
                                </div>
                            @endforeach
                        </div>
                        @error('document_categories.*')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        <button type="button" class="btn btn-sm btn-outline-secondary mb-4" id="docCatAdd"><i class="bi bi-plus-lg me-1"></i>Add category</button>
                        <template id="docCatTpl">
                            <div class="input-group input-group-sm ns-row">
                                <span class="input-group-text bg-white"><i class="bi bi-tag text-muted"></i></span>
                                <input type="text" name="document_categories[]" class="form-control" maxlength="120" placeholder="e.g. Conference contract">
                                <button type="button" class="btn btn-outline-secondary ns-del" title="Remove"><i class="bi bi-x-lg"></i></button>
                            </div>
                        </template>
                        <div>
                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save Document Settings</button>
                        @endcanroute
                        </div>
                    </div>

                    <!-- Leads & Analytics Tab -->
                    <div class="tab-pane fade" id="invoices" role="tabpanel">
                        @include('admin.settings._invoices')
                    </div>

                    <div class="tab-pane fade" id="leads" role="tabpanel">
                        <h6 class="mb-3">Lead Alerts</h6>
                        <div class="mb-3">
                            <label class="form-label">Lead Alert Email</label>
                            <input type="email" name="lead_alert_email"
                                class="form-control @error('lead_alert_email') is-invalid @enderror"
                                value="{{ old('lead_alert_email', $settings['lead_alert_email'] ?? '') }}"
                                placeholder="sales@yourhotel.com — falls back to the Booking Enquiry Email">
                            @error('lead_alert_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <small class="text-muted">Receives new-enquiry alerts, deal confirmed / lost alerts and the daily 9:00 follow-up reminder.
                                The reminder needs the Laravel scheduler running (<code>* * * * * php artisan schedule:run</code> in cron).</small>
                        </div>

                        <h6 class="mt-4 mb-3">Proforma Invoice</h6>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Hotel PAN / {{ \App\Models\Setting::vatLabel() }} Number</label>
                                <input type="text" name="hotel_pan_number" class="form-control"
                                    value="{{ old('hotel_pan_number', $settings['hotel_pan_number'] ?? '') }}">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Default Service Charge (%)</label>
                                <input type="number" step="0.01" min="0" name="service_charge_rate" class="form-control"
                                    value="{{ old('service_charge_rate', $settings['service_charge_rate'] ?? '0') }}">
                                <small class="text-muted">{{ \App\Models\Setting::vatLabel() }} uses the Tax Rate and Tax Label from the Pricing tab and is skipped for tax-exempt clients.</small>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Bank Details (printed on proforma)</label>
                            <textarea name="proforma_bank_details" rows="3" class="form-control"
                                placeholder="Bank: …&#10;Account name: …&#10;Account no: …">{{ old('proforma_bank_details', $settings['proforma_bank_details'] ?? '') }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Default Terms &amp; Conditions</label>
                            <textarea name="proforma_terms" rows="4" class="form-control">{{ old('proforma_terms', $settings['proforma_terms'] ?? '') }}</textarea>
                        </div>

                        <h6 class="mt-4 mb-3">Website Analytics</h6>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="analytics_enabled" value="1" id="analytics_enabled"
                                {{ (old('analytics_enabled', $settings['analytics_enabled'] ?? '1') == '1') ? 'checked' : '' }}>
                            <label class="form-check-label" for="analytics_enabled">Track visitor sessions and page views</label>
                        </div>
                        <div class="form-check form-switch mb-4">
                            <input class="form-check-input" type="checkbox" name="analytics_respect_dnt" value="1" id="analytics_respect_dnt"
                                {{ (old('analytics_respect_dnt', $settings['analytics_respect_dnt'] ?? '0') == '1') ? 'checked' : '' }}>
                            <label class="form-check-label" for="analytics_respect_dnt">Skip visitors whose browser sends “Do Not Track”</label>
                        </div>

                        @canroute('admin.settings.update')
                        <button type="submit" class="btn btn-primary" style="background:#C9A227;border:none;">Save
                            Leads &amp; Analytics Settings</button>
                        @endcanroute
                    </div>
                </div>
            </form>
        </div>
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
                        <div class="col-12 d-flex gap-4">
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="maActive" checked><label class="form-check-label" for="maActive">Active</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="maDefault"><label class="form-check-label" for="maDefault">Default account (system emails, staff without their own)</label></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn text-white" style="background:#C9A227;border:none;">Save account</button></div>
            </form>
        </div>
    </div>

    <script>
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
        // No-show reasons: add / remove rows.
        document.addEventListener('DOMContentLoaded', function () {
            const list = document.getElementById('nsReasonList');
            if (!list) return;
            document.getElementById('nsReasonAdd').addEventListener('click', () => {
                list.appendChild(document.getElementById('nsReasonTpl').content.cloneNode(true));
                list.lastElementChild.querySelector('input').focus();
            });
            list.addEventListener('click', e => { const b = e.target.closest('.ns-del'); if (b) b.closest('.ns-row').remove(); });
        });

        // Banks (Payments tab): add / remove rows; new rows get the next index.
        document.addEventListener('DOMContentLoaded', function () {
            const list = document.getElementById('pbList');
            if (!list) return;
            let n = list.children.length + 1000;
            document.getElementById('pbAdd').addEventListener('click', () => {
                const row = document.getElementById('pbTpl').content.cloneNode(true);
                row.querySelectorAll('[data-f]').forEach(el => el.name = 'payment_banks[' + n + '][' + el.dataset.f + ']');
                n++;
                list.appendChild(row);
                list.lastElementChild.querySelector('input').focus();
            });
            list.addEventListener('click', e => { const b = e.target.closest('.ns-del'); if (b) b.closest('.ns-row').remove(); });
        });

        // Document categories: add / remove rows.
        document.addEventListener('DOMContentLoaded', function () {
            const list = document.getElementById('docCatList');
            if (!list) return;
            document.getElementById('docCatAdd').addEventListener('click', () => {
                list.appendChild(document.getElementById('docCatTpl').content.cloneNode(true));
                list.lastElementChild.querySelector('input').focus();
            });
            list.addEventListener('click', e => { const b = e.target.closest('.ns-del'); if (b) b.closest('.ns-row').remove(); });
        });

        // Remember active tab based on URL hash
        document.addEventListener('DOMContentLoaded', function() {
            const hash = window.location.hash;
            if (hash) {
                const tabButton = document.querySelector(`button[data-bs-target="${hash}"]`);
                if (tabButton) {
                    const tab = new bootstrap.Tab(tabButton);
                    tab.show();
                }
            }

            // Update URL hash when tab changes
            document.getElementById('settingsTabs').addEventListener('shown.bs.tab', function(e) {
                const target = e.target.getAttribute('data-bs-target');
                window.location.hash = target;
            });

            // Sync color input with hex text
            const colorInput = document.querySelector('input[name="primary_color"][type="color"]');
            const hexInput = document.getElementById('colorHex');
            if (colorInput && hexInput) {
                colorInput.addEventListener('change', function() {
                    hexInput.value = this.value;
                });
            }

            // Show/hide reCAPTCHA key fields based on the enable checkbox
            const recaptchaCheckbox = document.getElementById('recaptcha_enabled');
            const recaptchaFields = document.getElementById('recaptchaFields');
            if (recaptchaCheckbox && recaptchaFields) {
                recaptchaCheckbox.addEventListener('change', function() {
                    recaptchaFields.style.display = this.checked ? '' : 'none';
                });
            }
        });
    </script>
@endsection
