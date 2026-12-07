<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

define('RAIZ', dirname(__DIR__));

require RAIZ . '/nucleo/ayudas.php';
require RAIZ . '/nucleo/conexion.php';
require_once RAIZ . '/youtube/analisis.php';
require_once RAIZ . '/youtube/modelo.php';
require_once RAIZ . '/youtube/historial.php';
require_once RAIZ . '/youtube/actualizador.php';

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

/** Un video como lo deja scrap.php en videos_info.json. */
function itemYt(string $id, int $vistas, int $likes, string $publicado, string $leido, bool $detalle = true, string $tipo = 'video', int $duracion = 600): array
{
    return [
        'video_id' => $id, 'url' => "https://www.youtube.com/watch?v=$id", 'kind' => $tipo,
        'title' => "Video $id", 'description' => "Descripcion $id #umsa", 'hashtags' => ['umsa'], 'keywords' => ['Bolivia', 'UMSA'],
        'published_at_ts' => strtotime($publicado), 'published_at_local' => date('Y-m-d\TH:i:s', strtotime($publicado)) . '-04:00',
        'duration_sec' => $duracion, 'views' => $vistas, 'likes' => $likes, 'comments' => null,
        'category' => 'News & Politics', 'has_captions' => true, 'has_chapters' => false, 'height' => 1080,
        'detalle_completo' => $detalle, 'fetched_at' => $leido, 'cover_url' => '',
    ];
}

function filaYt(array $item): array
{
    return YtModelo::filaDesdeJson($item);
}

echo "============================================================\n";
echo " Pruebas del modulo de YouTube\n";
echo "============================================================\n";

// ---------------------------------------------------------------------------
echo "\n[Lectura de videos_info.json]\n";
$f = filaYt(itemYt('AAAAAAAAAA1', 120, 5, '2026-11-20 13:24:26', '2026-12-02 10:00:00'));
afirmar('Convierte un video del recolector en una fila', $f !== null && $f['video_id'] === 'AAAAAAAAAA1' && $f['vistas'] === 120);
afirmar('Guarda la fecha local de publicacion', $f['publicado_en'] === '2026-11-20 13:24:26', (string)$f['publicado_en']);
afirmar('Une hashtags y etiquetas en minusculas', $f['etiquetas'] === '["bolivia","umsa"]', $f['etiquetas']);
afirmar('Rechaza IDs que no son de YouTube', YtModelo::filaDesdeJson(['video_id' => '123']) === null);
afirmar('Un tipo desconocido pasa a video', filaYt(itemYt('AAAAAAAAAA2', 1, 0, '2026-01-01 10:00:00', '2026-12-02 10:00:00', true, 'raro'))['tipo'] === 'video');

$v = YtModelo::normalizar($f + ['actualizado_en' => '']);
afirmar('Normaliza al formato del motor de analisis', $v['vistas'] === 120 && $v['compartidos'] === null && $v['guardados'] === null);
afirmar('La interaccion es me gusta + comentarios sobre vistas', abs($v['engagement'] - 5 / 120) < 1e-9);
afirmar('Calcula dia y hora de publicacion', $v['hora'] === 13 && $v['dia'] === 4, json_encode([$v['hora'], $v['dia']]));
afirmar('Usa la miniatura de YouTube por ID', str_contains($v['portada'], 'i.ytimg.com/vi/AAAAAAAAAA1/'));

// ---------------------------------------------------------------------------
echo "\n[Base de datos: importacion y capturas]\n";
YtModelo::asegurarTablas();
$pdo = bd();
afirmar('Existen las tablas de YouTube', (bool)$pdo->query("SHOW TABLES LIKE 'yt_metricas_historial'")->fetchColumn());

$directorio = sys_get_temp_dir() . '/ytprueba_' . bin2hex(random_bytes(4));
mkdir($directorio);
$ahora = time();
$hace = fn(int $horas) => date('Y-m-d H:i:s', $ahora - $horas * 3600);

