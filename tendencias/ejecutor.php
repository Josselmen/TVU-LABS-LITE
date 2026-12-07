<?php

/**
 * Guarda las tendencias de hoy sin abrir la página. Para el Programador de tareas de Windows o cron:
 *
 *   php tendencias/ejecutor.php
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

define('RAIZ', dirname(__DIR__));

require RAIZ . '/nucleo/ayudas.php';
require RAIZ . '/nucleo/conexion.php';
require RAIZ . '/tendencias/modelo.php';

configuracion();

$r = Tendencias::actualizar();
echo $r['exito'] ? "Guardados {$r['total']} temas del " . date('d/m/Y') . "\n" : $r['error'] . "\n";
exit($r['exito'] ? 0 : 1);
