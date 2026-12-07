#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * scrap_fb.php - recolector TOTAL de corpus de una página de Facebook. Sólo CLI.
 *
 *   php scrap_fb.php --pagina=nombre            # cosecha completa + detalle
 *   php scrap_fb.php --pagina=nombre --solo-ids # sólo IDs, sin detalle
 *   php scrap_fb.php --pagina=nombre --actualizar
 *
 * Camina las pestañas posts / videos / reels hasta el final absoluto.
 * Estado en disco tras CADA página: se puede cortar y reanudar sin perder nada.
 * Reintentos con backoff, rotación de UA/host y varias pasadas de detalle.
 *
 * REQUIERE cookies de una sesión válida (--cookies=archivo.txt o --cookies="c_user=..; xs=..").
 * Sin cookies Facebook devuelve muro de login y no hay corpus.
 *
 * Con --actualizar además vuelve a leer lo publicado en los últimos --dias (30) y lo más antiguo con datos
 * de hace más de --viejos (7) días. No reinicia el avance guardado.
 *
 * Códigos de salida: 0 completo, 3 guardado pero con pendientes, 4 Facebook cortó las lecturas (avance guardado),
 * 5 no se pudo guardar (disco lleno), 1 error de uso, 2 página irresoluble (cookies vencidas o muro de login).
 */

const FB          = 'https://www.facebook.com';
const FBM_DEF     = 'https://mbasic.facebook.com';
const UA_DESKTOP  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/127.0.0.0 Safari/537.36';
const UA_MOBILE   = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
const TEXT_MAX    = 20000;
const JSON_OUT    = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
const SRC_RANK    = ['dom_fallback' => 0, 'reels_json' => 1, 'grid' => 2, 'permalink' => 3];
const MAX_FALLOS  = 6;
const CONC_DEF    = 3;   // pocas en paralelo: se usa una sesión real y Facebook la puede bloquear
const MAX_BLOQUEOS_SEGUIDOS = 8;
const MAX_VACIAS  = 6;
const MAX_PAGINAS = 3000;

const TABS = [
    'posts'  => ['mb' => '?v=timeline', 'www' => '/',            'json' => false],
    'videos' => ['mb' => '?v=videos',   'www' => '/videos/',     'json' => false],
    'reels'  => ['mb' => '/reels/',     'www' => '/reels/',      'json' => true],
];

$IDS_FILE   = 'post_ids_completo.txt';
$INFO_FILE  = 'posts_info.json';
$META_FILE  = 'post_ids_meta.json';
$STATE_FILE = 'recoleccion_estado.json';
$PAG_FILE   = 'pagina.json';
$FALL_FILE  = 'post_ids_fallidos.txt';
$LOCK_FILE  = '.scrap_fb.lock';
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
    return isset($a[0]) ? basename((string)$a[0]) : 'scrap_fb.php';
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

/** ¿La respuesta terminó en la pantalla de inicio de sesión o de verificación? */
function url_login(string $u): bool
{
    return preg_match('~facebook\.com/(login|checkpoint)\b~i', $u) === 1;
}

/** Muro de login, checkpoint o bloqueo. */
function muro(string $b): bool
{
    if (strlen($b) < 800) return true;
    if (stripos($b, '/checkpoint/') !== false) return true;
    if (stripos($b, 'id="login_form"') !== false) return true;
    if (stripos($b, '"LoginForm"') !== false) return true;
    if (stripos($b, 'mbasic_logout_button') === false
        && stripos($b, 'name="login"') !== false
        && stripos($b, 'id="email"') !== false) return true;
    return false;
}

// ---------- persistencia ----------
function load_ids(string $f): array
{
    if (!is_file($f)) return [];
    $r = [];
    foreach (file($f, FILE_IGNORE_NEW_LINES) as $l) {
        $l = trim($l);
        if (preg_match('/^[A-Za-z0-9_.:\-]{6,120}$/', $l)) $r[] = $l;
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
    foreach (load_json($f) as $v) if (isset($v['post_id'])) $m[(string)$v['post_id']] = $v;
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
        @unlink($t);
        if (!$fallo) {
            $fallo = true;
            err_("\n[x] No se pudo guardar $f (¿disco lleno?). Libera espacio y vuelve a lanzar.\n");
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
          'pagina_id' => null, 'pagina_slug' => null, 'tabs' => $tabs, 'actualizado' => null,
          'pasadas' => 0, 'cortes' => 0];
    $d = load_json($f);
    if (!$d) return $b;
    $s = array_replace($b, $d);
    foreach ($tabs as $k => $v) $s['tabs'][$k] = array_replace($v, $s['tabs'][$k] ?? []);
    return $s;
}
function save_state(string $f, array $s): void { $s['actualizado'] = date('c'); write_atomic($f, json_encode($s, JSON_UNESCAPED_UNICODE)); }

function save_info(string $f, array $known, array $info): void
{
    $final = []; $rest = $info;
    foreach ($known as $id) if (isset($rest[$id])) { $final[] = $rest[$id]; unset($rest[$id]); }
    foreach ($rest as $v) $final[] = $v;
    write_atomic($f, json_encode($final, JSON_OUT));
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
    public string $ua = UA_MOBILE;
    public string $jar = '';
    public string $host = FBM_DEF;
    public bool $usarCookies = false;

    public function __construct(string $jar)
    {
        $this->jar = $jar;
        $this->share = curl_share_init();
        curl_share_setopt($this->share, CURLSHOPT_SHARE, CURL_LOCK_DATA_COOKIE);
        curl_share_setopt($this->share, CURLSHOPT_SHARE, CURL_LOCK_DATA_DNS);
        curl_share_setopt($this->share, CURLSHOPT_SHARE, CURL_LOCK_DATA_SSL_SESSION);
        $this->usarCookies = $jar !== '' && is_file($jar);
    }

    private function headers(string $ref = ''): array
    {
        $h = [
            'User-Agent: ' . $this->ua,
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: es-ES,es;q=0.9,en;q=0.8',
            'Upgrade-Insecure-Requests: 1',
        ];
        if ($ref !== '') $h[] = 'Referer: ' . $ref;
        return $h;
    }

    private function comun(array $extra = []): array
    {
        $o = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 8,
            CURLOPT_ENCODING       => '',
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TCP_KEEPALIVE  => 1,
            CURLOPT_SHARE          => $this->share,
        ];
        if ($this->usarCookies) {
            $o[CURLOPT_COOKIEFILE] = $this->jar;
            $o[CURLOPT_COOKIEJAR]  = $this->jar;
        }
        return $o + $extra;
    }

    public function handle(string $url, array $extra = []): CurlHandle
    {
        $ch = curl_init($url);
        $ex = $this->comun($extra);
        $ex[CURLOPT_HTTPHEADER] = $this->headers();
        curl_setopt_array($ch, $ex);
        return $ch;
    }

    public string $ultimaUrl = '';

    public function get(string $url): array
    {
        $ch = $this->handle($url);
        $b = curl_exec($ch);
        $s = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $this->ultimaUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        return [$s, (string)$b];
    }

    /** Petición suelta, sin curl_share, segura con el multi en vuelo. */
    public function getSuelto(string $url): array
    {
        $ch = curl_init($url);
        $ex = $this->comun();
        $ex[CURLOPT_SHARE] = null;
        $ex[CURLOPT_HTTPHEADER] = $this->headers();
        curl_setopt_array($ch, $ex);
        $b = curl_exec($ch);
        $s = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$s, (string)$b];
    }

    public function abrir(string $url): CurlHandle
    {
        $ch = curl_init($url);
        $ex = $this->comun();
        $ex[CURLOPT_HTTPHEADER] = $this->headers($this->host . '/');
        curl_setopt_array($ch, $ex);
        return $ch;
    }
}

