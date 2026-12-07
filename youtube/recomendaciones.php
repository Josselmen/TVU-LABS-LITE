<?php

require_once __DIR__ . '/analisis.php';
require_once RAIZ . '/tendencias/modelo.php';

/** Recomendaciones de YouTube: estado de los Shorts y de los hashtags, y sugerencias para el próximo video. */
class YtRecomendaciones
{
    public const ULTIMOS = 20;

    /** Lista de ['titulo', 'detalle'] sacada de los datos del canal. */
    public static function diagnostico(array $videos, ?int $ahora = null): array
    {
        $ahora ??= time();
        $numero = fn($n) => number_format((float)$n, 0, ',', '.');
        $salida = [];

        $shorts = array_values(array_filter($videos, fn($v) => $v['tipo'] === 'short' && $v['ts'] > 0));
        if (!$shorts) {
            $salida[] = ['titulo' => 'Sin Shorts', 'detalle' => 'No hay Shorts entre los videos leídos. Un Short es un video vertical de hasta 3 minutos; sirve para probar este formato con los momentos más fuertes de cada nota.'];
        } else {
            $primero = min(array_column($shorts, 'ts'));
            $ultimo = max(array_column($shorts, 'ts'));
            // Se comparan videos de la misma época: así la antigüedad no favorece a ninguno.
            $mismos = array_filter($videos, fn($v) => $v['tipo'] === 'video' && $v['ts'] >= $primero && $v['ts'] <= $ultimo && $v['vistas'] !== null);
            $ms = Analisis::mediana(array_values(array_filter(array_column($shorts, 'vistas'), fn($x) => $x !== null)));
            $mv = Analisis::mediana(array_values(array_column($mismos, 'vistas')));
            $texto = sprintf('El canal tiene %d Short%s; el último es del %s.', count($shorts), count($shorts) === 1 ? '' : 's', date('d/m/Y', $ultimo));
            if ($ms !== null && $mv !== null) {
                $texto .= sprintf(' Mediana de vistas en esa época: %s por Short y %s por video normal.', $numero($ms), $numero($mv));
                $texto .= $ms > $mv ? ' Los Shorts rendían mejor: conviene retomarlos.' : ' Los Shorts no rendían más que los videos: si los retomas, prueba una serie corta y compara.';
            }
            if ($ultimo < $ahora - 60 * 86400) {
                $texto .= sprintf(' Van %d días sin publicar uno.', intdiv($ahora - $ultimo, 86400));
            }
            $salida[] = ['titulo' => 'Shorts', 'detalle' => $texto];
        }

        $recientes = array_values(array_filter($videos, fn($v) => $v['ts'] > 0));
        usort($recientes, fn($a, $b) => $b['ts'] <=> $a['ts']);
        $recientes = array_slice($recientes, 0, self::ULTIMOS);
        if ($recientes) {
            $sin = count(array_filter($recientes, fn($v) => $v['hashtags_reales'] === []));
            // Cuando YouTube no entrega descripción, el recolector deja el título en su lugar.
            $sinDescripcion = count(array_filter($recientes, fn($v) => trim($v['texto']) === '' || trim($v['texto']) === trim($v['titulo'])));
            $detalle = $sin === 0
                ? sprintf('Los últimos %d videos llevan hashtags. YouTube muestra hasta 3 encima del título: pon primero los más importantes.', count($recientes))
                : sprintf('En %d de los últimos %d videos no se encontró ningún hashtag. Agrega de 3 a 5 relacionados; YouTube muestra hasta 3 encima del título.', $sin, count($recientes));
            if ($sinDescripcion > 0) {
                $detalle .= sprintf(' Además, en %d no se leyó una descripción propia: compruébalo en YouTube Studio y escribe al menos dos líneas sobre el tema.', $sinDescripcion);
            }
            $salida[] = ['titulo' => 'Hashtags en lo último publicado', 'detalle' => $detalle];
        }

        return $salida;
    }

    /** Sugerencias para un video descrito en $texto. $formato: 'video' o 'short'. */
    public static function sugerir(string $texto, string $formato, array $videos, array $tendencias): ?array
    {
        if (trim($texto) === '') {
            return null;
        }
        // Solo hashtags de verdad (las «etiquetas» internas de YouTube no se escriben con #).
        $historial = [];
        foreach ($videos as $v) {
            if ($v['hashtags_reales'] !== []) {
                $v['hashtags'] = $v['hashtags_reales'];
                $historial[] = $v;
            }
        }
        $mediana = (float)Analisis::mediana(array_values(array_filter(array_column($videos, 'vistas'), fn($x) => $x !== null)));
        $r = Estrategia::recomendarHashtags($texto, $historial, $mediana);
        if (empty($r['hay_texto'])) {
            return null;
        }
        $r['linea'] = Tendencias::linea(
            Tendencias::utiles($r['hashtags']),
            $tendencias,
            Tendencias::marca($historial),
            $r['escritos']
        );
        $r['consejo'] = $formato === 'short'
            ? 'Short: vertical, hasta 3 minutos, y lo más fuerte en los primeros 2 segundos. Copia estos hashtags al final de la descripción.'
            : 'Video: pon el tema en las primeras palabras del título y estos hashtags al final de la descripción.';
        return $r;
    }
}
