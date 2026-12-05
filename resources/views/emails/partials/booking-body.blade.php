{{--
    Renders an admin-written email body (plain text with line breaks) and turns
    the send-time shortcodes into HTML:
      [review_button] → gold "Rate your stay" button
      [review_qr]     → QR code image (embedded in the email, so it shows without loading remote images)
--}}
@php
    $html = e($bodyText);

    $button = '';
    $qr = '';
    if (str_contains($bodyText, '[review_button]')) {
        $button = '<a href="' . e($booking->reviewUrl('email')) . '" style="display:inline-block;background:#C9A227;color:#ffffff;text-decoration:none;font-family:Arial,sans-serif;font-weight:bold;font-size:15px;padding:13px 30px;border-radius:6px;">&#9733; Rate your stay</a>';
    }
    if (str_contains($bodyText, '[review_qr]')) {
        $png = \App\Services\QrCode::png($booking->reviewUrl('qr'), 6);
        $src = isset($message) ? $message->embedData($png, 'review-qr.png', 'image/png') : 'data:image/png;base64,' . base64_encode($png);
        $qr  = '<img src="' . $src . '" width="170" height="170" alt="Scan to rate your stay" style="display:inline-block;border:1px solid #eee;border-radius:8px;">';
    }
    $html = str_replace(['[review_button]', '[review_qr]'], [$button, $qr], $html);
@endphp
<div style="font-size:1rem;line-height:1.7;white-space:pre-line;">{!! $html !!}</div>
