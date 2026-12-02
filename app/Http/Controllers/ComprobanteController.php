<?php

namespace App\Http\Controllers;

use App\DAO\Contracts\ComprobanteDAO;
use App\Models\Comprobante;
use App\Models\Usuario;
use App\Support\CodigoQr;
use App\Support\PdfVista;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** C08: comprobante de demostración. Estas pantallas solo leen datos. */
class ComprobanteController extends Controller
{
    public function __construct(private readonly ComprobanteDAO $comprobantes) {}

    public function mostrar(#[CurrentUser] Usuario $usuario, int $idPedido): View
    {
        return view('comprobantes.mostrar', $this->datos($this->buscar($idPedido, $usuario)) + [
            'plantilla' => $usuario->rol->esPersonal() ? 'layouts.personal' : 'layouts.cliente',
        ]);
    }

    public function pdf(#[CurrentUser] Usuario $usuario, int $idPedido): Response
    {
        $comprobante = $this->buscar($idPedido, $usuario);

        return PdfVista::descargar('comprobantes.pdf', $this->datos($comprobante), "demo-{$comprobante->codigo()}");
    }

    /** Si no existe o el usuario no puede verlo, la respuesta es la misma. */
    private function buscar(int $idPedido, Usuario $usuario): Comprobante
    {
        return $this->comprobantes->buscarParaVer($idPedido, $usuario) ?? abort(404);
    }

    /** @return array{comprobante: Comprobante, qr: string} */
    private function datos(Comprobante $comprobante): array
    {
        return ['comprobante' => $comprobante, 'qr' => CodigoQr::imagen($comprobante->textoQr())];
    }
}