// ---------- parseo de URLs / IDs ----------
function abs_url(string $u): string
{
    $u = html_entity_decode($u, ENT_QUOTES, 'UTF-8');
    if (str_starts_with($u, '//')) return 'https:' . $u;
    if (str_starts_with($u, '/')) return FB . $u;
    return $u;
}

/** Saca un ID estable de cualquier permalink de post/video/reel/foto. */
function id_de_url(string $u): ?string
{
    $u = html_entity_decode($u, ENT_QUOTES, 'UTF-8');
    if (preg_match('~[?&]story_fbid=([A-Za-z0-9_.:\-]{6,60})~', $u, $m)) return $m[1];
    if (preg_match('~/posts/(pfbid[A-Za-z0-9]{10,60})~', $u, $m)) return $m[1];
    if (preg_match('~/posts/(\d{6,25})~', $u, $m)) return $m[1];
    if (preg_match('~[?&]fbid=(\d{6,25})~', $u, $m)) return $m[1];
    if (str_contains($u, 'video_redirect') || str_contains($u, '/reel/')) {
        $q = parse_url($u, PHP_URL_QUERY);
        if ($q) { parse_str($q, $p); $src = (string)($p['src'] ?? ''); if ($src !== '') $u = rawurldecode($src); }
    }
    if (preg_match('~/reel/(\d{6,25})~', $u, $m)) return $m[1];
    if (preg_match('~/videos/(?:[^/]+/)?(\d{6,25})~', $u, $m)) return $m[1];
    if (preg_match('~[?&]v=(\d{6,25})~', $u, $m)) return $m[1];
    return null;
}

/** URL canónica navegable para un ID ya extraído. */
function url_de_id(string $id, ?string $slug): string
{
    if (str_starts_with($id, 'pfbid')) return FB . '/' . ($slug ?? 'permalink') . '/posts/' . $id;
    if (preg_match('/^\d{6,25}$/', $id)) {
        return (strlen($id) >= 14 && $slug)
            ? FB . '/' . $slug . '/videos/' . $id . '/'
            : FB . '/story.php?story_fbid=' . $id;
    }
    return FB . '/' . $id;
}

// ---------- normalizadores ----------
function texto_plano(string $html): string
{
    $html = preg_replace('~<(script|style|noscript)\b.*?</\1>~is', ' ', $html) ?? $html;
    $html = preg_replace('~<br\s*/?>~i', "\n", $html) ?? $html;
    $html = preg_replace('~</(p|div|li|h\d)>~i', "\n", $html) ?? $html;
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = str_replace(["\xC2\xA0", "\r"], [' ', ''], $t);
    $t = preg_replace('/[ \t]+/u', ' ', $t) ?? $t;
    $t = preg_replace('/\n{3,}/u', "\n\n", $t) ?? $t;
    return trim($t);
}

function count_num(?string $s): ?int
{
    if ($s === null || trim($s) === '') return null;
    $s = trim($s);
    $f = static fn(string $v): float => (float)str_replace(',', '.', preg_replace('/[^\d.,]/', '', $v));
    if (preg_match('/mill[oó]n/i', $s)) return (int)round($f($s) * 1e6);
    if (preg_match('/\bmil\b/i', $s)) return (int)round($f($s) * 1e3);
    if (preg_match('/([\d.,]+)\s*([KMB])\b/i', $s, $m)) return (int)round($f($m[1]) * ['K' => 1e3, 'M' => 1e6, 'B' => 1e9][strtoupper($m[2])]);
    $d = preg_replace('/\D+/', '', $s);
    return $d === '' ? null : (int)$d;
}

const MESES = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6,
    'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
    'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7,
    'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12];

/**
 * Timestamps de Facebook: epoch, "hace 2 h", "ayer a las 13:40", "3 de diciembre a las 10:15",
 * "3 de diciembre de 2024", "hace un minuto", "justo ahora".
 */
