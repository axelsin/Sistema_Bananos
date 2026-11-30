<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\DTO\RangoFechas;
use App\DAO\Eloquent\Concerns\CargaUsuarios;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Policies\PedidoPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class EloquentPedidoDAO extends EloquentDAO implements PedidoDAO
{
    use CargaUsuarios;

    /** Tamaño de pedido.motivo_cancelacion. */
    private const MAXIMO_MOTIVO = 200;

    public function buscar(int $idPedido): ?Pedido
    {
        $pedido = $this->conDetalle()->find($idPedido);

        if ($pedido !== null) {
            $this->cargarUsuarios([
                [$pedido, 'usuario', 'id_usuario'],
                [$pedido, 'cocinero', 'id_cocinero'],
                [$pedido, 'repartidor', 'id_repartidor'],
                ...$pedido->historial->map(fn ($cambio) => [$cambio, 'usuario', 'id_usuario'])->all(),
            ]);
        }

        return $pedido;
    }

    public function buscarDeUsuario(int $idPedido, int $idUsuario): ?Pedido
    {
        return $this->conDetalle()->with('usuario')->where('id_usuario', $idUsuario)->find($idPedido);
    }

    public function buscarEstadoDeUsuario(int $idPedido, int $idUsuario): ?Pedido
    {
        return Pedido::select('id_pedido', 'id_usuario', 'estado')
            ->with('pago:id_pago,id_pedido,estado')
            ->where('id_usuario', $idUsuario)
            ->find($idPedido);
    }

    public function listarParaCocina(int $idSede): Collection
    {
        return Pedido::select(
            'id_pedido', 'id_usuario', 'id_sede', 'id_repartidor', 'estado', 'tipo_entrega',
            'observaciones', 'fecha_recibido',
        )
            ->with([
                'detalles' => fn ($detalles) => $detalles
                    ->select(
                        'id_detalle', 'id_pedido', 'id_producto', 'nombre_producto', 'cantidad',
                        'nivel_azucar', 'tipo_leche', 'observacion',
                    )
                    ->orderBy('id_detalle'),
                'detalles.producto:id_producto,nombre',
                'detalles.adiciones:id_adicion',
            ])
            ->where('id_sede', $idSede)
            ->whereIn('estado', [EstadoPedido::Recibido, EstadoPedido::Preparacion, EstadoPedido::Listo])
            ->whereHas('pago', fn (Builder $pago) => $pago->where('estado', EstadoPago::Verificado))
            ->orderBy('fecha_recibido')
            ->orderBy('id_pedido')
            ->get();
    }

    public function listarPorRepartir(int $idSede): Collection
    {
        return Pedido::where('id_sede', $idSede)
            ->where('tipo_entrega', TipoEntrega::Domicilio)
            ->where('estado', EstadoPedido::Listo)
            ->whereNull('id_repartidor')
            ->orderBy('fecha_listo')
            ->orderBy('id_pedido')
            ->get();
    }

    public function listarDeRepartidor(int $idRepartidor, int $idSede, RangoFechas $entregados): Collection
    {
        return Pedido::with('usuario:id_usuario,nombre,telefono')
            ->where('id_repartidor', $idRepartidor)
            ->where('id_sede', $idSede)
            ->where(fn (Builder $estados) => $estados
                ->where('estado', EstadoPedido::EnCamino)
                ->orWhere(fn (Builder $entregado) => $this
                    ->enRango($entregado, 'fecha_entrega', $entregados)
                    ->where('estado', EstadoPedido::Entregado)))
            ->orderBy('fecha_listo')
            ->orderBy('id_pedido')
            ->get();
    }

    public function listarGestionDeSede(int $idSede, ?EstadoPedido $estado, int $porPagina = 20): LengthAwarePaginator
    {
        return $this->gestion($estado)->where('id_sede', $idSede)->paginate($porPagina);
    }

    public function listarGestionGlobal(?EstadoPedido $estado, int $porPagina = 20): LengthAwarePaginator
    {
        return $this->gestion($estado)->paginate($porPagina);
    }

    public function historialDeUsuario(int $idUsuario, RangoFechas $rango, int $porPagina = 10): LengthAwarePaginator
    {
        return $this->historial($rango)->where('id_usuario', $idUsuario)->paginate($porPagina);
    }

    public function historialDeUsuarioEnSede(int $idUsuario, int $idSede, RangoFechas $rango, int $porPagina = 10): LengthAwarePaginator
    {
        return $this->historial($rango)
            ->where('id_usuario', $idUsuario)
            ->where('id_sede', $idSede)
            ->paginate($porPagina);
    }

    public function historialDeSede(int $idSede, RangoFechas $rango, int $porPagina = 20): LengthAwarePaginator
    {
        return $this->historial($rango)->where('id_sede', $idSede)->paginate($porPagina);
    }

    public function historialGlobal(RangoFechas $rango, int $porPagina = 20): LengthAwarePaginator
    {
        return $this->historial($rango)->paginate($porPagina);
    }

    public function cambiarEstado(int $idPedido, EstadoPedido $actual, EstadoPedido $nuevo, Usuario $actor): Pedido
    {
        return $this->transaccion($actor->id_usuario, function () use ($idPedido, $actual, $nuevo, $actor) {
            $pedido = $this->bloquear($idPedido);
            Gate::forUser($actor)->authorize('cambiarEstado', [$pedido, $nuevo]);

            if ($pedido->estado !== $actual) {
                throw new ReglaNegocioException('El pedido ya fue actualizado');
            }
            if (! $pedido->puedePasarA($nuevo)) {
                throw new ReglaNegocioException(
                    "El pedido no puede pasar de «{$actual->etiqueta()}» a «{$nuevo->etiqueta()}»."
                );
            }

            if ($nuevo === EstadoPedido::Preparacion) {
                $pedido->id_cocinero = $actor->id_usuario;
            }
            if ($nuevo === EstadoPedido::EnCamino && $actor->rol === RolUsuario::Repartidor) {
                if ($pedido->id_repartidor !== null && $pedido->id_repartidor !== $actor->id_usuario) {
                    throw new ReglaNegocioException('Otro repartidor ya tomó este pedido.');
                }
                $pedido->id_repartidor = $actor->id_usuario;
            }

            // Un solo UPDATE: el trigger escribe una fila de historial y una notificación.
            $pedido->estado = $nuevo;
            $pedido->save();

            return $pedido->refresh();
        });
    }

    public function cancelarPendiente(int $idPedido, ?string $motivo, Usuario $actor): Pedido
    {
        return $this->transaccion($actor->id_usuario, function () use ($idPedido, $motivo, $actor) {
            $pedido = $this->bloquear($idPedido);
            Gate::forUser($actor)->authorize('cancelar', $pedido);

            if ($pedido->estado !== EstadoPedido::PendientePago) {
                throw new ReglaNegocioException('Solo se puede cancelar un pedido pendiente de pago.');
            }

            $pago = $this->bloquearPago($pedido);
            if ($pago?->estado === EstadoPago::Verificado) {
                throw new ReglaNegocioException('El pedido ya está pagado: para cancelarlo hay que registrar el reembolso.');
            }
            if (PedidoPolicy::pagoEnRevision($pago)) {
                throw new ReglaNegocioException('El pedido tiene un pago en revisión y todavía no se puede cancelar.');
            }

            return $this->guardarCancelacion($pedido, $motivo);
        });
    }

    public function marcarRecibido(int $idPedido, ?int $idActor): Pedido
    {
        $this->exigirTransaccion();

        return $this->transaccion($idActor, function () use ($idPedido) {
            $pedido = $this->bloquear($idPedido);
            if ($pedido->estado !== EstadoPedido::PendientePago) {
                throw new ReglaNegocioException("El pedido #{$idPedido} ya no está pendiente de pago.");
            }
            if ($this->bloquearPago($pedido)?->estado !== EstadoPago::Verificado) {
                throw new ReglaNegocioException("El pago del pedido #{$idPedido} aún no está verificado.");
            }

            $pedido->estado = EstadoPedido::Recibido;
            $pedido->save();

            return $pedido->refresh();
        });
    }

    public function cancelarReembolsado(int $idPedido, int $idActor, string $motivo): Pedido
    {
        $this->exigirTransaccion();

        return $this->transaccion($idActor, function () use ($idPedido, $motivo) {
            $pedido = $this->bloquear($idPedido);
            if (! in_array($pedido->estado, [EstadoPedido::PendientePago, EstadoPedido::Recibido], true)) {
                throw new ReglaNegocioException(
                    "El pedido #{$idPedido} no se puede cancelar: está en estado «{$pedido->estado->etiqueta()}»."
                );
            }
            if ($this->bloquearPago($pedido)?->estado !== EstadoPago::Reembolsado) {
                throw new ReglaNegocioException("Registra el reembolso del pedido #{$idPedido} antes de cancelarlo.");
            }

            return $this->guardarCancelacion($pedido, $motivo);
        });
    }

    /** @return Builder<Pedido> */
    private function conDetalle(): Builder
    {
        return Pedido::with([
            'sede', 'detalles.producto', 'detalles.adiciones', 'pago', 'comprobante',
            'detalles' => fn ($detalles) => $detalles->orderBy('id_detalle'),
            'historial' => fn ($historial) => $historial->orderBy('id_historial'),
        ]);
    }

    /** @return Builder<Pedido> */
    private function listado(): Builder
    {
        return Pedido::with(['usuario:id_usuario,nombre', 'sede:id_sede,nombre', 'pago:id_pago,id_pedido,estado'])
            ->orderByDesc('fecha_hora')
            ->orderByDesc('id_pedido');
    }

    /** @return Builder<Pedido> */
    private function gestion(?EstadoPedido $estado): Builder
    {
        return $estado === null
            ? $this->listado()->whereNotIn('estado', [EstadoPedido::Entregado, EstadoPedido::Cancelado])
            : $this->listado()->where('estado', $estado);
    }

    /** @return Builder<Pedido> */
    private function historial(RangoFechas $rango): Builder
    {
        return $this->enRango($this->listado(), 'fecha_hora', $rango);
    }

    /**
     * @param  Builder<Pedido>  $consulta
     * @return Builder<Pedido>
     */
    private function enRango(Builder $consulta, string $columna, RangoFechas $rango): Builder
    {
        return $consulta
            ->when($rango->inicio !== null, fn (Builder $filtro) => $filtro->where($columna, '>=', $rango->inicio))
            ->when($rango->fin !== null, fn (Builder $filtro) => $filtro->where($columna, '<', $rango->fin));
    }

    /** Si el pedido no existe, la respuesta es 404. */
    private function bloquear(int $idPedido): Pedido
    {
        return Pedido::whereKey($idPedido)->lockForUpdate()->firstOrFail();
    }

    /** Se llama siempre después de bloquear el pedido. */
    private function bloquearPago(Pedido $pedido): ?Pago
    {
        return $pedido->pago()->lockForUpdate()->first();
    }

    private function guardarCancelacion(Pedido $pedido, ?string $motivo): Pedido
    {
        $motivo = Str::squish((string) $motivo);

        $pedido->estado = EstadoPedido::Cancelado;
        $pedido->motivo_cancelacion = $motivo === '' ? null : Str::substr($motivo, 0, self::MAXIMO_MOTIVO);
        $pedido->save();

        return $pedido->refresh();
    }
}
