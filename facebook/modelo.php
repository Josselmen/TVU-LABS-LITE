<?php

require_once __DIR__ . '/historial.php';

/**
 * Publicaciones de la página de Facebook guardadas en MySQL. Llegan por dos caminos:
 *  - el recolector (recursos/facebook/scrap_fb.php), que deja posts_info.json y pagina.json;
 *  - el CSV que se exporta desde Meta Business Suite (importarCsv), la vía oficial para el dueño de la página.
 */
class FbModelo
{
    public const CARPETA = '/recursos/facebook';

    public const TIPOS = ['foto' => 'Fotos', 'video' => 'Videos', 'reel' => 'Reels', 'enlace' => 'Enlaces', 'texto' => 'Texto'];

    public static ?string $carpeta = null;

    private static bool $tablasListas = false;

    public static function carpeta(): string
    {
        return self::$carpeta ?? RAIZ . self::CARPETA;
    }

    public static function rutaJson(): string
    {
        return self::carpeta() . '/posts_info.json';
    }

    public static function leerJson(string $ruta): ?array
    {
        if (!is_file($ruta)) {
            return null;
        }
        $datos = json_decode((string)file_get_contents($ruta), true);
        return is_array($datos) ? $datos : null;
    }

    /** Crea las tablas de Facebook si faltan. Fuera de una transacción (CREATE TABLE confirma la transacción). */
    public static function asegurarTablas(): void
    {
        if (self::$tablasListas) {
            return;
        }

        $pdo = bd();
        foreach (['fb_pagina', 'fb_posts', 'fb_metricas_historial', 'fb_actualizaciones'] as $tabla) {
            if (!$pdo->query("SHOW TABLES LIKE '$tabla'")->fetchColumn()) {
                $sql = (string)@file_get_contents(RAIZ . '/base_datos/crear_base_datos.sql');
                $sql = preg_replace('/^\s*--.*$/m', '', $sql);
                foreach (explode(';', $sql) as $sentencia) {
                    if (stripos(trim($sentencia), 'CREATE TABLE IF NOT EXISTS fb_') === 0) {
                        $pdo->exec(trim($sentencia));
                    }
                }
                break;
            }
        }
        self::$tablasListas = true;
    }

    // ------------------------------------------------------------------ Lectura

    public static function todos(): array
    {
        $filas = bd()->query('SELECT * FROM fb_posts ORDER BY publicado_en DESC')->fetchAll();
        return array_map([self::class, 'normalizar'], $filas);
    }

    public static function total(): int
    {
        return (int)bd()->query('SELECT COUNT(*) FROM fb_posts')->fetchColumn();
    }

    public static function pagina(): array
    {
        $fila = bd()->query('SELECT * FROM fb_pagina ORDER BY actualizado_en DESC LIMIT 1')->fetch();
        return $fila ?: ['slug' => '', 'nombre' => '', 'seguidores' => null, 'me_gusta' => null];
    }

    /**
     * Fila de la base → registro que entiende el motor de análisis (el mismo de TikTok y YouTube).
     *
     * Facebook no publica las vistas de cada publicación, así que la medida principal («vistas» para el motor)
     * son las INTERACCIONES: reacciones + comentarios + compartidos. La segunda medida, «conversación»,
     * es la parte de esas interacciones que son comentarios y compartidos (más valiosas que una reacción).
     */
    public static function normalizar(array $f): array
    {
        $entero = fn($v) => $v === null ? null : (int)$v;
        $ts = $f['publicado_en'] !== null ? (int)strtotime($f['publicado_en']) : 0;
        $reacciones = $entero($f['reacciones']);
        $comentarios = $entero($f['comentarios']);
        $compartidos = $entero($f['compartidos']);

        $total = ($reacciones === null && $comentarios === null && $compartidos === null)
            ? null
            : (int)$reacciones + (int)$comentarios + (int)$compartidos;
        $conversacion = (int)$comentarios + (int)$compartidos;

        $hashtags = json_decode((string)$f['hashtags'], true);
        $desglose = json_decode((string)$f['desglose'], true);
        $texto = trim((string)$f['texto']);

        return [
            'id' => (string)$f['post_id'],
            'url' => (string)$f['url'],
            'ts' => $ts,
            'fecha' => $ts > 0 ? date('Y-m-d', $ts) : '',
            'anio' => $ts > 0 ? date('Y', $ts) : '',
            'mes' => $ts > 0 ? date('Y-m', $ts) : '',
            'dia' => $ts > 0 ? (int)date('N', $ts) - 1 : null,
            'hora' => $ts > 0 ? (int)date('G', $ts) : null,
            'vistas' => $total,
            'likes' => $reacciones,
            'comentarios' => $comentarios,
            'compartidos' => $compartidos,
            'guardados' => null,
            'interacciones' => $conversacion,
            'engagement' => ($total !== null && $total > 0) ? $conversacion / $total : null,
            'descripcion' => $texto,
            'hashtags' => is_array($hashtags) ? array_values(array_filter($hashtags, 'is_string')) : [],
            'duracion' => $entero($f['duracion']),
            'portada' => (string)$f['portada'],
            'fijado' => false,
            'sonido' => '',
            'sonido_original' => false,
            'cuenta' => '',
            // Propios de Facebook
            'tipo' => (string)$f['tipo'],
            'reacciones' => $reacciones,
            'alcance' => $entero($f['alcance']),
            'visualizaciones' => $entero($f['visualizaciones']),
            'desglose' => is_array($desglose) ? $desglose : [],
            'origen' => (string)$f['origen'],
        ];
    }

