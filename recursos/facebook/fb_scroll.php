<?php
declare(strict_types=1);

/**
 * fb_scroll.php - recolecta las publicaciones de la página bajando poco a poco en un navegador con tu sesión.
 *
 *   php fb_scroll.php --pagina=TVU.UMSA.LP --cookies=cookies_fb.txt [--pausa=6] [--max=60] [--minutos=55]
 *
 * scroll.js maneja el navegador (Node.js 22 o posterior y Edge o Chrome); aquí se leen los datos que Facebook
 * va entregando y se acumulan en posts_info.json: cada corrida agrega lo nuevo y actualiza las métricas.
 *
 * El navegador automatizado no se disfraza. Automatizar una cuenta va contra las condiciones de Facebook,
 * que puede pedir verificación o restringirla; si eso pasa, el programa se detiene.
 *
 * Salida: 0 bien · 1 uso u otra corrida en curso · 2 la sesión no sirve o no hubo datos · 4 se cortó a medias ·
 *         5 disco lleno · 6 falta Node.js o el navegador.
 */

const FB_BASE = 'https://www.facebook.com';

// ---------------------------------------------------------------- Lectura de los datos

function fbp_numero($v): ?int
{
    if (is_int($v) || is_float($v)) return (int)$v;
    if (!is_string($v) || trim($v) === '') return null;
    $s = str_replace("\xC2\xA0", ' ', trim($v));
    $base = static fn(): float => (float)str_replace(',', '.', preg_replace('/[^\d.,]/', '', $s));
    if (preg_match('/mill|(?<=\d)\s*M\b/u', $s)) return (int)round($base() * 1e6);
    if (preg_match('/\bmil\b|(?<=\d)\s*K\b/ui', $s)) return (int)round($base() * 1e3);
    $d = preg_replace('/\D+/', '', $s);
    return $d === '' ? null : (int)$d;
}

function fbp_mayor(?int $a, ?int $b): ?int
{
    if ($a === null) return $b;
    return $b === null ? $a : max($a, $b);
}

/** Número de video o reel dentro de un objeto (su propio id, o el de «video»). */
function fbp_id_video(array $n): ?string
{
    foreach ([$n['video']['id'] ?? null, $n['short_form_video_context']['video']['id'] ?? null, $n['short_form_video_context']['playback_video']['id'] ?? null, $n['id'] ?? null] as $id) {
        if (is_string($id) && preg_match('/^\d{10,20}$/', $id)) return $id;
    }
    return null;
}

