-- =====================================================================
--  Cierra el acceso de la Data API de Supabase al esquema public.
--
--  No forma parte de las migraciones. Se ejecutó en Supabase antes de la
--  000700, que movió estas tablas a respaldo_public. Ahora el sistema está
--  en public y las migraciones 000600 y 000700 lo protegen.
--  No borra ni cambia datos, y se puede ejecutar más de una vez.
--  Ejecutarlo con el usuario postgres y dentro de una transacción.
--
--  anon y authenticated son los roles de la API. Los usuarios postgres y
--  service_role conservan su acceso, así que la clave service_role (o una
--  clave secreta) nunca debe estar en el navegador ni en Git.
--
--  Si alguien necesita una tabla desde la API, hay que darle solo los
--  permisos necesarios (GRANT) y crear una política RLS. No hay que
--  desactivar RLS.
-- =====================================================================

-- 1. RLS sin políticas: la API no puede leer ni cambiar ninguna fila
ALTER TABLE public.sede                    ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.usuario                 ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.direccion               ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.categoria               ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.producto                ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.carrito                 ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.detalle_carrito         ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.pedido                  ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.detalle_pedido          ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.pago                    ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.comprobante             ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.historial_estado_pedido ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.notificacion            ENABLE ROW LEVEL SECURITY;

-- 2. Por defecto, una vista usa los permisos de su propietario y se salta RLS.
--    Con security_invoker usa los permisos de quien la consulta.
ALTER VIEW public.v_panel_cocina           SET (security_invoker = true);
ALTER VIEW public.v_ventas_diarias         SET (security_invoker = true);
ALTER VIEW public.v_productos_mas_vendidos SET (security_invoker = true);
ALTER VIEW public.v_ventas_por_metodo      SET (security_invoker = true);
ALTER VIEW public.v_seguimiento_pedido     SET (security_invoker = true);

-- 3. Permisos sobre lo que ya existe. "ALL TABLES" también incluye las vistas.
--    Los triggers siguen funcionando sin el permiso EXECUTE.
REVOKE ALL ON ALL TABLES    IN SCHEMA public FROM PUBLIC, anon, authenticated;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM PUBLIC, anon, authenticated;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA public FROM PUBLIC, anon, authenticated;

-- 4. Lo que el usuario postgres cree después en public tampoco quedará abierto.
--    Excepción: PostgreSQL permite a todos ejecutar las funciones nuevas (PUBLIC).
--    Lo que cree supabase_admin conserva los permisos de Supabase: postgres no puede cambiarlos.
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON TABLES    FROM anon, authenticated;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON SEQUENCES FROM anon, authenticated;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON FUNCTIONS FROM anon, authenticated;
