<?php

require_once __DIR__ . '/historial.php';

/**
 * Videos y canal de YouTube guardados en MySQL. El recolector (recursos/youtube/scrap.php) escribe
 * videos_info.json y canal.json; aquí se pasan a la base de datos y se leen ya normalizados para el análisis.
 */
class YtModelo
{
    public const CARPETA = '/recursos/youtube';

    public static ?string $carpeta = null;

    private static bool $tablasListas = false;

    public static function carpeta(): string
    {
        return self::$carpeta ?? RAIZ . self::CARPETA;
    }

    public static function rutaJson(): string
    {
        return self::carpeta() . '/videos_info.json';
    }

    public static function rutaCanal(): string
    {
        return self::carpeta() . '/canal.json';
    }

    public static function leerJson(string $ruta): ?array
    {
        if (!is_file($ruta)) {
            return null;
        }
        $datos = json_decode((string)file_get_contents($ruta), true);
        return is_array($datos) ? $datos : null;
    }

    /**
     * Crea las tablas de YouTube si la base se creó antes de existir este módulo.
     * Debe llamarse fuera de una transacción (CREATE TABLE confirma la transacción en curso).
     */
    public static function asegurarTablas(): void
    {
        if (self::$tablasListas) {
            return;
        }

        $pdo = bd();
        $faltan = false;
        foreach (['yt_canal', 'yt_videos', 'yt_metricas_historial', 'yt_actualizaciones'] as $tabla) {
            if (!$pdo->query("SHOW TABLES LIKE '$tabla'")->fetchColumn()) {
                $faltan = true;
                break;
            }
        }

        if ($faltan) {
            $archivo = RAIZ . '/base_datos/crear_base_datos.sql';
            $sql = is_file($archivo) ? (string)file_get_contents($archivo) : '';
            $sql = preg_replace('/^\s*--.*$/m', '', $sql);
            foreach (explode(';', $sql) as $sentencia) {
                $sentencia = trim($sentencia);
                if (stripos($sentencia, 'CREATE TABLE IF NOT EXISTS yt_') === 0) {
                    $pdo->exec($sentencia);
                }
            }
        }

        self::$tablasListas = true;
    }

    // ------------------------------------------------------------------ Lectura

    public static function todos(): array
    {
        $filas = bd()->query('SELECT * FROM yt_videos ORDER BY publicado_en DESC')->fetchAll();
        return array_map([self::class, 'normalizar'], $filas);
    }

    /** Resume el estado de los datos: si no cambia, el análisis guardado en caché sigue siendo válido. */
    public static function huella(): string
    {
        $f = bd()->query('SELECT COUNT(*) AS n, COALESCE(MAX(actualizado_en), \'\') AS ult, COALESCE(SUM(vistas), 0) AS v, COALESCE(SUM(likes), 0) AS l FROM yt_videos')->fetch();
        return implode('|', [$f['n'], $f['ult'], $f['v'], $f['l']]);
    }

    public static function total(): int
    {
        return (int)bd()->query('SELECT COUNT(*) FROM yt_videos')->fetchColumn();
    }

    public static function canal(): array
    {
        $fila = bd()->query('SELECT * FROM yt_canal ORDER BY actualizado_en DESC LIMIT 1')->fetch();
        return $fila ?: ['canal_id' => '', 'handle' => '', 'titulo' => '', 'descripcion' => '', 'suscriptores' => null, 'videos_total' => null];
    }

