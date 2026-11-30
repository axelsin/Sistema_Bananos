<?php

namespace App\Providers;

use App\DAO\Contracts\AdicionDAO;
use App\DAO\Contracts\CarritoDAO;
use App\DAO\Contracts\CategoriaDAO;
use App\DAO\Contracts\ComprobanteDAO;
use App\DAO\Contracts\DireccionDAO;
use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\NotificacionDAO;
use App\DAO\Contracts\PagoDAO;
use App\DAO\Contracts\PedidoDAO;
use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\ReporteDAO;
use App\DAO\Contracts\SedeDAO;
use App\DAO\Contracts\UsuarioDAO;
use App\DAO\Eloquent\EloquentAdicionDAO;
use App\DAO\Eloquent\EloquentCarritoDAO;
use App\DAO\Eloquent\EloquentCategoriaDAO;
use App\DAO\Eloquent\EloquentComprobanteDAO;
use App\DAO\Eloquent\EloquentDireccionDAO;
use App\DAO\Eloquent\EloquentInventarioDAO;
use App\DAO\Eloquent\EloquentNotificacionDAO;
use App\DAO\Eloquent\EloquentPagoDAO;
use App\DAO\Eloquent\EloquentPedidoDAO;
use App\DAO\Eloquent\EloquentProductoDAO;
use App\DAO\Eloquent\EloquentReporteDAO;
use App\DAO\Eloquent\EloquentSedeDAO;
use App\DAO\Eloquent\EloquentUsuarioDAO;
use Illuminate\Support\ServiceProvider;

/** Une cada interfaz DAO con su implementación. Los controladores solo usan las interfaces. */
class DaoServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public $bindings = [
        AdicionDAO::class => EloquentAdicionDAO::class,
        CarritoDAO::class => EloquentCarritoDAO::class,
        CategoriaDAO::class => EloquentCategoriaDAO::class,
        ComprobanteDAO::class => EloquentComprobanteDAO::class,
        DireccionDAO::class => EloquentDireccionDAO::class,
        InventarioDAO::class => EloquentInventarioDAO::class,
        NotificacionDAO::class => EloquentNotificacionDAO::class,
        PagoDAO::class => EloquentPagoDAO::class,
        PedidoDAO::class => EloquentPedidoDAO::class,
        ProductoDAO::class => EloquentProductoDAO::class,
        ReporteDAO::class => EloquentReporteDAO::class,
        SedeDAO::class => EloquentSedeDAO::class,
        UsuarioDAO::class => EloquentUsuarioDAO::class,
    ];
}
