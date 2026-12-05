<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode as Generator;
use chillerlan\QRCode\QROptions;

/** Small wrapper around chillerlan/php-qrcode for review links. */
class QrCode
{
    /** Inline SVG markup (for admin screens). */
    public static function svg(string $data): string
    {
        return (new Generator(new QROptions([
            'outputType'   => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel'     => EccLevel::M,
            'addQuietzone' => true,
            'drawLightModules' => false,
        ])))->render($data);
    }

    /** Raw PNG bytes (for embedding in emails, which can't show SVG). */
    public static function png(string $data, int $scale = 8): string
    {
        return (new Generator(new QROptions([
            'outputType'   => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => false,
            'eccLevel'     => EccLevel::M,
            'scale'        => $scale,
            'addQuietzone' => true,
        ])))->render($data);
    }
}
