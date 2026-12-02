<?php

/**
 * Ejecuta una actualización de YouTube fuera del servidor web.
 *
 *   php youtube/ejecutor.php ID       lo lanza la pantalla (ID de la fila ya creada en yt_actualizaciones)
 *   php youtube/ejecutor.php auto     actualiza ahora mismo; sirve para el Programador de tareas de Windows o cron
 *   php youtube/ejecutor.php importar pasa recursos/youtube/*.json a la base de datos, sin conectarse a YouTube
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

define('RAIZ', dirname(__DIR__));

require RAIZ . '/nucleo/ayudas.php';
require RAIZ . '/nucleo/conexion.php';
require RAIZ . '/youtube/actualizador.php';

configuracion();

$argumento = $argv[1] ?? '';

if ($argumento === 'importar') {
    YtModelo::asegurarTablas();
    $r = YtModelo::importar();
    echo $r['exito']
        ? "Importados {$r['total']} videos ({$r['nuevos']} nuevos, {$r['capturas']} capturas)\n"
        : $r['error'] . "\n";
    exit($r['exito'] ? 0 : 1);
}

if ($argumento === 'auto') {
    YtModelo::asegurarTablas();
    if (YtActualizador::enEjecucion()) {
        echo "Ya hay una actualización en curso.\n";
        exit(0);
    }
    $id = YtActualizador::crearFila(null, 'auto');
} else {
    $id = (int)$argumento;
}

if ($id <= 0) {
    fwrite(STDERR, "Uso: php youtube/ejecutor.php ID | auto | importar\n");
    exit(1);
}

$resultado = YtActualizador::ejecutar($id);
echo $resultado['estado'] . ': ' . $resultado['mensaje'] . "\n";
exit(in_array($resultado['estado'], ['completado', 'parcial'], true) ? 0 : 1);
