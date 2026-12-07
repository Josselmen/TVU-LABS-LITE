<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

define('RAIZ', dirname(__DIR__));
define('SCRAPFB_PRUEBAS', true);

require_once RAIZ . '/nucleo/ayudas.php';
require_once RAIZ . '/nucleo/conexion.php';
require_once RAIZ . '/facebook/analisis.php';
require_once RAIZ . '/facebook/modelo.php';
require_once RAIZ . '/facebook/actualizador.php';
require_once RAIZ . '/recursos/facebook/scrap_fb.php';

configuracion();

$pasadas = 0;
$falladas = 0;

function afirmar(string $nombre, bool $condicion, string $detalle = ''): void
{
    global $pasadas, $falladas;
    if ($condicion) {
        $pasadas++;
        echo "  [OK] $nombre\n";
    } else {
        $falladas++;
        echo "  [FALLO] $nombre" . ($detalle !== '' ? " -> $detalle" : '') . "\n";
    }
}

function itemFb(string $id, int $reac, int $com, int $comp, string $publicado, string $leido, string $tipo = 'foto', bool $detalle = true): array
{
    return [
        'post_id' => $id, 'url' => "https://mbasic.facebook.com/tvu/posts/$id", 'tipo' => $tipo, 'texto' => "Publicacion $id #umsa",
        'published_at_local' => date('Y-m-d\TH:i:s', strtotime($publicado)) . '-04:00', 'reacciones' => $reac, 'comentarios' => $com,
        'compartidos' => $comp, 'reacciones_desglose' => ['me gusta' => $reac], 'cover_url' => 'https://scontent.xx.fbcdn.net/a.jpg',
        'detalle_completo' => $detalle, 'fetched_at' => date('c', strtotime($leido)),
    ];
}

echo "============================================================\n";
echo " Pruebas del modulo de Facebook\n";
echo "============================================================\n";

echo "\n[Recolector]\n";
afirmar('Reconoce IDs de posts, videos, reels y story_fbid', id_de_url('https://www.facebook.com/tvu/posts/pfbid0AbCdEf123456') === 'pfbid0AbCdEf123456'
    && id_de_url('/story.php?story_fbid=1234567890&id=1') === '1234567890' && id_de_url('https://www.facebook.com/reel/998877665544') === '998877665544'
    && id_de_url('https://www.facebook.com/tvu/videos/titulo/112233445566/') === '112233445566');
$tz = new DateTimeZone('-04:00');
$listado = '<div class="story_body_container"><header><a href="/tvu">TVU</a></header><p>Hola #UMSA noticia del dia con bastante texto para superar el minimo</p>'
    . '<a href="/story.php?story_fbid=5550001112&amp;id=9">ver</a><abbr data-utime="1764000000">ayer</abbr> Ver los 4 comentarios 12 veces compartido 30 reacciones</div>';
$posts = collect_posts($listado, 'tvu', $tz, false);
afirmar('Lee una publicacion de un listado', isset($posts['5550001112']) && $posts['5550001112']['com'] === 4 && $posts['5550001112']['sh'] === 12, json_encode(array_keys($posts)));
$detalle = '<html><head><meta property="og:description" content="Entrevista en vivo #umsa"></head><body>' . str_repeat('x ', 600)
    . '"reaction_count":{"count":45} "share_count":{"count":3} "creation_time":1764000000</body></html>';
$d = parse_permalink($detalle, '5550001112', 'tvu', $tz);
afirmar('Lee el detalle de una publicacion', $d !== null && $d['reacciones'] === 45 && $d['compartidos'] === 3 && $d['texto'] === 'Entrevista en vivo #umsa', json_encode($d['texto'] ?? null));
$sinNada = parse_permalink('<html><body>' . str_repeat('menu inicio ayuda ', 200) . '</body></html>', '5550001113', 'tvu', $tz);
afirmar('Una pagina sin publicacion no cuenta como leida (no toma los menus como texto)', $sinNada !== null && $sinNada['texto'] === null && !$sinNada['detalle_completo']);
afirmar('El muro de inicio de sesion se reconoce', parse_permalink('<form id="login_form">' . str_repeat('a', 1000), 'x123456', 'tvu', $tz) === null);
afirmar('La redireccion al login se reconoce', url_login('https://mbasic.facebook.com/login/?next=x') && !url_login('https://www.facebook.com/tvu/posts/1'));
$ts = time();
$res = refrescables(['a1', 'b1', 'c1'], [
    'a1' => ['detalle_completo' => true, 'published_at_ts' => $ts - 86400, 'fetched_at' => date('c')],
    'b1' => ['detalle_completo' => true, 'published_at_ts' => $ts - 90 * 86400, 'fetched_at' => date('c', $ts - 9 * 86400)],
    'c1' => ['detalle_completo' => true, 'published_at_ts' => $ts - 90 * 86400, 'fetched_at' => date('c')],
], 30, 7);
afirmar('Al actualizar relee lo reciente y lo antiguo con datos viejos', $res['recientes'] === ['a1'] && $res['viejos'] === ['b1']);