function fbp_recorrer($n, array &$ac): void
{
    if (!is_array($n)) return;

    // De quién es cada video, para descartar sugeridos y anuncios de otras páginas.
    $duenio = $n['video_owner']['id'] ?? $n['owner']['id'] ?? null;
    $suyo = fbp_id_video($n);
    if (is_string($duenio) && $suyo !== null) $ac['duenios'][$suyo] = $duenio;

    // Métricas, agrupadas por el identificador de «feedback».
    $fid = is_string($n['id'] ?? null) && str_starts_with($n['id'], 'ZmVlZGJhY2s6') ? $n['id'] : null; // "feedback:" en base64
    if ($fid !== null) {
        $m = &$ac['metricas'][$fid];
        $m ??= ['reacciones' => null, 'comentarios' => null, 'compartidos' => null, 'visualizaciones' => null];
        $m['reacciones'] = fbp_mayor($m['reacciones'], fbp_numero($n['reaction_count']['count'] ?? $n['unified_reactors']['count'] ?? null));
        $m['comentarios'] = fbp_mayor($m['comentarios'], fbp_numero($n['total_comment_count'] ?? $n['comment_rendering_instance']['comments']['total_count'] ?? null));
        $m['compartidos'] = fbp_mayor($m['compartidos'], fbp_numero($n['share_count']['count'] ?? $n['share_count_reduced'] ?? null));
        $m['visualizaciones'] = fbp_mayor($m['visualizaciones'], fbp_numero($n['play_count'] ?? null));
        unset($m);
    }

    // Vínculo video/reel ↔ feedback.
    $vid = fbp_id_video($n);
    if ($vid !== null && is_string($n['feedback']['id'] ?? null)) {
        $ac['enlaces'][$vid][$n['feedback']['id']] = true;
    }

    // Datos propios del video.
    if ($vid !== null && (isset($n['publish_time']) || isset($n['play_count']) || isset($n['playable_duration_in_ms']) || isset($n['length_in_second'])
            || isset($n['short_form_video_context']) || isset($n['creation_story']['message']))) {
        $v = &$ac['videos'][$vid];
        $v ??= [];
        $v['fecha'] ??= fbp_numero($n['publish_time'] ?? $n['creation_story']['creation_time'] ?? $n['creation_time'] ?? null);
        $v['visualizaciones'] = fbp_mayor($v['visualizaciones'] ?? null, fbp_numero($n['play_count'] ?? $n['short_form_video_context']['play_count_reduced'] ?? $n['play_count_reduced'] ?? null));
        $ms = fbp_numero($n['playable_duration_in_ms'] ?? $n['short_form_video_context']['video']['playable_duration_in_ms'] ?? null);
        $seg = $ms !== null ? (int)round($ms / 1000) : (is_numeric($n['length_in_second'] ?? null) ? (int)round((float)$n['length_in_second']) : null);
        $v['duracion'] ??= $seg;
        $v['texto'] ??= $n['creation_story']['message']['text'] ?? $n['message']['text'] ?? $n['savable_description']['text'] ?? null;
        $v['portada'] ??= $n['preferred_thumbnail']['image']['uri'] ?? $n['first_frame_thumbnail'] ?? $n['image']['uri'] ?? $n['short_form_video_context']['video']['first_frame_thumbnail'] ?? null;
        if (isset($n['short_form_video_context']) || str_contains((string)($n['permalink_url'] ?? $n['url'] ?? ''), '/reel/')) $v['reel'] = true;
        unset($v);
    }

    // Historias (publicaciones): texto, fecha y enlace.
    if (is_string($n['post_id'] ?? null) && preg_match('/^\d{10,20}$/', $n['post_id'])) {
        $pid = $n['post_id'];
        $texto = $n['message']['text'] ?? $n['comet_sections']['content']['story']['message']['text'] ?? null;
        $fecha = fbp_numero($n['creation_time'] ?? null);
        $perma = $n['permalink_url'] ?? $n['comet_sections']['content']['story']['wwwURL'] ?? null;
        $video = $n['short_form_video_context']['video']['id'] ?? $n['video']['id'] ?? null;
        if (is_string($video) && preg_match('/^\d{10,20}$/', $video)) {
            $v = &$ac['videos'][$video];
            $v ??= [];
            $v['texto'] ??= $texto;
            $v['fecha'] ??= $fecha;
            if (isset($n['short_form_video_context'])) $v['reel'] = true;
            unset($v);
            if (is_string($n['feedback']['id'] ?? null)) $ac['enlaces'][$video][$n['feedback']['id']] = true;
        } elseif ($texto !== null || $perma !== null) {
            $h = &$ac['historias'][$pid];
            $h ??= [];
            $h['texto'] ??= $texto;
            $h['fecha'] ??= $fecha;
            if (is_string($perma) && str_contains($perma, '/posts/')) $h['url'] ??= $perma;
            if (is_string($n['feedback']['id'] ?? null)) $h['feedback'] ??= $n['feedback']['id'];
            unset($h);
        }
    }

    foreach ($n as $k => $v) {
        if (is_array($v)) fbp_recorrer($v, $ac);
    }
}

/** Junta las métricas de todos los «feedback» ligados a una publicación. */
function fbp_metricas(array $ac, array $fids): array
{
    $r = ['reacciones' => null, 'comentarios' => null, 'compartidos' => null, 'visualizaciones' => null];
    foreach ($fids as $fid) {
        foreach ($r as $k => $_) $r[$k] = fbp_mayor($r[$k], $ac['metricas'][$fid][$k] ?? null);
    }
    return $r;
}

