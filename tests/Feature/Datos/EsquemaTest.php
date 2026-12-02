<?php

namespace Tests\Feature\Datos;

use App\Models\Usuario;
use App\Support\EsquemaBase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class EsquemaTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_las_migraciones_crean_todos_los_objetos(): void
    {
        $actual = EsquemaBase::actual(DB::connection(), 'public');

        $this->assertCount(21, $actual['tablas']);
        $this->assertCount(11, $actual['enums']);
        $this->assertCount(5, $actual['vistas']);
        $this->assertCount(11, array_unique($actual['funciones']));
        $this->assertSame('pendiente_pago', $actual['enums']['estado_pedido'][0]);
        $this->assertSame(['cliente', 'caja'], array_slice($actual['enums']['rol_usuario'], 0, 2));
    }

    public function test_las_tablas_de_laravel_no_se_mezclan_con_las_del_sistema(): void
    {
        $tablas = fn (string $esquema) => DB::table('pg_catalog.pg_tables')
            ->where('schemaname', $esquema)->orderBy('tablename')->pluck('tablename')->all();

        $this->assertSame(['cache', 'cache_locks', 'migrations', 'sessions'], $tablas('laravel'));
        $this->assertCount(21, $tablas('public'));
        $this->assertSame([], $tablas('bananos'));
    }

    public function test_todas_las_funciones_fijan_su_search_path(): void
    {
        $sinFijar = DB::select(<<<'SQL'
            SELECT p.proname FROM pg_catalog.pg_proc p
              JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
             WHERE n.nspname = 'public'
               AND NOT COALESCE(p.proconfig::text LIKE '%search_path=%', FALSE)
            SQL);

        $this->assertSame([], $sinFijar);
    }

    public function test_los_triggers_funcionan_con_otro_search_path(): void
    {
        $pedido = $this->crearPedido();
        $producto = $this->crearProducto('8.00');

        DB::statement('SET LOCAL search_path TO laravel');
        DB::insert(
            'INSERT INTO public.detalle_pedido (id_pedido, id_producto, cantidad) VALUES (?, ?, 2)',
            [$pedido->id_pedido, $producto->id_producto],
        );
        $this->forzarTotales();
        DB::statement('SET LOCAL search_path TO public, laravel');

        $this->assertSame('16.00', $pedido->refresh()->total);
    }

    public function test_migrar_otra_vez_no_cambia_nada(): void
    {
        $antes = EsquemaBase::actual(DB::connection(), 'public');

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertEquals($antes, EsquemaBase::actual(DB::connection(), 'public'));
    }

    public function test_el_login_usa_correo_y_rechaza_usuarios_inactivos(): void
    {
        $usuario = $this->crearUsuario();
        $datos = ['correo' => $usuario->correo, 'password' => 'clave-de-prueba', 'activo' => true];

        $this->assertTrue(Auth::attempt($datos));
        Auth::logout();
        $this->assertFalse(Auth::attempt(['password' => 'incorrecta'] + $datos));

        Usuario::whereKey($usuario->id_usuario)->update(['activo' => false]);
        $this->assertFalse(Auth::attempt($datos));
    }

    public function test_bloquea_las_contrasenas_de_ejemplo_sin_cambiar_las_demas(): void
    {
        // Esa migración se ejecuta cuando las tablas todavía están en bananos.
        DB::statement('CREATE TABLE bananos.usuario (id INT, password_hash VARCHAR(255))');
        DB::table('bananos.usuario')->insert([
            ['id' => 1, 'password_hash' => '$2a$10$REEMPLAZAR_HASH_BCRYPT'],
            ['id' => 2, 'password_hash' => 'otro-hash'],
        ]);

        (require database_path('migrations/2026_12_01_000500_lock_placeholder_passwords.php'))->up();

        $hashes = DB::table('bananos.usuario')->orderBy('id')->pluck('password_hash')->all();
        $this->assertStringStartsWith('$2y$', $hashes[0]);
        $this->assertSame('otro-hash', $hashes[1]);
    }
}
