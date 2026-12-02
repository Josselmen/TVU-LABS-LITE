<?php
// Funciones de formato y piezas comunes de las pantallas de YouTube.
// Comparte los formateadores de TikTok (números, fechas, tablas de videos) y agrega los propios.

require_once RAIZ . '/tiktok/vistas/_formato.php';

$tipoNombre = ['video' => 'Video', 'short' => 'Short', 'live' => 'Directo', 'upcoming' => 'Programado'];

/** «hace 3 h», «hace 2 d»… a partir de una fecha de la base de datos. */
$hace = function (?string $f): string {
    if (!$f) {
        return '—';
    }
    $s = max(0, time() - (int)strtotime($f));
    if ($s < 90) {
        return 'hace un momento';
    }
    if ($s < 3600) {
        return 'hace ' . intdiv($s, 60) . ' min';
    }
    if ($s < 86400) {
        return 'hace ' . intdiv($s, 3600) . ' h';
    }
    return 'hace ' . intdiv($s, 86400) . ' d';
};
