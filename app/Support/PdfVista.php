<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Convierte una vista Blade en un PDF A4 para descargar.
 *
 * La vista solo puede usar CSS propio e imágenes "data:": no se leen archivos ni se
 * descargan recursos de internet, y no se ejecuta PHP ni JavaScript.
 */
final class PdfVista
{
    /** @param array<string, mixed> $datos */
    public static function descargar(string $vista, array $datos, string $archivo): Response
    {
        $pdf = new Dompdf(self::opciones());
        $pdf->setPaper('A4');
        $pdf->loadHtml(view($vista, $datos)->render(), 'UTF-8');
        $pdf->render();
        $contenido = $pdf->output();

        // Los objetos de dompdf se referencian entre sí: sin esto, cada PDF deja ocupados varios MB.
        unset($pdf);
        gc_collect_cycles();

        $archivo = Str::finish(preg_replace('/[^A-Za-z0-9_-]+/', '-', Str::ascii(Str::beforeLast($archivo, '.pdf'))), '.pdf');

        return new Response($contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $archivo),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function opciones(): Options
    {
        // Única carpeta permitida: solo contiene la caché de fuentes de dompdf.
        $carpeta = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($carpeta);

        return (new Options)
            ->setIsRemoteEnabled(false)
            ->setIsPhpEnabled(false)
            ->setIsJavascriptEnabled(false)
            ->setAllowedProtocols(['data://'])
            ->setChroot([$carpeta])
            ->setFontCache($carpeta)
            ->setDefaultFont('DejaVu Sans');
    }
}
