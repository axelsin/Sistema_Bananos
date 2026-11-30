<?php

namespace App\Http\Controllers\Admin;

use App\DAO\Contracts\ReporteDAO;
use App\DAO\Contracts\SedeDAO;
use App\DAO\DTO\ReporteRecaudacion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reportes\FiltroReporteRequest;
use App\Support\PdfVista;
use App\Support\ReporteExcel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/** Reporte de recaudación (RF-13). Solo para el administrador. */
class ReporteController extends Controller
{
    public function __construct(
        private readonly ReporteDAO $reportes,
        private readonly SedeDAO $sedes,
    ) {}

    public function index(FiltroReporteRequest $request): View
    {
        // Si el filtro fue inválido, solo se muestra el formulario con los errores.
        $hayErrores = $request->session()->has('errors');

        return view('admin.reportes.index', [
            'filtros' => $request->validated(),
            'sedes' => $this->sedes->listar(),
            'reporte' => $hayErrores ? null : $this->consultar($request),
        ]);
    }

    public function excel(FiltroReporteRequest $request): Response|RedirectResponse
    {
        return $this->exportar($request, fn (ReporteRecaudacion $reporte, array $encabezado, string $archivo) => ReporteExcel::descargar($reporte, $encabezado, "{$archivo}.xlsx"));
    }

    public function pdf(FiltroReporteRequest $request): Response|RedirectResponse
    {
        return $this->exportar($request, fn (ReporteRecaudacion $reporte, array $encabezado, string $archivo) => PdfVista::descargar('admin.reportes.pdf', compact('reporte', 'encabezado'), "{$archivo}.pdf"));
    }

    /** @param Closure(ReporteRecaudacion, array<string, string>, string): Response $descargar */
    private function exportar(FiltroReporteRequest $request, Closure $descargar): Response|RedirectResponse
    {
        $reporte = $this->consultar($request);

        if (! $reporte->cuadra()) {
            // No se usa back(): la página anterior podría ser esta misma descarga.
            return redirect()
                ->route('admin.reportes.index', $request->validated())
                ->with('error', 'No se puede descargar el reporte porque sus totales no coinciden.');
        }

        $sede = $reporte->idSede === null ? null : $this->sedes->buscar($reporte->idSede);
        $encabezado = [
            'Desde' => $reporte->desde->format('d/m/Y'),
            'Hasta' => $reporte->hasta->format('d/m/Y'),
            'Sede' => $sede->nombre ?? 'Todas las sedes',
            'Generado (hora de Lima)' => CarbonImmutable::now('America/Lima')->format('d/m/Y H:i:s'),
        ];

        return $descargar($reporte, $encabezado, "recaudacion-{$reporte->desde->format('Y-m-d')}-a-{$reporte->hasta->format('Y-m-d')}");
    }

    private function consultar(FiltroReporteRequest $request): ReporteRecaudacion
    {
        $reporte = $this->reportes->recaudacion($request->desde(), $request->hasta(), $request->idSede());

        if (! $reporte->cuadra()) {
            Log::error('Los totales del reporte de recaudación no coinciden.', [
                'desde' => $reporte->desde->format('Y-m-d'),
                'hasta' => $reporte->hasta->format('Y-m-d'),
                'id_sede' => $reporte->idSede,
                'desgloses' => $reporte->descuadres,
            ]);
        }

        return $reporte;
    }
}
