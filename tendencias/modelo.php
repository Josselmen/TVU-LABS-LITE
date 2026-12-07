<?php

require_once RAIZ . '/tiktok/analisis.php';

/**
 * Tendencias del día para acompañar las recomendaciones de hashtags.
 *
 * Fuente: el canal RSS público de Google Trends (lo más buscado en Bolivia). No son «hashtags virales» de una red
 * en particular, que no tienen una lista pública gratuita: son temas que la gente está buscando hoy. Sirven si la
 * publicación trata de verdad de ese tema; poner uno ajeno es contenido engañoso y las redes lo penalizan.
 *
 * Cada día se guarda su lista, así que queda un historial. La petición a Google no lleva ningún dato de la cuenta.
 */
class Tendencias
{
    public const URL = 'https://trends.google.com/trending/rss?geo=';
    public const DIAS_ALZA = 90;

    /** Solo para pruebas: carpeta donde se anota el último intento. */
    public static ?string $carpeta = null;

    private static bool $tablaLista = false;

    public static function pais(): string
    {
        $p = strtoupper((string)(configuracion('tendencias')['pais'] ?? 'BO'));
        return preg_match('/^[A-Z]{2}$/', $p) ? $p : 'BO';
    }

    /** Debe llamarse fuera de una transacción (CREATE TABLE confirma la transacción en curso). */
    public static function asegurarTabla(): void
    {
        if (self::$tablaLista) {
            return;
        }
        if (!bd()->query("SHOW TABLES LIKE 'tendencias'")->fetchColumn()) {
            $sql = (string)file_get_contents(RAIZ . '/base_datos/crear_base_datos.sql');
            if (preg_match('/CREATE TABLE IF NOT EXISTS tendencias\b[^;]*;/s', $sql, $m)) {
                bd()->exec($m[0]);
            }
        }
        self::$tablaLista = true;
    }

    public static function hashtag(string $termino): string
    {
        return mb_substr((string)preg_replace('/[^\p{L}\p{N}_]+/u', '', mb_strtolower($termino)), 0, 100);
    }

