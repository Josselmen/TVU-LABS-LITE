<?php

require_once RAIZ . '/tiktok/analisis.php';
require_once __DIR__ . '/modelo.php';

/**
 * Análisis de Facebook sobre el mismo motor que TikTok y YouTube. La medida principal son las interacciones
 * (reacciones + comentarios + compartidos), porque Facebook no publica las vistas de cada publicación;
 * la segunda es la «conversación»: qué parte de esas interacciones son comentarios y compartidos.
 */
class FbAnalisis
{
    /** Para comparar conversación, la publicación necesita al menos estas interacciones. */
    public const MINIMO_CONVERSACION = 20;

    public const RANGOS_INTERACCIONES = [
        ['etiqueta' => 'Menos de 5', 'min' => 0, 'max' => 4],
        ['etiqueta' => '5 a 19', 'min' => 5, 'max' => 19],
        ['etiqueta' => '20 a 49', 'min' => 20, 'max' => 49],
        ['etiqueta' => '50 a 99', 'min' => 50, 'max' => 99],
        ['etiqueta' => '100 a 499', 'min' => 100, 'max' => 499],
        ['etiqueta' => '500 o más', 'min' => 500, 'max' => PHP_INT_MAX],
    ];

    public const RANGOS_DURACION = [
        ['etiqueta' => 'Hasta 30 s', 'min' => 0, 'max' => 30],
        ['etiqueta' => '31 a 60 s', 'min' => 31, 'max' => 60],
        ['etiqueta' => '1 a 3 min', 'min' => 61, 'max' => 180],
        ['etiqueta' => '3 a 10 min', 'min' => 181, 'max' => 600],
        ['etiqueta' => 'Más de 10 min', 'min' => 601, 'max' => PHP_INT_MAX],
    ];

    /** Cambia «vistas» por «interacciones» en las frases que arma el motor. */
    private static function palabras(string $texto): string
    {
        return strtr($texto, ['Vistas' => 'Interacciones', 'vistas' => 'interacciones']);
    }

