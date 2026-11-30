<?php

// Cada módulo tiene su propio archivo de rutas.
foreach (['acceso', 'cliente', 'operaciones', 'facturacion', 'reportes', 'inventario'] as $modulo) {
    if (is_file($archivo = __DIR__."/{$modulo}.php")) {
        require $archivo;
    }
}