$pdo->beginTransaction();
try {
    $json = [
        itemYt('TESTVIDEO01', 100, 4, $hace(24 * 5), $hace(10)),      // reciente (5 dias)
        itemYt('TESTVIDEO02', 500, 9, $hace(24 * 200), $hace(10)),    // viejo (200 dias)
        itemYt('TESTVIDEO03', 7, 0, $hace(24 * 2), $hace(10), false), // sin detalle: no entra
    ];
    file_put_contents($directorio . '/videos_info.json', json_encode($json));
    file_put_contents($directorio . '/canal.json', json_encode(['channel_id' => 'UCTEST0000000000000000', 'handle' => '@prueba', 'title' => 'Canal de prueba', 'subscribers' => null]));
    YtModelo::$carpeta = $directorio;

    $antes = (int)$pdo->query('SELECT COUNT(*) FROM yt_videos')->fetchColumn();
    $r = YtModelo::importar();
    afirmar('Importa solo los videos leidos por completo', $r['exito'] && $r['total'] === 2 && $r['omitidos'] === 1, json_encode($r));
    afirmar('Los videos quedan en la tabla', (int)$pdo->query('SELECT COUNT(*) FROM yt_videos')->fetchColumn() === $antes + 2);
    afirmar('Un video a medio leer no entra a la base', (int)$pdo->query("SELECT COUNT(*) FROM yt_videos WHERE video_id = 'TESTVIDEO03'")->fetchColumn() === 0);
    afirmar('Cada video recibe su primera captura', $r['capturas'] === 2, (string)$r['capturas']);
    afirmar('Guarda los datos del canal', $pdo->query("SELECT titulo FROM yt_canal WHERE canal_id = 'UCTEST0000000000000000'")->fetchColumn() === 'Canal de prueba');

    $r = YtModelo::importar();
    afirmar('Importar de nuevo lo mismo no duplica videos ni capturas', $r['nuevos'] === 0 && $r['capturas'] === 0, json_encode($r));

    // El video reciente se vuelve a leer 3 h despues con las mismas cifras: aun no toca capturar.
    $json[0]['fetched_at'] = $hace(7);
    file_put_contents($directorio . '/videos_info.json', json_encode($json));
    $r = YtModelo::importar();
    afirmar('Dentro de la ventana, sin cambios y antes de 6 h no se captura', $r['capturas'] === 0, (string)$r['capturas']);

    // Lectura 7 h despues del primer momento (>= 6 h): el reciente se captura aunque no cambie; el viejo no.
    $json[0]['fetched_at'] = $hace(3);
    $json[1]['fetched_at'] = $hace(3);
    file_put_contents($directorio . '/videos_info.json', json_encode($json));
    $r = YtModelo::importar();
    afirmar('Dentro de la ventana y pasadas 6 h se captura aunque no cambie', $r['capturas'] === 1, (string)$r['capturas']);

    // Cambian las vistas del video viejo: se captura aunque este fuera de la ventana.
    $json[1]['views'] = 530;
    $json[1]['fetched_at'] = $hace(2);
    $json[0]['fetched_at'] = $hace(2);
    file_put_contents($directorio . '/videos_info.json', json_encode($json));
    $r = YtModelo::importar();
    afirmar('Fuera de la ventana solo se captura si algo cambio', $r['capturas'] === 1, (string)$r['capturas']);

    $serie = YtHistorial::serie('TESTVIDEO02');
    afirmar('La serie guarda el cambio en orden', count($serie) === 2 && (int)$serie[1]['vistas'] === 530, json_encode($serie));

    $todos = YtModelo::todos();
    $mios = array_values(array_filter($todos, fn($x) => str_starts_with($x['id'], 'TESTVIDEO')));
    afirmar('Lee los videos normalizados', count($mios) === 2);

    $seg = YtHistorial::seguimiento($todos, 30);
    $miSeg = array_values(array_filter($seg, fn($s) => $s['video']['id'] === 'TESTVIDEO01'));
    afirmar('El seguimiento incluye solo videos de los ultimos 30 dias', count($miSeg) === 1 && !array_filter($seg, fn($s) => $s['video']['id'] === 'TESTVIDEO02'));
    afirmar('El seguimiento cuenta las capturas del video', $miSeg && $miSeg[0]['capturas'] === 2, $miSeg ? (string)$miSeg[0]['capturas'] : 'sin');
    afirmar('El seguimiento calcula vistas ganadas', $miSeg && $miSeg[0]['vistas_ganadas'] === 0);
    afirmar('El resumen del historial cuenta capturas', YtHistorial::resumen()['capturas'] >= 5);

    // Cambia el video reciente y se ve crecer.
    $json[0]['views'] = 160;
    $json[0]['fetched_at'] = $hace(0);
    file_put_contents($directorio . '/videos_info.json', json_encode($json));
    YtModelo::importar();
    $seg = YtHistorial::seguimiento(YtModelo::todos(), 30);
    $miSeg = array_values(array_filter($seg, fn($s) => $s['video']['id'] === 'TESTVIDEO01'));
    afirmar('Mide cuanto crecio un video entre su primera y su ultima captura', $miSeg && $miSeg[0]['vistas_ganadas'] === 60 && $miSeg[0]['ritmo_dia'] > 0, json_encode($miSeg ? [$miSeg[0]['vistas_ganadas'], $miSeg[0]['ritmo_dia']] : []));

    // El actualizador no se queda colgado: un intento sin latido se da por cancelado.
    $pdo->exec("INSERT INTO yt_actualizaciones (inicio, estado, etapa, latido) VALUES (NOW(), 'ejecutando', 'capturando', NOW())");
    afirmar('No permite dos actualizaciones a la vez', YtActualizador::iniciar(null)['exito'] === false);
    afirmar('No lanza una automatica mientras hay una en curso', YtActualizador::autoDebida() === false);
    $pdo->exec("UPDATE yt_actualizaciones SET latido = NOW() - INTERVAL 5 HOUR WHERE estado = 'ejecutando'");
    afirmar('Una actualizacion sin latido se da por cancelada', YtActualizador::estado()['estado'] === 'error');
    afirmar('Tras un error reciente no insiste enseguida', YtActualizador::autoDebida() === false);
    $pdo->exec("UPDATE yt_actualizaciones SET fin = NOW() - INTERVAL 3 HOUR WHERE estado = 'error'");
    $pdo->exec("UPDATE yt_actualizaciones SET fin = NOW() - INTERVAL 20 HOUR WHERE estado IN ('completado', 'parcial')");
    $pdo->exec("INSERT INTO yt_actualizaciones (inicio, fin, estado, latido) VALUES (NOW() - INTERVAL 20 HOUR, NOW() - INTERVAL 20 HOUR, 'completado', NOW())");
    afirmar('Pasadas auto_horas desde la ultima actualizacion toca lanzar otra', YtActualizador::autoDebida() === true);
    $pdo->exec("UPDATE yt_actualizaciones SET fin = NOW() - INTERVAL 2 HOUR WHERE estado = 'completado'");
    afirmar('Si la ultima fue reciente, no toca', YtActualizador::autoDebida() === false);
    $pdo->exec("UPDATE yt_actualizaciones SET estado = 'parcial', fin = NOW() - INTERVAL 3 HOUR WHERE estado = 'completado'");
    afirmar('Si la ultima quedo parcial se reintenta pasadas 2 h (no 12)', YtActualizador::autoDebida() === true);
    $pdo->exec("UPDATE yt_actualizaciones SET fin = NOW() - INTERVAL 1 HOUR WHERE estado = 'parcial'");
    afirmar('Pero no antes de esas 2 h', YtActualizador::autoDebida() === false);

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    afirmar('Las pruebas de base de datos no deben lanzar excepciones', false, $e->getMessage());
}