    public static function resumen(array $todos, array $opciones = []): array
    {
        $r = Analisis::resumen($todos, $opciones);
        if (empty($r['hay_datos'])) {
            return $r;
        }

        $posts = $r['videos_analizados'];
        $mediana = (float)($r['totales']['vistas_mediana'] ?? 0.0);
        $conPromedios = fn(array $g) => Analisis::conPromedios(Analisis::estadisticas($g)) + ['confiable' => count($g) >= Analisis::MINIMO_MUESTRA];

        $r['formatos'] = [];
        foreach (FbModelo::TIPOS as $clave => $nombre) {
            $grupo = array_values(array_filter($posts, fn($v) => $v['tipo'] === $clave));
            if ($grupo) {
                $r['formatos'][] = ['clave' => $clave, 'nombre' => $nombre, 'porcentaje' => count($grupo) / count($posts)] + $conPromedios($grupo);
            }
        }

        $r['duraciones'] = [];
        foreach (self::RANGOS_DURACION as $rango) {
            $grupo = array_values(array_filter($posts, fn($v) => $v['duracion'] !== null && $v['duracion'] >= $rango['min'] && $v['duracion'] <= $rango['max']));
            $r['duraciones'][] = ['etiqueta' => $rango['etiqueta']] + $conPromedios($grupo);
        }

        $r['distribucion_vistas'] = array_map(fn($rango) => [
            'etiqueta' => $rango['etiqueta'],
            'videos' => count(array_filter($posts, fn($v) => $v['vistas'] !== null && $v['vistas'] >= $rango['min'] && $v['vistas'] <= $rango['max'])),
        ], self::RANGOS_INTERACCIONES);

        $enriquecer = fn(array $v) => $v + ['veces_mediana' => ($v['vistas'] !== null && $mediana > 0) ? $v['vistas'] / $mediana : null];
        $ranking = function (callable $valor, array $lista, int $n = 10) use ($enriquecer): array {
            $lista = array_values(array_filter($lista, fn($v) => $valor($v) !== null && $valor($v) > 0));
            usort($lista, fn($a, $b) => $valor($b) <=> $valor($a));
            return array_map($enriquecer, array_slice($lista, 0, $n));
        };

        $conversan = array_filter($posts, fn($v) => $v['vistas'] !== null && $v['vistas'] >= self::MINIMO_CONVERSACION);
        $r['top_conversacion'] = $ranking(fn($v) => $v['engagement'], $conversan);
        $r['top_compartidos'] = $ranking(fn($v) => $v['compartidos'], $posts);
        $r['top_comentarios'] = $ranking(fn($v) => $v['comentarios'], $posts);

        $r['records'] = [];
        foreach ([
            ['Más interacciones', fn($v) => $v['vistas']], ['Más reacciones', fn($v) => $v['likes']],
            ['Más comentarios', fn($v) => $v['comentarios']], ['Más compartida', fn($v) => $v['compartidos']],
        ] as [$titulo, $valor]) {
            $primero = $ranking($valor, $posts, 1);
            if ($primero) {
                $r['records'][] = ['titulo' => $titulo, 'valor' => $valor($primero[0]), 'video' => $primero[0]];
            }
        }

        $ahora = time();
        $ritmo = [];
        foreach ($posts as $v) {
            $dias = $v['ts'] > 0 ? ($ahora - $v['ts']) / 86400 : 0;
            if ($v['vistas'] !== null && $dias >= 3) {
                $ritmo[] = $v + ['dias' => $dias, 'por_dia' => $v['vistas'] / $dias];
            }
        }
        usort($ritmo, fn($a, $b) => $b['por_dia'] <=> $a['por_dia']);
        $r['ritmo'] = array_slice($ritmo, 0, 10);

        // Alcance (solo llega con el CSV de Meta) y desglose de reacciones (solo con el recolector).
        $alcances = array_values(array_filter(array_column($posts, 'alcance'), fn($x) => $x !== null));
        $r['alcance'] = $alcances ? ['publicaciones' => count($alcances), 'total' => array_sum($alcances), 'mediana' => Analisis::mediana($alcances)] : null;
        $desglose = [];
        foreach ($posts as $v) {
            foreach ($v['desglose'] as $nombre => $n) {
                $desglose[$nombre] = ($desglose[$nombre] ?? 0) + (int)$n;
            }
        }
        arsort($desglose);
        $r['desglose'] = $desglose;

        // Excepcionales (IQR): se usa solo el grupo de interacciones; los demás del motor están pensados para vistas.
        $r['extraordinarias']['grupos'] = array_intersect_key($r['extraordinarias']['grupos'] ?? [], ['vistas' => 1]);
        foreach ($r['extraordinarias']['grupos'] as $k => $g) {
            foreach (['titulo', 'detalle', 'columna'] as $campo) {
                $r['extraordinarias']['grupos'][$k][$campo] = self::palabras($g[$campo]);
            }
        }

        $hallazgos = [];
        $confiables = array_filter($r['formatos'], fn($f) => $f['confiable'] && $f['mediana'] !== null);
        if (count($confiables) >= 2) {
            usort($confiables, fn($a, $b) => $b['mediana'] <=> $a['mediana']);
            $f = $confiables[0];
            $hallazgos[] = ['titulo' => 'Formato que mejor rinde', 'valor' => $f['nombre'],
                'detalle' => 'Mediana de ' . number_format($f['mediana'], 0, ',', '.') . ' interacciones en ' . $f['videos'] . ' publicaciones.'];
        }
        foreach (Analisis::hallazgos($r) as $h) {
            $hallazgos[] = [
                'titulo' => self::palabras($h['titulo']),
                'valor' => $h['valor'],
                'detalle' => strtr(self::palabras($h['detalle']), [' videos' => ' publicaciones']),
            ];
        }
        $r['hallazgos'] = $hallazgos;

        foreach ($r['ideas'] as $i => $idea) {
            $r['ideas'][$i]['justificacion'] = strtr(self::palabras($idea['justificacion']), [' videos' => ' publicaciones']);
            $r['ideas'][$i]['recomendacion'] = self::palabras($idea['recomendacion']);
        }

        $r['videos_analizados'] = [];
        unset($r['clasificacion']['por_video']);

        return $r;
    }

    public static function explorar(array $todos, array $filtros): array
    {
        $tipo = (string)($filtros['tipo'] ?? '');
        $base = $tipo === '' ? $todos : array_values(array_filter($todos, fn($v) => $v['tipo'] === $tipo));
        $datos = Analisis::explorar($base, $filtros);
        $datos['anios'] = array_values(array_unique(array_filter(array_column($todos, 'anio'))));
        rsort($datos['anios']);
        return $datos;
    }
}
