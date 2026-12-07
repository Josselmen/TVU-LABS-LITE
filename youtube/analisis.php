<?php

require_once RAIZ . '/tiktok/analisis.php';

/**
 * Análisis de YouTube. Reutiliza el motor de TikTok (Analisis, Rendimiento, Clasificador, Estrategia), que trabaja
 * sobre videos normalizados, y le suma lo propio de YouTube: formato (video, short, directo), duración larga,
 * categoría de YouTube, subtítulos, capítulos y ritmo de vistas por día.
 *
 * Límites de los datos: YouTube no entrega compartidos ni guardados, y el recolector no lee el texto de los
 * comentarios (tampoco su cantidad), así que la interacción aquí es me gusta (+ comentarios, si algún día se leen) sobre vistas.
 */
class YtAnalisis
{
    public const RANGOS_DURACION = [
        ['clave' => 'short', 'etiqueta' => 'Hasta 1 min', 'min' => 0, 'max' => 60],
        ['clave' => '1-5', 'etiqueta' => '1 a 5 min', 'min' => 61, 'max' => 300],
        ['clave' => '5-10', 'etiqueta' => '5 a 10 min', 'min' => 301, 'max' => 600],
        ['clave' => '10-20', 'etiqueta' => '10 a 20 min', 'min' => 601, 'max' => 1200],
        ['clave' => '20-60', 'etiqueta' => '20 a 60 min', 'min' => 1201, 'max' => 3600],
        ['clave' => '60+', 'etiqueta' => 'Más de 1 hora', 'min' => 3601, 'max' => PHP_INT_MAX],
    ];

    public const FORMATOS = [
        'video' => 'Videos',
        'short' => 'Shorts',
        'live' => 'Directos',
        'upcoming' => 'Programados',
    ];

    /** Días mínimos de un video para entrar en rankings de ritmo (los más nuevos todavía no dicen nada). */
    public const DIAS_RITMO = 3;

    public static function resumen(array $todos, array $opciones = []): array
    {
        $r = Analisis::resumen($todos, $opciones);
        if (empty($r['hay_datos'])) {
            return $r;
        }

        $videos = $r['videos_analizados'];
        $mediana = (float)($r['totales']['vistas_mediana'] ?? 0.0);

        $r['duraciones'] = self::duraciones($videos);
        $r['distribucion_vistas'] = self::distribucionVistas($videos);
        $r['formatos'] = self::formatos($videos);
        $r['categorias_yt'] = self::categoriasYt($videos);
        $r['optimizacion'] = self::optimizacion($videos);
        $r['ritmo'] = self::ritmo($videos, $mediana);
        $r['hallazgos'] = self::hallazgos($r);
        foreach ($r['ideas'] ?? [] as $i => $idea) {
            // El motor común habla de video vertical; en YouTube la mayoría es horizontal.
            $r['ideas'][$i]['recomendacion'] = strtr($idea['recomendacion'], ['Video vertical de unos' => 'Video de unos', 'Video vertical corto' => 'Video corto']);
        }

        // Estas listas completas pesan mucho y las pantallas de YouTube no las usan.
        $r['videos_analizados'] = [];
        unset($r['clasificacion']['por_video']);

        return $r;
    }