    // ------------------------------------------------------------------ Conversión

    private static function fila(array $v): array
    {
        $entero = fn($x) => is_numeric($x) ? max(0, (int)$x) : null;
        $url = (string)($v['url'] ?? '');
        // Solo se guardan enlaces https de Facebook y miniaturas https de su CDN (se muestran en la página).
        if (!preg_match('~^https://((www|m|web|mbasic)\.)?(facebook\.com|fb\.watch)/~i', $url)) {
            $url = '';
        }
        $portada = (string)($v['portada'] ?? '');
        if (!preg_match('~^https://[a-z0-9.\-]*(fbcdn\.net|facebook\.com)/~i', $portada)) {
            $portada = '';
        }
        $texto = trim((string)($v['texto'] ?? ''));
        $hashtags = [];
        if (preg_match_all('/#([\p{L}\p{N}_]+)/u', $texto, $m)) {
            $hashtags = array_values(array_unique(array_map('mb_strtolower', $m[1])));
        }
        $tipo = (string)($v['tipo'] ?? '');

        return [
            'post_id' => (string)$v['post_id'],
            'url' => mb_substr($url, 0, 600),
            'tipo' => isset(self::TIPOS[$tipo]) ? $tipo : 'texto',
            'texto' => mb_substr($texto, 0, 5000),
            'hashtags' => json_encode($hashtags, JSON_UNESCAPED_UNICODE),
            'publicado_en' => $v['publicado_en'] ?? null,
            'duracion' => $entero($v['duracion'] ?? null),
            'reacciones' => $entero($v['reacciones'] ?? null),
            'comentarios' => $entero($v['comentarios'] ?? null),
            'compartidos' => $entero($v['compartidos'] ?? null),
            'alcance' => $entero($v['alcance'] ?? null),
            'visualizaciones' => $entero($v['visualizaciones'] ?? null),
            'desglose' => json_encode(array_map('intval', array_filter((array)($v['desglose'] ?? []), 'is_numeric')), JSON_UNESCAPED_UNICODE),
            'portada' => mb_substr($portada, 0, 1000),
            'origen' => ($v['origen'] ?? '') === 'csv' ? 'csv' : 'scrap',
            'leido_en' => $v['leido_en'] ?? date('Y-m-d H:i:s'),
        ];
    }

