#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * scrap.php - recolector TOTAL de corpus de canal de YouTube. Sólo CLI.
 *
 *   php scrap.php --canal=@handle            # cosecha completa + detalle
 *   php scrap.php --canal=@handle --solo-ids # sólo IDs, sin detalle
 *   php scrap.php --canal=@handle --actualizar
 *
 * Camina las pestañas videos / shorts / streams hasta el final absoluto.
 * Estado en disco tras CADA página: se puede cortar y reanudar sin perder nada.
 * Reintentos con backoff, rotación de UA/endpoint y varias pasadas de detalle.
 *
 * Códigos de salida: 0 completo, 3 guardado pero con pendientes, 4 YouTube bloqueó temporalmente (avance guardado), 1 error de uso.
 */

const YT          = 'https://www.youtube.com';
const YT_API      = 'https://www.youtube.com/youtubei/v1/';
const UA_DESKTOP  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/127.0.0.0 Safari/537.36';
const UA_MOBILE   = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
const UA_ANDROID  = 'com.google.android.youtube/19.09.37 (Linux; U; Android 11) gzip';
const DESC_MAX    = 5000;
const JSON_OUT    = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
const SRC_RANK    = ['dom_fallback' => 0, 'rss' => 1, 'grid' => 2, 'watch' => 3, 'api' => 3];
const MAX_FALLOS  = 6;
const CONC_DEF    = 4;
const MAX_BLOQUEOS_SEGUIDOS = 12; // tantas respuestas de bloqueo seguidas = YouTube nos frenó: se corta y se reintenta más tarde
const MAX_VACIAS  = 6;
const MAX_PAGINAS = 3000;

const TABS = [
    'videos'  => 'EgZ2aWRlb3PyBgQKAjoA',
    'shorts'  => 'EgZzaG9ydHPyBgUKA5oBAA%3D%3D',
    'streams' => 'EgZzdHJlYW1z8gYECgJ6AA%3D%3D',
];

$IDS_FILE   = 'video_ids_completo.txt';
$INFO_FILE  = 'videos_info.json';
$META_FILE  = 'video_ids_meta.json';
$STATE_FILE = 'recoleccion_estado.json';
$CANAL_FILE = 'canal.json';
$FALL_FILE  = 'video_ids_fallidos.txt';
$LOCK_FILE  = '.scrap.lock';
$TZ         = new DateTimeZone('-04:00');

// ---------- utilidades ----------
function log_(string $s): void { fwrite(STDOUT, $s); }
function err_(string $s): void { fwrite(STDERR, $s); }
function die_(string $s, int $c = 1): void { err_("[x] $s\n"); exit($c); }

function argv_lista(): array
{
    $a = $_SERVER['argv'] ?? null;
    if (!is_array($a)) $a = $GLOBALS['argv'] ?? [];
    return is_array($a) ? $a : [];
}

function nombre_script(): string
{
    $a = argv_lista();
    return isset($a[0]) ? basename((string)$a[0]) : 'scrap.php';
}

function args(): array
{
    $o = [];
    foreach (array_slice(argv_lista(), 1) as $a) {
        if (!str_starts_with($a, '--')) continue;
        $a = substr($a, 2);
        if (str_contains($a, '=')) { [$k, $v] = explode('=', $a, 2); $o[$k] = $v; } else $o[$a] = true;
    }
    return $o;
}

function jitter(float $b): void { usleep((int)(($b + mt_rand(0, 900) / 1000) * 1_000_000)); }
function fmt_t(int $s): string { return $s >= 60 ? sprintf('%d:%02d', intdiv($s, 60), $s % 60) : "{$s}s"; }

function consentimiento(string $b): bool
{
    foreach (['consent.youtube.com', 'Before you continue to YouTube', 'Antes de ir a YouTube',
              'unusual traffic', '/sorry/index', 'traffic from your computer network'] as $n) {
        if (stripos($b, $n) !== false) return true;
    }
    return false;
}

// ---------- persistencia ----------
function load_ids(string $f): array
{
    if (!is_file($f)) return [];
    $r = [];
    foreach (file($f, FILE_IGNORE_NEW_LINES) as $l) {
        $l = trim($l);
        if (preg_match('/^[A-Za-z0-9_\-]{11}$/', $l)) $r[] = $l;
    }
    return array_values(array_unique($r));
}
function load_json(string $f): array
{
    if (!is_file($f)) return [];
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) ? $d : [];
}
function load_info(string $f): array
{
    $m = [];
    foreach (load_json($f) as $v) if (isset($v['video_id'])) $m[(string)$v['video_id']] = $v;
    return $m;
}

/** Mezcla ordenada por fecha desc (nulos al final). */
function save_ids(string $f, array $known, array $new, array &$meta, string $mf): array
{
    $map = [];
    $pos = 0;
    foreach ($known as $id) { $map[$id] = ['ts' => $meta[$id] ?? null, 'p' => $pos++]; }
    foreach ($new as $v) {
        $id = (string)$v['id'];
        if (!isset($map[$id])) $map[$id] = ['ts' => $v['ts'], 'p' => $pos++];
        elseif ($v['ts'] !== null) $map[$id]['ts'] = max((int)($map[$id]['ts'] ?? 0), (int)$v['ts']);
    }
    $ids = array_keys($map);
    usort($ids, function ($a, $b) use ($map) {
        $ta = $map[$a]['ts']; $tb = $map[$b]['ts'];
        if ($ta === null && $tb === null) return $map[$a]['p'] <=> $map[$b]['p'];
        if ($ta === null) return 1;
        if ($tb === null) return -1;
        return ($tb <=> $ta) ?: ($map[$a]['p'] <=> $map[$b]['p']);
    });

    $fp = fopen($f, 'c+');
    if ($fp) {
        flock($fp, LOCK_EX);
        ftruncate($fp, 0); rewind($fp);
        fwrite($fp, implode("\n", $ids) . "\n");
        fflush($fp); flock($fp, LOCK_UN); fclose($fp);
    }
    foreach ($new as $v) if ($v['ts'] !== null) $meta[(string)$v['id']] = (int)$v['ts'];
    write_atomic($mf, json_encode($meta));
    return $ids;
}
function write_atomic(string $f, string $c): void
{
    static $fallo = false;
    $t = $f . '.tmp';
    $n = @file_put_contents($t, $c);
    if ($n === false || $n < strlen($c)) {
        // Disco lleno o sin permisos: antes esto fallaba en silencio y parecía que "se trababa" sin guardar nada.
        @unlink($t);
        if (!$fallo) {
            $fallo = true;
            err_("\n[x] No se pudo guardar $f (¿disco lleno?). Libera espacio en el disco y vuelve a lanzar.\n");
            exit(5);
        }
        return;
    }
    if (!@rename($t, $f)) { @unlink($f); @rename($t, $f); }
}
function load_state(string $f): array
{
    $tabs = [];
    foreach (array_keys(TABS) as $t) $tabs[$t] = ['cursor' => '', 'completa' => false, 'estancada' => false];
    $b = ['fallidos' => [], 'pendientes' => 0, 'total_ids' => 0, 'con_datos' => 0,
          'canal_id' => null, 'canal_handle' => null, 'tabs' => $tabs, 'actualizado' => null,
          'pasadas' => 0, 'cortes' => 0];
    $d = load_json($f);
    if (!$d) return $b;
    $s = array_replace($b, $d);
    foreach ($tabs as $k => $v) $s['tabs'][$k] = array_replace($v, $s['tabs'][$k] ?? []);
    return $s;
}
function save_state(string $f, array $s): void { $s['actualizado'] = date('c'); write_atomic($f, json_encode($s, JSON_UNESCAPED_UNICODE)); }

/**
 * Un Short es lo que YouTube pone en la pestaña Shorts o un video vertical corto (hasta 3 minutos desde el
 * 15/10/2024, 1 minuto antes). La duración sola no basta: muchos videos horizontales duran menos de un minuto.
 */
