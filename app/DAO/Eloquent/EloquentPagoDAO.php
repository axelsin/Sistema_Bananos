<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\ComprobanteDAO;
use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\NotificacionDAO;
use App\DAO\Contracts\PagoDAO;
use App\DAO\Contracts\PedidoDAO;
use App\DAO\Eloquent\Concerns\CargaUsuarios;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoComprobante;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Exceptions\ReglaNegocioException;
use App\Models\Comprobante;
use App\Models\DetallePedido;
use App\Models\HistorialPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;
use SensitiveParameter;

class EloquentPagoDAO extends EloquentDAO implements PagoDAO
{
    use CargaUsuarios;

    public function __construct(
        private readonly PedidoDAO $pedidos,
        private readonly InventarioDAO $inventarios,
        private readonly ComprobanteDAO $comprobantes,
        private readonly NotificacionDAO $notificaciones,
    ) {}

    public function buscarPorPedido(int $idPedido): ?Pago
    {
        return Pago::with('verificador')->where('id_pedido', $idPedido)->first();
    }

    public function buscarPedidoDeCliente(int $idPedido, int $idUsuario): ?Pedido
    {
        return Pedido::with('pago', 'sede', 'comprobante')->where('id_usuario', $idUsuario)->find($idPedido);
    }

    public function buscarParaCaja(int $idPago, Usuario $actor): ?Pago
    {
        $pago = Pago::with([
            'pedido.sede', 'pedido.comprobante', 'pedido.detalles.producto', 'pedido.detalles.adiciones',
            'historial' => fn ($historial) => $historial->orderBy('id_historial_pago'),
        ])->find($idPago);

        if ($pago === null || ! Pago::puedeAtenderlo($actor, $pago->pedido)) {
            return null;
        }

        $this->cargarUsuarios([
            [$pago, 'verificador', 'id_verificador'],
            [$pago->pedido, 'usuario', 'id_usuario'],
            ...$pago->historial->map(fn ($cambio) => [$cambio, 'usuario', 'id_usuario'])->all(),
        ]);

        return $pago;
    }

    public function listarParaCaja(Usuario $actor, array $filtros = [], int $porPagina = 20): LengthAwarePaginator
    {
        $this->exigirRol($actor, RolUsuario::Caja, RolUsuario::Administrador);

        $esAdministrador = $actor->rol === RolUsuario::Administrador;
        // Ninguna sede tiene el id 0: una cuenta de caja sin sede no ve ningún pedido.
        $idSede = $esAdministrador ? ($filtros['id_sede'] ?? null) : ($actor->id_sede ?? 0);
        $estado = EstadoPago::tryFrom($filtros['estado'] ?? '');
        $abiertos = $estado === null || $estado === EstadoPago::Pendiente;

        return Pedido::with('usuario', 'sede', 'pago')
            ->withExists(['pago as en_revision' => fn ($pago) => $pago->where('estado', EstadoPago::Pendiente)])
            ->when($idSede !== null, fn ($pedidos) => $pedidos->where('id_sede', $idSede))
            ->when($abiertos, fn ($pedidos) => $pedidos->where('estado', EstadoPedido::PendientePago))
            ->when($estado !== null, fn ($pedidos) => $pedidos->whereRelation('pago', 'estado', $estado))
            ->when(($filtros['estado'] ?? null) === 'sin_pago', fn ($pedidos) => $pedidos->doesntHave('pago'))
            ->orderByDesc('en_revision')
            ->orderBy('id_pedido', $abiertos ? 'asc' : 'desc')
            ->paginate($porPagina)
            ->withQueryString();
    }

    public function tieneReferenciaRepetida(Pago $pago): bool
    {
        if ($pago->referencia === null) {
            return false;
        }

        // Sin guiones, para detectar la misma operación aunque se haya escrito de otra forma.
        return Pago::whereKeyNot($pago->id_pago)
            ->where('metodo', $pago->metodo)
            ->where('billetera', $pago->billetera)
            ->whereRaw("replace(referencia, '-', '') = ?", [str_replace('-', '', $pago->referencia)])
            ->exists();
    }

    public function consultarFaltantes(Pedido $pedido): array
    {
        if ($pedido->id_sede === null) {
            return [];
        }

        // El mismo producto puede estar en varias líneas.
        $cantidades = DetallePedido::where('id_pedido', $pedido->id_pedido)
            ->get(['id_producto', 'cantidad'])
            ->groupBy('id_producto')
            ->map(fn ($lineas) => (int) $lineas->sum('cantidad'))
            ->all();

        return $cantidades === []
            ? []
            : Pago::soloSinStock($this->inventarios->consultarFaltantes($pedido->id_sede, $cantidades));
    }