    private static function idValido(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9_.:\-]{6,120}$/', $id) === 1;
    }

    /** Una publicación de posts_info.json. Null si no tiene ID válido o no trae ni detalle ni métricas. */
    public static function filaDesdeJson($item): ?array
    {
        if (!is_array($item) || !self::idValido((string)($item['post_id'] ?? ''))) {
            return null;
        }
        $conMetricas = is_numeric($item['reacciones'] ?? null) || is_numeric($item['comentarios'] ?? null) || is_numeric($item['compartidos'] ?? null);
        if (empty($item['detalle_completo']) && !$conMetricas) {
            return null;
        }

        $publicado = null;
        if (preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})/', (string)($item['published_at_local'] ?? ''), $m)) {
            $publicado = $m[1] . ' ' . $m[2];
        } elseif (is_numeric($item['published_at_ts'] ?? null) && (int)$item['published_at_ts'] > 0) {
            $publicado = date('Y-m-d H:i:s', (int)$item['published_at_ts']);
        }
        $leido = !empty($item['fetched_at']) && ($t = strtotime((string)$item['fetched_at'])) !== false ? date('Y-m-d H:i:s', $t) : null;
        $url = (string)($item['url'] ?? $item['permalink'] ?? '');
        $url = preg_replace('~^https://(mbasic|m)\.facebook\.com~i', 'https://www.facebook.com', $url);

        return self::fila([
            'post_id' => (string)$item['post_id'], 'url' => $url, 'tipo' => $item['tipo'] ?? 'texto', 'texto' => $item['texto'] ?? '',
            'publicado_en' => $publicado, 'duracion' => $item['duracion_sec'] ?? null, 'reacciones' => $item['reacciones'] ?? null,
            'comentarios' => $item['comentarios'] ?? null, 'compartidos' => $item['compartidos'] ?? null,
            'visualizaciones' => $item['visualizaciones'] ?? null,
            'desglose' => $item['reacciones_desglose'] ?? [], 'portada' => $item['cover_url'] ?? '', 'origen' => 'scrap', 'leido_en' => $leido,
        ]);
    }

    // ------------------------------------------------------------------ CSV de Meta Business Suite

    private const COLUMNAS_CSV = [
        'id' => ['identificador de la publicacion', 'id de la publicacion', 'id de publicacion', 'post id'],
        'fecha' => ['hora de publicacion', 'fecha de publicacion', 'publish time', 'publish date'],
        'titulo' => ['titulo', 'title'],
        'descripcion' => ['descripcion', 'description', 'mensaje', 'message'],
        'url' => ['enlace permanente', 'permalink'],
        'tipo' => ['tipo de publicacion', 'post type'],
        'duracion' => ['duracion (segundos)', 'duracion (s)', 'duration (sec)'],
        'reacciones' => ['reacciones', 'reactions'],
        'comentarios' => ['comentarios', 'comments'],
        'compartidos' => ['veces que se ha compartido', 'veces compartido', 'compartidos', 'shares'],
        'alcance' => ['alcance', 'reach'],
        'visualizaciones' => ['visualizaciones', 'views', 'impresiones', 'impressions'],
    ];

    private static function sinAcentos(string $s): string
    {
        return trim(strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']));
    }

    /**
     * Convierte el CSV exportado (una fila por publicación) en filas de la base.
     * Los nombres de columna cambian según el idioma y la versión: se reconocen por una lista de equivalentes.
     */
    public static function filasDesdeCsv(string $contenido): array
    {
        if (str_starts_with($contenido, "\xFF\xFE")) {
            $contenido = mb_convert_encoding(substr($contenido, 2), 'UTF-8', 'UTF-16LE');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
        $primera = strtok($contenido, "\r\n") ?: '';
        $separador = ',';
        foreach (["\t", ';'] as $s) {
            if (substr_count($primera, $s) > substr_count($primera, $separador)) {
                $separador = $s;
            }
        }

        $h = fopen('php://temp', 'r+');
        fwrite($h, $contenido);
        rewind($h);
        $cabecera = fgetcsv($h, 0, $separador, '"', '\\');
        if (!$cabecera) {
            fclose($h);
            return ['exito' => false, 'error' => 'El archivo está vacío o no es un CSV.'];
        }

        $indices = [];
        $normalizadas = array_map(fn($c) => self::sinAcentos((string)$c), $cabecera);
        foreach (self::COLUMNAS_CSV as $campo => $nombres) {
            foreach ($nombres as $nombre) {
                $i = array_search($nombre, $normalizadas, true);
                if ($i !== false) {
                    $indices[$campo] = $i;
                    break;
                }
            }
        }

        if ((!isset($indices['id']) && !isset($indices['url'])) || (!isset($indices['reacciones']) && !isset($indices['comentarios']) && !isset($indices['compartidos']))) {
            fclose($h);
            return ['exito' => false, 'error' => 'No reconozco las columnas. Se necesita el identificador o el enlace de cada publicación y al menos reacciones, comentarios o veces compartido. Columnas leídas: ' . mb_substr(implode(', ', $cabecera), 0, 300)];
        }

        $crudas = [];
        while (($linea = fgetcsv($h, 0, $separador, '"', '\\')) !== false && count($crudas) < 50000) {
            $v = [];
            foreach ($indices as $campo => $i) {
                $v[$campo] = trim((string)($linea[$i] ?? ''));
            }
            $crudas[] = $v;
        }
        fclose($h);

        // Orden de la fecha: 25/11/2026 es día/mes; 11/25/2026 es mes/día. Si no hay pista, mes/día (formato habitual de Meta).
        $diaPrimero = false;
        foreach ($crudas as $v) {
            if (preg_match('~^(\d{1,2})/(\d{1,2})/\d{4}~', $v['fecha'] ?? '', $m) && (int)$m[1] > 12) {
                $diaPrimero = true;
                break;
            }
        }

        $filas = [];
        $omitidas = 0;
        foreach ($crudas as $v) {
            $id = $v['id'] ?? '';
            if ($id === '' && preg_match('~(?:/posts/|/videos/|/reel/|story_fbid=|fbid=|[?&]v=)(pfbid[A-Za-z0-9]+|\d{6,25})~', $v['url'] ?? '', $m)) {
                $id = $m[1];
            }
            if (!self::idValido($id)) {
                $omitidas++;
                continue;
            }
            $numero = function (string $campo) use ($v): ?int {
                $x = preg_replace('/[^\d]/', '', $v[$campo] ?? '');
                return ($v[$campo] ?? '') === '' || $x === '' ? null : (int)$x;
            };
            $tipo = self::sinAcentos($v['tipo'] ?? '');
            $tipo = str_contains($tipo, 'reel') ? 'reel' : (str_contains($tipo, 'video') ? 'video'
                : (preg_match('/photo|foto|imagen|image|album/', $tipo) ? 'foto' : (preg_match('/link|enlace/', $tipo) ? 'enlace' : 'texto')));
            $texto = trim(($v['titulo'] ?? '') . (($v['titulo'] ?? '') !== '' && ($v['descripcion'] ?? '') !== '' && $v['titulo'] !== $v['descripcion'] ? "\n" : '')
                . (($v['descripcion'] ?? '') !== ($v['titulo'] ?? '') ? ($v['descripcion'] ?? '') : ''));
            $duracion = $numero('duracion');

            $filas[] = self::fila([
                'post_id' => $id, 'url' => $v['url'] ?? '', 'tipo' => $tipo, 'texto' => $texto,
                'publicado_en' => self::fechaCsv($v['fecha'] ?? '', $diaPrimero), 'duracion' => $duracion ?: null,
                'reacciones' => $numero('reacciones'), 'comentarios' => $numero('comentarios'), 'compartidos' => $numero('compartidos'),
                'alcance' => $numero('alcance'), 'visualizaciones' => $numero('visualizaciones'), 'origen' => 'csv',
            ]);
        }

        return ['exito' => true, 'filas' => $filas, 'omitidas' => $omitidas, 'columnas' => array_keys($indices)];
    }

    private static function fechaCsv(string $s, bool $diaPrimero): ?string
    {
        if (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})(?:[ ,T]+(\d{1,2}):(\d{2}))?~', $s, $m)) {
            [$mes, $dia] = $diaPrimero ? [(int)$m[2], (int)$m[1]] : [(int)$m[1], (int)$m[2]];
            return checkdate($mes, $dia, (int)$m[3]) ? sprintf('%04d-%02d-%02d %02d:%02d:00', $m[3], $mes, $dia, (int)($m[4] ?? 12), (int)($m[5] ?? 0)) : null;
        }
        if (preg_match('~^\d{4}-\d{2}-\d{2}~', $s) && ($t = strtotime($s)) !== false) {
            return date('Y-m-d H:i:s', $t);
        }
        return null;
    }

    // ------------------------------------------------------------------ Escritura

    public static function importar(?string $ruta = null): array
    {
        $datos = self::leerJson($ruta ?? self::rutaJson());
        if ($datos === null || count($datos) === 0) {
            return ['exito' => false, 'error' => 'No hay publicaciones en recursos/facebook/posts_info.json.'];
        }

        $filas = [];
        $omitidos = 0;
        foreach ($datos as $item) {
            $fila = self::filaDesdeJson($item);
            if ($fila === null) {
                $omitidos++;
                continue;
            }
            $filas[] = $fila;
        }

        $r = self::guardar($filas);
        self::guardarPagina();
        return $r + ['omitidos' => $omitidos];
    }

    public static function importarCsv(string $contenido): array
    {
        $r = self::filasDesdeCsv($contenido);
        if (!$r['exito']) {
            return $r;
        }
        if (!$r['filas']) {
            return ['exito' => false, 'error' => 'El CSV no tiene publicaciones reconocibles.'];
        }
        return self::guardar($r['filas']) + ['omitidos' => $r['omitidas']];
    }

    private static function guardar(array $filas): array
    {
        $pdo = bd();
        if (!$pdo->inTransaction()) {
            self::asegurarTablas();
        }
        $existentes = array_flip($pdo->query('SELECT post_id FROM fb_posts')->fetchAll(PDO::FETCH_COLUMN));

        // Un dato ausente nunca borra el que ya se tenía.
        $insertar = $pdo->prepare('INSERT INTO fb_posts (post_id, url, tipo, texto, hashtags, publicado_en, duracion, reacciones, comentarios, compartidos,
                alcance, visualizaciones, desglose, portada, origen, leido_en)
            VALUES (:post_id, :url, :tipo, :texto, :hashtags, :publicado_en, :duracion, :reacciones, :comentarios, :compartidos,
                :alcance, :visualizaciones, :desglose, :portada, :origen, :leido_en)
            ON DUPLICATE KEY UPDATE
                url = COALESCE(NULLIF(VALUES(url), \'\'), url),
                tipo = VALUES(tipo),
                texto = COALESCE(NULLIF(VALUES(texto), \'\'), texto),
                hashtags = IF(VALUES(texto) = \'\', hashtags, VALUES(hashtags)),
                publicado_en = COALESCE(VALUES(publicado_en), publicado_en),
                duracion = COALESCE(VALUES(duracion), duracion),
                reacciones = COALESCE(VALUES(reacciones), reacciones),
                comentarios = COALESCE(VALUES(comentarios), comentarios),
                compartidos = COALESCE(VALUES(compartidos), compartidos),
                alcance = COALESCE(VALUES(alcance), alcance),
                visualizaciones = COALESCE(VALUES(visualizaciones), visualizaciones),
                desglose = IF(VALUES(desglose) = \'[]\', desglose, VALUES(desglose)),
                portada = COALESCE(NULLIF(VALUES(portada), \'\'), portada),
                origen = VALUES(origen),
                leido_en = VALUES(leido_en)');

        $nuevos = 0;
        $propia = !$pdo->inTransaction();
        try {
            if ($propia) {
                $pdo->beginTransaction();
            }
            foreach ($filas as $fila) {
                $insertar->execute($fila);
                if (!isset($existentes[$fila['post_id']])) {
                    $nuevos++;
                    $existentes[$fila['post_id']] = true;
                }
            }
            $capturas = FbHistorial::registrar($filas);
            if ($propia) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['exito' => true, 'total' => count($filas), 'nuevos' => $nuevos, 'capturas' => $capturas];
    }

    private static function guardarPagina(): void
    {
        $p = self::leerJson(self::carpeta() . '/pagina.json');
        $slug = (string)($p['slug'] ?? '');
        if ($slug === '') {
            return;
        }
        $entero = fn($v) => is_numeric($v) ? max(0, (int)$v) : null;
        bd()->prepare('INSERT INTO fb_pagina (slug, nombre, seguidores, me_gusta) VALUES (:slug, :nombre, :seguidores, :me_gusta)
            ON DUPLICATE KEY UPDATE nombre = COALESCE(VALUES(nombre), nombre), seguidores = COALESCE(VALUES(seguidores), seguidores),
                me_gusta = COALESCE(VALUES(me_gusta), me_gusta)')
            ->execute([
                'slug' => mb_substr($slug, 0, 120), 'nombre' => isset($p['nombre']) ? mb_substr((string)$p['nombre'], 0, 200) : null,
                'seguidores' => $entero($p['seguidores'] ?? null), 'me_gusta' => $entero($p['me_gusta'] ?? null),
            ]);
    }

    /** Si la base está vacía pero el recolector ya dejó datos en disco, los trae (sin conectarse a Facebook). */
    public static function sembrar(): void
    {
        self::asegurarTablas();
        if (self::total() === 0 && is_file(self::rutaJson())) {
            self::importar();
        }
    }
}