// ---------------------------------------------------------------------------
echo "\n[Analisis]\n";
$filas = [];
$n = 0;
for ($i = 0; $i < 40; $i++) {
    $tipo = $i % 4 === 0 ? 'short' : 'video';
    $dur = $tipo === 'short' ? 45 : 600 + $i * 30;
    $filas[] = filaYt(itemYt(sprintf('ANALISIS%03d', $i), 50 + $i * 3, $i % 5, date('Y-m-d H:i:s', strtotime('2026-11-20 06:00:00') - $i * 86400 - ($i % 3) * 3600 * 8), '2026-12-02 10:00:00', true, $tipo, $dur));
}
$filas[] = filaYt(itemYt('ANALISIS999', 90000, 800, '2026-05-02 12:00:00', '2026-12-02 10:00:00')); // one-hit
$videos = array_map(fn($f) => YtModelo::normalizar($f + ['actualizado_en' => '']), $filas);

$r = YtAnalisis::resumen($videos, ['ignorar_excepciones' => true, 'umbral' => 20]);
afirmar('El resumen se calcula', !empty($r['hay_datos']) && $r['total'] === 40, (string)($r['total'] ?? 0));
afirmar('El filtro one-hit saca el video excepcional', $r['total_canal'] === 41 && $r['excepciones']['cantidad'] === 1);
$conEx = YtAnalisis::resumen($videos, ['ignorar_excepciones' => false, 'umbral' => 20]);
afirmar('Sin el filtro entran todos', $conEx['total'] === 41);
afirmar('Reparte por formato (videos y shorts)', count($r['formatos']) === 2 && $r['formatos'][1]['clave'] === 'short' && $r['formatos'][1]['videos'] === 10, json_encode(array_column($r['formatos'], 'videos', 'clave')));
afirmar('Las duraciones usan rangos de YouTube', $r['duraciones'][0]['clave'] === 'short' && $r['duraciones'][0]['videos'] === 10);
afirmar('Calcula la distribucion de vistas con rangos propios', array_sum(array_column($r['distribucion_vistas'], 'videos')) === 40);
afirmar('Los hallazgos incluyen el formato que mejor rinde', in_array('Formato que mejor rinde', array_column($r['hallazgos'], 'titulo'), true));
afirmar('Calcula el ritmo de vistas por dia', count($r['ritmo']['mejores']) > 0 && $r['ritmo']['mejores'][0]['vistas_dia'] >= $r['ritmo']['mejores'][1]['vistas_dia']);
afirmar('Detecta la optimizacion (subtitulos)', $r['optimizacion'][0]['clave'] === 'subtitulos' && abs($r['optimizacion'][0]['porcentaje'] - 1.0) < 1e-9);
afirmar('Detecta publicaciones extraordinarias por IQR', !empty($r['extraordinarias']['hay_datos']));
$ex = YtAnalisis::explorar($videos, ['formato' => 'short', 'excepciones' => 'todos', 'umbral' => 20, 'por_pagina' => 10]);
afirmar('El explorador filtra por formato', $ex['total'] === 10);
$ex = YtAnalisis::explorar($videos, ['q' => 'ANALISIS999', 'excepciones' => 'solo', 'umbral' => 20]);
afirmar('El explorador encuentra por titulo y marca excepciones', $ex['total'] === 1 && $ex['items'][0]['excepcion'] === true);
afirmar('Sin videos devuelve un resumen vacio', empty(YtAnalisis::resumen([])['hay_datos']));