function ts_fb(?string $s, DateTimeZone $tz): ?int
{
    if ($s === null) return null;
    $s = trim($s);
    if ($s === '') return null;
    if (preg_match('/^\d{10}$/', $s)) return (int)$s;
    if (preg_match('/^\d{13}$/', $s)) return (int)intdiv((int)$s, 1000);

    $l = mb_strtolower($s);
    $ahora = new DateTimeImmutable('now', $tz);

    if (preg_match('/justo ahora|ahora mismo|hace un momento|just now/i', $l)) return $ahora->getTimestamp();
    if (preg_match('/hace un minuto|a minute ago/i', $l)) return $ahora->modify('-1 minute')->getTimestamp();
    if (preg_match('/hace (\d+)\s*(s|seg|segundo|m|min|minuto)/i', $l, $m)) {
        $n = (int)$m[1];
        $u = str_starts_with(mb_strtolower($m[2]), 's') ? 'second' : 'minute';
        return $ahora->modify("-{$n} {$u}")->getTimestamp();
    }
    if (preg_match('/hace (\d+)\s*(h|hora|horas)/i', $l, $m)) return $ahora->modify('-' . (int)$m[1] . ' hour')->getTimestamp();
    if (preg_match('/hace (\d+)\s*(d|d[ií]a|d[ií]as)/i', $l, $m)) return $ahora->modify('-' . (int)$m[1] . ' day')->getTimestamp();
    if (preg_match('/hace (\d+)\s*(sem|semana)/i', $l, $m)) return $ahora->modify('-' . (int)$m[1] . ' week')->getTimestamp();
    if (preg_match('/hace (\d+)\s*(mes|meses)/i', $l, $m)) return $ahora->modify('-' . (int)$m[1] . ' month')->getTimestamp();
    if (preg_match('/hace (\d+)\s*(a|año|años|ano)/i', $l, $m)) return $ahora->modify('-' . (int)$m[1] . ' year')->getTimestamp();

    $base = ['ayer' => '-1 day', 'anteayer' => '-2 days', 'ayer por la noche' => '-1 day', 'yesterday' => '-1 day'];
    foreach ($base as $k => $mod) {
        if (str_contains($l, $k)) {
            $hora = null;
            if (preg_match('/(?:a las|at)\s*(\d{1,2})[:.](\d{2})/i', $l, $m)) $hora = sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
            $d = $ahora->modify($mod);
            if ($hora !== null) $d = $d->setTime((int)substr($hora, 0, 2), (int)substr($hora, 3, 2));
            return $d->getTimestamp();
        }
    }

    if (preg_match('/(\d{1,2})\s+de\s+([a-záéíóú]+)(?:\s+de\s+(\d{4}))?(?:\s+a\s+las\s+(\d{1,2})[:.](\d{2}))?/iu', $l, $m)) {
        $mes = MESES[mb_strtolower($m[2])] ?? null;
        if ($mes !== null) {
            $anio = isset($m[3]) && $m[3] !== '' ? (int)$m[3] : (int)$ahora->format('Y');
            $hh = isset($m[4]) && $m[4] !== '' ? (int)$m[4] : 12;
            $mm = isset($m[5]) && $m[5] !== '' ? (int)$m[5] : 0;
            $d = (new DateTimeImmutable('now', $tz))->setDate($anio, $mes, (int)$m[1])->setTime($hh, $mm);
            if ($d > $ahora->modify('+2 days')) $d = $d->modify('-1 year');
            return $d->getTimestamp();
        }
    }
    if (preg_match('/([a-z]+)\s+(\d{1,2}),?\s+(\d{4})/i', $l, $m)) {
        $mes = MESES[mb_strtolower($m[1])] ?? null;
        if ($mes !== null) return (new DateTimeImmutable('now', $tz))->setDate((int)$m[3], $mes, (int)$m[2])->setTime(12, 0)->getTimestamp();
    }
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
    preg_match_all('/(?<![\w@])@([A-Za-z0-9._-]{3,60})/', $d, $m);
    return array_values(array_unique(array_map('mb_strtolower', $m[1] ?? [])));
}
function links(?string $d): array
{
    if (!$d) return [];
    preg_match_all('~https?://[^\s<>")\]]+~u', $d, $m);
    return array_values(array_unique(array_map(fn($u) => rtrim($u, '.,;:'), $m[0] ?? [])));
}
function bucket(?int $s): ?string
{
    if ($s === null) return null;
    if ($s <= 60) return 'muy_corto';
    if ($s <= 240) return 'corto';
    if ($s <= 900) return 'medio';
    if ($s <= 3600) return 'largo';
    return 'muy_largo';
}

