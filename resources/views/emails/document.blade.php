{{--
    Emails for CRM → Documents (banner style).
    Vars: $kind (sign_link | sign_code | attachment | signed_copy), $subject, $bodyText (shortcodes already replaced except
    [sign_button] / [sign_code]), $documentTitle, $signUrl (link email), $code (code email; "••••••" in previews and copies).
--}}
@extends('emails.layouts.brand')
@php
    $b = \App\Support\MailBrand::data();
    $variant = 'banner';
    $pageTitle = $subject ?? $documentTitle;
    $preheader = [
        'sign_link'   => 'Please review and sign ' . $documentTitle . '.',
        'sign_code'   => 'Your code to open ' . $documentTitle . '.',
        'attachment'  => $documentTitle . ' is attached for your signature.',
        'signed_copy' => 'Your signed copy of ' . $documentTitle . '.',
    ][$kind] ?? null;
    $footerReason = 'You received this email because ' . $b['name'] . ' sent you a document to sign.';

    // Blank lines around a block shortcode would add a gap on top of the block's own spacing.
    $html = preg_replace('/[ \t]*\r?\n(?:[ \t]*\r?\n)*[ \t]*(\[sign_(?:button|code)\])[ \t]*(?:\r?\n[ \t]*)*\r?\n/', '$1', e($bodyText));
    $button = '</div><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:10px 0;"><tr><td align="center" style="padding:8px 0;">'
        . '<a href="' . e($signUrl ?? '#') . '" style="display:inline-block;background:' . $b['gold'] . ';color:#FFFFFF;text-decoration:none;font-size:13px;letter-spacing:.14em;font-weight:600;padding:16px 38px;border-radius:2px;">REVIEW AND SIGN</a>'
        . '</td></tr></table><div style="white-space:pre-line;">';
    $codeBlock = '</div><table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:10px auto;"><tr><td align="center" style="padding:18px 34px;background:#FAF7F0;border:1px solid #E6DFD0;border-radius:4px;">'
        . '<div style="font-size:11px;letter-spacing:.2em;color:' . $b['goldText'] . ';font-weight:600;padding-bottom:6px;">YOUR CODE</div>'
        . '<div style="font-family:Consolas,Menlo,monospace;font-size:34px;letter-spacing:.35em;color:' . $b['navy'] . ';font-weight:700;">' . e($code ?? '••••••') . '</div>'
        . '</td></tr></table><div style="white-space:pre-line;">';
    $html = str_replace(['[sign_button]', '[sign_code]'], [$button, $codeBlock], $html);
@endphp

@section('content')
    <tr>
        <td class="em-pad" style="padding:34px 48px 36px;">
            <div style="font-size:14.5px;line-height:1.75;color:#3A3A3A;white-space:pre-line;">{!! $html !!}</div>
        </td>
    </tr>
@endsection
