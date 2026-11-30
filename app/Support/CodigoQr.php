<?php

namespace App\Support;

use chillerlan\QRCode\Common\ECICharset;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** Genera el código QR en el servidor, sin enviar datos a otros servicios. */
final class CodigoQr
{
    /** Imagen PNG como "data:", para la pantalla y para el PDF. */
    public static function imagen(string $texto): string
    {
        $qr = new QRCode(new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => true,
            'scale' => 4,
        ]));

        // Indica que el texto es UTF-8, para que el lector muestre bien las tildes.
        return $qr->addEciSegment(ECICharset::ISO_IEC_10646_UTF_8, $texto)->render();
    }
}