function blank(string $id, ?string $slug): array
{
    return [
        'post_id' => $id, 'url' => url_de_id($id, $slug), 'tipo' => null,
        'texto' => null, 'texto_longitud' => null, 'links' => [], 'hashtags' => [], 'mentions' => [],
        'media_count' => null, 'media_tipos' => [], 'thumbnails' => [], 'cover_url' => null,
        'published_at_ts' => null, 'published_at_utc' => null, 'published_at_local' => null,
        'weekday' => null, 'hour_local' => null, 'age_days' => null,
        'duracion_sec' => null, 'duracion_bucket' => null, 'is_video' => null, 'is_reel' => null,
        'reacciones' => null, 'reacciones_desglose' => [], 'comentarios' => null, 'compartidos' => null,
        'engagement_total' => null, 'ratio_comentarios' => null, 'ratio_compartidos' => null,
        'ratio_engagement' => null,
        'autor_id' => null, 'autor_nombre' => null, 'autor_username' => $slug, 'autor_url' => null,
        'ubicacion' => null, 'con_musica' => null, 'es_patrocinado' => null,
        'permalink' => null, 'detalle_completo' => false, 'detalle_intentos' => null,
        'source' => 'dom_fallback', 'fetched_at' => date('c'),
    ];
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

/** Nunca degrada: si la fuente nueva es de menor rango, sólo rellena huecos. */
function merge_post(array $base, array $new): array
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

// ---------- fase 1: parseo de listados ----------
/**
 * Trocea un listado en bloques de post y devuelve id => datos crudos.
 * Cubre el marcado de mbasic/m.facebook y los bloques JSON de reels.
 */
function collect_posts(string $html, ?string $slug, DateTimeZone $tz, bool $esJson): array
{
    $o = [];

    // --- reels / listados con JSON embebido ---
    if ($esJson || str_contains($html, '"reel_id"') || str_contains($html, '"video_id"')) {
        if (preg_match_all('/"(?:reel_id|video_id|story_fbid)"\s*:\s*"?(\d{6,25})"?/', $html, $mm)) {
            foreach (array_unique($mm[1]) as $id) $o[$id] ??= ['id' => $id, 'html' => '', 'json' => true];
        }
        if (preg_match_all('/"creation_time"\s*:\s*(\d{10})/', $html, $mt) && count($mt[1]) === count($o)) {
            $i = 0;
            foreach ($o as $id => $_) { $o[$id]['ts'] = (int)$mt[1][$i++]; }
        }
    }

    // --- bloques HTML ---
    $partes = preg_split('~(?=<div[^>]*class="[^"]*story_body_container)~i', $html) ?: [];
    foreach ($partes as $chunk) {
        if (strlen($chunk) < 120) continue;
        if (!preg_match_all('~href="([^"]+)"~i', $chunk, $hm)) continue;

        $id = null; $perma = null;
        foreach ($hm[1] as $h) {
            $cand = id_de_url($h);
            if ($cand !== null) { $id = $cand; $perma = abs_url($h); break; }
        }
        if ($id === null) continue;
        if (isset($o[$id]['html']) && $o[$id]['html'] !== '') continue;

        $cabecera = preg_match('~<header\b.*?</header>~is', $chunk, $hc) ? $hc[0] : '';
        $cuerpo = $chunk;
        if ($cabecera !== '') $cuerpo = str_replace($cabecera, ' ', $chunk);

        $rel = null;
        if (preg_match('~<abbr[^>]*>(.*?)</abbr>~is', $chunk, $am)) $rel = texto_plano($am[1]);
        $utime = preg_match('~data-utime="(\d{10})"~', $chunk, $um) ? (int)$um[1] : null;

        $reac = null;
        if (preg_match('~reaction/profile/[^"]*"[^>]*>\s*(?:<[^>]+>\s*)*([\d.,]+)~i', $chunk, $rm)) $reac = count_num($rm[1]);
        elseif (preg_match('~([\d.,]+)\s*(?:personas|reacciones|Me gusta|likes?)~iu', texto_plano($chunk), $rm)) $reac = count_num($rm[1]);

        $com = null;
        if (preg_match('~(?:Ver|See)\s+(?:los\s+)?([\d.,]+)\s+comentario~iu', texto_plano($chunk), $cm)) $com = count_num($cm[1]);

        $sh = null;
        if (preg_match('~([\d.,]+)\s*(?:veces\s+compartid|compartid|shares?)~iu', texto_plano($chunk), $sm)) $sh = count_num($sm[1]);

        $media = preg_match_all('~<img[^>]+src="([^"]+)"~i', $cuerpo, $im) ? $im[1] : [];

        $autor = null; $autorUrl = null;
        if (preg_match('~<a[^>]+href="(/(?!story|permalink|photo|video|reel|watch|hashtag)[^"]+)"[^>]*>([^<]{1,80})</a>~i', $cabecera, $au)) {
            $autorUrl = abs_url($au[1]);
            $autor = trim(html_entity_decode($au[2], ENT_QUOTES, 'UTF-8'));
        }

        $o[$id] = [
            'id' => $id, 'html' => $cuerpo, 'perma' => $perma, 'ts' => $utime,
            'rel' => $rel, 'reac' => $reac, 'com' => $com, 'sh' => $sh,
            'media' => $media, 'autor' => $autor, 'autor_url' => $autorUrl,
        ];
    }
    return $o;
}

function parse_listado(array $raw, ?string $slug, DateTimeZone $tz): array
{
    $id = (string)$raw['id'];
    $o = blank($id, $slug);
    $txt = texto_plano((string)($raw['html'] ?? ''));

    $o['texto'] = $txt !== '' ? mb_substr($txt, 0, TEXT_MAX) : null;
    $o['texto_longitud'] = $txt !== '' ? mb_strlen($txt) : null;
    $o['links'] = links($txt);
    $o['hashtags'] = hashtags($txt);
    $o['mentions'] = mentions($txt);
    $o['reacciones'] = $raw['reac'] ?? null;
    $o['comentarios'] = $raw['com'] ?? null;
    $o['compartidos'] = $raw['sh'] ?? null;
    $o['autor_nombre'] = $raw['autor'] ?? null;
    $o['autor_url'] = $raw['autor_url'] ?? null;
    $o['permalink'] = $raw['perma'] ?? null;
    $o['url'] = $raw['perma'] ?? $o['url'];

    $media = $raw['media'] ?? [];
    $o['media_count'] = $media ? count($media) : null;
    $o['thumbnails'] = $media;
    $o['cover_url'] = $media ? end($media) : null;
    $o['is_video'] = str_contains((string)($raw['perma'] ?? ''), 'video') || str_contains((string)($raw['perma'] ?? ''), 'reel');
    $o['is_reel'] = str_contains((string)($raw['perma'] ?? ''), 'reel');
    $o['tipo'] = $o['is_reel'] ? 'reel' : ($o['is_video'] ? 'video' : ($media ? 'foto' : 'texto'));

    $o['source'] = !empty($raw['json']) ? 'reels_json' : 'grid';
    apply_ts($o, $raw['ts'] ?? ts_fb($raw['rel'] ?? null, $tz), $tz);
    metricas($o);
    return $o;
}

function metricas(array &$o): void
{
    $r = (int)($o['reacciones'] ?? 0);
    $c = (int)($o['comentarios'] ?? 0);
    $s = (int)($o['compartidos'] ?? 0);
    if ($r + $c + $s === 0) return;
    $o['engagement_total'] = $r + $c + $s;
    if ($r > 0) {
        $o['ratio_comentarios'] = round($c / $r, 5);
        $o['ratio_compartidos'] = round($s / $r, 5);
    }
    $o['ratio_engagement'] = round(($c + $s) / max(1, $r + $c + $s), 5);
}

function collect_cursor(string $html, string $host): ?string
{
    if (preg_match_all('~href="([^"]*[?&]after=([^"&]+)[^"]*)"~i', $html, $m)) {
        return html_entity_decode($m[2][count($m[2]) - 1], ENT_QUOTES, 'UTF-8');
    }
    if (preg_match('/"end_cursor"\s*:\s*"([^"]+)"/', $html, $m)) return stripcslashes($m[1]);
    if (preg_match('/"after"\s*:\s*"([^"]+)"/', $html, $m)) return stripcslashes($m[1]);
    return null;
}

function pagina_stats(string $html, ?string $slug): array
{
    $o = ['slug' => $slug, 'nombre' => null, 'id' => null, 'seguidores' => null, 'me_gusta' => null,
          'categoria' => null, 'descripcion' => null, 'verificada' => null, 'links' => []];
    if (preg_match('~<title>(.*?)</title>~is', $html, $m)) $o['nombre'] = trim(texto_plano($m[1]));
    if (preg_match('/"pageID"\s*:\s*"(\d+)"/', $html, $m)) $o['id'] = $m[1];
    if (preg_match('/"delegate_page"\s*:\s*\{"id"\s*:\s*"(\d+)"/', $html, $m)) $o['id'] = $m[1];
    if (preg_match('~([\d.,]+[KMB]?)\s*(?:seguidores|followers)~iu', texto_plano($html), $m)) $o['seguidores'] = count_num($m[1]);
    if (preg_match('~([\d.,]+[KMB]?)\s*(?:personas les gusta|people like this|me gusta)~iu', texto_plano($html), $m)) $o['me_gusta'] = count_num($m[1]);
    if (preg_match('~"category_name"\s*:\s*"([^"]+)"~', $html, $m)) $o['categoria'] = $m[1];
    if (preg_match('~<meta name="description" content="([^"]*)"~i', $html, $m)) $o['descripcion'] = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    $o['verificada'] = str_contains($html, 'Verificado') || str_contains($html, 'Verified');
    $o['links'] = links($o['descripcion']);
    return $o;
}

// ---------- fase 1: recorrido en paralelo ----------
function recolectar(Client $c, string $slug, int $maxPag, int $limite, bool $dbg,
                    callable $alItem, array &$state, callable $guardarEstado, bool $rehacer, int $paginasNuevas = 1): array
{
    $trabajo = [];
    foreach (TABS as $t => $cfg) {
        $completa = !empty($state['tabs'][$t]['completa']) && !$rehacer;
        $trabajo[$t] = [
            'cursor' => $completa ? '' : (string)$state['tabs'][$t]['cursor'],
            'paginas' => 0, 'listo' => false, 'vuelo' => false,
            'fallos' => 0, 'no_antes' => 0.0,
            'max' => $completa ? max(1, $paginasNuevas) : $maxPag,
            'refresco' => $completa,
            'estancada' => false, 'vacios' => 0, 'ultimo' => '',
        ];
    }

    $urlDe = function (string $tab, string $cursor) use ($c, $slug): string {
        $base = $c->host . '/' . $slug . TABS[$tab]['mb'];
        if ($cursor === '') return $base;
        return $base . (str_contains($base, '?') ? '&' : '?') . 'after=' . rawurlencode($cursor);
    };

    $mh = curl_multi_init();
    $enVuelo = [];
    $total = 0;
    $tope = false;

    $surtir = function () use (&$trabajo, &$enVuelo, $mh, $c, $urlDe, $limite, &$total, &$tope) {
        if ($tope) return;
        $ahora = microtime(true);
        foreach ($trabajo as $tab => &$w) {
            if ($tope || $w['listo'] || $w['vuelo']) continue;
            if ($ahora < $w['no_antes']) continue;
            if ($limite > 0 && $total >= $limite) { $tope = true; break; }
            if ($w['paginas'] >= $w['max']) { $w['listo'] = true; continue; }

            $ch = $c->abrir($urlDe($tab, $w['cursor']));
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

            $trabajo[$tab]['vuelo'] = false;
            if ($dbg) file_put_contents("debug_{$tab}_" . ($trabajo[$tab]['paginas'] + 1) . '.html', $cuerpo);

            $ok = $status === 200 && !muro($cuerpo) && strlen($cuerpo) > 1500;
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
                $w['no_antes'] = microtime(true) + min(60.0, 1.5 * (2 ** ($w['fallos'] - 1))) + mt_rand(0, 1500) / 1000;
                if ($w['fallos'] === 3) { $w['cursor'] = ''; $state['tabs'][$tab]['cursor'] = ''; $w['paginas'] = 0; }
                if ($w['fallos'] === 4) $c->ua = ($c->ua === UA_MOBILE) ? UA_DESKTOP : UA_MOBILE;
                if ($w['fallos'] === 5) $c->host = ($c->host === FBM_DEF) ? 'https://m.facebook.com' : FBM_DEF;
                unset($w);
                $surtir();
                continue;
            }

            $items = collect_posts($cuerpo, $slug, $GLOBALS['TZ'], TABS[$tab]['json']);
            $nuevos = $alItem($items);
            $total += $nuevos;
            $trabajo[$tab]['paginas']++;
            $trabajo[$tab]['fallos'] = 0;
            $trabajo[$tab]['estancada'] = false;
            $trabajo[$tab]['vacios'] = $nuevos === 0 ? $trabajo[$tab]['vacios'] + 1 : 0;

            $sig = collect_cursor($cuerpo, $c->host);
            $repetido = $sig !== null && $sig === $trabajo[$tab]['ultimo'];
            $trabajo[$tab]['ultimo'] = (string)($sig ?? '');

            log_(sprintf("  [%s] p%d +%d | acumulado %d\n", $tab, $trabajo[$tab]['paginas'], $nuevos, $total));

            $fin = $sig === null
                || $repetido
                || $trabajo[$tab]['vacios'] >= MAX_VACIAS
                || $trabajo[$tab]['paginas'] >= MAX_PAGINAS
                || ($trabajo[$tab]['refresco'] && $nuevos === 0);

            if ($fin && $repetido) log_("  [i] $tab: cursor repetido, corto.\n");
            if ($fin && $trabajo[$tab]['vacios'] >= MAX_VACIAS) log_("  [i] $tab: " . MAX_VACIAS . " páginas sin ítems, corto.\n");

            if (!$trabajo[$tab]['refresco']) {
                $state['tabs'][$tab]['cursor'] = $fin ? '' : $sig;
                $state['tabs'][$tab]['completa'] = $fin;
            }
            if ($fin || ($limite > 0 && $total >= $limite)) $trabajo[$tab]['listo'] = true;
            else $trabajo[$tab]['cursor'] = $sig;

            $guardarEstado();
            $surtir();
        }
        curl_multi_exec($mh, $vivos);
    }

    curl_multi_close($mh);
    return [$total, $trabajo];
}

