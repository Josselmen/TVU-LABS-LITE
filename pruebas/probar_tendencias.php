<?php

/**
 * Pruebas de tendencias, recomendaciones de YouTube y detección de Shorts. No se conectan a internet.
 *
 *   C:\xampp\php\php.exe pruebas\probar_tendencias.php
 */

define('RAIZ', dirname(__DIR__));

require RAIZ . '/nucleo/ayudas.php';
require RAIZ . '/nucleo/conexion.php';
require RAIZ . '/youtube/recomendaciones.php';

configuracion();

$pasadas = 0;
$falladas = 0;
function afirmar(string $nombre, bool $ok, string $detalle = ''): void
{
    global $pasadas, $falladas;
    $ok ? $pasadas++ : $falladas++;
    echo '  ' . ($ok ? '[OK] ' : '[FALLO] ') . $nombre . (!$ok && $detalle !== '' ? ' -> ' . $detalle : '') . "\n";
}

echo "\n[Shorts]\n";
$codigo = str_replace("\r\n", "\n", (string)file_get_contents(RAIZ . '/recursos/youtube/scrap.php'));
afirmar('scrap.php define tipo_real', preg_match('/function tipo_real\(array \$v\): \?string\n\{.*?\n\}\n/s', $codigo, $m) === 1);
eval($m[0] ?? 'function tipo_real(array $v): ?string { return null; }');
$base = ['kind' => 'video', 'detalle_completo' => true, 'published_at_ts' => strtotime('2025-03-01')];
afirmar('Un horizontal de 40 s no es Short', tipo_real($base + ['is_vertical' => false, 'duration_sec' => 40]) === 'video');
afirmar('Un vertical de 150 s posterior a octubre de 2024 es Short', tipo_real($base + ['is_vertical' => true, 'duration_sec' => 150]) === 'short');
afirmar('El mismo antes de esa fecha no lo era', tipo_real(['published_at_ts' => strtotime('2023-06-01')] + $base + ['is_vertical' => true, 'duration_sec' => 150]) === 'video');
afirmar('Lo que YouTube lista como Short lo es', tipo_real($base + ['es_short' => true, 'is_vertical' => null, 'duration_sec' => 30]) === 'short');
afirmar('Los directos no cambian', tipo_real(['kind' => 'live', 'es_short' => true]) === 'live');
afirmar('Un dato mal marcado antes se corrige', tipo_real(['kind' => 'short', 'detalle_completo' => true, 'is_vertical' => false, 'duration_sec' => 63]) === 'video');

echo "\n[Tendencias]\n";
$rss = '<?xml version="1.0"?><rss xmlns:ht="https://trends.google.com/trending/rss" version="2.0"><channel>'
    . '<item><title>El Alto</title><ht:approx_traffic>500+</ht:approx_traffic><ht:news_item><ht:news_item_title>Feria de ciencia premia trabajos</ht:news_item_title><ht:news_item_url>https://ejemplo.bo/a</ht:news_item_url><ht:news_item_source>Fuente</ht:news_item_source></ht:news_item></item>'
    . '<item><title>boca juniors</title><ht:approx_traffic>10.000+</ht:approx_traffic><ht:news_item><ht:news_item_title>Partido</ht:news_item_title><ht:news_item_url>javascript:alert(1)</ht:news_item_url></ht:news_item></item>'
    . '<item><title>2026</title></item></channel></rss>';
$lista = Tendencias::leerRss($rss);
afirmar('Lee el RSS y arma los hashtags', count($lista) === 2 && $lista[0]['hashtag'] === 'elalto' && $lista[0]['trafico'] === 500 && $lista[1]['trafico'] === 10000);
afirmar('Descarta enlaces que no sean web', $lista[1]['noticia_url'] === '' && $lista[0]['noticia_url'] === 'https://ejemplo.bo/a');
afirmar('Un contenido que no es RSS no rompe nada', Tendencias::leerRss('<html>') === [] && Tendencias::leerRss('') === []);
$rel = Tendencias::relacionar($lista, 'Feria de ciencia en El Alto');
afirmar('Marca solo lo que va con el tema', $rel[0]['hashtag'] === 'elalto' && $rel[0]['relacionado'] && !$rel[1]['relacionado']);
$linea = Tendencias::linea(['el_alto', 'ciencia'], $rel, 'tvu');
afirmar('La linea no repite ni mete tendencias ajenas', $linea === ['#el_alto', '#ciencia', '#tvu'], implode(' ', $linea));
$sug = [
    ['hashtag' => 'comun', 'veces_mediana' => 0.4, 'motivos' => ['Presencia histórica de la cuenta'], 'puntaje' => 0.9],
    ['hashtag' => 'bueno', 'veces_mediana' => 2.0, 'motivos' => ['Aparece junto a videos parecidos'], 'puntaje' => 0.5],
    ['hashtag' => 'tema', 'veces_mediana' => 0.8, 'motivos' => ['Coincide con tu texto'], 'puntaje' => 0.2],
];
afirmar('Prefiere lo que coincide y descarta lo que rinde poco', Tendencias::utiles($sug) === ['tema', 'bueno']);
afirmar('La etiqueta de la casa nombra al canal', Tendencias::marca([['hashtags' => ['hechos', 'prensatvu']], ['hashtags' => ['hechos']]]) === 'prensatvu');

