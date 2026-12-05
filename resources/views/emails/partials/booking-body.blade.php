{{--
    Renders an admin-written email body (plain text with line breaks) and turns
    the send-time shortcodes into HTML:
      [review_button] → "How was your stay?" box: five star links (each opens the review page with that rating picked) and a gold "Rate your stay" button
      [review_qr]     → QR code image (embedded in the email, so it shows without loading remote images)
    Needs $b (MailBrand::data()), $booking, $bodyText.
--}}
@php
    // Blank lines around a shortcode would add a gap on top of the block's own spacing.
    $html = preg_replace('/[ \t]*\r?\n(?:[ \t]*\r?\n)*[ \t]*(\[review_(?:button|qr)\])[ \t]*(?:\r?\n[ \t]*)*\r?\n/', '$1', e($bodyText));

    $button = '';
    $qr = '';
    if (str_contains($bodyText, '[review_button]')) {
        $url = $booking->reviewUrl('email');
        $stars = '';
        foreach (range(1, 5) as $n) {
            $starUrl = $url . (str_contains($url, '?') ? '&' : '?') . 'rating=' . $n;
            $stars .= '<td style="padding:0 4px;"><a href="' . e($starUrl) . '" title="' . $n . ' star' . ($n > 1 ? 's' : '') . '" style="display:block;width:42px;height:42px;line-height:42px;text-align:center;border-radius:50%;text-decoration:none;font-size:20px;'
                . ($n === 5 ? 'background:' . $b['gold'] . ';color:#FFFFFF;border:1px solid ' . $b['gold'] . ';' : 'background:#FFFFFF;color:' . $b['gold'] . ';border:1px solid #E6DFD0;')
                . '">&#9733;</a></td>';
        }
        $button = '</div>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0;background:#FAF7F0;border:1px solid #E6DFD0;border-radius:4px;"><tr><td align="center" style="padding:28px 20px;">'
            . '<div style="font-family:' . e($b['serif']) . ';font-size:24px;color:' . $b['navy'] . ';font-weight:500;">How was your stay?</div>'
            . '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin-top:16px;"><tr>' . $stars . '</tr></table>'
            . '<div style="font-size:12px;color:#5A5A5A;padding-top:10px;">Tap a star to start your review</div>'
            . '<a href="' . e($url) . '" style="display:inline-block;margin-top:18px;background:' . $b['gold'] . ';color:#FFFFFF;text-decoration:none;font-size:13px;letter-spacing:.14em;font-weight:600;padding:15px 34px;border-radius:2px;">RATE YOUR STAY</a>'
            . '</td></tr></table>'
            . '<div style="white-space:pre-line;">';
    }
    if (str_contains($bodyText, '[review_qr]')) {
        $png = \App\Services\QrCode::png($booking->reviewUrl('qr'), 6);
        $src = isset($message) ? $message->embedData($png, 'review-qr.png', 'image/png') : 'data:image/png;base64,' . base64_encode($png);
        $qr = '</div>'
            . '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:8px auto;"><tr>'
            . '<td valign="middle" style="padding-right:16px;"><img src="' . $src . '" width="110" height="110" alt="Scan to rate your stay" style="display:block;border:1px solid #E6DFD0;border-radius:4px;"></td>'
            . '<td valign="middle" style="font-size:12.5px;color:#5A5A5A;line-height:1.6;max-width:200px;">On your phone?<br>Scan the code to open<br>the review page.</td>'
            . '</tr></table>'
            . '<div style="white-space:pre-line;">';
    }
    $html = str_replace(['[review_button]', '[review_qr]'], [$button, $qr], $html);
@endphp
<div style="font-size:14.5px;line-height:1.75;color:#3A3A3A;white-space:pre-line;">{!! $html !!}</div>
