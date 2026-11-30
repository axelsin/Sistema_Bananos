<?php

namespace Tests\Feature\Facturacion;

use App\Support\PdfVista;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class ResumenYPdfTest extends TestCase
{
    public function test_el_igv_se_muestra_incluido_y_no_se_suma(): void
    {
        $this->blade('<x-resumen-montos subtotal="24.00" envio="5.00" />')
            ->assertSeeInOrder(['Envío', 'S/ 5.00', 'Total', 'S/ 29.00', 'IGV incluido', 'S/ 4.42']);
    }

    public function test_el_envio_puede_estar_por_definir(): void
    {
        $this->blade('<x-resumen-montos subtotal="29.00" :envio="null" />')
            ->assertSeeInOrder(['Por definir', 'Total sin envío', 'S/ 29.00', 'S/ 4.42']);
    }

    public function test_el_pdf_se_descarga_sin_guardarse_en_cache(): void
    {
        $carpeta = storage_path('framework/testing/vistas-pdf');
        File::ensureDirectoryExists($carpeta);
        File::put("{$carpeta}/prueba.blade.php", '<p>Hola, {{ $nombre }}</p>');
        View::addNamespace('prueba', $carpeta);

        try {
            $respuesta = PdfVista::descargar('prueba::prueba', ['nombre' => 'Ñandú'], "../boleta ñ\r\n.pdf");
        } finally {
            File::deleteDirectory($carpeta);
        }

        $this->assertStringStartsWith('%PDF-', $respuesta->getContent());
        $this->assertSame('application/pdf', $respuesta->headers->get('Content-Type'));
        $this->assertTrue($respuesta->headers->hasCacheControlDirective('private'));
        $this->assertTrue($respuesta->headers->hasCacheControlDirective('no-store'));
        $this->assertMatchesRegularExpression('/\Aattachment; filename="?[A-Za-z0-9_-]+\.pdf"?\z/', $respuesta->headers->get('Content-Disposition'));
    }

    public function test_el_pdf_no_lee_archivos_ni_internet_ni_ejecuta_codigo(): void
    {
        $opciones = PdfVista::opciones();

        $this->assertFalse($opciones->getIsRemoteEnabled());
        $this->assertFalse($opciones->getIsPhpEnabled());
        $this->assertFalse($opciones->getIsJavascriptEnabled());
        $this->assertSame(['data://'], array_keys($opciones->getAllowedProtocols()));
        $this->assertSame([storage_path('framework/cache/dompdf')], $opciones->getChroot());
    }
}