$ahora = strtotime('2026-12-07');
$video = fn(int $dias, int $vistas, array $tags) => ['ts' => $ahora - $dias * 86400, 'vistas' => $vistas, 'hashtags' => $tags];
$alza = Tendencias::enAlza(['TikTok' => [$video(1, 900, ['sube']), $video(2, 800, ['sube']), $video(3, 700, ['sube']), $video(4, 100, ['baja']),
    $video(5, 100, ['baja']), $video(6, 100, ['baja']), $video(7, 100, []), $video(400, 9999, ['viejo'])]], 90, 12, $ahora);
afirmar('En alza: solo lo reciente que supera la mediana', count($alza) === 1 && $alza[0]['hashtag'] === 'sube');

echo "\n[Base de datos]\n";
Tendencias::asegurarTabla();
Tendencias::$carpeta = sys_get_temp_dir();
$pdo = bd();
$pdo->beginTransaction();
try {
    $pdo->exec('DELETE FROM tendencias');
    $r = Tendencias::actualizar($rss);
    Tendencias::actualizar($rss);
    afirmar('Guarda la lista del dia sin duplicar', $r['exito'] && $r['total'] === 2 && (int)$pdo->query('SELECT COUNT(*) FROM tendencias')->fetchColumn() === 2);
    $hoy = Tendencias::delDia();
    afirmar('La devuelve ordenada por busquedas', count($hoy) === 2 && $hoy[0]['hashtag'] === 'bocajuniors' && (int)$hoy[0]['dias'] === 1);
    afirmar('Un fallo de lectura no borra lo guardado', !Tendencias::actualizar('')['exito'] || count(Tendencias::delDia()) === 2);
} finally {
    $pdo->rollBack();
    @unlink(sys_get_temp_dir() . '/tendencias_intento.txt');
}

echo "\n[Recomendaciones de YouTube]\n";
$yt = function (int $dias, int $vistas, string $tipo, array $tags, string $titulo = 'Nota', string $texto = 'Descripcion propia') use ($ahora) {
    return ['ts' => $ahora - $dias * 86400, 'vistas' => $vistas, 'tipo' => $tipo, 'hashtags_reales' => $tags, 'titulo' => $titulo, 'texto' => $texto];
};
$d = YtRecomendaciones::diagnostico([$yt(1, 5, 'video', [], 'A', 'A'), $yt(100, 200, 'short', ['x']), $yt(101, 20, 'video', ['x']), $yt(200, 300, 'short', ['x']), $yt(150, 10, 'video', ['x'])], $ahora);
afirmar('Informa de los Shorts y los compara con la misma epoca', $d[0]['titulo'] === 'Shorts' && str_contains($d[0]['detalle'], '250 por Short') && str_contains($d[0]['detalle'], '15 por video'), $d[0]['detalle']);
afirmar('Avisa de lo que no tiene hashtags ni descripcion', str_contains($d[1]['detalle'], 'En 1 de los') && str_contains($d[1]['detalle'], 'descripción propia'), $d[1]['detalle']);
afirmar('Sin videos no falla', YtRecomendaciones::diagnostico([], $ahora)[0]['titulo'] === 'Sin Shorts');
afirmar('Sin texto no sugiere nada', YtRecomendaciones::sugerir('   ', 'video', [], []) === null);

echo "\n============================================================\n";
echo " RESUMEN: $pasadas PASADAS, $falladas FALLADAS\n";
echo "============================================================\n";
exit($falladas === 0 ? 0 : 1);