    /**
     * Fila de la base → registro que entienden Analisis, Rendimiento y Clasificador (los mismos de TikTok).
     * YouTube no tiene compartidos ni guardados: quedan en null. «hashtags» junta los hashtags y las etiquetas
     * (keywords) del video, que son lo que YouTube usa para describir el tema.
     */
    public static function normalizar(array $f): array
    {
        $entero = fn($v) => $v === null ? null : (int)$v;
        $ts = $f['publicado_en'] !== null ? (int)strtotime($f['publicado_en']) : 0;
        $vistas = $entero($f['vistas']);
        $likes = $entero($f['likes']);
        $comentarios = $entero($f['comentarios']);
        $interacciones = (int)$likes + (int)$comentarios;

        $lista = function ($json): array {
            $d = json_decode((string)$json, true);
            return is_array($d) ? array_values(array_filter($d, 'is_string')) : [];
        };
        $hashtags = $lista($f['hashtags']);
        $etiquetas = $lista($f['etiquetas']);
        $todas = array_values(array_unique(array_merge($hashtags, $etiquetas)));

        $titulo = (string)$f['titulo'];

        return [
            'id' => (string)$f['video_id'],
            'url' => (string)$f['url'],
            'ts' => $ts,
            'fecha' => $ts > 0 ? date('Y-m-d', $ts) : '',
            'anio' => $ts > 0 ? date('Y', $ts) : '',
            'mes' => $ts > 0 ? date('Y-m', $ts) : '',
            'dia' => $ts > 0 ? (int)date('N', $ts) - 1 : null,
            'hora' => $ts > 0 ? (int)date('G', $ts) : null,
            'vistas' => $vistas,
            'likes' => $likes,
            'comentarios' => $comentarios,
            'compartidos' => null,
            'guardados' => null,
            'interacciones' => $interacciones,
            'engagement' => ($vistas !== null && $vistas > 0) ? $interacciones / $vistas : null,
            'descripcion' => $titulo,
            'hashtags' => $todas,
            'duracion' => $entero($f['duracion']),
            'portada' => 'https://i.ytimg.com/vi/' . $f['video_id'] . '/mqdefault.jpg',
            'fijado' => false,
            'sonido' => '',
            'sonido_original' => false,
            'cuenta' => '',
            // Propios de YouTube
            'titulo' => $titulo,
            'texto' => (string)$f['descripcion'],
            'tipo' => (string)$f['tipo'],
            'categoria_yt' => (string)$f['categoria'],
            'hashtags_reales' => $hashtags,
            'etiquetas' => $etiquetas,
            'subtitulos' => (bool)$f['subtitulos'],
            'capitulos' => (bool)$f['capitulos'],
            'resolucion' => $entero($f['resolucion']),
            'leido_en' => $f['leido_en'],
            'detalle_completo' => (bool)$f['detalle_completo'],
        ];
    }

    // ------------------------------------------------------------------ Escritura