echo "\n[Conversion de datos]\n";
$f = FbModelo::filaDesdeJson(itemFb('POST000001', 10, 3, 2, '2026-11-20 10:00:00', '2026-12-01 10:00:00'));
afirmar('Convierte una publicacion y pasa el enlace a www', $f !== null && $f['url'] === 'https://www.facebook.com/tvu/posts/POST000001', (string)($f['url'] ?? ''));
afirmar('Rechaza publicaciones sin detalle ni metricas', FbModelo::filaDesdeJson(['post_id' => 'POST000002', 'detalle_completo' => false]) === null);
$malo = FbModelo::filaDesdeJson(['post_id' => 'POST000003', 'reacciones' => 1, 'url' => 'javascript:alert(1)', 'cover_url' => 'https://evil.example/x.png']);
afirmar('No guarda enlaces ni imagenes fuera de Facebook', $malo['url'] === '' && $malo['portada'] === '');
$v = FbModelo::normalizar($f);
afirmar('La medida principal es el total de interacciones', $v['vistas'] === 15 && $v['likes'] === 10);
afirmar('La conversacion es comentarios + compartidos sobre el total', abs($v['engagement'] - 5 / 15) < 1e-9);
$vacio = FbModelo::normalizar(array_merge($f, ['reacciones' => null, 'comentarios' => null, 'compartidos' => null]));
afirmar('Sin metricas el total es desconocido, no cero', $vacio['vistas'] === null);

echo "\n[Base de datos y seguimiento]\n";
FbModelo::asegurarTablas();
$pdo = bd();
$dir = sys_get_temp_dir() . '/fbprueba_' . bin2hex(random_bytes(4));
mkdir($dir);
FbModelo::$carpeta = $dir;
$hace = fn(int $h) => date('Y-m-d H:i:s', time() - $h * 3600);

$pdo->beginTransaction();
try {
    $json = [itemFb('TESTPOST001', 10, 1, 1, $hace(48), $hace(10)), itemFb('TESTPOST002', 50, 2, 2, $hace(24 * 200), $hace(10))];
    file_put_contents($dir . '/posts_info.json', json_encode($json));
    file_put_contents($dir . '/pagina.json', json_encode(['slug' => 'prueba_fb', 'nombre' => 'Pagina de prueba', 'seguidores' => 100]));
    $antes = FbModelo::total();
    $r = FbModelo::importar();
    afirmar('Importa publicaciones y captura sus metricas', $r['exito'] && $r['nuevos'] === 2 && $r['capturas'] === 2 && FbModelo::total() === $antes + 2, json_encode($r));
    afirmar('Guarda los datos de la pagina', $pdo->query("SELECT nombre FROM fb_pagina WHERE slug = 'prueba_fb'")->fetchColumn() === 'Pagina de prueba');
    $r = FbModelo::importar();
    afirmar('Reimportar lo mismo no duplica', $r['nuevos'] === 0 && $r['capturas'] === 0);

    $json[0]['fetched_at'] = date('c', strtotime($hace(3)));
    $json[1]['fetched_at'] = date('c', strtotime($hace(3)));
    file_put_contents($dir . '/posts_info.json', json_encode($json));
    $r = FbModelo::importar();
    afirmar('En el primer mes se captura tras 6 h aunque no cambie; despues no', $r['capturas'] === 1, (string)$r['capturas']);

    $json[0]['reacciones'] = 30;
    $json[0]['fetched_at'] = date('c');
    unset($json[0]['comentarios']);
    file_put_contents($dir . '/posts_info.json', json_encode($json));
    FbModelo::importar();
    afirmar('Un dato ausente no borra el guardado', (int)$pdo->query("SELECT comentarios FROM fb_posts WHERE post_id = 'TESTPOST001'")->fetchColumn() === 1);
    $seg = array_values(array_filter(FbHistorial::seguimiento(FbModelo::todos(), 30), fn($s) => $s['post']['id'] === 'TESTPOST001'));
    // El comentario que no se leyo la ultima vez se sigue contando: 30 + 1 + 1 - 12 = 20.
    afirmar('El seguimiento mide cuanto crecio', $seg && $seg[0]['capturas'] === 3 && $seg[0]['ganadas'] === 20 && $seg[0]['ritmo_dia'] > 0, json_encode($seg ? [$seg[0]['capturas'], $seg[0]['ganadas']] : []));

    $json[0]['reacciones'] = 2;
    $json[0]['fetched_at'] = date('c', strtotime($hace(30)));
    file_put_contents($dir . '/posts_info.json', json_encode($json));
    FbModelo::importar();
    afirmar('Una lectura mas antigua no pisa cifras nuevas', (int)$pdo->query("SELECT reacciones FROM fb_posts WHERE post_id = 'TESTPOST001'")->fetchColumn() === 30);

    echo "\n[Actualizador]\n";
    FbActualizador::$ajustes = ['pagina' => '', 'cookies' => ''];
    afirmar('Sin pagina no se puede actualizar', str_contains(FbActualizador::iniciar(null)['error'], 'pagina') && !FbActualizador::autoDebida());
    FbActualizador::$ajustes = ['pagina' => 'tvu', 'cookies' => $dir . '/no_existe.txt'];
    afirmar('Sin cookies tampoco', str_contains(FbActualizador::faltaConfigurar(), 'cookies'));
    file_put_contents($dir . '/cookies_fb.txt', "# cookies de mentira\n");
    FbActualizador::$ajustes = ['pagina' => 'https://www.facebook.com/tvu/', 'cookies' => $dir . '/cookies_fb.txt'];
    afirmar('Acepta la direccion completa de la pagina', FbActualizador::pagina() === 'tvu' && FbActualizador::faltaConfigurar() === '');
    FbActualizador::$ajustes['pagina'] = 'tvu; rm -rf';
    afirmar('Rechaza un nombre de pagina raro', FbActualizador::pagina() === '');
    FbActualizador::$ajustes['pagina'] = 'tvu';

    $falso = function (string $codigo) use ($dir) {
        file_put_contents($dir . '/scrap_fb.php', '<?php ' . $codigo);
    };
    FbActualizador::$script = $dir . '/scrap_fb.php';
    $pdo->exec("INSERT INTO fb_actualizaciones (inicio, estado, etapa, latido) VALUES (NOW(), 'ejecutando', 'iniciando', NOW())");
    $id = (int)$pdo->lastInsertId();

    $falso('file_put_contents("args.txt", implode(" ", array_slice($argv, 1))); exit(0);');
    $c = FbActualizador::capturar($id);
    $args = (string)file_get_contents($dir . '/args.txt');
    afirmar('Lanza el recolector con pagina, cookies y seguimiento', $c['exito'] && str_contains($args, '--pagina=tvu') && str_contains($args, '--cookies=') && str_contains($args, '--pausa=6') && str_contains($args, '--max=60') && str_contains($args, '--minutos='), $args);
    $falso('exit(2);');
    $c = FbActualizador::capturar($id);
    afirmar('Si Facebook pide login, lo explica', !$c['exito'] && str_contains($c['mensaje'], 'sesi'));
    $falso('exit(4);');
    $c = FbActualizador::capturar($id);
    afirmar('Un corte de Facebook es parcial', $c['exito'] && $c['parcial']);
    $falso('file_put_contents("posts_info.json", "[]"); exit(0);');
    $n = count(json_decode((string)file_get_contents($dir . '/posts_info.json'), true));
    $c = FbActualizador::capturar($id);
    afirmar('Un resultado con menos publicaciones no pisa los datos', !$c['exito'] && count(json_decode((string)file_get_contents($dir . '/posts_info.json'), true)) === $n);

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    afirmar('Las pruebas con base de datos no deben lanzar excepciones', false, $e->getMessage());
}