// ---------------------------------------------------------------------------
echo "\n[Recolector: seguimiento de los ultimos dias]\n";
$codigo = (string)file_get_contents(RAIZ . '/recursos/youtube/scrap.php');
afirmar('scrap.php define el seguimiento por dias', preg_match('/function refrescables.*?\R}\R/s', $codigo, $m) === 1);
if (!empty($m[0])) {
    eval($m[0]);
    $ts = time();
    $info = [
        'RECIENTE0001' => ['detalle_completo' => true, 'published_at_ts' => $ts - 5 * 86400, 'fetched_at' => date('c', $ts - 3600)],
        'VIEJOFRESCO1' => ['detalle_completo' => true, 'published_at_ts' => $ts - 300 * 86400, 'fetched_at' => date('c', $ts - 86400)],
        'VIEJOVENCID1' => ['detalle_completo' => true, 'published_at_ts' => $ts - 300 * 86400, 'fetched_at' => date('c', $ts - 9 * 86400)],
        'SINDETALLE01' => ['detalle_completo' => false, 'published_at_ts' => null, 'fetched_at' => date('c', $ts)],
    ];
    $res = refrescables(array_keys($info), $info, 30, 7);
    afirmar('Los videos de los ultimos 30 dias siempre se vuelven a leer', $res['recientes'] === ['RECIENTE0001']);
    afirmar('Los antiguos solo si sus datos tienen mas de 7 dias', $res['viejos'] === ['VIEJOVENCID1']);
    afirmar('Con viejos en 0 no se relee ningun antiguo ya cerrado', refrescables(array_keys($info), $info, 30, 0)['viejos'] === []);
    $sinCierre = ['SINCIERRE001' => ['detalle_completo' => true, 'published_at_ts' => $ts - 45 * 86400, 'fetched_at' => date('c', $ts - 40 * 86400)],
        'BORRADO00001' => ['detalle_completo' => true, 'published_at_ts' => $ts - 45 * 86400, 'fetched_at' => date('c', $ts - 40 * 86400), 'cierre_fallos' => 5]];
    $c = refrescables(array_keys($info + $sinCierre), $info + $sinCierre, 30, 0)['cierre'];
    afirmar('Vuelve a leer lo que cumplio el mes sin lectura, y solo eso', $c === ['SINCIERRE001'], json_encode($c));
    afirmar('Los incompletos van por el camino de pendientes, no del seguimiento', !in_array('SINDETALLE01', array_merge($res['recientes'], $res['viejos']), true));
}
afirmar('--actualizar ya no reinicia el avance de las pestañas', !str_contains($codigo, "\$state['tabs'][\$t] = ['cursor' => '', 'completa' => false, 'estancada' => false]);\n        \$maxPag"));

