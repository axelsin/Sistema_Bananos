<?php

namespace Tests\Feature\Operaciones;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\DTO\RangoFechas;
use App\Enums\RolUsuario;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class HistorialBaseDatosTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_los_dias_empiezan_y_terminan_en_hora_de_lima(): void
    {
        $sede = $this->crearSede();
        $cliente = $this->crearUsuario();
        $this->pedidoDel('2026-11-29T23:59:59-05:00', $sede, $cliente);
        $inicio = $this->pedidoDel('2026-11-30T00:00:00-05:00', $sede, $cliente);
        $final = $this->pedidoDel('2026-11-30T23:59:59-05:00', $sede, $cliente);
        $mismaHora = $this->pedidoDel('2026-11-30T23:59:59-05:00', $sede, $cliente);
        $this->pedidoDel('2026-12-01T00:00:00-05:00', $sede, $cliente);
        $rango = RangoFechas::entre('2026-11-30', '2026-11-30');
        $dao = app(PedidoDAO::class);

        // Primero el más reciente. Si la hora es igual, el de mayor id.
        $esperados = [$mismaHora->id_pedido, $final->id_pedido, $inicio->id_pedido];
        $this->assertSame($esperados, $this->ids($dao->historialGlobal($rango)));
        $this->assertSame($esperados, $this->ids($dao->historialDeSede($sede->id_sede, $rango)));
        $this->assertSame($esperados, $this->ids($dao->historialDeUsuario($cliente->id_usuario, $rango)));
    }

    public function test_separa_los_pedidos_por_cliente_y_por_sede(): void
    {
        [$norte, $sur] = [$this->crearSede(), $this->crearSede()];
        [$ana, $luis] = [$this->crearUsuario(), $this->crearUsuario()];
        $anaNorte = $this->pedidoDel('2026-11-01T10:00:00-05:00', $norte, $ana)->id_pedido;
        $anaSur = $this->pedidoDel('2026-11-02T10:00:00-05:00', $sur, $ana)->id_pedido;
        $luisNorte = $this->pedidoDel('2026-11-03T10:00:00-05:00', $norte, $luis)->id_pedido;
        $todo = RangoFechas::entre(null, null);
        $dao = app(PedidoDAO::class);

        $this->assertSame([$anaSur, $anaNorte], $this->ids($dao->historialDeUsuario($ana->id_usuario, $todo)));
        $this->assertSame([$anaNorte], $this->ids($dao->historialDeUsuarioEnSede($ana->id_usuario, $norte->id_sede, $todo)));
        $this->assertSame([$luisNorte, $anaNorte], $this->ids($dao->historialDeSede($norte->id_sede, $todo)));
        $this->assertSame([$luisNorte, $anaSur, $anaNorte], $this->ids($dao->historialGlobal($todo)));
    }

    public function test_muestra_10_pedidos_al_cliente_y_20_al_administrador(): void
    {
        $sede = $this->crearSede();
        $cliente = $this->crearUsuario();
        for ($i = 0; $i < 21; $i++) {
            $this->crearPedido(sede: $sede, cliente: $cliente);
        }

        $this->actingAs($cliente)->get(route('cliente.pedidos.index'))
            ->assertOk()
            ->assertViewHas('pedidos', fn (LengthAwarePaginator $pedidos) => count($pedidos->items()) === 10);
        $this->actingAs($this->crearUsuario(RolUsuario::Administrador))->get(route('gestion.pedidos.historial'))
            ->assertOk()
            ->assertViewHas('pedidos', fn (LengthAwarePaginator $pedidos) => count($pedidos->items()) === 20);
    }

    /** @return list<int> */
    private function ids(LengthAwarePaginator $pedidos): array
    {
        return array_map(fn (Pedido $pedido) => $pedido->id_pedido, $pedidos->items());
    }

    private function pedidoDel(string $fecha, Sede $sede, Usuario $cliente): Pedido
    {
        $pedido = $this->crearPedido(sede: $sede, cliente: $cliente);
        Pedido::whereKey($pedido->id_pedido)->update(['fecha_hora' => $fecha]);

        return $pedido;
    }
}