/** Convierte lo leído de una pestaña en publicaciones (id => datos). Solo las de video/reel con fecha o métricas. */
function fbp_publicaciones(array $ac, string $slug, string $pestana): array
{
    $out = [];
    foreach ($ac['videos'] as $id => $v) {
        $id = (string)$id;
        $m = fbp_metricas($ac, array_keys($ac['enlaces'][$id] ?? []));
        $esReel = !empty($v['reel']) || $pestana === 'reels';
        $out[$id] = [
            'post_id' => $id, 'tipo' => $esReel ? 'reel' : 'video',
            'url' => $esReel ? FB_BASE . "/reel/$id" : FB_BASE . "/$slug/videos/$id/",
            'texto' => $v['texto'] ?? null, 'fecha' => $v['fecha'] ?? null, 'duracion' => $v['duracion'] ?? null, 'portada' => $v['portada'] ?? null,
            'reacciones' => $m['reacciones'], 'comentarios' => $m['comentarios'], 'compartidos' => $m['compartidos'],
            'visualizaciones' => fbp_mayor($v['visualizaciones'] ?? null, $m['visualizaciones']),
        ];
    }
    if ($pestana === 'principal') {
        foreach ($ac['historias'] as $id => $h) {
            if (empty($h['url']) || empty($h['fecha'])) continue;
            if (stripos($h['url'], "/$slug/posts/") === false) continue;
            $m = fbp_metricas($ac, isset($h['feedback']) ? [$h['feedback']] : []);
            $out[(string)$id] = [
                'post_id' => (string)$id, 'tipo' => 'texto', 'url' => $h['url'], 'texto' => $h['texto'] ?? null, 'fecha' => $h['fecha'],
                'duracion' => null, 'portada' => null,
            ] + $m;
        }
    }
    return $out;
}

// ---------------------------------------------------------------- Persistencia

function fbp_escribir(string $archivo, string $contenido): void
{
    $tmp = $archivo . '.tmp';
    $n = @file_put_contents($tmp, $contenido);
    if ($n === false || $n < strlen($contenido)) {
        @unlink($tmp);
        fwrite(STDERR, "[x] No se pudo guardar $archivo (¿disco lleno?).\n");
        exit(5);
    }
    if (!@rename($tmp, $archivo)) { @unlink($archivo); @rename($tmp, $archivo); }
}

function fbp_cargar(string $archivo): array
{
    $d = is_file($archivo) ? json_decode((string)file_get_contents($archivo), true) : null;
    $out = [];
    foreach (is_array($d) ? $d : [] as $p) if (isset($p['post_id'])) $out[(string)$p['post_id']] = $p;
    return $out;
}

/** Une una lectura nueva con lo guardado: un dato ausente nunca borra el que ya se tenía. */
function fbp_unir(?array $previo, array $nuevo, DateTimeZone $tz): array
{
    $p = $previo ?? ['post_id' => $nuevo['post_id'], 'primera_vez' => date('c')];
    $campos = ['tipo' => 'tipo', 'url' => 'url', 'texto' => 'texto', 'duracion' => 'duracion_sec', 'portada' => 'cover_url',
        'reacciones' => 'reacciones', 'comentarios' => 'comentarios', 'compartidos' => 'compartidos', 'visualizaciones' => 'visualizaciones'];
    foreach ($campos as $de => $a) {
        $x = $nuevo[$de] ?? null;
        if ($x === null || $x === '') continue;
        if ($a === 'tipo' && isset($p['tipo']) && $p['tipo'] === 'reel') continue;
        if ($a === 'url' && isset($p['url']) && str_contains($p['url'], '/reel/')) continue;
        $p[$a] = $x;
    }
    if (!empty($nuevo['fecha'])) {
        $p['published_at_ts'] = (int)$nuevo['fecha'];
        $p['published_at_local'] = (new DateTimeImmutable('@' . (int)$nuevo['fecha']))->setTimezone($tz)->format('c');
    }
    $p['detalle_completo'] = !empty($p['published_at_ts']) && (isset($p['reacciones']) || isset($p['comentarios']) || isset($p['visualizaciones']));
    $p['fetched_at'] = date('c');
    return $p;
}

// ---------------------------------------------------------------- Programa

function fbp_vacio(): array
{
    return ['videos' => [], 'historias' => [], 'metricas' => [], 'enlaces' => [], 'duenios' => []];
}

/** Pasa lo leído de una pestaña a las publicaciones guardadas. Devuelve cuántas son nuevas. */
function fbp_juntar(array &$posts, array $ac, string $slug, string $pestana, DateTimeZone $tz): int
{
    // El dueño más repetido es la página; lo de cualquier otro se descarta.
    $cuenta = array_count_values($ac['duenios']);
    arsort($cuenta);
    $pagina = (string)(array_key_first($cuenta) ?? '');
    $nuevas = 0;
    foreach (fbp_publicaciones($ac, $slug, $pestana) as $id => $p) {
        if (isset($ac['duenios'][$id]) && $ac['duenios'][$id] !== $pagina) continue;
        // Sin fecha no se puede analizar; si ya estaba guardada, la lectura sirve para actualizar sus métricas.
        if (!isset($posts[$id]) && empty($p['fecha'])) continue;
        $nuevas += isset($posts[$id]) ? 0 : 1;
        $posts[$id] = fbp_unir($posts[$id] ?? null, $p, $tz);
    }
    return $nuevas;
}