    public function registrar(int $idPedido, int $idUsuario, #[SensitiveParameter] array $datos): Pago
    {
        return $this->operar($idUsuario, function () use ($idPedido, $idUsuario, $datos) {
            $pedido = Pedido::whereKey($idPedido)->where('id_usuario', $idUsuario)->lockForUpdate()->firstOrFail();

            return $this->guardar($pedido, $datos, $idUsuario);
        });
    }

    public function registrarCobro(int $idPedido, int $intento, #[SensitiveParameter] array $datos, Usuario $actor): Pago
    {
        $this->exigirRol($actor, RolUsuario::Caja, RolUsuario::Administrador);
        if (MedioPago::from($datos['medio'])->esBilletera()) {
            throw new ReglaNegocioException('En caja solo se registran cobros en efectivo o con tarjeta.');
        }

        return $this->operar($actor->id_usuario, function () use ($idPedido, $intento, $datos, $actor) {
            $pedido = $this->bloquearPedido($idPedido, $actor);

            return $this->guardar($pedido, $datos, $actor->id_usuario, $intento);
        });
    }

    public function confirmar(int $idPago, int $intento, #[SensitiveParameter] ?string $referencia, Usuario $actor): Comprobante
    {
        $this->exigirRol($actor, RolUsuario::Caja, RolUsuario::Administrador);

        try {
            return $this->operar($actor->id_usuario, function () use ($idPago, $intento, $referencia, $actor) {
                [$pedido, $pago] = $this->bloquear($idPago, $actor);
                $idPedido = $pedido->id_pedido;

                $comprobante = $this->comprobantes->buscarPorPedido($idPedido);
                if ($pago->estado === EstadoPago::Verificado && $comprobante?->anulado === false) {
                    return $comprobante;
                }

                $this->exigirPendiente($pedido, $pago, $intento);
                if ($pago->monto !== $pedido->total) {
                    throw new ReglaNegocioException('El monto del pago no coincide con el total del pedido.');
                }
                $medio = $pago->medio();
                if ($medio === null) {
                    throw new ReglaNegocioException('Este método de pago ya no se acepta. Recházalo para que el cliente elija otro.');
                }
                $this->exigirMedioPermitido($medio, $pedido);
                if ($medio === MedioPago::Tarjeta) {
                    $pago->referencia = $this->exigirReferencia($referencia);
                } elseif ($medio->esBilletera() && blank($pago->referencia)) {
                    throw new ReglaNegocioException('El pago no tiene número de operación. Recházalo para que el cliente lo corrija.');
                }

                $this->cambiarEstado($pago, EstadoPago::Verificado, $actor->id_usuario, $pago->referencia);
                $this->inventarios->descontarPorPedido($idPedido, $actor->id_usuario);
                $this->pedidos->marcarRecibido($idPedido, $actor->id_usuario);

                return $this->comprobantes->emitir($idPedido);
            });
        } catch (StockInsuficienteException $error) {
            throw new ReglaNegocioException(
                'No se confirmó el pago. '.$error->getMessage().' El pago sigue pendiente: repón el stock e inténtalo de nuevo, '.
                'o pide al administrador que revise si corresponde una devolución.'
            );
        }
    }

    public function rechazar(int $idPago, int $intento, string $motivo, Usuario $actor): Pago
    {
        $this->exigirRol($actor, RolUsuario::Caja, RolUsuario::Administrador);

        return $this->operar($actor->id_usuario, function () use ($idPago, $intento, $motivo, $actor) {
            [$pedido, $pago] = $this->bloquear($idPago, $actor);
            $this->exigirPendiente($pedido, $pago, $intento);

            $pago->motivo_rechazo = $motivo;
            $this->cambiarEstado($pago, EstadoPago::Rechazado, $actor->id_usuario, $pago->referencia, $motivo);
            $this->notificaciones->crear(
                $pedido->id_usuario,
                $pedido->id_pedido,
                "El pago de tu pedido #{$pedido->id_pedido} fue rechazado: {$motivo}",
            );

            return $pago->refresh();
        });
    }

    public function reembolsar(int $idPago, int $intento, #[SensitiveParameter] array $datos, Usuario $actor): Pago
    {
        $this->exigirRol($actor, RolUsuario::Administrador);

        return $this->operar($actor->id_usuario, function () use ($idPago, $intento, $datos, $actor) {
            [$pedido, $pago] = $this->bloquear($idPago, $actor);
            $idActor = $actor->id_usuario;
            $motivo = $datos['motivo'];

            if ($pago->estado === EstadoPago::Reembolsado) {
                return $pago;
            }
            $this->exigirIntento($pago, $intento);

            if (! $pago->sePuedeReembolsar($pedido)) {
                throw new ReglaNegocioException('Este pago no se puede reembolsar en su estado actual.');
            }
            $enRevision = $pago->estado === EstadoPago::Pendiente;
            if ($enRevision && blank($pago->referencia)) {
                throw new ReglaNegocioException('El pago no tiene número de operación, así que no se puede comprobar el abono.');
            }
            if ($enRevision && ! ($datos['abono_recibido'] ?? false)) {
                throw new ReglaNegocioException('Confirma que el dinero llegó. Si no llegó, rechaza el pago.');
            }

            // Va solo en el historial: la referencia original del pago se conserva.
            $referencia = $pago->metodo === MetodoPago::Efectivo
                ? null
                : $this->exigirReferencia($datos['referencia'] ?? null);

            // El trigger no escribe esta fecha al pasar de pendiente a reembolsado. Se guarda en el
            // mismo UPDATE: sin ella, el reporte restaría el reembolso sin contar antes el cobro.
            if ($enRevision) {
                $pago->id_verificador = $idActor;
                $pago->fecha_verificacion = now();
            }
            $this->cambiarEstado($pago, EstadoPago::Reembolsado, $idActor, $referencia, $motivo);

            if (! $enRevision) {
                $this->inventarios->devolverPorPedido($pedido->id_pedido, $idActor);
                $this->comprobantes->anularPorPedido($pedido->id_pedido, $idActor, $motivo);
            }
            $this->pedidos->cancelarReembolsado($pedido->id_pedido, $idActor, $motivo);

            return $pago->refresh();
        });
    }

    /**
     * Guarda un pago nuevo o corregido. El pedido ya debe estar bloqueado.
     * $intento es null cuando lo registra el cliente.
     */
    private function guardar(Pedido $pedido, #[SensitiveParameter] array $datos, int $idActor, ?int $intento = null): Pago
    {
        $medio = MedioPago::from($datos['medio']);
        $tipo = TipoComprobante::from($datos['tipo_comprobante']);
        $valores = [
            'metodo' => $medio->metodo(),
            'billetera' => $medio->billetera(),
            'referencia' => $medio->esBilletera() ? $this->exigirReferencia($datos['referencia'] ?? null) : null,
            'tipo_comprobante' => $tipo,
            'doc_cliente' => $datos['doc_cliente'] ?? null,
            'razon_social' => $tipo === TipoComprobante::Factura ? ($datos['razon_social'] ?? null) : null,
        ];

        // Va primero: al cancelar un pedido, su pago en efectivo o con tarjeta sigue "pendiente".
        if ($pedido->estado !== EstadoPedido::PendientePago) {
            throw new ReglaNegocioException('Este pedido ya no está pendiente de pago.');
        }

        $pago = Pago::where('id_pedido', $pedido->id_pedido)->lockForUpdate()->first();
        $anterior = $pago?->estado;

        // El cliente pulsó dos veces o volvió a enviar el mismo formulario.
        if ($anterior === EstadoPago::Pendiente && $pago->fill($valores)->isClean()) {
            return $pago;
        }

        if ($intento !== null) {
            $this->exigirIntento($pago, $intento);
        }
        // refresh() descarta los valores nuevos: hay que revisar los que están guardados.
        if ($pago !== null && ! $pago->refresh()->sePuedeCambiar()) {
            throw new ReglaNegocioException('El pago está en revisión y no se puede cambiar.');
        }
        $this->exigirMedioPermitido($medio, $pedido);

        // Un pago con Yape o Plin siempre se registra, porque el cliente quizá ya envió el dinero.
        if (! $medio->esBilletera() && ($faltantes = $this->consultarFaltantes($pedido)) !== []) {
            throw new ReglaNegocioException('No se puede registrar el pago: '.Pago::describirFaltantes($faltantes).'.');
        }

        $pago ??= new Pago;
        $pago->fill($valores);
        $pago->id_pedido = $pedido->id_pedido;
        $pago->monto = $pedido->total;
        $pago->intento = $anterior === null ? 1 : $pago->intento + 1;
        $pago->motivo_rechazo = null;
        $pago->id_verificador = null;
        $pago->fecha_verificacion = null;
        $pago->estado = EstadoPago::Pendiente;
        $pago->save();
        $this->agregarHistorial($pago, $anterior, $idActor, $pago->referencia);

        return $pago->refresh();
    }

    /** PostgreSQL escribe la fecha de verificación o de reembolso. */
    private function cambiarEstado(Pago $pago, EstadoPago $nuevo, int $idActor, #[SensitiveParameter] ?string $referencia, ?string $motivo = null): void
    {
        $anterior = $pago->estado;
        if ($nuevo !== EstadoPago::Reembolsado) {
            $pago->id_verificador = $idActor;
        }
        $pago->estado = $nuevo;
        $pago->save();
        $this->agregarHistorial($pago, $anterior, $idActor, $referencia, $motivo);
    }

    private function agregarHistorial(Pago $pago, ?EstadoPago $anterior, int $idActor, #[SensitiveParameter] ?string $referencia, ?string $motivo = null): void
    {
        $fila = new HistorialPago;
        $fila->id_pago = $pago->id_pago;
        $fila->estado_anterior = $anterior;
        $fila->estado_nuevo = $pago->estado;
        $fila->intento = $pago->intento;
        $fila->metodo = $pago->metodo;
        $fila->billetera = $pago->billetera;
        $fila->referencia = $referencia;
        $fila->motivo = $motivo;
        $fila->id_usuario = $idActor;
        $fila->save();
    }

    /**
     * Bloquea el pedido y después el pago. Un pago nunca cambia de pedido.
     *
     * @return array{Pedido, Pago}
     */
    private function bloquear(int $idPago, Usuario $actor): array
    {
        $idPedido = Pago::whereKey($idPago)->firstOrFail(['id_pago', 'id_pedido'])->id_pedido;

        return [
            $this->bloquearPedido($idPedido, $actor),
            Pago::whereKey($idPago)->lockForUpdate()->firstOrFail(),
        ];
    }

    private function bloquearPedido(int $idPedido, Usuario $actor): Pedido
    {
        $pedido = Pedido::whereKey($idPedido)->lockForUpdate()->firstOrFail();
        if (! Pago::puedeAtenderlo($actor, $pedido)) {
            throw (new ModelNotFoundException)->setModel(Pedido::class, [$idPedido]);
        }

        return $pedido;
    }

    private function exigirRol(Usuario $actor, RolUsuario ...$roles): void
    {
        if (! in_array($actor->rol, $roles, true)) {
            throw new AuthorizationException('No tienes permiso para hacer esto.');
        }
    }

    private function exigirPendiente(Pedido $pedido, Pago $pago, int $intento): void
    {
        $this->exigirIntento($pago, $intento);
        if ($pago->estado !== EstadoPago::Pendiente) {
            throw new ReglaNegocioException("Este pago ya fue revisado: está en estado «{$pago->estado->etiqueta()}».");
        }
        if ($pedido->estado !== EstadoPedido::PendientePago) {
            throw new ReglaNegocioException('Este pedido ya no está pendiente de pago.');
        }
    }

    private function exigirIntento(?Pago $pago, int $intento): void
    {
        if (($pago?->intento ?? 0) !== $intento) {
            throw new ReglaNegocioException('El pago cambió mientras lo revisabas. Revisa los datos actuales e inténtalo de nuevo.');
        }
    }

    private function exigirMedioPermitido(MedioPago $medio, Pedido $pedido): void
    {
        if (! $medio->sirvePara($pedido->tipo_entrega)) {
            throw new ReglaNegocioException('Los pedidos a domicilio solo se pagan con Yape o Plin.');
        }
    }

    private function exigirReferencia(#[SensitiveParameter] ?string $referencia): string
    {
        $referencia = Pago::normalizarReferencia((string) $referencia);
        if (! Pago::referenciaValida($referencia)) {
            throw new ReglaNegocioException(Pago::MENSAJE_REFERENCIA);
        }

        return $referencia;
    }

    /**
     * Transacción de un pago: repite la operación si hay un interbloqueo y no espera más de
     * 5 s a otro usuario. Los errores de la base se convierten fuera de la transacción.
     */
    private function operar(int $idActor, Closure $operacion): mixed
    {
        try {
            return $this->transaccion($idActor, function () use ($operacion) {
                DB::statement("SET LOCAL lock_timeout = '5s'");

                return $operacion();
            }, 3);
        } catch (PDOException $error) {
            throw $this->convertirError($error);
        }
    }

    /**
     * El error original incluye los datos del pago en su mensaje. No se guarda como
     * "previous" para que no lleguen a los logs.
     */
    private function convertirError(PDOException $error): RuntimeException|ReglaNegocioException
    {
        $codigo = (string) ($error->errorInfo[0] ?? $error->getCode());
        preg_match('/constraint "(\w+)"/', $error->getMessage(), $partes);
        $restriccion = $partes[1] ?? null;

        // 55P03: terminó la espera de un bloqueo. 40P01: siguió el interbloqueo tras 3 intentos.
        if ($codigo === '55P03' || $codigo === '40P01' || str_contains($error->getMessage(), 'deadlock detected')) {
            return new ReglaNegocioException('Otro usuario está procesando este pedido. Actualiza e inténtalo de nuevo');
        }
        if ($codigo === '23505' && $restriccion === 'ux_pago_billetera_referencia') {
            return new ReglaNegocioException('Esta operación ya se usó en otro pago');
        }

        return new RuntimeException(
            "Error de la base de datos al procesar un pago (SQLSTATE {$codigo}".($restriccion ? ", {$restriccion}" : '').').'
        );
    }
}