    /** RSS → lista de ['termino', 'hashtag', 'trafico', 'noticia', 'noticia_url', 'fuente']. */
    public static function leerRss(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }
        $previo = libxml_use_internal_errors(true);
        $rss = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);
        if ($rss === false || !isset($rss->channel->item)) {
            return [];
        }

        $salida = [];
        foreach ($rss->channel->item as $item) {
            $termino = trim((string)$item->title);
            $tag = self::hashtag($termino);
            if ($tag === '' || preg_match('/^\d+$/', $tag) || isset($salida[$tag])) {
                continue;
            }
            $ht = $item->children('https://trends.google.com/trending/rss');
            $noticia = isset($ht->news_item) ? $ht->news_item[0]->children('https://trends.google.com/trending/rss') : null;
            $url = trim((string)($noticia->news_item_url ?? ''));
            $salida[$tag] = [
                'termino' => mb_substr($termino, 0, 150),
                'hashtag' => $tag,
                'trafico' => (int)preg_replace('/\D+/', '', (string)($ht->approx_traffic ?? '')),
                'noticia' => mb_substr(trim((string)($noticia->news_item_title ?? '')), 0, 300),
                'noticia_url' => preg_match('~^https?://~i', $url) && strlen($url) <= 500 ? $url : '',
                'fuente' => mb_substr(trim((string)($noticia->news_item_source ?? '')), 0, 100),
            ];
        }
        return array_values($salida);
    }

    private static function descargar(): string
    {
        $ch = curl_init(self::URL . self::pais());
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_USERAGENT => 'LectorRSS/1.0',
        ]);
        $cuerpo = curl_exec($ch);
        $codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return $codigo === 200 && is_string($cuerpo) ? $cuerpo : '';
    }

    /** Lee el canal y guarda la lista de hoy. Devuelve ['exito', 'total'|'error']. */
    public static function actualizar(?string $xml = null): array
    {
        if (!bd()->inTransaction()) {
            self::asegurarTabla();
        }
        @file_put_contents(self::archivoIntento(), date('c'));

        $lista = self::leerRss($xml ?? self::descargar());
        if (!$lista) {
            return ['exito' => false, 'error' => 'No se pudo leer Google Trends (sin conexión o cambió el formato).'];
        }

        $q = bd()->prepare('INSERT INTO tendencias (fecha, pais, termino, hashtag, trafico, noticia, noticia_url, fuente, capturado_en)
            VALUES (:fecha, :pais, :termino, :hashtag, :trafico, :noticia, :noticia_url, :fuente, :capturado_en)
            ON DUPLICATE KEY UPDATE trafico = GREATEST(trafico, VALUES(trafico)), noticia = VALUES(noticia),
                noticia_url = VALUES(noticia_url), fuente = VALUES(fuente), capturado_en = VALUES(capturado_en)');
        foreach ($lista as $t) {
            $q->execute($t + ['fecha' => date('Y-m-d'), 'pais' => self::pais(), 'capturado_en' => date('Y-m-d H:i:s')]);
        }
        return ['exito' => true, 'total' => count($lista)];
    }

    private static function archivoIntento(): string
    {
        return (self::$carpeta ?? RAIZ . '/recursos') . '/tendencias_intento.txt';
    }

    public static function ultimaCaptura(): ?string
    {
        $q = bd()->prepare('SELECT MAX(capturado_en) FROM tendencias WHERE pais = :p');
        $q->execute(['p' => self::pais()]);
        return $q->fetchColumn() ?: null;
    }

    /** La primera visita de cada día trae la lista nueva; si falla, no se reintenta hasta una hora después. */
    public static function asegurarDelDia(): void
    {
        self::asegurarTabla();
        $ultima = self::ultimaCaptura();
        if ($ultima !== null && substr($ultima, 0, 10) === date('Y-m-d')) {
            return;
        }
        $intento = self::archivoIntento();
        if (is_file($intento) && filemtime($intento) > time() - 3600) {
            return;
        }
        self::actualizar();
    }

    /** La lista del último día guardado, de lo más a lo menos buscado, con cuántos días de la semana apareció. */
    public static function delDia(int $limite = 20): array
    {
        $q = bd()->prepare('SELECT t.*, (SELECT COUNT(*) FROM tendencias s WHERE s.pais = t.pais AND s.hashtag = t.hashtag
                AND s.fecha > DATE_SUB(t.fecha, INTERVAL 7 DAY) AND s.fecha <= t.fecha) AS dias
            FROM tendencias t WHERE t.pais = :p AND t.fecha = (SELECT MAX(fecha) FROM tendencias WHERE pais = :p2)
            ORDER BY t.trafico DESC, t.id ASC LIMIT ' . max(1, min(50, $limite)));
        $q->execute(['p' => self::pais(), 'p2' => self::pais()]);
        return $q->fetchAll();
    }

    /**
     * Marca las tendencias que tienen que ver con el texto: una palabra suya en el término buscado,
     * o al menos dos en el titular. Se ignoran palabras cortas, que coinciden con cualquier cosa.
     */
    public static function relacionar(array $tendencias, string $texto): array
    {
        $palabras = array_values(array_filter(Clasificador::palabras(Clasificador::normalizar($texto)), fn($p) => mb_strlen($p) >= 4));
        foreach ($tendencias as &$t) {
            $enTermino = ' ' . Clasificador::normalizar($t['termino']) . ' ';
            $enNoticia = ' ' . Clasificador::normalizar($t['noticia']) . ' ';
            $a = count(array_filter($palabras, fn($p) => str_contains($enTermino, ' ' . $p . ' ')));
            $b = count(array_filter($palabras, fn($p) => str_contains($enNoticia, ' ' . $p . ' ')));
            $t['relacionado'] = $a >= 1 || $b >= 2;
        }
        unset($t);
        usort($tendencias, fn($a, $b) => $b['relacionado'] <=> $a['relacionado']);
        return $tendencias;
    }

    /**
     * Hashtags propios que están funcionando ahora: en publicaciones de los últimos N días, los que superan
     * la mediana de su red. $redes = ['TikTok' => videos normalizados, ...].
     */
    public static function enAlza(array $redes, int $dias = self::DIAS_ALZA, int $limite = 12, ?int $ahora = null): array
    {
        $desde = ($ahora ?? time()) - $dias * 86400;
        $salida = [];
        foreach ($redes as $red => $videos) {
            $recientes = array_values(array_filter($videos, fn($v) => $v['ts'] >= $desde && $v['vistas'] !== null));
            $mediana = (float)Analisis::mediana(array_column($recientes, 'vistas'));
            if ($mediana <= 0) {
                continue;
            }
            $porTag = [];
            foreach ($recientes as $v) {
                foreach (array_unique($v['hashtags_reales'] ?? $v['hashtags']) as $tag) {
                    $porTag[$tag][] = $v['vistas'];
                }
            }
            foreach ($porTag as $tag => $vistas) {
                $veces = (float)Analisis::mediana($vistas) / $mediana;
                if (count($vistas) >= 3 && $veces > 1) {
                    $salida[] = ['hashtag' => (string)$tag, 'red' => $red, 'usos' => count($vistas), 'veces' => $veces];
                }
            }
        }
        usort($salida, fn($a, $b) => $b['veces'] <=> $a['veces'] ?: $b['usos'] <=> $a['usos']);
        return array_slice($salida, 0, $limite);
    }

    /**
     * De las sugerencias del historial, las que vale la pena copiar: las que coinciden con el texto (primero)
     * y las que rinden al menos como la mediana. Una etiqueta ajena al texto que rinde poco no aporta.
     */
    public static function utiles(array $sugeridos): array
    {
        $coincide = fn($h) => in_array('Coincide con tu texto', $h['motivos'], true);
        $utiles = array_values(array_filter($sugeridos, fn($h) => $coincide($h) || $h['veces_mediana'] >= 1));
        usort($utiles, fn($a, $b) => $coincide($b) <=> $coincide($a) ?: $b['puntaje'] <=> $a['puntaje']);
        return array_column($utiles, 'hashtag');
    }

    /**
     * Línea lista para copiar: hasta 3 del historial, hasta 2 tendencias relacionadas y la etiqueta de la casa.
     * $historial = hashtags sin «#», de mejor a peor.
     */
    public static function linea(array $historial, array $tendencias, string $marca = '', array $extra = [], int $maximo = 5): array
    {
        $deTendencia = array_column(array_filter($tendencias, fn($t) => !empty($t['relacionado'])), 'hashtag');
        $todos = array_merge($extra, array_slice($historial, 0, 3), array_slice($deTendencia, 0, 2), $marca !== '' ? [$marca] : [], array_slice($historial, 3));
        $unicos = [];
        foreach ($todos as $t) {
            // «el_alto» y «elalto» son la misma etiqueta para quien busca: va solo la primera.
            $unicos[str_replace('_', '', mb_strtolower((string)$t))] ??= '#' . $t;
        }
        return array_slice(array_values($unicos), 0, $maximo);
    }

    /** La etiqueta de la casa: la más usada que nombra al canal o a la universidad (si no hay, la más usada). */
    public static function marca(array $videos): string
    {
        $cuenta = [];
        foreach ($videos as $v) {
            foreach (array_unique($v['hashtags_reales'] ?? $v['hashtags']) as $tag) {
                $cuenta[$tag] = ($cuenta[$tag] ?? 0) + 1;
            }
        }
        arsort($cuenta);
        foreach ($cuenta as $tag => $n) {
            if (preg_match('/tvu|umsa/u', (string)$tag)) {
                return (string)$tag;
            }
        }
        return (string)(array_key_first($cuenta) ?? '');
    }

    /** Todo lo que necesita el bloque de tendencias de una pantalla. */
    public static function paraPantalla(string $texto, array $redes): array
    {
        self::asegurarDelDia();
        return [
            'tendencias' => self::relacionar(self::delDia(), $texto),
            'tendencias_captura' => self::ultimaCaptura(),
            'en_alza' => self::enAlza($redes),
        ];
    }
}