echo "\n[Analisis]\n";
$videos = [];
for ($i = 0; $i < 40; $i++) {
    $tipo = $i % 4 === 0 ? 'reel' : 'foto';
    $item = itemFb(sprintf('ANAL%06d', $i), 10 + $i, $i % 5, $i % 3, date('Y-m-d H:i:s', strtotime('2026-11-20 08:00') - $i * 86400), '2026-12-01 10:00:00', $tipo);
    $videos[] = FbModelo::normalizar(FbModelo::filaDesdeJson($item));
}
$videos[] = FbModelo::normalizar(FbModelo::filaDesdeJson(itemFb('ANALVIRAL1', 9000, 100, 400, '2026-05-01 10:00:00', '2026-12-01 10:00:00')));
$r = FbAnalisis::resumen($videos);
afirmar('Resume todas las publicaciones, sin apartar ninguna', $r['hay_datos'] && $r['totales']['videos'] === 41);
afirmar('Separa por formato', count($r['formatos']) === 2 && array_sum(array_column($r['formatos'], 'videos')) === 41);
afirmar('Muestra las 5 mejores, la viral primero', count($r['mejores']) === FbAnalisis::MEJORES && $r['mejores'][0]['id'] === 'ANALVIRAL1');
$frases = implode(' ', array_column($r['hallazgos'], 'detalle'));
afirmar('Las frases hablan de interacciones, no de vistas', $frases !== '' && !preg_match('/\bvistas\b/iu', $frases));
afirmar('Entrega franjas y dias para los horarios', count($r['franjas']) === 4 && count($r['dias']) === 7);
afirmar('Una publicacion sin comentarios leidos no tiene conversacion 0 %', FbModelo::normalizar(array_merge($f, ['comentarios' => null, 'compartidos' => null]))['engagement'] === null);
$e = FbAnalisis::explorar($videos, ['tipo' => 'reel']);
afirmar('El explorador filtra por formato', $e['total'] === 10);
afirmar('Sin publicaciones no falla', empty(FbAnalisis::resumen([])['hay_datos']));

foreach (glob($dir . '/*') ?: [] as $a) {
    @unlink($a);
}
@rmdir($dir);

echo "\n============================================================\n";
echo " RESUMEN: $pasadas PASADAS, $falladas FALLADAS\n";
echo "============================================================\n";
exit($falladas > 0 ? 1 : 0);