    /**
     * Igual que resumen(), pero guarda el resultado en disco: con miles de videos calcularlo tarda segundos.
     * La clave cambia sola cuando cambian los datos (nuevas capturas), las opciones o el código del análisis;
     * además caduca a la hora, porque algunas cifras dependen de «hoy» (ritmo, edad).
     */
    public static function resumenCacheado(array $todos, array $opciones, string $huellaDatos): array
    {
        $codigo = '';
        foreach (['/youtube/analisis.php', '/tiktok/analisis.php', '/tiktok/rendimiento.php', '/tiktok/clasificador.php', '/tiktok/estrategia.php'] as $f) {
            $codigo .= (int)@filemtime(RAIZ . $f) . ',';
        }
        $clave = md5(json_encode([$huellaDatos, !empty($opciones['ignorar_excepciones']), $opciones['umbral'] ?? null, $codigo]));
        $directorio = YtModelo::carpeta() . '/cache';
        $archivo = $directorio . '/resumen_' . $clave . '.cache';

        if (is_file($archivo) && filemtime($archivo) > time() - 3600) {
            $datos = @unserialize((string)file_get_contents($archivo), ['allowed_classes' => false]);
            if (is_array($datos)) {
                return $datos;
            }
        }

        $r = self::resumen($todos, $opciones);

        if (!is_dir($directorio)) {
            @mkdir($directorio, 0775, true);
        }
        if (is_dir($directorio) && is_writable($directorio)) {
            $tmp = $archivo . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, serialize($r)) !== false) {
                @rename($tmp, $archivo) || @unlink($tmp);
            }
            foreach (glob($directorio . '/resumen_*.cache') ?: [] as $viejo) {
                if ($viejo !== $archivo && filemtime($viejo) < time() - 86400) {
                    @unlink($viejo);
                }
            }
        }

        return $r;
    }

    private static function conPromedios(array $grupo): array
    {
        return Analisis::conPromedios(Analisis::estadisticas($grupo)) + ['confiable' => count($grupo) >= Analisis::MINIMO_MUESTRA];
    }

    public static function duraciones(array $videos): array
    {
        $salida = [];
        foreach (self::RANGOS_DURACION as $rango) {
            $grupo = array_values(array_filter($videos, fn($v) => $v['duracion'] !== null && $v['duracion'] >= $rango['min'] && $v['duracion'] <= $rango['max']));
            $salida[] = ['clave' => $rango['clave'], 'etiqueta' => $rango['etiqueta']] + self::conPromedios($grupo);
        }
        return $salida;
    }

    /** Rangos de vistas pensados para un canal mediano (los de TikTok agrupan casi todo en «menos de 1 mil»). */
    public const RANGOS_VISTAS = [
        ['etiqueta' => 'Menos de 50', 'min' => 0, 'max' => 49],
        ['etiqueta' => '50 a 99', 'min' => 50, 'max' => 99],
        ['etiqueta' => '100 a 249', 'min' => 100, 'max' => 249],
        ['etiqueta' => '250 a 499', 'min' => 250, 'max' => 499],
        ['etiqueta' => '500 a 999', 'min' => 500, 'max' => 999],
        ['etiqueta' => '1 mil a 4,9 mil', 'min' => 1000, 'max' => 4999],
        ['etiqueta' => '5 mil o más', 'min' => 5000, 'max' => PHP_INT_MAX],
    ];

    public static function distribucionVistas(array $videos): array
    {
        $salida = [];
        foreach (self::RANGOS_VISTAS as $rango) {
            $cantidad = count(array_filter($videos, fn($v) => $v['vistas'] !== null && $v['vistas'] >= $rango['min'] && $v['vistas'] <= $rango['max']));
            $salida[] = ['etiqueta' => $rango['etiqueta'], 'videos' => $cantidad];
        }
        return $salida;
    }

    public static function formatos(array $videos): array
    {
        $salida = [];
        foreach (self::FORMATOS as $clave => $nombre) {
            $grupo = array_values(array_filter($videos, fn($v) => $v['tipo'] === $clave));
            if (!$grupo) {
                continue;
            }
            $salida[] = ['clave' => $clave, 'nombre' => $nombre, 'porcentaje' => count($grupo) / max(1, count($videos))]
                + self::conPromedios($grupo);
        }
        return $salida;
    }

    public static function categoriasYt(array $videos): array
    {
        $grupos = [];
        foreach ($videos as $v) {
            $grupos[$v['categoria_yt'] !== '' ? $v['categoria_yt'] : 'Sin categoría'][] = $v;
        }

        $salida = [];
        foreach ($grupos as $nombre => $grupo) {
            $salida[] = ['nombre' => (string)$nombre, 'porcentaje' => count($grupo) / max(1, count($videos))] + self::conPromedios($grupo);
        }
        usort($salida, fn($a, $b) => $b['videos'] <=> $a['videos']);
        return $salida;
    }

    /** Subtítulos, capítulos y hashtags: cuántos videos los tienen y si se nota en las vistas. */
    public static function optimizacion(array $videos): array
    {
        $defs = [
            ['clave' => 'subtitulos', 'nombre' => 'Subtítulos', 'prueba' => fn($v) => $v['subtitulos']],
            ['clave' => 'capitulos', 'nombre' => 'Capítulos en la descripción', 'prueba' => fn($v) => $v['capitulos']],
            ['clave' => 'hashtags', 'nombre' => 'Hashtags en el título o descripción', 'prueba' => fn($v) => $v['hashtags_reales'] !== []],
            ['clave' => 'etiquetas', 'nombre' => 'Etiquetas (keywords)', 'prueba' => fn($v) => $v['etiquetas'] !== []],
        ];

        $salida = [];
        foreach ($defs as $d) {
            $con = array_values(array_filter($videos, $d['prueba']));
            $sin = array_values(array_filter($videos, fn($v) => !$d['prueba']($v)));
            $salida[] = [
                'clave' => $d['clave'], 'nombre' => $d['nombre'],
                'con' => self::conPromedios($con), 'sin' => self::conPromedios($sin),
                'porcentaje' => count($videos) > 0 ? count($con) / count($videos) : 0.0,
            ];
        }
        return $salida;
    }

    /** Vistas por día desde la publicación: compara videos de edades distintas con la misma vara. */
    public static function ritmo(array $videos, float $medianaGlobal): array
    {
        $ahora = time();
        $lista = [];
        foreach ($videos as $v) {
            if ($v['vistas'] === null || $v['ts'] <= 0) {
                continue;
            }
            $dias = ($ahora - $v['ts']) / 86400;
            if ($dias < self::DIAS_RITMO) {
                continue;
            }
            $lista[] = $v + ['dias' => $dias, 'vistas_dia' => $v['vistas'] / $dias,
                'veces_mediana' => $medianaGlobal > 0 ? $v['vistas'] / $medianaGlobal : null];
        }
        usort($lista, fn($a, $b) => $b['vistas_dia'] <=> $a['vistas_dia']);

        return ['mejores' => array_slice($lista, 0, 10), 'evaluados' => count($lista)];
    }

    /** Los hallazgos del motor de TikTok, ajustados a YouTube (etiquetas en vez de hashtags) y con el formato. */
    private static function hallazgos(array $r): array
    {
        $salida = [];
        foreach (Analisis::hallazgos($r) as $h) {
            if ($h['titulo'] === 'Hashtag con mejor rendimiento') {
                $h['titulo'] = 'Etiqueta con mejor rendimiento';
                $h['valor'] = ltrim($h['valor'], '#');
            }
            $salida[] = $h;
        }

        $formatos = array_filter($r['formatos'], fn($f) => $f['confiable'] && $f['mediana'] !== null);
        if (count($formatos) >= 2) {
            usort($formatos, fn($a, $b) => $b['mediana'] <=> $a['mediana']);
            $f = $formatos[0];
            array_splice($salida, 0, 0, [[
                'titulo' => 'Formato que mejor rinde',
                'valor' => $f['nombre'],
                'detalle' => 'Suelen lograr ' . number_format($f['mediana'], 0, ',', '.') . ' vistas (según ' . $f['videos'] . ' videos).',
            ]]);
        }

        return $salida;
    }

    // ------------------------------------------------------------------ Explorador

    public const FORMATOS_FILTRO = ['video', 'short', 'live', 'upcoming'];

    /**
     * Explorador de videos: aplica primero los filtros propios de YouTube (formato, categoría de YouTube)
     * y deja el resto (texto, año, tema, excepciones, orden y página) al explorador común.
     */
    public static function explorar(array $todos, array $filtros): array
    {
        $formato = (string)($filtros['formato'] ?? '');
        $categoriaYt = (string)($filtros['categoria_yt'] ?? '');

        $categoriasDisponibles = array_values(array_unique(array_filter(array_column($todos, 'categoria_yt'))));
        sort($categoriasDisponibles);

        $base = array_values(array_filter($todos, function ($v) use ($formato, $categoriaYt) {
            if ($formato !== '' && $v['tipo'] !== $formato) {
                return false;
            }
            return $categoriaYt === '' || $v['categoria_yt'] === $categoriaYt;
        }));

        $datos = Analisis::explorar($base, $filtros);
        $datos['categorias_yt'] = $categoriasDisponibles;
        $datos['anios'] = array_values(array_unique(array_filter(array_column($todos, 'anio'))));
        rsort($datos['anios']);

        return $datos;
    }
}