function tipo_real(array $v): ?string
{
    $tipo = $v['kind'] ?? null;
    if ($tipo === 'live' || $tipo === 'upcoming') return $tipo;
    if (!empty($v['es_short'])) return 'short';
    $vertical = $v['is_vertical'] ?? null;
    $seg = $v['duration_sec'] ?? null;
    if ($vertical !== null && $seg !== null) {
        $maximo = (int)($v['published_at_ts'] ?? 0) >= 1728950400 ? 180 : 60;
        return $vertical && $seg <= $maximo ? 'short' : 'video';
    }
    return empty($v['detalle_completo']) ? $tipo : 'video';
}

function save_info(string $f, array $known, array $info): void
{
    foreach ($info as $id => $v) $info[$id]['kind'] = tipo_real($v);
    $final = []; $rest = $info;
    foreach ($known as $id) if (isset($rest[$id])) { $final[] = $rest[$id]; unset($rest[$id]); }
    foreach ($rest as $v) $final[] = $v;
    // Compacto (sin sangrías): con miles de videos ocupa casi la mitad en disco y se escribe más rápido.
    write_atomic($f, json_encode($final, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
function pendientes(array $known, array $info, array $fail): array
{
    $o = [];
    foreach ($known as $id) {
        $v = $info[$id] ?? null;
        if ($v && !empty($v['detalle_completo'])) continue;
        if (($fail[$id] ?? 0) >= MAX_FALLOS) continue;
        $o[] = $id;
    }
    return $o;
}

// ---------- http ----------
final class Client
{
    public $share;
    public string $ua = UA_DESKTOP;
    public string $key = '';
    public string $cv = '2.20240726.00.00';
    public string $visitor = '';
    public array $context = [];

    public function __construct() { $this->share = curl_share_init(); }

    private function headers(string $ref = 'https://www.youtube.com/'): array
    {
        return [
            'User-Agent: ' . $this->ua,
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: es-ES,es;q=0.9,en;q=0.8',
            'Referer: ' . $ref,
            'Upgrade-Insecure-Requests: 1',
            'Cookie: SOCS=CAI; CONSENT=YES+cb.20240101-00-p0.es+FX+000',
        ];
    }

    public function handle(string $url, array $extra = []): CurlHandle
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 6,
            CURLOPT_ENCODING       => '',
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TCP_KEEPALIVE  => 1,
            CURLOPT_HTTPHEADER     => $this->headers(),
            CURLOPT_SHARE          => $this->share,
        ] + $extra);
        return $ch;
    }

    public function get(string $url): array
    {
        $ch = $this->handle($url);
        $b = curl_exec($ch);
        $s = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$s, (string)$b];
    }

    /** Petición suelta, sin curl_share, segura con el multi en vuelo. */
    public function getSuelto(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 6,
            CURLOPT_ENCODING       => '',
            CURLOPT_TIMEOUT        => 40,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER     => $this->headers(),
        ]);
        $b = curl_exec($ch);
        $s = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$s, (string)$b];
    }

    public function continuationHandle(string $token): CurlHandle
    {
        $body = json_encode(['context' => $this->context ?: base_context($this->visitor), 'continuation' => $token], JSON_UNESCAPED_SLASHES);
        $url  = YT_API . 'browse?prettyPrint=false' . ($this->key !== '' ? '&key=' . $this->key : '');
        $h = $this->headers();
        $h[] = 'Content-Type: application/json';
        $h[] = 'X-YouTube-Client-Name: 1';
        $h[] = 'X-YouTube-Client-Version: ' . $this->cv;
        $h[] = 'X-Goog-Api-Format-Version: 2';
        $h[] = 'Origin: ' . YT;
        if ($this->visitor !== '') $h[] = 'X-Goog-Visitor-Id: ' . $this->visitor;

        $ch = $this->handle($url, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body]);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
        return $ch;
    }

    public function playerHandle(string $id, bool $android = false): CurlHandle
    {
        if ($android) {
            $client = ['clientName' => 'ANDROID', 'clientVersion' => '19.09.37', 'androidSdkVersion' => 30,
                       'hl' => 'es', 'gl' => 'BO', 'userAgent' => UA_ANDROID];
            $cname = '3'; $cver = '19.09.37';
        } else {
            $client = ['clientName' => 'WEB', 'clientVersion' => $this->cv, 'hl' => 'es', 'gl' => 'BO',
                       'originalUrl' => YT . '/watch?v=' . $id, 'platform' => 'DESKTOP', 'userAgent' => UA_DESKTOP];
            $cname = '1'; $cver = $this->cv;
        }
        if ($this->visitor !== '') $client['visitorData'] = $this->visitor;

        $body = json_encode(['context' => ['client' => $client, 'user' => ['lockedSafetyMode' => false],
                                          'request' => ['useSsl' => true]], 'videoId' => $id, 'contentCheckOk' => true], JSON_UNESCAPED_SLASHES);
        $url = YT_API . 'player?prettyPrint=false' . ($this->key !== '' ? '&key=' . $this->key : '');
        $h = $this->headers(YT . '/watch?v=' . $id);
        $h[] = 'Content-Type: application/json';
        $h[] = 'X-YouTube-Client-Name: ' . $cname;
        $h[] = 'X-YouTube-Client-Version: ' . $cver;
        $h[] = 'Origin: ' . YT;
        if ($this->visitor !== '') $h[] = 'X-Goog-Visitor-Id: ' . $this->visitor;

        $ch = $this->handle($url, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body]);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
        return $ch;
    }

    public function bootstrap(string $html): void
    {
        if (preg_match('/"INNERTUBE_API_KEY"\s*:\s*"([^"]+)"/', $html, $m)) $this->key = $m[1];
        if (preg_match('/"INNERTUBE_CLIENT_VERSION"\s*:\s*"([^"]+)"/', $html, $m)) $this->cv = $m[1];
        if (preg_match('/"visitorData"\s*:\s*"([^"]+)"/', $html, $m)) $this->visitor = stripcslashes($m[1]);
        $ctx = json_slice($html, '"INNERTUBE_CONTEXT"');
        if ($ctx !== null) { $d = json_decode($ctx, true); if (is_array($d)) $this->context = $d; }
    }

    public function refrescar(string $url, bool $dbg): bool
    {
        [$s, $h] = $this->getSuelto($url);
        if ($dbg) file_put_contents('debug_refresco.html', $h);
        if ($s === 200 && !consentimiento($h)) { $this->bootstrap($h); return true; }
        return false;
    }
}

function base_context(string $visitor): array
{
    $c = ['clientName' => 'WEB', 'clientVersion' => '2.20240726.00.00', 'hl' => 'es', 'gl' => 'BO',
          'originalUrl' => YT . '/', 'platform' => 'DESKTOP', 'userAgent' => UA_DESKTOP];
    if ($visitor !== '') $c['visitorData'] = $visitor;
    return ['context' => ['client' => $c, 'user' => ['lockedSafetyMode' => false], 'request' => ['useSsl' => true]]];
}