// ---------- fase 2: detalle ----------
function parse_permalink(string $html, string $id, ?string $slug, DateTimeZone $tz): ?array
{
    if (muro($html)) return null;

    $o = blank($id, $slug);

    $txt = '';
    if (preg_match('~<div[^>]*class="[^"]*(?:story_body_container|userContent|_5pbx)[^"]*"[^>]*>(.*?)</div>\s*(?:<div[^>]*class="[^"]*(?:story_post_info|_5pcb)|</div>)~is', $html, $m)) {
        $txt = texto_plano($m[1]);
    }
    // Sin bloque de publicación ni descripción no se toma el texto de toda la página (serían menús o un aviso de error).
    if ($txt === '' && preg_match('~<meta property="og:description" content="([^"]*)"~i', $html, $m)) {
        $txt = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    $txt = mb_substr(trim($txt), 0, TEXT_MAX);

    $o['texto'] = $txt !== '' ? $txt : null;
    $o['texto_longitud'] = $txt !== '' ? mb_strlen($txt) : null;
    $o['links'] = links($txt);
    $o['hashtags'] = hashtags($txt);
    $o['mentions'] = mentions($txt);

    if (preg_match('/"reaction_count"\s*:\s*\{"count"\s*:\s*(\d+)/', $html, $m)) $o['reacciones'] = (int)$m[1];
    elseif (preg_match('~([\d.,]+)\s*(?:personas|reacciones|Me gusta)~iu', texto_plano($html), $m)) $o['reacciones'] = count_num($m[1]);

    if (preg_match('/"comment(?:_rendering_instance)?"[^}]*"total_count"\s*:\s*(\d+)/', $html, $m)) $o['comentarios'] = (int)$m[1];
    elseif (preg_match('~(?:Ver|See)\s+(?:los\s+)?([\d.,]+)\s+comentario~iu', texto_plano($html), $m)) $o['comentarios'] = count_num($m[1]);

    if (preg_match('/"share_count"\s*:\s*\{"count"\s*:\s*(\d+)/', $html, $m)) $o['compartidos'] = (int)$m[1];
    elseif (preg_match('~([\d.,]+)\s*(?:veces\s+compartid|compartid|shares?)~iu', texto_plano($html), $m)) $o['compartidos'] = count_num($m[1]);

    $desg = [];
    if (preg_match_all('/"top_reactions"\s*:\s*\{"edges"\s*:\s*\[(.*?)\]\s*\}/s', $html, $me)) {
        foreach ($me[1] as $blob) {
            if (preg_match_all('/"localized_name"\s*:\s*"([^"]+)"[^}]*?"reaction_count"\s*:\s*(\d+)/s', $blob, $mr, PREG_SET_ORDER)) {
                foreach ($mr as $r) $desg[mb_strtolower($r[1])] = (int)$r[2];
            }
            if ($desg) break;
        }
    }
    $o['reacciones_desglose'] = $desg;

    $ts = null;
    if (preg_match('/(?:creation_time|publish_time|created_time)"?\s*:\s*"?(\d{10})/', $html, $m)) $ts = (int)$m[1];
    elseif (preg_match('/data-utime="(\d{10})"/', $html, $m)) $ts = (int)$m[1];
    elseif (preg_match('~<abbr[^>]*>(.*?)</abbr>~is', $html, $m)) $ts = ts_fb(texto_plano($m[1]), $tz);
    apply_ts($o, $ts, $tz);

    if (preg_match('/"owner"\s*:\s*\{[^}]*"id"\s*:\s*"(\d+)"/', $html, $m)) $o['autor_id'] = $m[1];
    if (preg_match('/"owner"\s*:\s*\{[^}]*"name"\s*:\s*"([^"]+)"/', $html, $m)) $o['autor_nombre'] = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');

    $imgs = preg_match_all('~<img[^>]+src="(https://[^"]*scontent[^"]*)"~i', $html, $mi) ? $mi[1] : [];
    $o['thumbnails'] = array_values(array_unique($imgs));
    $o['media_count'] = $o['thumbnails'] ? count($o['thumbnails']) : null;
    $o['cover_url'] = $o['thumbnails'] ? $o['thumbnails'][0] : null;

    if (preg_match('/"playable_duration_in_ms"\s*:\s*(\d+)/', $html, $m)) {
        $o['duracion_sec'] = (int)round((int)$m[1] / 1000);
        $o['duracion_bucket'] = bucket($o['duracion_sec']);
    }
    $o['is_video'] = $o['duracion_sec'] !== null || str_contains($html, '"is_video":true');
    $o['is_reel'] = str_contains($html, '/reel/');
    $o['tipo'] = $o['is_reel'] ? 'reel' : ($o['is_video'] ? 'video' : ($o['thumbnails'] ? 'foto' : 'texto'));
    $o['con_musica'] = str_contains($html, '"music"') || str_contains($html, '"audio_asset"');
    $o['es_patrocinado'] = str_contains($html, 'Patrocinado') || str_contains($html, 'Sponsored');

    $o['permalink'] = $o['url'];
    $o['source'] = 'permalink';
    $o['detalle_completo'] = $o['texto'] !== null || $o['reacciones'] !== null || $o['comentarios'] !== null;
    metricas($o);
    return $o;
}

function detallar(Client $c, array $ids, ?string $slug, DateTimeZone $tz, int $conc,
                  bool $dbg, callable $alTerminar, float $intervalo = 0.0): bool
{
    $cola = $ids;
    $vuelo = [];
    $mh = curl_multi_init();
    $total = count($ids);
    $hechos = 0;
    $ini = microtime(true);
    $detenido = false;
    $bloqueadosSeguidos = 0;
    $ultimoInicio = 0.0;

    $surtir = function () use (&$cola, &$vuelo, $mh, $conc, $c, $slug, &$detenido, &$ultimoInicio, $intervalo) {
        while (count($vuelo) < $conc && $cola && !$detenido) {
            $ahora = microtime(true);
            if ($intervalo > 0 && $ahora - $ultimoInicio < $intervalo) break;
            $ultimoInicio = $ahora;
            $id = array_shift($cola);
            $url = $c->host . str_replace(FB, '', url_de_id($id, $slug));
            $ch = $c->abrir($url);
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
            $urlFinal = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($vuelo[(int)$ch]);
            $hechos++;

            // Login, verificación o 429/403: no es culpa de la publicación, es la sesión o un bloqueo.
            $bloqueado = $status === 429 || $status === 403 || url_login($urlFinal) || ($status === 200 && muro($cuerpo));
            if ($bloqueado) {
                if (++$bloqueadosSeguidos >= MAX_BLOQUEOS_SEGUIDOS && !$detenido) {
                    $detenido = true;
                    $cola = [];
                    err_("\n  [!] Facebook está cortando las lecturas ($bloqueadosSeguidos seguidas). Corto y guardo el avance.\n");
                }
            } elseif ($status === 200) {
                $bloqueadosSeguidos = 0;
            }

            if ($id !== null) {
                if ($dbg) file_put_contents("debug_det_{$id}.html", $cuerpo);
                $full = (!$bloqueado && $status === 200 && strlen($cuerpo) > 3000) ? parse_permalink($cuerpo, $id, $slug, $tz) : null;
                $alTerminar($id, $full, $status, $bloqueado);
            }

            if ($hechos % 15 === 0 || $hechos === $total) {
                $t = max(0.001, microtime(true) - $ini);
                $vel = $hechos / $t * 60;
                $eta = $vel > 0 ? (int)round(($total - $hechos) / $vel * 60) : 0;
                err_(sprintf("\r  detalle %d/%d | %.0f/min | ETA %s      ", $hechos, $total, $vel, fmt_t($eta)));
            }
            if ($bloqueado) usleep(2_000_000);
            $surtir();
        }
        curl_multi_exec($mh, $vivos);
    }

    err_("\n");
    curl_multi_close($mh);
    return $detenido;
}

/**
 * Seguimiento: qué publicaciones conviene volver a leer al actualizar.
 *   recientes: publicadas en los últimos $dias días.
 *   viejos:    más antiguas, con datos de hace más de $viejos días.
 */
function refrescables(array $known, array $info, int $dias, int $viejos): array
{
    $ahora = time();
    $recientes = []; $antiguos = [];
    foreach ($known as $id) {
        $v = $info[$id] ?? null;
        if (!$v || empty($v['detalle_completo'])) continue;
        $pub = isset($v['published_at_ts']) ? (int)$v['published_at_ts'] : 0;
        if ($pub > 0 && $pub >= $ahora - $dias * 86400) { $recientes[] = $id; continue; }
        $leido = isset($v['fetched_at']) ? (int)strtotime((string)$v['fetched_at']) : 0;
        if ($leido < $ahora - $viejos * 86400) $antiguos[] = $id;
    }
    return ['recientes' => $recientes, 'viejos' => $antiguos];
}

// ---------- main ----------
function main(): void
{
    global $TARGET, $LIMIT, $CONC, $DEBUG, $FORZAR, $SOLOIDS, $ACTUALIZAR, $NUEVAS,
           $REHACER, $PASADAS, $TZ, $IDS_FILE, $INFO_FILE, $META_FILE, $STATE_FILE,
           $PAG_FILE, $FALL_FILE, $COOKIES, $DIAS, $VIEJOS, $INTERVALO;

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

    $c = new Client((string)$COOKIES);
    $c->ua = UA_MOBILE;

    $slug = ltrim($TARGET, '/');
    $slug = preg_replace('~^(?:https?://)?(?:www|m|mbasic|web)\.facebook\.com/~i', '', $slug) ?? $slug;
    $slug = trim($slug, '/');
    if (str_contains($slug, '?')) $slug = substr($slug, 0, (int)strpos($slug, '?'));
    if (preg_match('~/posts/~', $slug)) $slug = substr($slug, 0, (int)strpos($slug, '/posts/'));
    if ($slug === '') die_('No pude interpretar la página.', 2);

    log_("[*] Página: $slug | cookies " . ($c->usarCookies ? 'ok' : 'NO (probable muro de login)') . "\n");

    [$s0, $h0] = $c->get($c->host . '/' . $slug . '?v=timeline');
    if ($s0 !== 200 || url_login($c->ultimaUrl) || muro($h0)) die_("Facebook no entregó la página (HTTP $s0): pide iniciar sesión. Revisa que las cookies sigan vigentes y el nombre de la página.", 2);
    $stats = pagina_stats($h0, $slug);
    $state['pagina_slug'] = $slug;
    $state['pagina_id'] = $stats['id'];
    write_atomic($PAG_FILE, json_encode($stats + ['recolectado' => date('c')], JSON_OUT));
    log_("[*] " . ($stats['nombre'] ?? $slug) . " — " . ($stats['seguidores'] ?? '?') . " seguidores\n");

    // --actualizar no reinicia el avance: las pestañas terminadas solo revisan lo nuevo y las incompletas continúan.
    $maxPag = PHP_INT_MAX;
    $paginasNuevas = $ACTUALIZAR ? $NUEVAS : 1;

    $seen = array_fill_keys($known, true);

    $alItem = function (array $items) use (&$seen, &$info, &$known, &$meta, $slug, $LIMIT): int {
        $batch = []; $n = 0;
        foreach ($items as $pid => $raw) {
            if ($LIMIT > 0 && count($seen) >= $LIMIT) break;
            $p = parse_listado($raw, $slug, $GLOBALS['TZ']);
            if (isset($seen[$pid])) { if (isset($info[$pid])) $info[$pid] = merge_post($info[$pid], $p); continue; }
            $seen[$pid] = true; $info[$pid] = $p;
            $batch[] = ['id' => $pid, 'ts' => $p['published_at_ts']];
            $n++;
        }
        if ($batch) $known = save_ids($GLOBALS['IDS_FILE'], $known, $batch, $meta, $GLOBALS['META_FILE']);
        return $n;
    };

    log_("[*] Fase de IDs (recorrido completo)\n");
    [$totalIds, $trabajo] = recolectar($c, $slug, $maxPag, $LIMIT, $DEBUG, $alItem, $state, $guardarEstado, $REHACER, $paginasNuevas);
    log_("[*] IDs nuevos: $totalIds | total en base: " . count($seen) . "\n");
    if ($totalIds === 0 && !$known) {
        die_('La página respondió pero no contiene publicaciones reconocibles (Facebook retiró mbasic, la versión que lee este programa).', 2);
    }

    $estancadas = [];
    foreach ($trabajo as $t => $w) if ($w['estancada']) $estancadas[] = $t;
    if ($estancadas) log_("[!] Pestañas sin terminar (se reanudan en la próxima corrida): " . implode(', ', $estancadas) . "\n");

    if (!$SOLOIDS) {
        $pend = $FORZAR
            ? array_values(array_filter($known, fn($id) => ($state['fallidos'][$id] ?? 0) < MAX_FALLOS))
            : pendientes($known, $info, $state['fallidos']);

        if ($ACTUALIZAR) {
            $refresco = refrescables($known, $info, $DIAS, $VIEJOS);
            log_("[*] Seguimiento: " . count($refresco['recientes']) . " de los últimos $DIAS días + " . count($refresco['viejos']) . " antiguas\n");
            $pend = array_values(array_unique(array_merge($pend, $refresco['recientes'], $refresco['viejos'])));
        }

        $conc = $CONC;
        for ($pasada = 1; $pend && $pasada <= $PASADAS; $pasada++) {
            log_("[*] Detalle pasada $pasada/" . $PASADAS . " — " . count($pend) . " pendientes, concurrencia $conc\n");

            $ok = 0; $malos = 0;
            $alTerminar = function (string $id, ?array $full, int $status, bool $bloqueado = false) use (&$info, &$state, &$ok, &$malos, $guardarEstado): void {
                if ($bloqueado) return; // un bloqueo no cuenta como fallo de la publicación
                if ($full && $full['detalle_completo']) {
                    $info[$id] = isset($info[$id]) ? merge_post($info[$id], $full) : $full;
                    unset($state['fallidos'][$id]);
                    $ok++; $malos = 0;
                    if ($ok % 25 === 0) $guardarEstado();
                } else {
                    if (empty($info[$id]['detalle_completo'])) $state['fallidos'][$id] = ($state['fallidos'][$id] ?? 0) + 1;
                    $malos++;
                }
            };

            $cortado = detallar($c, $pend, $slug, $TZ, $conc, $DEBUG, $alTerminar, $INTERVALO);
            $guardarEstado();
            if ($cortado) { $huboBloqueo = true; break; }
            log_("[*] Pasada $pasada: $ok ok, $malos fallos\n");

            if ($ok === 0 && $pend) {
                if ($conc > 3) { $conc = max(3, intdiv($conc, 2)); log_("  [i] Bajo concurrencia a $conc\n"); }
                jitter(5.0);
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
    log_("     -> $IDS_FILE / $INFO_FILE / $PAG_FILE\n");
    if (!empty($huboBloqueo)) {
        log_("[!] Facebook cortó las lecturas. Avance guardado: espera unas horas antes de volver a lanzar.\n");
        exit(4);
    }
    if ($resto) {
        log_("[!] Quedan " . count($resto) . " sin detalle (ver $FALL_FILE). Relanza el mismo comando para continuar.\n");
        exit(3);
    }
}

// ---------- entrada ----------
// Las pruebas incluyen este archivo solo para usar sus funciones.
if (defined('SCRAPFB_PRUEBAS')) return;
if (PHP_SAPI !== 'cli') die_('Este script es sólo para terminal.');
if (PHP_VERSION_ID < 80000) die_('Necesita PHP 8.0 o superior.');

$OPTS = args();
$TARGET    = (string)($OPTS['pagina'] ?? $OPTS['page'] ?? $OPTS['url'] ?? '');
$LIMIT     = (int)($OPTS['limite'] ?? $OPTS['limit'] ?? 0);
$CONC      = max(1, min(24, (int)($OPTS['concurrencia'] ?? CONC_DEF)));
$NUEVAS    = max(1, (int)($OPTS['paginas-nuevas'] ?? 3));
$PASADAS   = max(1, (int)($OPTS['pasadas'] ?? 5));
$DEBUG     = isset($OPTS['debug']);
$FORZAR    = isset($OPTS['forzar-detalle']);
$SOLOIDS   = isset($OPTS['solo-ids']) || isset($OPTS['sin-detalle']);
$ACTUALIZAR = isset($OPTS['actualizar']);
$REHACER   = isset($OPTS['rehacer']);
$DIAS      = max(1, (int)($OPTS['dias'] ?? 30));
$VIEJOS    = max(1, (int)($OPTS['viejos'] ?? 7));
$INTERVALO = max(0.0, (float)($OPTS['intervalo'] ?? 1.5)); // segundos entre lecturas de detalle

$COOKIES = '';
$rawCookies = (string)($OPTS['cookies'] ?? getenv('FB_COOKIES') ?: '');
if ($rawCookies !== '') {
    if (is_file($rawCookies)) {
        $COOKIES = $rawCookies;
    } else {
        $COOKIES = 'cookies_fb.txt';
        $lineas = [];
        foreach (preg_split('/;\s*/', $rawCookies) ?: [] as $par) {
            if (!str_contains($par, '=')) continue;
            [$k, $v] = explode('=', $par, 2);
            $lineas[] = ".facebook.com\tTRUE\t/\tTRUE\t0\t" . trim($k) . "\t" . trim($v);
        }
        if ($lineas) write_atomic($COOKIES, "# Netscape HTTP Cookie File\n" . implode("\n", $lineas) . "\n");
    }
}

if ($TARGET === '') {
    err_('uso: php ' . nombre_script() . " --pagina=nombre --cookies=cookies_fb.txt [--solo-ids|--actualizar] [--concurrencia=8] [--pasadas=5]\n");
    exit(1);
}

$lock = @fopen($LOCK_FILE, 'c');
if ($lock) { if (!flock($lock, LOCK_EX | LOCK_NB)) die_('Ya hay otra instancia corriendo sobre estos archivos.'); }

main();