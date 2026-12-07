<?php

require_once __DIR__ . '/modelo.php';

class TendenciasControlador
{
    private const VOLVER = ['youtube/recomendaciones', 'tiktok/estrategia'];

    public static function actualizar(): void
    {
        $r = Tendencias::actualizar();
        avisar($r['exito'] ? 'exito' : 'error', $r['exito'] ? 'Tendencias actualizadas: ' . $r['total'] . ' temas de hoy.' : $r['error']);

        $volver = (string)($_POST['volver'] ?? '');
        redirigir(in_array($volver, self::VOLVER, true) ? $volver : 'menu');
    }
}