// ---------- parseo ----------
function json_slice(string $h, string $m): ?string
{
    $p = strpos($h, $m); if ($p === false) return null;
    $s = strpos($h, '{', $p); if ($s === false) return null;
    $d = 0; $q = false; $esc = false;
    for ($i = $s, $n = strlen($h); $i < $n; $i++) {
        $c = $h[$i];
        if ($q) { if ($esc) { $esc = false; continue; } if ($c === '\\') { $esc = true; continue; } if ($c === '"') $q = false; continue; }
        if ($c === '"') { $q = true; continue; }
        if ($c === '{') { $d++; continue; }
        if ($c === '}') { $d--; if ($d === 0) return substr($h, $s, $i - $s + 1); }
    }
    return null;
}
function jdata(string $h, string $m = 'ytInitialData'): array
{
    $r = json_slice($h, $m);
    if ($r === null) return [];
    $d = json_decode($r, true);
    return is_array($d) ? $d : [];
}
function runs($n): string
{
    if (!is_array($n)) return '';
    if (isset($n['simpleText'])) return (string)$n['simpleText'];
    $s = ''; foreach ($n['runs'] ?? [] as $r) $s .= (string)($r['text'] ?? '');
    return $s;
}
function count_num(?string $s): ?int
{
    if ($s === null || trim($s) === '') return null;
    $f = static fn(string $v): float => (float)str_replace(',', '.', preg_replace('/[^\d.,]/', '', $v));
    if (preg_match('/mill[oó]n/i', $s)) return (int)round($f($s) * 1e6);
    if (preg_match('/\bmil\b/i', $s)) return (int)round($f($s) * 1e3);
    if (preg_match('/([\d.,]+)\s*([KMB])\b/i', $s, $m)) return (int)round($f($m[1]) * ['K' => 1e3, 'M' => 1e6, 'B' => 1e9][strtoupper($m[2])]);
    $d = preg_replace('/\D+/', '', $s);
    return $d === '' ? null : (int)$d;
}
function sec(?string $s): ?int
{
    if (!$s || !preg_match('/^(\d+(?::\d+){1,2})$/', trim($s))) return null;
    $t = 0; foreach (array_map('intval', explode(':', trim($s))) as $p) $t = $t * 60 + $p;
    return $t;
}
function rel_ts(?string $s): ?int
{
    if (!$s) return null;
    $s = mb_strtolower($s);
    if (!preg_match('/(\d+)\s*([a-záéíóúñ]+)/u', $s, $m)) return null;
    $u = ['seg' => 1, 'sec' => 1, 'min' => 60, 'hor' => 3600, 'hour' => 3600, 'día' => 86400, 'dia' => 86400,
          'day' => 86400, 'semana' => 604800, 'week' => 604800, 'mes' => 2592000, 'month' => 2592000,
          'año' => 31536000, 'ano' => 31536000, 'year' => 31536000];
    foreach ($u as $k => $v) if (str_starts_with($m[2], $k)) return time() - (int)$m[1] * $v;
    return null;
}
function hashtags(?string $d): array
{
    if (!$d) return [];
    preg_match_all('/#([\p{L}\p{N}_]+)/u', $d, $m);
    return array_values(array_unique(array_map('mb_strtolower', $m[1] ?? [])));
}
function mentions(?string $d): array
{
    if (!$d) return [];
    preg_match_all('/(?<![\w@])@([A-Za-z0-9._-]{3,30})/', $d, $m);
    return array_values(array_unique(array_map('mb_strtolower', $m[1] ?? [])));
}
function links(?string $d): array
{
    if (!$d) return [];
    preg_match_all('~https?://[^\s<>")\]]+~u', $d, $m);
    return array_values(array_unique(array_map(fn($u) => rtrim($u, '.,;:'), $m[0] ?? [])));
}
function chapters(?string $d): array
{
    if (!$d) return [];
    $out = [];
    if (preg_match_all('/^[ \t]*\(?((?:\d{1,2}:)?\d{1,2}:\d{2})\)?[ \t]*[-–—:.]?[ \t]*(.+)$/mu', $d, $m, PREG_SET_ORDER)) {
        foreach ($m as $h) {
            $s = sec($h[1]); if ($s === null) continue;
            $t = trim($h[2]); if ($t === '') continue;
            $out[$s] = ['start_sec' => $s, 'title' => mb_substr($t, 0, 120)];
        }
    }
    ksort($out);
    $list = array_values($out);
    return count($list) >= 3 && $list[0]['start_sec'] === 0 ? $list : [];
}
function walk($n, callable $f): void { if (!is_array($n)) return; $f($n); foreach ($n as $c) if (is_array($c)) walk($c, $f); }

/**
 * Extrae ítems de cualquier formato de listado conocido.
 * Devuelve id => nodo con forma de videoRenderer.
 *
 * Formatos cubiertos:
 *   - videoRenderer / gridVideoRenderer / reelItemRenderer (clásicos)
 *   - lockupViewModel            (listados nuevos de vídeos)
 *   - shortsLockupViewModel      (pestaña de shorts actual)
 */
function collect_videos(array $d): array
{
    $o = [];
    walk($d, function ($n) use (&$o) {
        foreach (['videoRenderer', 'gridVideoRenderer', 'reelItemRenderer'] as $k) {
            $v = $n[$k] ?? null;
            if (is_array($v) && !empty($v['videoId'])) $o[(string)$v['videoId']] = $v;
        }

        $l = $n['lockupViewModel'] ?? null;
        if (is_array($l)) {
            $id = (string)($l['contentId'] ?? '');
            $tipo = (string)($l['contentType'] ?? '');
            $esVideo = $tipo === '' || stripos($tipo, 'VIDEO') !== false || stripos($tipo, 'SHORT') !== false;
            if ($id !== '' && $esVideo && !str_contains($tipo, 'PLAYLIST')) {
                $meta = $l['metadata']['lockupMetadataViewModel'] ?? [];
                $partes = [];
                foreach (($meta['metadata']['contentMetadataViewModel']['metadataRows'] ?? []) as $fila) {
                    foreach (($fila['metadataParts'] ?? []) as $p) {
                        $t = (string)($p['text']['content'] ?? '');
                        if ($t !== '') $partes[] = $t;
                    }
                }
                $th = $l['contentImage']['thumbnailViewModel']['image']['sources']
                   ?? $l['contentImage']['collectionThumbnailViewModel']['primaryThumbnail']['thumbnailViewModel']['image']['sources']
                   ?? [];
                $o[$id] = [
                    'videoId'          => $id,
                    '__kind'           => stripos($tipo, 'SHORT') !== false ? 'short' : 'video',
                    'title'            => ['runs' => [['text' => (string)($meta['title']['content'] ?? '')]]],
                    'thumbnail'        => ['thumbnails' => $th],
                    'viewCountText'    => ['simpleText' => $partes[0] ?? ''],
                    'publishedTimeText' => ['simpleText' => $partes[1] ?? ''],
                ];
            }
        }

        $s = $n['shortsLockupViewModel'] ?? null;
        if (is_array($s)) {
            $id = (string)($s['onTap']['innertubeCommand']['reelWatchEndpoint']['videoId'] ?? '');
            if ($id === '' && preg_match('/([A-Za-z0-9_\-]{11})$/', (string)($s['entityId'] ?? ''), $m)) $id = $m[1];
            if (preg_match('/^[A-Za-z0-9_\-]{11}$/', $id)) {
                $o[$id] = [
                    'videoId'       => $id,
                    '__kind'        => 'short',
                    'headline'      => ['simpleText' => (string)($s['overlayMetadata']['primaryText']['content'] ?? '')],
                    'viewCountText' => ['simpleText' => (string)($s['overlayMetadata']['secondaryText']['content'] ?? '')],
                    'thumbnail'     => ['thumbnails' => $s['thumbnail']['sources'] ?? []],
                ];
            }
        }
    });
    return $o;
}

function collect_token(array $d): ?string
{
    $t = null;
    walk($d, function ($n) use (&$t) {
        if ($t === null && isset($n['continuationCommand']['token'])) $t = (string)$n['continuationCommand']['token'];
    });
    return $t;
}
function apply_ts(array &$o, ?int $ts, DateTimeZone $tz): void
{
    $o['published_at_ts'] = $ts;
    if (!$ts) return;
    $u = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('UTC'));
    $l = $u->setTimezone($tz);
    $o['published_at_utc'] = $u->format('c');
    $o['published_at_local'] = $l->format('c');
    $o['weekday'] = $l->format('l');
    $o['hour_local'] = (int)$l->format('G');
    $o['age_days'] = round((time() - $ts) / 86400, 2);
}
function bucket(?int $s): ?string
{
    if ($s === null) return null;
    if ($s <= 60) return 'short';
    if ($s <= 240) return 'corto';
    if ($s <= 900) return 'medio';
    if ($s <= 3600) return 'largo';
    return 'muy_largo';
}

