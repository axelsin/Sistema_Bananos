<?php

namespace Tests\Feature\Facturacion;

use App\DAO\Contracts\ComprobanteDAO;
use App\Enums\RolUsuario;
use App\Enums\TipoComprobante;
use App\Models\Comprobante;
use App\Support\CodigoQr;
use chillerlan\QRCode\QRCode;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class ComprobanteTest extends TestCase
{
    use CreaPagosEnMemoria;
    use CreaUsuariosEnMemoria;

    public function test_el_qr_lleva_el_aviso_y_no_lleva_datos_personales(): void
    {
        $comprobante = $this->comprobanteEnMemoria([
            'tipo' => TipoComprobante::Factura, 'serie' => 'DF01',
            'doc_cliente' => '20000000001', 'razon_social' => 'Empresa de prueba',
        ]);

        $texto = "DOCUMENTO ACADÉMICO – SIN VALIDEZ TRIBUTARIA\nDF01-00000012\n30/11/2026\nTotal: S/ 29.00";
        $this->assertSame($texto, $comprobante->textoQr());

        $imagen = CodigoQr::imagen($texto);
        $this->assertStringStartsWith('data:image/png;base64,', $imagen);
        $png = base64_decode(substr($imagen, strlen('data:image/png;base64,')), true);
        $this->assertSame($texto, (new QRCode)->readFromBlob($png)->data);
    }

    public function test_la_pantalla_muestra_el_aviso_y_los_nombres_guardados(): void
    {
        $this->simular($this->comprobanteEnMemoria());

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente))
            ->get('/pedidos/5/comprobante')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeInOrder([Comprobante::AVISO, 'BOLETA DEMO', 'DB01-00000012', 'RUC emisor: no aplica (demo)'])
            ->assertSeeInOrder(['Jugo guardado', 'Chía guardada', 'S/ 29.00', 'S/ 24.58', 'IGV (18 %), incluido', 'S/ 4.42'])
            ->assertDontSee('Nombre nuevo')
            ->assertDontSee('SUNAT')
            ->assertDontSee('ANULADO');
    }

    public function test_una_factura_anulada_se_marca_y_escapa_los_datos(): void
    {
        $this->simular($this->comprobanteEnMemoria([
            'tipo' => TipoComprobante::Factura, 'serie' => 'DF01', 'anulado' => true,
            'doc_cliente' => '20000000001', 'razon_social' => '<script>alert(1)</script>',
        ]));

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador))
            ->get('/pedidos/5/comprobante')
            ->assertOk()
            ->assertSeeInOrder(['ANULADO', 'FACTURA DEMO', '20000000001'])
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_el_aviso_sale_en_todas_las_paginas_del_pdf(): void
    {
        $this->simular($this->comprobanteEnMemoria(['anulado' => true], lineas: 80));

        $respuesta = $this->actingAs($this->usuarioEnMemoria(RolUsuario::Caja))
            ->get('/pedidos/5/comprobante/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertDownload('demo-DB01-00000012.pdf');

        $pdf = $respuesta->getContent();
        $paginas = preg_match_all('#/Type /Page\b(?!s)#', $pdf);
        $texto = $this->textoDelPdf($pdf);

        $this->assertGreaterThan(1, $paginas);
        $this->assertSame($paginas, substr_count($texto, $this->utf16(Comprobante::AVISO)));
        $this->assertSame($paginas, substr_count($texto, $this->utf16('ANULADO')));
        $this->assertStringContainsString($this->utf16('BOLETA DEMO'), $texto);
    }

    #[DataProvider('rutas')]
    public function test_no_existe_para_quien_no_puede_verlo(string $ruta): void
    {
        $this->simular(null);

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente))->get($ruta)->assertNotFound();
    }

    #[DataProvider('rutas')]
    public function test_cocina_y_reparto_no_entran(string $ruta): void
    {
        $this->mock(ComprobanteDAO::class)->shouldNotReceive('buscarParaVer');

        $this->get($ruta)->assertRedirect(route('login'));
        foreach ([RolUsuario::Cocina, RolUsuario::Repartidor] as $rol) {
            $this->actingAs($this->usuarioEnMemoria($rol))->get($ruta)->assertForbidden();
        }
    }

    /** @return list<array{string}> */
    public static function rutas(): array
    {
        return [['/pedidos/5/comprobante'], ['/pedidos/5/comprobante/pdf']];
    }

    private function simular(?Comprobante $comprobante): void
    {
        // Cualquier otro método haría fallar la prueba: esta pantalla solo lee.
        $this->mock(ComprobanteDAO::class)->shouldReceive('buscarParaVer')->once()->andReturn($comprobante);
    }

    private function textoDelPdf(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $partes);

        return implode("\n", array_map(fn (string $parte) => (string) @gzuncompress($parte), $partes[1]));
    }

    /** dompdf guarda así el texto que usa la fuente DejaVu Sans. */
    private function utf16(string $texto): string
    {
        return mb_convert_encoding($texto, 'UTF-16BE', 'UTF-8');
    }
}