// ---------------------------------------------------------------------------
echo "\n[Actualizador con un recolector de mentira]\n";
$dirFalso = sys_get_temp_dir() . '/ytfalso_' . bin2hex(random_bytes(4));
mkdir($dirFalso);
file_put_contents($dirFalso . '/scrap.php', '<?php $a = $argv; file_put_contents("args.txt", implode(" ", array_slice($a, 1)));'
    . ' $d = json_decode(file_get_contents("videos_info.json"), true) ?: [];'
    . ' $d[] = ' . var_export(itemYt('FALSOVIDEO1', 10, 1, '2026-11-25 10:00:00', date('c')), true) . ';'
    . ' file_put_contents("videos_info.json", json_encode($d)); exit(0);');
file_put_contents($dirFalso . '/videos_info.json', json_encode([itemYt('FALSOVIDEO0', 5, 0, '2026-11-24 10:00:00', date('c'))]));
file_put_contents($dirFalso . '/canal.json', json_encode(['channel_id' => 'UCFALSO0000000000000000', 'title' => 'Falso']));

YtActualizador::$script = $dirFalso . '/scrap.php';
YtActualizador::$registro = $dirFalso . '/log.txt';
YtModelo::$carpeta = $dirFalso;

$pdo->beginTransaction();
try {
    $pdo->exec("INSERT INTO yt_actualizaciones (inicio, estado, etapa, latido) VALUES (NOW(), 'ejecutando', 'iniciando', NOW())");
    $id = (int)$pdo->lastInsertId();
    $captura = YtActualizador::capturar($id);
    afirmar('Captura con el programa de captura', $captura['exito'] && !$captura['parcial'], json_encode($captura));
    $args = (string)file_get_contents($dirFalso . '/args.txt');
    afirmar('Lo lanza en modo --actualizar con la ventana de seguimiento', str_contains($args, '--actualizar') && str_contains($args, '--dias=30') && str_contains($args, '--viejos=0'), $args);
    afirmar('Pasa el canal configurado', str_contains($args, '--canal=@televisionuniversitarialap6757'), $args);

    $r = YtActualizador::ejecutar($id);
    afirmar('El flujo completo captura y guarda en la base', $r['estado'] === 'completado', json_encode($r));
    afirmar('Los videos capturados quedan en la tabla', (int)$pdo->query("SELECT COUNT(*) FROM yt_videos WHERE video_id IN ('FALSOVIDEO0','FALSOVIDEO1')")->fetchColumn() === 2);

    // Un recolector que deja menos videos que antes nunca pisa los datos buenos.
    $conteoBueno = count(json_decode((string)file_get_contents($dirFalso . '/videos_info.json'), true));
    file_put_contents($dirFalso . '/scrap.php', '<?php file_put_contents("videos_info.json", "[]"); exit(0);');
    $malo = YtActualizador::capturar($id);
    afirmar('Si el archivo queda con menos videos, se restaura el respaldo', !$malo['exito'] && count(json_decode((string)file_get_contents($dirFalso . '/videos_info.json'), true)) === $conteoBueno, json_encode($malo));

    file_put_contents($dirFalso . '/scrap.php', '<?php exit(3);');
    $parcial = YtActualizador::capturar($id);
    afirmar('El codigo 3 (quedan videos por leer) se informa como parcial', $parcial['exito'] && $parcial['parcial'], json_encode($parcial));

    file_put_contents($dirFalso . '/scrap.php', '<?php exit(4);');
    $frenado = YtActualizador::capturar($id);
    afirmar('El codigo 4 (YouTube freno las lecturas) es parcial y no un error', $frenado['exito'] && $frenado['parcial'] && !empty($frenado['bloqueado']), json_encode($frenado));

    file_put_contents($dirFalso . '/scrap.php', '<?php exit(5);');
    $lleno = YtActualizador::capturar($id);
    afirmar('El codigo 5 (disco lleno) avisa con un mensaje claro', !$lleno['exito'] && str_contains($lleno['mensaje'], 'disco'), json_encode($lleno));

    // Un corte que no agrega videos pero si lee detalles conserva el avance (antes se restauraba el respaldo y se perdia).
    file_put_contents($dirFalso . '/scrap.php', '<?php $d = json_decode(file_get_contents("videos_info.json"), true);'
        . ' $d[1]["detalle_completo"] = true; $d[1]["views"] = 99; file_put_contents("videos_info.json", json_encode($d)); exit(1);');
    file_put_contents($dirFalso . '/videos_info.json', json_encode([
        ['video_id' => 'LEIDOUNO001', 'detalle_completo' => true], ['video_id' => 'POR_LEER001', 'detalle_completo' => false, 'views' => 5],
    ]));
    $corte = YtActualizador::capturar($id);
    afirmar('Un corte que leyo detalles sin sumar videos conserva el avance', $corte['exito'] && $corte['parcial'], json_encode($corte));
    afirmar('Y no restaura el respaldo viejo', (json_decode((string)file_get_contents($dirFalso . '/videos_info.json'), true)[1]['detalle_completo'] ?? false) === true);

    file_put_contents($dirFalso . '/scrap.php', '<?php exit(2);');
    $bloqueo = YtActualizador::capturar($id);
    afirmar('El codigo 2 (canal no encontrado) es un error', !$bloqueo['exito'], json_encode($bloqueo));

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    afirmar('El actualizador no debe lanzar excepciones', false, $e->getMessage());
}

foreach ([$directorio, $dirFalso] as $dir) {
    foreach (glob($dir . '/cache/*') ?: [] as $archivo) {
        @unlink($archivo);
    }
    @rmdir($dir . '/cache');
    foreach (glob($dir . '/*') ?: [] as $archivo) {
        @unlink($archivo);
    }
    @rmdir($dir);
}

echo "\n============================================================\n";
echo " RESUMEN: $pasadas PASADAS, $falladas FALLADAS\n";
echo "============================================================\n";

exit($falladas > 0 ? 1 : 0);