function fbp_guardar_todo(array &$posts): void
{
    uasort($posts, fn($a, $b) => ($b['published_at_ts'] ?? 0) <=> ($a['published_at_ts'] ?? 0));
    fbp_escribir('posts_info.json', json_encode(array_values($posts), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $con = count(array_filter($posts, fn($p) => !empty($p['detalle_completo'])));
    fbp_escribir('recoleccion_estado.json', json_encode(['total_ids' => count($posts), 'con_datos' => $con, 'pendientes' => count($posts) - $con, 'actualizado' => date('c')]));
}

function fbp_node(): string
{
    foreach ([getenv('NODE_BINARIO') ?: '', 'C:/Program Files/nodejs/node.exe', '/usr/bin/node', '/usr/local/bin/node'] as $ruta) {
        if ($ruta !== '' && is_file($ruta)) return $ruta;
    }
    return 'node';
}

function fbp_main(array $argv): int
{
    $o = [];
    foreach (array_slice($argv, 1) as $a) {
        if (!str_starts_with($a, '--')) continue;
        [$k, $v] = array_pad(explode('=', substr($a, 2), 2), 2, true);
        $o[$k] = $v;
    }
    $slug = (string)($o['pagina'] ?? '');
    $cookies = (string)($o['cookies'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.\-_]{3,100}$/', $slug) || !is_file($cookies)) {
        fwrite(STDERR, "uso: php fb_scroll.php --pagina=NOMBRE --cookies=cookies_fb.txt\n");
        return 1;
    }
    $lock = @fopen('.fb_scroll.lock', 'c');
    if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
        fwrite(STDERR, "[x] Ya hay otra recolección en curso.\n");
        return 1;
    }

    $tz = new DateTimeZone('-04:00');
    $posts = fbp_cargar('posts_info.json');
    $antes = count($posts);
    echo "[*] Página $slug | guardadas: $antes\n";
    fbp_guardar_todo($posts);

    $comando = [fbp_node(), __DIR__ . '/scroll.js', "--pagina=$slug", "--cookies=$cookies",
        '--pausa=' . max(4, (int)($o['pausa'] ?? 6)), '--max=' . max(1, (int)($o['max'] ?? 60)), '--minutos=' . max(1, (int)($o['minutos'] ?? 55))];
    $proceso = @proc_open($comando, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $tuberias, __DIR__);
    if (!is_resource($proceso)) {
        fwrite(STDERR, "[x] No se pudo iniciar Node.js.\n");
        return 6;
    }
    fclose($tuberias[0]);

    $ac = fbp_vacio();
    $pestana = 'principal';
    $lineas = 0;
    $guardado = time();
    while (($linea = fgets($tuberias[1])) !== false) {
        $d = json_decode($linea, true);
        if (!is_array($d)) continue;
        if (isset($d['_pestana'])) {
            fbp_juntar($posts, $ac, $slug, $pestana, $tz);
            fbp_guardar_todo($posts);
            $pestana = (string)$d['_pestana'];
            $ac = fbp_vacio();
            continue;
        }
        fbp_recorrer($d, $ac);
        $lineas++;
        if (time() - $guardado >= 15) { // avance visible y a salvo si algo se corta
            fbp_juntar($posts, $ac, $slug, $pestana, $tz);
            fbp_guardar_todo($posts);
            $guardado = time();
        }
    }
    fclose($tuberias[1]);
    $codigo = proc_close($proceso);
    fbp_juntar($posts, $ac, $slug, $pestana, $tz);
    fbp_guardar_todo($posts);

    $fechas = array_filter(array_column($posts, 'published_at_ts'));
    echo '[OK] ' . count($posts) . ' publicaciones (' . (count($posts) - $antes) . ' nuevas)'
        . ($fechas ? ', desde el ' . (new DateTimeImmutable('@' . min($fechas)))->setTimezone($tz)->format('d/m/Y') : '') . ".\n";

    if ($codigo === 5) return 5;
    if ($lineas === 0) return in_array($codigo, [3, 127, 9009], true) ? 6 : 2;
    return $codigo === 0 ? 0 : 4;
}

if (defined('FBSCROLL_PRUEBAS')) return;
if (PHP_SAPI !== 'cli') exit;
exit(fbp_main($argv));