    /**
     * Pasa videos_info.json y canal.json a la base de datos y registra una captura de métricas
     * por cada video que se leyó de nuevo desde la última vez.
     */
    public static function importar(?string $ruta = null): array
    {
        $datos = self::leerJson($ruta ?? self::rutaJson());
        if ($datos === null || count($datos) === 0) {
            return ['exito' => false, 'error' => 'No hay datos en recursos/youtube/videos_info.json. Ejecuta la recolección primero.'];
        }

        $pdo = bd();
        if (!$pdo->inTransaction()) {
            self::asegurarTablas();
        }
        $existentes = array_flip($pdo->query('SELECT video_id FROM yt_videos')->fetchAll(PDO::FETCH_COLUMN));

        $sql = 'INSERT INTO yt_videos (video_id, url, tipo, titulo, descripcion, hashtags, etiquetas, publicado_en, duracion, vistas, likes,
                    comentarios, categoria, portada, subtitulos, capitulos, resolucion, detalle_completo, leido_en)
                VALUES (:video_id, :url, :tipo, :titulo, :descripcion, :hashtags, :etiquetas, :publicado_en, :duracion, :vistas, :likes,
                    :comentarios, :categoria, :portada, :subtitulos, :capitulos, :resolucion, :detalle_completo, :leido_en)
                ON DUPLICATE KEY UPDATE
                    url = VALUES(url),
                    tipo = VALUES(tipo),
                    titulo = COALESCE(NULLIF(VALUES(titulo), \'\'), titulo),
                    descripcion = COALESCE(NULLIF(VALUES(descripcion), \'\'), descripcion),
                    hashtags = VALUES(hashtags),
                    etiquetas = IF(VALUES(etiquetas) = \'[]\', etiquetas, VALUES(etiquetas)),
                    publicado_en = COALESCE(VALUES(publicado_en), publicado_en),
                    duracion = COALESCE(VALUES(duracion), duracion),
                    vistas = COALESCE(VALUES(vistas), vistas),
                    likes = COALESCE(VALUES(likes), likes),
                    comentarios = COALESCE(VALUES(comentarios), comentarios),
                    categoria = COALESCE(NULLIF(VALUES(categoria), \'\'), categoria),
                    portada = COALESCE(NULLIF(VALUES(portada), \'\'), portada),
                    subtitulos = VALUES(subtitulos),
                    capitulos = VALUES(capitulos),
                    resolucion = COALESCE(VALUES(resolucion), resolucion),
                    detalle_completo = GREATEST(detalle_completo, VALUES(detalle_completo)),
                    leido_en = COALESCE(VALUES(leido_en), leido_en)';
        $insertar = $pdo->prepare($sql);

        $nuevos = 0;
        $procesados = 0;
        $guardadas = [];
        $propia = !$pdo->inTransaction();
        $capturas = 0;
        $omitidos = 0;

        try {
            if ($propia) {
                $pdo->beginTransaction();
            }

            foreach ($datos as $item) {
                // Solo entran los videos leídos por completo: los que solo se conocen por el listado (sin fecha ni
                // duración) falsearían el análisis y las capturas. Se completan en las siguientes actualizaciones.
                $fila = self::filaDesdeJson($item);
                if ($fila === null || !$fila['detalle_completo']) {
                    if ($fila !== null) {
                        $omitidos++;
                    }
                    continue;
                }
                $insertar->execute($fila);
                $guardadas[] = $fila;
                $procesados++;
                if (!isset($existentes[$fila['video_id']])) {
                    $nuevos++;
                    $existentes[$fila['video_id']] = true;
                }
            }

            $capturas = YtHistorial::registrar($guardadas);
            self::guardarCanal();

            if ($propia) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['exito' => true, 'total' => $procesados, 'nuevos' => $nuevos, 'capturas' => $capturas, 'omitidos' => $omitidos];
    }

    /** Si la base está vacía pero ya hay datos recolectados en disco, los trae (sin conectarse a YouTube). */
    public static function sembrar(): bool
    {
        self::asegurarTablas();
        if (self::total() > 0 || !is_file(self::rutaJson())) {
            return false;
        }
        return self::importar()['exito'] ?? false;
    }

    private static function guardarCanal(): void
    {
        $c = self::leerJson(self::rutaCanal());
        $id = (string)($c['channel_id'] ?? $c['id'] ?? '');
        if ($id === '') {
            return;
        }
        $entero = fn($v) => is_numeric($v) ? max(0, (int)$v) : null;

        bd()->prepare('INSERT INTO yt_canal (canal_id, handle, titulo, descripcion, suscriptores, videos_total)
            VALUES (:id, :handle, :titulo, :descripcion, :suscriptores, :videos)
            ON DUPLICATE KEY UPDATE handle = COALESCE(VALUES(handle), handle), titulo = COALESCE(VALUES(titulo), titulo),
                descripcion = COALESCE(VALUES(descripcion), descripcion),
                suscriptores = COALESCE(VALUES(suscriptores), suscriptores), videos_total = COALESCE(VALUES(videos_total), videos_total)')
            ->execute([
                'id' => mb_substr($id, 0, 30),
                'handle' => isset($c['handle']) ? mb_substr((string)$c['handle'], 0, 100) : null,
                'titulo' => isset($c['title']) ? mb_substr((string)$c['title'], 0, 200) : null,
                'descripcion' => isset($c['description']) ? trim((string)$c['description']) : null,
                'suscriptores' => $entero($c['subscribers'] ?? null),
                'videos' => $entero($c['video_count'] ?? null),
            ]);
    }

    public static function filaDesdeJson($item): ?array
    {
        if (!is_array($item) || empty($item['video_id']) || !preg_match('/^[A-Za-z0-9_\-]{11}$/', (string)$item['video_id'])) {
            return null;
        }

        $entero = fn($v) => is_numeric($v) ? max(0, (int)$v) : null;
        $texto = fn($v, int $max) => mb_substr(trim((string)($v ?? '')), 0, $max);
        $lista = fn($v) => json_encode(array_values(array_unique(array_filter(
            array_map(fn($x) => mb_strtolower(trim((string)$x)), (array)($v ?? [])),
            fn($x) => $x !== ''
        ))), JSON_UNESCAPED_UNICODE);

        $publicado = null;
        if (preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})/', (string)($item['published_at_local'] ?? ''), $m)) {
            $publicado = $m[1] . ' ' . $m[2];
        } elseif (is_numeric($item['published_at_ts'] ?? null) && (int)$item['published_at_ts'] > 0) {
            $publicado = date('Y-m-d H:i:s', (int)$item['published_at_ts']);
        }

        $leido = null;
        if (!empty($item['fetched_at']) && ($t = strtotime((string)$item['fetched_at'])) !== false) {
            $leido = date('Y-m-d H:i:s', $t);
        }

        $tipo = (string)($item['kind'] ?? 'video');
        $tipo = in_array($tipo, ['video', 'short', 'live', 'upcoming'], true) ? $tipo : 'video';

        return [
            'video_id' => (string)$item['video_id'],
            'url' => $texto($item['url'] ?? '', 255),
            'tipo' => $tipo,
            'titulo' => $texto($item['title'] ?? '', 300),
            'descripcion' => $texto($item['description'] ?? '', 5000),
            'hashtags' => $lista($item['hashtags'] ?? []),
            'etiquetas' => $lista($item['keywords'] ?? []),
            'publicado_en' => $publicado,
            'duracion' => $entero($item['duration_sec'] ?? null),
            'vistas' => $entero($item['views'] ?? null),
            'likes' => $entero($item['likes'] ?? null),
            'comentarios' => $entero($item['comments'] ?? null),
            'categoria' => $texto($item['category'] ?? '', 60),
            'portada' => $texto($item['cover_url'] ?? '', 1000),
            'subtitulos' => !empty($item['has_captions']) ? 1 : 0,
            'capitulos' => !empty($item['has_chapters']) ? 1 : 0,
            'resolucion' => $entero($item['height'] ?? null),
            'detalle_completo' => !empty($item['detalle_completo']) ? 1 : 0,
            'leido_en' => $leido,
        ];
    }
}
