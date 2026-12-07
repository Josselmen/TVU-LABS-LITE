<?php

/**
 * Actualización de Facebook fuera del servidor web.
 *
 *   php facebook/ejecutor.php ID              lo lanza la pantalla
 *   php facebook/ejecutor.php auto            actualiza ahora (Programador de tareas o cron)
 *   php facebook/ejecutor.php importar        pasa recursos/facebook/posts_info.json a la base
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

define('RAIZ', dirname(__DIR__));

require_once RAIZ . '/nucleo/ayudas.php';
require_once RAIZ . '/nucleo/conexion.php';
require_once RAIZ . '/facebook/actualizador.php';

configuracion();

$argumento = $argv[1] ?? '';

if ($argumento === 'importar') {
    FbModelo::asegurarTablas();
    $r = FbModelo::importar();
    echo $r['exito'] ? "Importadas {$r['total']} publicaciones ({$r['nuevos']} nuevas, {$r['capturas']} capturas)\n" : $r['error'] . "\n";
    exit($r['exito'] ? 0 : 1);
}

if ($argumento === 'auto') {
    if (FbActualizador::estado()['estado'] === 'ejecutando') {
        echo "Ya hay una actualización en curso.\n";
        exit(0);
    }
    if (($falta = FbActualizador::faltaConfigurar()) !== '') {
        fwrite(STDERR, $falta . "\n");
        exit(1);
    }
    $id = FbActualizador::crearFila(null, 'auto');
} else {
    $id = (int)$argumento;
}

if ($id <= 0) {
    fwrite(STDERR, "Uso: php facebook/ejecutor.php ID | auto | importar\n");
    exit(1);
}

$r = FbActualizador::ejecutar($id);
echo $r['estado'] . ': ' . $r['mensaje'] . "\n";
exit(in_array($r['estado'], ['completado', 'parcial'], true) ? 0 : 1);