function blank(string $id, ?string $handle): array
{
    return [
        'video_id' => $id, 'url' => 'https://www.youtube.com/watch?v=' . $id, 'kind' => null, 'es_short' => null,
        'title' => null, 'description' => null, 'description_length' => null, 'links' => [], 'hashtags' => [], 'mentions' => [],
        'keywords' => [], 'keyword_count' => null,
        'published_at_ts' => null, 'published_at_utc' => null, 'published_at_local' => null, 'weekday' => null, 'hour_local' => null, 'age_days' => null,
        'duration_sec' => null, 'duration_bucket' => null, 'definition' => null, 'aspect_ratio' => null, 'width' => null, 'height' => null, 'is_vertical' => null,
        'views' => null, 'likes' => null, 'comments' => null, 'views_per_day' => null, 'likes_per_day' => null,
        'like_rate' => null, 'comment_rate' => null, 'engagement_rate' => null, 'comment_like_ratio' => null,
        'cover_url' => null, 'thumbnails' => [],
        'caption_tracks' => [], 'caption_langs' => [], 'caption_count' => null, 'has_captions' => null,
        'chapters' => [], 'chapter_count' => null, 'has_chapters' => null,
        'category' => null, 'is_family_safe' => null, 'made_for_kids' => null,
        'is_live' => null, 'is_upcoming' => null, 'is_premiere' => null, 'is_unlisted' => null, 'is_embeddable' => null, 'is_licensed' => null,
        'available_countries_count' => null, 'region_restricted' => null, 'playability_status' => null, 'playability_reason' => null,
        'author_channel_id' => null, 'author_username' => $handle, 'author_nickname' => null,
        'detalle_completo' => false, 'detalle_intentos' => null, 'source' => 'dom_fallback', 'fetched_at' => date('c'),
    ];
}
/** Nunca degrada: si la fuente nueva es de menor rango, sólo rellena huecos. */
function merge_video(array $base, array $new): array
{
    $rb = SRC_RANK[$base['source'] ?? 'dom_fallback'] ?? 0;
    $rn = SRC_RANK[$new['source'] ?? 'dom_fallback'] ?? 0;
    if ($rn < $rb) {
        foreach ($new as $k => $v) {
            if ($v === null || $v === []) continue;
            if (($base[$k] ?? null) === null || ($base[$k] ?? null) === []) $base[$k] = $v;
        }
        return $base;
    }
    foreach ($new as $k => $v) {
        if ($v === null || $v === []) continue;
        if ($k === 'detalle_completo') { $base[$k] = !empty($base[$k]) || !empty($v); continue; }
        $base[$k] = $v;
    }
    return $base;
}
function kind_of(array $v): string
{
    if (isset($v['upcomingEventData'])) return 'upcoming';
    $ov = (string)json_encode($v['thumbnailOverlays'] ?? []);
    if (stripos($ov, 'LIVE') !== false || stripos($ov, 'EN DIRECTO') !== false) return 'live';
    if (isset($v['headline'])) return 'short';
    return 'video';
}
function parse_grid(array $v, ?string $handle, DateTimeZone $tz): array
{
    $id = (string)$v['videoId'];
    $o = blank($id, $handle);
    $desc = runs($v['title'] ?? $v['headline'] ?? []);
    $th = $v['thumbnail']['thumbnails'] ?? [];
    $last = $th ? end($th) : [];

    $o['kind'] = (isset($v['__kind']) && $v['__kind'] !== '') ? (string)$v['__kind'] : kind_of($v);
    if ($o['kind'] === 'short') $o['es_short'] = true; // YouTube lo lista como Short: es la señal más fiable
    $o['title'] = $desc !== '' ? mb_substr($desc, 0, 300) : null;
    $o['description'] = mb_substr($desc, 0, DESC_MAX);
    $o['description_length'] = strlen($desc);
    $o['hashtags'] = hashtags($desc);
    $o['views'] = count_num($v['viewCountText']['simpleText'] ?? runs($v['viewCountText'] ?? null));
    $o['duration_sec'] = sec($v['lengthText']['simpleText'] ?? null);
    $o['duration_bucket'] = bucket($o['duration_sec']);
    $o['cover_url'] = $last['url'] ?? null;
    $o['width'] = $last['width'] ?? null;
    $o['height'] = $last['height'] ?? null;
    $o['thumbnails'] = $th;
    $o['source'] = 'grid';
    apply_ts($o, rel_ts($v['publishedTimeText']['simpleText'] ?? null), $tz);
    return $o;
}
function parse_rss(array $e, ?string $handle, DateTimeZone $tz): array
{
    $o = blank($e['id'], $handle);
    $o['kind'] = 'video';
    $o['title'] = $e['title'] !== '' ? $e['title'] : null;
    $o['description'] = $e['title'];
    $o['description_length'] = strlen((string)$e['title']);
    $o['views'] = $e['views'];
    $o['hashtags'] = hashtags($e['title']);
    $o['source'] = 'rss';
    apply_ts($o, $e['ts'], $tz);
    return $o;
}

