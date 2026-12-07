<?php

require_once RAIZ . '/tiktok/analisis.php';
require_once __DIR__ . '/modelo.php';

/**
 * Análisis de Facebook, reducido a lo que los datos permiten sostener: totales, formatos, mejores publicaciones
 * y horarios. Usa el motor de TikTok; la medida principal son las interacciones
 * (reacciones + comentarios + compartidos), porque Facebook no publica las vistas de cada publicación.
 */
class FbAnalisis
{
    public const MEJORES = 5;

    public static function resumen(array $todos): array
    {
        $r = Analisis::resumen($todos, ['ignorar_excepciones' => false]);
        if (empty($r['hay_datos'])) {
            return $r;
        }

        $formatos = [];
        foreach (FbModelo::TIPOS as $clave => $nombre) {
            $grupo = array_values(array_filter($todos, fn($v) => $v['tipo'] === $clave));
            if ($grupo) {
                $formatos[] = ['clave' => $clave, 'nombre' => $nombre, 'confiable' => count($grupo) >= Analisis::MINIMO_MUESTRA]
                    + Analisis::conPromedios(Analisis::estadisticas($grupo));
            }
        }

        $mejores = array_values(array_filter($todos, fn($v) => $v['vistas'] !== null));
        usort($mejores, fn($a, $b) => $b['vistas'] <=> $a['vistas']);

        $hallazgos = [];
        $confiables = array_values(array_filter($formatos, fn($f) => $f['confiable'] && $f['mediana'] !== null));
        if (count($confiables) >= 2) {
            usort($confiables, fn($a, $b) => $b['mediana'] <=> $a['mediana']);
            $hallazgos[] = ['titulo' => 'Formato que mejor rinde', 'valor' => $confiables[0]['nombre'],
                'detalle' => 'Suelen lograr ' . number_format($confiables[0]['mediana'], 0, ',', '.') . ' interacciones (según ' . $confiables[0]['videos'] . ' publicaciones).'];
        }
        foreach (Analisis::hallazgos($r) as $h) {
            if (in_array($h['titulo'], ['Mejor día para publicar', 'Mejor franja horaria'], true)) {
                $hallazgos[] = ['titulo' => $h['titulo'], 'valor' => $h['valor'],
                    'detalle' => strtr($h['detalle'], ['Vistas' => 'Interacciones', 'vistas' => 'interacciones', ' videos' => ' publicaciones'])];
            }
        }

        return [
            'hay_datos' => true,
            'totales' => $r['totales'],
            'formatos' => $formatos,
            'mejores' => array_slice($mejores, 0, self::MEJORES),
            'hallazgos' => $hallazgos,
            'dias' => $r['dias'],
            'franjas' => $r['franjas_dia']['franjas'],
        ];
    }

    public static function explorar(array $todos, array $filtros): array
    {
        $tipo = (string)($filtros['tipo'] ?? '');
        $base = $tipo === '' ? $todos : array_values(array_filter($todos, fn($v) => $v['tipo'] === $tipo));
        return Analisis::explorar($base, $filtros);
    }
}