function canal_stats(string $html): array
{
    $o = ['handle' => null, 'title' => null, 'description' => null, 'subscribers' => null, 'video_count' => null, 'joined' => null, 'country' => null, 'links' => []];
    if (preg_match('/"canonicalBaseUrl"\s*:\s*"\/(@[^"]+)"/', $html, $m)) $o['handle'] = $m[1];
    if (preg_match('/"channelMetadataRenderer"\s*:\s*\{.*?"title"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $html, $t)) $o['title'] = stripcslashes($t[1]);
    if (preg_match('/"channelMetadataRenderer"\s*:\s*\{.*?"description"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $html, $t)) $o['description'] = stripcslashes($t[1]);
    if (preg_match('/"subscriberCountText"\s*:\s*\{\s*"simpleText"\s*:\s*"([^"]+)"/', $html, $m)) $o['subscribers'] = count_num($m[1]);
    if (preg_match('/"videosCountText"\s*:\s*\{\s*"runs"\s*:\s*\[\s*\{\s*"text"\s*:\s*"([^"]+)"/', $html, $m)) $o['video_count'] = count_num($m[1]);
    if (preg_match('/"joinedDateText"\s*:\s*\{\s*"runs"\s*:\s*\[\s*\{[^}]*\}\s*,\s*\{\s*"text"\s*:\s*"([^"]+)"/', $html, $m)) $o['joined'] = $m[1];
    if (preg_match('/"country"\s*:\s*"([^"]+)"/', $html, $m)) $o['country'] = $m[1];
    $o['links'] = links($o['description'] ?? '');
    return $o;
}

function resolver_canal(Client $c, string $in, bool $dbg): ?array
{
    $in = trim($in);
    if ($in === '') return null;

    if (preg_match('/(UC[A-Za-z0-9_\-]{22})/', $in, $m)) {
        $url = YT . '/channel/' . $m[1] . '?hl=es';
    } elseif (str_starts_with($in, 'http')) {
        $url = $in;
    } elseif (str_starts_with($in, '@')) {
        $url = YT . '/' . $in;
    } elseif (str_contains($in, '/')) {
        $url = YT . '/' . ltrim($in, '/');
    } else {
        $url = YT . '/@' . $in;
    }

    for ($t = 1; $t <= 5; $t++) {
        [$s, $h] = $c->get($url);
        log_("  [canal {$t}] HTTP $s, " . strlen($h) . " bytes\n");
        if ($dbg) file_put_contents("debug_canal_{$t}.html", $h);
        if ($s === 200 && !consentimiento($h)) {
            if (preg_match('/"(?:channelId|externalId)"\s*:\s*"(UC[A-Za-z0-9_\-]{22})"/', $h, $m)) {
                $c->bootstrap($h);
                return ['id' => $m[1]] + canal_stats($h);
            }
            if (preg_match('/(UC[A-Za-z0-9_\-]{22})/', $url, $m)) {
                $c->bootstrap($h);
                return ['id' => $m[1]] + canal_stats($h);
            }
        }
        jitter(min(6.0, 1.0 * $t));
    }
    return null;
}

function fetch_rss(Client $c, string $cid): array
{
    [$s, $b] = $c->get(YT . '/feeds/videos.xml?channel_id=' . $cid);
    if ($s !== 200 || !str_contains($b, '<entry')) return [];
    $o = [];
    if (preg_match_all('/<entry>(.*?)<\/entry>/s', $b, $m)) {
        foreach ($m[1] as $en) {
            if (!preg_match('/<yt:videoId>([A-Za-z0-9_\-]{11})<\/yt:videoId>/', $en, $i)) continue;
            $o[$i[1]] = ['id' => $i[1],
                'ts' => preg_match('/<published>([^<]+)<\/published>/', $en, $p) ? (int)strtotime($p[1]) : null,
                'views' => preg_match('/views="(\d+)"/', $en, $v) ? (int)$v[1] : null,
                'title' => preg_match('/<title>([^<]*)<\/title>/', $en, $t) ? html_entity_decode($t[1], ENT_QUOTES, 'UTF-8') : ''];
        }
    }
    return $o;
}

// ---------- fase 1: paginación en paralelo hasta el final ----------
/**
 * Las tres pestañas avanzan a la vez. Cada una reintenta con backoff y, si se
 * estanca, reinicia su recorrido desde el token inicial. Sólo se marca
 * "completa" cuando llega a una página SIN token de continuación.
 *
 * Guardas anti-bucle: token repetido, MAX_VACIAS páginas seguidas sin ítems
 * nuevos y MAX_PAGINAS páginas por pestaña.
 */
function recolectar(Client $c, string $cid, ?string $handle, int $maxPag, int $limite, bool $dbg,
                    callable $alItem, array &$state, callable $guardarEstado, bool $rehacer, string $canalUrl,
                    int $paginasNuevas = 1): array
{
    $base = $handle ? '/' . ltrim($handle, '/') : '/channel/' . $cid;
    $trabajo = [];
    foreach (array_keys(TABS) as $t) {
        $completa = !empty($state['tabs'][$t]['completa']) && !$rehacer;
        $trabajo[$t] = [
            'token'   => $completa ? '' : (string)$state['tabs'][$t]['cursor'],
            'paginas' => 0, 'listo' => false, 'vuelo' => false,
            'fallos' => 0, 'no_antes' => 0.0,
            'max' => $completa ? max(1, $paginasNuevas) : $maxPag,
            'refresco' => $completa,
            'estancada' => false, 'vacios' => 0, 'ultimo' => '',
        ];
    }

    $mh = curl_multi_init();
    $enVuelo = [];
    $total = 0;
    $tope = false;

    $surtir = function () use (&$trabajo, &$enVuelo, $mh, $c, $base, $limite, &$total, &$tope) {
        if ($tope) return;
        $ahora = microtime(true);
        foreach ($trabajo as $tab => &$w) {
            if ($tope || $w['listo'] || $w['vuelo']) continue;
            if ($ahora < $w['no_antes']) continue;
            if ($limite > 0 && $total >= $limite) { $tope = true; break; }
            if ($w['paginas'] >= $w['max']) { $w['listo'] = true; continue; }

            $ch = $w['token'] === ''
                ? $c->handle(YT . $base . '/' . $tab . '?hl=es&gl=BO')
                : $c->continuationHandle($w['token']);

            curl_multi_add_handle($mh, $ch);
            $enVuelo[(int)$ch] = $tab;
            $w['vuelo'] = true;
        }
        unset($w);
    };
    $enEspera = function () use (&$trabajo, &$tope): bool {
        if ($tope) return false;
        foreach ($trabajo as $w) if (!$w['listo'] && !$w['vuelo']) return true;
        return false;
    };

    $surtir();
    $vivos = 0;
    curl_multi_exec($mh, $vivos);

    while ($enVuelo || $enEspera()) {
        if ($enVuelo) {
            if (curl_multi_select($mh, 0.4) === -1) usleep(80_000);
        } else {
            usleep(120_000);
        }
        do { $r = curl_multi_exec($mh, $vivos); } while ($r === CURLM_CALL_MULTI_PERFORM);

        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $tab = $enVuelo[(int)$ch] ?? null;
            $cuerpo = (string)curl_multi_getcontent($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($enVuelo[(int)$ch]);
            if ($tab === null) continue;

            $esHtml = $trabajo[$tab]['token'] === '';
            $trabajo[$tab]['vuelo'] = false;

            if ($dbg) file_put_contents("debug_{$tab}_" . ($trabajo[$tab]['paginas'] + 1) . '.txt', $cuerpo);

            if ($esHtml) {
                $data = jdata($cuerpo);
                $ok = $status === 200 && !consentimiento($cuerpo) && strlen($cuerpo) > 2000 && $data !== [];
            } else {
                $data = json_decode($cuerpo, true);
                $ok = $status === 200 && is_array($data) && !consentimiento($cuerpo);
            }

            if (!$ok) {
                $w = &$trabajo[$tab];
                $w['fallos']++;
                log_("  [!] $tab HTTP $status (fallo {$w['fallos']}/" . MAX_FALLOS . ")\n");
                if ($w['fallos'] >= MAX_FALLOS) {
                    $w['listo'] = true;
                    $w['estancada'] = true;
                    $state['tabs'][$tab]['estancada'] = true;
                    $guardarEstado();
                    unset($w);
                    $surtir();
                    continue;
                }
                $w['no_antes'] = microtime(true) + min(45.0, 1.2 * (2 ** ($w['fallos'] - 1))) + mt_rand(0, 1200) / 1000;
                if ($w['fallos'] === 2 || $w['fallos'] === 4) $c->refrescar($canalUrl, $dbg);
                if ($w['fallos'] === 4) { $w['token'] = ''; $state['tabs'][$tab]['cursor'] = ''; $w['paginas'] = 0; }
                if ($w['fallos'] === 5) { $c->ua = ($c->ua === UA_DESKTOP) ? UA_MOBILE : UA_DESKTOP; }
                unset($w);
                $surtir();
                continue;
            }

            $items = collect_videos((array)$data);
            $nuevos = $alItem($items);
            $total += $nuevos;
            $trabajo[$tab]['paginas']++;
            $trabajo[$tab]['fallos'] = 0;
            $trabajo[$tab]['estancada'] = false;
            $trabajo[$tab]['vacios'] = $nuevos === 0 ? $trabajo[$tab]['vacios'] + 1 : 0;

            $sig = collect_token((array)$data);
            $repetido = $sig !== null && $sig === $trabajo[$tab]['ultimo'];
            $trabajo[$tab]['ultimo'] = (string)($sig ?? '');

            log_(sprintf("  [%s] p%d +%d | acumulado %d\n", $tab, $trabajo[$tab]['paginas'], $nuevos, $total));

            // Una pestaña ya terminada solo busca novedades: en cuanto una página no trae nada nuevo, llegó a lo ya conocido.
            $fin = $sig === null
                || $repetido
                || $trabajo[$tab]['vacios'] >= MAX_VACIAS
                || $trabajo[$tab]['paginas'] >= MAX_PAGINAS
                || ($trabajo[$tab]['refresco'] && $nuevos === 0);

            if ($fin && $repetido) log_("  [i] $tab: token repetido, corto.\n");
            if ($fin && $trabajo[$tab]['vacios'] >= MAX_VACIAS) log_("  [i] $tab: " . MAX_VACIAS . " páginas sin ítems, corto.\n");

            if (!$trabajo[$tab]['refresco']) {
                $state['tabs'][$tab]['cursor'] = $fin ? '' : $sig;
                $state['tabs'][$tab]['completa'] = $fin;
            }
            if ($fin || ($limite > 0 && $total >= $limite)) $trabajo[$tab]['listo'] = true;
            else $trabajo[$tab]['token'] = $sig;

            $guardarEstado();
            $surtir();
        }
        curl_multi_exec($mh, $vivos);
    }

    curl_multi_close($mh);
    return [$total, $trabajo];
}

// ---------- fase 2: detalle ----------
function parse_player(array $pr, string $id, ?string $handle, DateTimeZone $tz): ?array
{
    $vd = $pr['videoDetails'] ?? [];
    $mf = $pr['microformat']['playerMicroformatRenderer'] ?? [];
    if (!$vd && !$mf) return null;

    $o = blank($id, $handle);
    $desc = (string)($vd['shortDescription'] ?? ($mf['description'] ?? ''));

    $o['title'] = isset($vd['title']) ? mb_substr((string)$vd['title'], 0, 300) : null;
    $o['description'] = $desc !== '' ? mb_substr($desc, 0, DESC_MAX) : null;
    $o['description_length'] = $desc !== '' ? strlen($desc) : null;
    $o['links'] = links($desc);
    $o['hashtags'] = hashtags($desc);
    $o['mentions'] = mentions($desc);
    $o['keywords'] = array_values(array_filter(array_map('strval', $vd['keywords'] ?? [])));
    $o['keyword_count'] = count($o['keywords']);
    $o['chapters'] = chapters($desc);
    $o['chapter_count'] = count($o['chapters']);
    $o['has_chapters'] = $o['chapter_count'] >= 3;

    $o['views'] = count_num(isset($vd['viewCount']) ? (string)$vd['viewCount'] : null);
    $o['duration_sec'] = isset($vd['lengthSeconds']) ? (int)$vd['lengthSeconds'] : null;
    $o['duration_bucket'] = bucket($o['duration_sec']);
    $o['author_channel_id'] = $vd['channelId'] ?? ($mf['externalChannelId'] ?? null);
    $o['author_nickname'] = $vd['author'] ?? ($mf['ownerChannelName'] ?? null);
    $o['category'] = $mf['category'] ?? null;
    $o['is_family_safe'] = isset($mf['isFamilySafe']) ? (bool)$mf['isFamilySafe'] : null;
    $o['made_for_kids'] = isset($vd['madeForKids']) ? (bool)$vd['madeForKids'] : null;
    $o['is_unlisted'] = isset($mf['isUnlisted']) ? (bool)$mf['isUnlisted'] : null;
    $o['is_embeddable'] = isset($mf['embed']) ? true : null;
    $o['playability_status'] = $pr['playabilityStatus']['status'] ?? null;
    $o['playability_reason'] = $pr['playabilityStatus']['reason'] ?? null;

    $lb = $mf['liveBroadcastDetails'] ?? [];
    $o['is_live'] = !empty($lb['isLiveNow']) || (!empty($vd['isLive']) && empty($vd['isUpcoming']));
    $start = isset($lb['startTimestamp']) ? (int)strtotime((string)$lb['startTimestamp']) : null;
    $o['is_upcoming'] = !empty($vd['isUpcoming']) || ($start !== null && $start > time());
    $o['kind'] = $o['is_upcoming'] ? 'upcoming' : ($o['is_live'] ? 'live' : 'video'); // Short o no: lo decide tipo_real() al guardar

    $paises = $mf['availableCountries'] ?? [];
    if ($paises) { $o['available_countries_count'] = count($paises); $o['region_restricted'] = count($paises) < 240; }

    foreach ($pr['captions']['playerCaptionsTracklistRenderer']['captionTracks'] ?? [] as $t) {
        $o['caption_tracks'][] = ['lang' => $t['languageCode'] ?? null, 'kind' => $t['kind'] ?? 'manual', 'name' => runs($t['name'] ?? null) ?: null];
    }
    $o['caption_count'] = count($o['caption_tracks']);
    $o['has_captions'] = $o['caption_count'] > 0;
    $o['caption_langs'] = array_values(array_unique(array_filter(array_column($o['caption_tracks'], 'lang'))));

    $mejor = null;
    foreach ($pr['streamingData']['adaptiveFormats'] ?? [] as $f) {
        if (empty($f['height'])) continue;
        if ($mejor === null || $f['height'] > $mejor['height']) $mejor = $f;
    }
    if ($mejor) {
        $o['height'] = $mejor['height'];
        $o['width'] = $mejor['width'] ?? null;
        $o['definition'] = $mejor['height'] >= 720 ? 'hd' : 'sd';
        if ($o['width'] && $o['height']) { $o['aspect_ratio'] = round($o['width'] / $o['height'], 3); $o['is_vertical'] = $o['aspect_ratio'] < 1; }
    }
    $th = $mf['thumbnail']['thumbnails'] ?? ($vd['thumbnail']['thumbnails'] ?? []);
    $o['thumbnails'] = $th;
    $o['cover_url'] = $th ? end($th)['url'] : 'https://i.ytimg.com/vi/' . $id . '/maxresdefault.jpg';

    $pub = $mf['publishDate'] ?? ($mf['uploadDate'] ?? null);
    apply_ts($o, $pub ? (int)strtotime($pub) : null, $tz);

    $v = $o['views'];
    if ($v && $v > 0) {
        $o['like_rate'] = $o['likes'] !== null ? round($o['likes'] / $v, 5) : null;
        $o['comment_rate'] = $o['comments'] !== null ? round($o['comments'] / $v, 5) : null;
        $o['engagement_rate'] = round(((int)($o['likes'] ?? 0) + (int)($o['comments'] ?? 0)) / $v, 5);
    }
    if (!empty($o['likes']) && $o['comments'] !== null) $o['comment_like_ratio'] = round($o['comments'] / $o['likes'], 5);
    if ($v !== null && $o['age_days'] !== null && $o['age_days'] > 0) {
        $o['views_per_day'] = round($v / $o['age_days'], 2);
        if ($o['likes'] !== null) $o['likes_per_day'] = round($o['likes'] / $o['age_days'], 2);
    }

    $o['detalle_completo'] = $o['duration_sec'] !== null || $o['views'] !== null;
    return $o;
}

function parse_watch(string $h, string $id, ?string $handle, DateTimeZone $tz): ?array
{
    $pr = jdata($h, 'ytInitialPlayerResponse');
    if (!$pr) return null;
    $o = parse_player($pr, $id, $handle, $tz);
    if (!$o) return null;

    if ($o['likes'] === null) {
        if (preg_match('/"(?:likeCount|likeCountIfLikedNumber)"\s*:\s*"?(\d+)"?/', $h, $m)) $o['likes'] = (int)$m[1];
        elseif (preg_match('/along with ([\d.,]+) other people/', $h, $m)) $o['likes'] = count_num($m[1]);
    }
    if ($o['comments'] === null
        && (preg_match('/"commentCount"\s*:\s*\{\s*"simpleText"\s*:\s*"([\d.,]+)"/', $h, $m)
            || preg_match('/"commentCount"\s*:\s*\{\s*"runs"\s*:\s*\[\s*\{\s*"text"\s*:\s*"([\d.,]+)"/', $h, $m))) {
        $o['comments'] = count_num($m[1]);
    }
    $o['source'] = 'watch';
    return $o;
}

/**
 * Una pasada de detalle. $modo: html | movil | api | api_android
 */
function detallar(Client $c, array $ids, ?string $handle, DateTimeZone $tz, int $conc, string $modo,
                  bool $dbg, callable $alTerminar, float $intervalo = 0.0): bool
{
    $cola = $ids;
    $vuelo = [];
    $mh = curl_multi_init();
    $total = count($ids);
    $hechos = 0;
    $ini = microtime(true);
    $detenido = false;      // true si YouTube bloqueó: no se piden más
    $bloqueadosSeguidos = 0;
    $ultimoInicio = 0.0;

    // Ritmo: como mucho una petición nueva cada $intervalo segundos (YouTube frena a quien lee muy rápido).
    $surtir = function () use (&$cola, &$vuelo, $mh, $conc, $c, $modo, &$detenido, &$ultimoInicio, $intervalo) {
        while (count($vuelo) < $conc && $cola && !$detenido) {
            $ahora = microtime(true);
            if ($intervalo > 0 && $ahora - $ultimoInicio < $intervalo) break;
            $ultimoInicio = $ahora;
            $id = array_shift($cola);
            switch ($modo) {
                case 'api':         $ch = $c->playerHandle($id, false); break;
                case 'api_android': $ch = $c->playerHandle($id, true);  break;
                case 'movil':       $ch = $c->handle('https://m.youtube.com/watch?v=' . $id . '&hl=es&gl=BO');
                                    curl_setopt($ch, CURLOPT_USERAGENT, UA_MOBILE); break;
                default:            $ch = $c->handle(YT . '/watch?v=' . $id . '&hl=es&gl=BO&bpctr=9999999999&has_verified=1');
                                    curl_setopt($ch, CURLOPT_USERAGENT, UA_DESKTOP); break;
            }
            curl_multi_add_handle($mh, $ch);
            $vuelo[(int)$ch] = $id;
        }
    };

    $vivos = 0;

    while ($vuelo || ($cola && !$detenido)) {
        $surtir();
        if (!$vuelo) { usleep(50_000); continue; }
        if (curl_multi_select($mh, 0.2) === -1) usleep(50_000);
        do { $r = curl_multi_exec($mh, $vivos); } while ($r === CURLM_CALL_MULTI_PERFORM);

        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle'];
            $id = $vuelo[(int)$ch] ?? null;
            $cuerpo = (string)curl_multi_getcontent($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($vuelo[(int)$ch]);
            $hechos++;

            // 429, 403 o la página «/sorry» de Google: no es culpa del video, es un bloqueo temporal de la IP.
            $bloqueado = $status === 429 || $status === 403 || consentimiento($cuerpo);
            if ($bloqueado) {
                $bloqueadosSeguidos++;
                if ($bloqueadosSeguidos >= MAX_BLOQUEOS_SEGUIDOS && !$detenido) {
                    $detenido = true;
                    $cola = [];
                    err_("\n  [!] YouTube está bloqueando las lecturas ($bloqueadosSeguidos seguidas). Corto y guardo el avance.\n");
                }
            } elseif ($status === 200) {
                $bloqueadosSeguidos = 0;
            }

            if ($id !== null) {
                if ($dbg) file_put_contents("debug_det_{$id}_{$modo}.html", $cuerpo);
                $full = null;
                if ($status === 200 && !consentimiento($cuerpo)) {
                    if ($modo === 'api' || $modo === 'api_android') {
                        $pr = json_decode($cuerpo, true);
                        if (is_array($pr)) { $full = parse_player($pr, $id, $handle, $tz); if ($full) $full['source'] = 'api'; }
                    } elseif (strlen($cuerpo) > 3000) {
                        $full = parse_watch($cuerpo, $id, $handle, $tz);
                    }
                }
                $alTerminar($id, $full, $status, $bloqueado);
            }

            if ($hechos % 15 === 0 || $hechos === $total) {
                $t = max(0.001, microtime(true) - $ini);
                $vel = $hechos / $t * 60;
                $eta = $vel > 0 ? (int)round(($total - $hechos) / $vel * 60) : 0;
                err_(sprintf("\r  detalle %d/%d | %.0f/min | ETA %s      ", $hechos, $total, $vel, fmt_t($eta)));
            }
            if ($bloqueado) usleep(1_500_000);
            $surtir();
        }
        curl_multi_exec($mh, $vivos);
    }

    err_("\n");
    curl_multi_close($mh);
    return $detenido;
}

/**
 * Seguimiento en el tiempo: qué videos conviene volver a leer en una actualización.
 *   recientes: publicados en los últimos $dias días (sus métricas cambian a diario).
 *   cierre:    ya pasaron los $dias días y no se leyeron desde entonces.
 *   viejos:    solo si $viejos > 0: antiguos con datos de hace más de $viejos días.
 */
function refrescables(array $known, array $info, int $dias, int $viejos): array
{
    $ahora = time();
    $recientes = []; $cierre = []; $antiguos = [];
    foreach ($known as $id) {
        $v = $info[$id] ?? null;
        if (!$v || empty($v['detalle_completo'])) continue; // los pendientes ya van por su propio camino
        $pub = isset($v['published_at_ts']) ? (int)$v['published_at_ts'] : 0;
        if ($pub > 0 && $pub >= $ahora - $dias * 86400) { $recientes[] = $id; continue; }
        $leido = isset($v['fetched_at']) ? (int)strtotime((string)$v['fetched_at']) : 0;
        // Cierre del mes: cumplió $dias días y su última lectura es anterior (no se actualizó a tiempo).
        if ($pub > 0 && $leido < $pub + $dias * 86400) {
            if (($v['cierre_fallos'] ?? 0) < 5) $cierre[] = $id; // tras 5 intentos se asume borrado u oculto
            continue;
        }
        if ($viejos > 0 && $leido < $ahora - $viejos * 86400) $antiguos[] = $id;
    }
    return ['recientes' => $recientes, 'cierre' => $cierre, 'viejos' => $antiguos];
}

// ---------- main ----------
function main(): void
{
    global $TARGET, $LIMIT, $CONC, $DEBUG, $FORZAR, $SOLOIDS, $ACTUALIZAR, $NUEVAS, $REFRESCAR,
           $DIAS, $VIEJOS, $INTERVALO, $LIGERO, $REHACER, $PASADAS, $TZ, $IDS_FILE, $INFO_FILE, $META_FILE, $STATE_FILE,
           $CANAL_FILE, $FALL_FILE;

    $t0 = microtime(true);
    $known = load_ids($IDS_FILE);
    $meta  = load_json($META_FILE);
    $info  = load_info($INFO_FILE);
    $state = load_state($STATE_FILE);

    $had = [];
    foreach ($info as $id => $v) if (!empty($v['detalle_completo'])) $had[$id] = true;
    log_("[*] Base actual: " . count($known) . " IDs | " . count($had) . " con detalle\n");

    $guardarEstado = function () use (&$known, &$info, &$state): void {
        global $INFO_FILE, $STATE_FILE;
        save_info($INFO_FILE, $known, $info);
        $p = pendientes($known, $info, $state['fallidos']);
        $state['pendientes'] = count($p);
        $state['total_ids'] = count($known);
        $state['con_datos'] = count(array_filter($info, fn($v) => !empty($v['detalle_completo'])));
        save_state($STATE_FILE, $state);
    };

    if (function_exists('pcntl_async_signals')) {
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM, SIGHUP] as $sig) {
            pcntl_signal($sig, function () use ($guardarEstado) {
                $guardarEstado();
                err_("\n[!] Interrumpido. Estado guardado; se reanuda al volver a lanzar.\n");
                exit(130);
            });
        }
    }
    register_shutdown_function(function () use ($guardarEstado) { $guardarEstado(); });

    $c = new Client();

    log_("[*] Resolviendo canal $TARGET\n");
    $canal = resolver_canal($c, $TARGET, $DEBUG);
    if (!$canal) die_('No pude resolver el canal.', 2);

    $CID = $canal['id'];
    $HANDLE = $canal['handle'] ?? null;
    $canalUrl = $HANDLE ? YT . '/' . ltrim($HANDLE, '/') : YT . '/channel/' . $CID;
    $state['canal_id'] = $CID;
    $state['canal_handle'] = $HANDLE;
    log_("[*] Canal $CID " . ($HANDLE ?? '') . " — " . ($canal['title'] ?? '?') . "\n");
    log_("[*] ytcfg: key " . ($c->key !== '' ? 'ok' : 'NO') . " | visitor " . ($c->visitor !== '' ? 'ok' : 'NO') . "\n");
    write_atomic($CANAL_FILE, json_encode(['channel_id' => $CID] + $canal + ['recolectado' => date('c')], JSON_OUT));

    $seen = array_fill_keys($known, true);

    $batchRss = [];
    foreach (fetch_rss($c, $CID) as $vid => $en) {
        if (isset($seen[$vid])) { if (isset($info[$vid])) $info[$vid] = merge_video($info[$vid], parse_rss($en, $HANDLE, $TZ)); continue; }
        $p = parse_rss($en, $HANDLE, $TZ);
        $seen[$vid] = true; $info[$vid] = $p;
        $batchRss[] = ['id' => $vid, 'ts' => $p['published_at_ts']];
    }
    if ($batchRss) $known = save_ids($IDS_FILE, $known, $batchRss, $meta, $META_FILE);
    log_("  [rss] +" . count($batchRss) . "\n");

    // --actualizar NO reinicia el avance guardado: las pestañas que ya terminaron solo revisan lo nuevo arriba
    // (hasta $NUEVAS páginas, parando en la primera sin novedades) y las que quedaron a medias continúan desde su cursor.
    $maxPag = PHP_INT_MAX;
    $paginasNuevas = $ACTUALIZAR ? $NUEVAS : 1;

    $alItem = function (array $items) use (&$seen, &$info, &$known, &$meta, $HANDLE, $LIMIT): int {
        $batch = []; $n = 0;
        foreach ($items as $vid => $raw) {
            if ($LIMIT > 0 && count($seen) >= $LIMIT) break;
            $p = parse_grid($raw, $HANDLE, $GLOBALS['TZ']);
            if (isset($seen[$vid])) { if (isset($info[$vid])) $info[$vid] = merge_video($info[$vid], $p); continue; }
            $seen[$vid] = true; $info[$vid] = $p;
            $batch[] = ['id' => $vid, 'ts' => $p['published_at_ts']];
            $n++;
        }
        if ($batch) $known = save_ids($GLOBALS['IDS_FILE'], $known, $batch, $meta, $GLOBALS['META_FILE']);
        return $n;
    };

    log_("[*] Fase de IDs (recorrido completo)\n");
    [$totalIds, $trabajo] = recolectar($c, $CID, $HANDLE, $maxPag, $LIMIT, $DEBUG, $alItem, $state, $guardarEstado, $REHACER, $canalUrl, $paginasNuevas);
    log_("[*] IDs nuevos: $totalIds | total en base: " . count($seen) . "\n");

    $estancadas = [];
    foreach ($trabajo as $t => $w) if ($w['estancada']) $estancadas[] = $t;
    if ($estancadas) log_("[!] Pestañas sin terminar (se reanudan en la próxima corrida): " . implode(', ', $estancadas) . "\n");

    if (!$SOLOIDS) {
        $pend = $FORZAR
            ? array_values(array_filter($known, fn($id) => ($state['fallidos'][$id] ?? 0) < MAX_FALLOS))
            : pendientes($known, $info, $state['fallidos']);

        $enCierre = [];
        if ($ACTUALIZAR) {
            $refresco = refrescables($known, $info, $DIAS, $VIEJOS);
            $enCierre = array_fill_keys($refresco['cierre'], true);
            log_("[*] Seguimiento: " . count($refresco['recientes']) . " video(s) de los últimos $DIAS días + "
                . count($refresco['cierre']) . " sin la lectura de su primer mes"
                . ($VIEJOS > 0 ? " + " . count($refresco['viejos']) . " antiguos con datos de más de $VIEJOS días" : '') . "\n");
            // Primero el seguimiento: si YouTube frena las lecturas, que no se quede esperando detrás de los pendientes.
            $pend = array_values(array_unique(array_merge(
                $refresco['recientes'], $refresco['cierre'], $pend, $refresco['viejos'],
                $REFRESCAR > 0 ? array_slice($known, 0, $REFRESCAR) : []
            )));
        }

        $hubo_bloqueo = false;
        $modos = ['html', 'html', 'movil', 'api', 'api_android', 'html', 'movil', 'api'];
        $conc = $CONC;

        for ($pasada = 1; $pend && $pasada <= $PASADAS; $pasada++) {
            $modo = $modos[min($pasada - 1, count($modos) - 1)];
            log_("[*] Detalle pasada $pasada/" . $PASADAS . " — " . count($pend) . " pendientes, modo $modo, concurrencia $conc\n");

            $ok = 0; $malos = 0;
            $alTerminar = function (string $id, ?array $full, int $status, bool $bloqueado = false) use (&$info, &$state, &$ok, &$malos, $enCierre, $guardarEstado): void {
                if ($bloqueado) return; // un bloqueo de YouTube no cuenta como fallo del video
                if ($full && $full['detalle_completo']) {
                    $info[$id] = isset($info[$id]) ? merge_video($info[$id], $full) : $full;
                    unset($state['fallidos'][$id], $info[$id]['cierre_fallos']);
                    $ok++; $malos = 0;
                    if ($ok % 25 === 0) $guardarEstado();
                } else {
                    // Un video que ya tenía datos y solo se estaba refrescando no cuenta como "pendiente que falla".
                    if (empty($info[$id]['detalle_completo'])) $state['fallidos'][$id] = ($state['fallidos'][$id] ?? 0) + 1;
                    elseif (isset($enCierre[$id])) $info[$id]['cierre_fallos'] = ($info[$id]['cierre_fallos'] ?? 0) + 1;
                    $malos++;
                }
            };

            $cortado = detallar($c, $pend, $HANDLE, $TZ, $conc, $modo, $DEBUG, $alTerminar, $INTERVALO);
            $guardarEstado();
            if ($cortado) { $hubo_bloqueo = true; log_("[*] Pasada $pasada: $ok leídos antes del bloqueo.\n"); break; }
            log_("[*] Pasada $pasada: $ok ok, $malos fallos\n");

            if ($ok === 0 && $pend) {
                if ($conc > 3) { $conc = max(3, intdiv($conc, 2)); log_("  [i] Bajo concurrencia a $conc\n"); }
                jitter(4.0);
                $c->refrescar($canalUrl, $DEBUG);
            }
            $state['pasadas'] = ($state['pasadas'] ?? 0) + 1;
            $pend = pendientes($known, $info, $state['fallidos']);
        }
    }

    $guardarEstado();

    $resto = pendientes($known, $info, $state['fallidos']);
    write_atomic($FALL_FILE, $resto ? implode("\n", $resto) . "\n" : '');

    $seg = (int)round(microtime(true) - $t0);
    log_("\n[OK] " . count($known) . " IDs en base, " . $state['con_datos'] . " con detalle completo en " . fmt_t($seg) . "\n");
    log_("     -> $IDS_FILE / $INFO_FILE / $CANAL_FILE\n");
    if (!empty($hubo_bloqueo)) {
        log_("[!] YouTube bloqueó temporalmente las lecturas (demasiadas peticiones). Avance guardado: vuelve a lanzar el comando dentro de un rato.\n");
        exit(4);
    }
    if ($resto) {
        log_("[!] Quedan " . count($resto) . " sin detalle (ver $FALL_FILE). Relanza el mismo comando para continuar.\n");
        exit(3);
    }
}

// ---------- entrada ----------
if (PHP_SAPI !== 'cli') die_('Este script es sólo para terminal.');
if (PHP_VERSION_ID < 80000) die_('Necesita PHP 8.0 o superior.');

$OPTS = args();
$TARGET     = (string)($OPTS['canal'] ?? $OPTS['channel'] ?? $OPTS['url'] ?? '');
$LIMIT      = (int)($OPTS['limite'] ?? $OPTS['limit'] ?? 0);
$CONC       = max(1, min(32, (int)($OPTS['concurrencia'] ?? CONC_DEF)));
$INTERVALO  = max(0.0, (float)($OPTS['intervalo'] ?? 0.6)); // segundos entre peticiones de detalle
$NUEVAS     = max(1, (int)($OPTS['paginas-nuevas'] ?? 3));
$REFRESCAR  = max(0, (int)($OPTS['refrescar'] ?? 0));
$DIAS       = max(1, (int)($OPTS['dias'] ?? 30));
$VIEJOS     = max(0, (int)($OPTS['viejos'] ?? 0)); // 0 = no releer antiguos que ya cerraron su primer mes
$PASADAS    = max(1, (int)($OPTS['pasadas'] ?? 5));
$DEBUG      = isset($OPTS['debug']);
$FORZAR     = isset($OPTS['forzar-detalle']);
$SOLOIDS    = isset($OPTS['solo-ids']) || isset($OPTS['sin-detalle']);
$ACTUALIZAR = isset($OPTS['actualizar']);
$LIGERO     = isset($OPTS['ligero']);
$REHACER    = isset($OPTS['rehacer']);

if ($TARGET === '') {
    err_('uso: php ' . nombre_script() . " --canal=@handle [--solo-ids|--actualizar] [--dias=30] [--viejos=0] [--concurrencia=10] [--pasadas=5]\n");
    exit(1);
}

$lock = @fopen($LOCK_FILE, 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) die_('Ya hay otra instancia corriendo sobre estos archivos.');

main();