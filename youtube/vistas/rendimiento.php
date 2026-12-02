<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'Rendimiento';
$subtitulo = 'Qué formatos, duraciones y videos funcionan mejor, y cuáles se salen de lo habitual';
require __DIR__ . '/_cabecera.php';

if (!$hayDatos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>Todavía no hay datos para analizar.</p></div></div>
<?php return; endif;

$r = $resumen['rendimiento'];
$p = $r['promedios'];
$t = $resumen['totales'];
$ext = $resumen['extraordinarias'];
$ritmo = $resumen['ritmo']['mejores'];

/** Fila de una tabla de grupos (formato o duración). */
$filaGrupo = function (array $g, string $nombre, string $sub = '') use ($entero, $compacto, $porcentaje, $decimal) {
    ?>
    <tr>
        <td><strong><?php echo e($nombre); ?></strong><?php if ($sub !== ''): ?><br><span class="tk-secundario"><?php echo e($sub); ?></span><?php endif; ?></td>
        <td><?php echo $entero($g['videos']); ?><?php if (empty($g['confiable'])): ?> <span class="badge badge-info" title="Menos de <?php echo Analisis::MINIMO_MUESTRA; ?> videos: no se compara">poca muestra</span><?php endif; ?></td>
        <td><?php echo $compacto($g['mediana']); ?></td>
        <td><?php echo $compacto($g['promedio']); ?></td>
        <td><?php echo $porcentaje($g['engagement']); ?></td>
        <td><?php echo $decimal($g['videos'] > 0 ? $g['likes'] / $g['videos'] : null, 1); ?></td>
    </tr>
    <?php
};

$miniatura = function (array $v, int $largo) {
    ?>
    <div class="tk-video">
        <img class="tk-miniatura" src="<?php echo e($v['portada']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
        <a href="<?php echo e($v['url']); ?>" target="_blank" rel="noopener" class="tk-video-texto"><?php echo e(mb_substr($v['descripcion'] !== '' ? $v['descripcion'] : 'Sin título', 0, $largo)); ?></a>
    </div>
    <?php
};
?>

<section class="tk-seccion" aria-labelledby="rd-promedios">
    <h2 class="tk-seccion-titulo" id="rd-promedios">Lo típico de un video</h2>
    <div class="tk-kpis">
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Vistas promedio</span>
            <strong class="tk-kpi-valor"><?php echo $compacto($p['vistas']); ?></strong>
            <span class="tk-kpi-detalle">Mediana <?php echo $compacto($t['vistas_mediana']); ?></span>
        </article>
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Me gusta por video</span>
            <strong class="tk-kpi-valor"><?php echo $decimal($p['likes'], 1); ?></strong>
            <span class="tk-kpi-detalle">Promedio</span>
        </article>
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Interacción</span>
            <strong class="tk-kpi-valor"><?php echo $porcentaje($t['engagement'], 2); ?></strong>
            <span class="tk-kpi-detalle">Me gusta sobre vistas</span>
        </article>
    </div>
</section>

<section class="tk-seccion" aria-labelledby="rd-formato">
    <h2 class="tk-seccion-titulo" id="rd-formato">Por formato y por duración</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Videos, Shorts y directos</h3></div>
            <div class="tarjeta-cuerpo p-0">
                <div class="tabla-responsiva">
                    <table class="tabla">
                        <thead><tr><th>Formato</th><th>Videos</th><th>Mediana</th><th>Promedio</th><th>Interacción</th><th>Me gusta prom.</th></tr></thead>
                        <tbody>
                        <?php foreach ($resumen['formatos'] as $f) { $filaGrupo($f, $f['nombre'], $porcentaje($f['porcentaje'], 0) . ' del canal'); } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Mediana de vistas por duración</h3></div>
            <div class="tarjeta-cuerpo">
                <div class="tk-lienzo">
                    <canvas data-grafico="<?php echo $grafico([
                        'tipo' => 'barra',
                        'etiquetas' => array_map(fn($d) => $d['etiqueta'] . ' (' . $d['videos'] . ')', $resumen['duraciones']),
                        'series' => [['nombre' => 'Mediana de vistas', 'datos' => array_map(fn($d) => (int)$d['mediana'], $resumen['duraciones']), 'color' => 'rojo']],
                    ]); ?>" role="img" aria-label="Mediana de vistas por rango de duración"></canvas>
                </div>
                <p class="tk-nota">Entre paréntesis, la cantidad de videos de cada rango.</p>
            </div>
        </div>
    </div>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Detalle por duración</h3></div>
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th>Duración</th><th>Videos</th><th>Mediana</th><th>Promedio</th><th>Interacción</th><th>Me gusta prom.</th></tr></thead>
                    <tbody>
                    <?php foreach ($resumen['duraciones'] as $d) { if ($d['videos'] > 0) { $filaGrupo($d, $d['etiqueta']); } } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<section class="tk-seccion" aria-labelledby="rd-records">
    <h2 class="tk-seccion-titulo" id="rd-records">Los que lideran cada métrica</h2>
    <div class="tk-records">
        <?php foreach ($r['records'] as $rec): $v = $rec['video']; if (!in_array($rec['clave'], ['vistas', 'engagement', 'likes', 'comentarios'], true)) { continue; } ?>
        <article class="tk-record">
            <span class="tk-record-titulo"><?php echo e($rec['titulo']); ?></span>
            <strong class="tk-record-valor"><?php echo $valorFormato($rec['valor'], $rec['formato']); ?></strong>
            <a href="<?php echo e($v['url']); ?>" target="_blank" rel="noopener" class="tk-record-video"><?php echo e(mb_substr($v['descripcion'] !== '' ? $v['descripcion'] : 'Sin título', 0, 80)); ?></a>
            <span class="tk-secundario"><?php echo $fecha($v['fecha']); ?> · <?php echo $compacto($v['vistas']); ?> vistas · <?php echo $porcentaje($v['engagement']); ?> de interacción</span>
        </article>
        <?php endforeach; ?>
    </div>
    <p class="tk-nota">No confundas alcance con respuesta: un video con pocas vistas puede tener proporcionalmente más interacción que uno muy visto. «Mayor interacción» exige al menos <?php echo Rendimiento::VISTAS_MINIMAS_INTERACCION; ?> vistas.</p>
</section>

<section class="tk-seccion" aria-labelledby="rd-ranking">
    <h2 class="tk-seccion-titulo" id="rd-ranking">Ranking de publicaciones</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $tablaVideos($resumen['top_vistas'], 'Mejores: los 10 más vistos'); ?>
        <?php $tablaVideos($resumen['top_engagement'], 'Mejores: mayor interacción (desde 1.000 vistas)', 'engagement'); ?>
    </div>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $tablaVideos($r['peores_vistas'], 'Peores: los 10 menos vistos', 'mediana', 'Solo videos con más de ' . $r['dias_ranking'] . ' días, para no penalizar a los que aún están sumando vistas.'); ?>
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Mejor ritmo: vistas por día desde la publicación</h3></div>
            <div class="tarjeta-cuerpo p-0">
                <?php if (!$ritmo): ?>
                    <p class="tk-vacio">Aún no hay videos con más de <?php echo YtAnalisis::DIAS_RITMO; ?> días.</p>
                <?php else: ?>
                <div class="tabla-responsiva">
                    <table class="tabla tk-tabla-videos">
                        <thead><tr><th>Video</th><th>Edad</th><th>Vistas</th><th>Vistas / día</th></tr></thead>
                        <tbody>
                        <?php foreach ($ritmo as $v): ?>
                            <tr>
                                <td><?php $miniatura($v, 80); ?></td>
                                <td><?php echo $v['dias'] >= 365 ? $decimal($v['dias'] / 365, 1) . ' años' : $entero(round($v['dias'])) . ' d'; ?></td>
                                <td><?php echo $compacto($v['vistas']); ?></td>
                                <td><strong><?php echo $decimal($v['vistas_dia'], 1); ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <p class="tk-nota tk-nota-tabla">Compara videos de edades distintas con la misma vara. Un video muy viejo con muchas vistas puede tener un ritmo bajo.</p>
            </div>
        </div>
    </div>
</section>

<section class="tk-seccion" aria-labelledby="rd-extra">
    <h2 class="tk-seccion-titulo" id="rd-extra">Publicaciones extraordinarias</h2>
    <p class="tk-nota tk-nota-superior">
        Se detectan con el método del rango intercuartílico (IQR) sobre <strong>todos</strong> los videos del canal, sin importar el filtro de excepciones.
        Solo se comparan los <?php echo $entero($ext['maduros']); ?> videos con más de <?php echo $ext['horas_maduracion'] ?? Rendimiento::HORAS_MADURACION; ?> horas;
        <?php echo $entero($ext['en_maduracion']); ?> más reciente<?php echo $ext['en_maduracion'] === 1 ? '' : 's'; ?> todavía <?php echo $ext['en_maduracion'] === 1 ? 'está sumando' : 'están sumando'; ?> vistas.
    </p>
    <?php if (empty($ext['grupos'])): ?>
        <div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio">No hay suficientes videos para calcular lo que es habitual en el canal.</div></div>
    <?php else: ?>
    <div class="tk-rejilla tk-rejilla-2">
        <?php foreach ($ext['grupos'] as $clave => $g): if ($clave === 'compartidos') { continue; } $res = $g['resultado']; ?>
        <div class="tarjeta">
            <div class="tarjeta-cabecera">
                <h3 class="tarjeta-titulo"><?php echo e($g['titulo']); ?></h3>
                <span class="badge badge-alerta"><?php echo $entero($res['total']); ?> video<?php echo $res['total'] === 1 ? '' : 's'; ?></span>
            </div>
            <div class="tarjeta-cuerpo p-0">
                <p class="tk-nota tk-nota-tabla"><?php echo e($g['detalle']); ?> Límite: <strong><?php echo $valorFormato($g['limite'], $g['formato']); ?></strong>.</p>
                <?php if (!$res['lista']): ?>
                    <p class="tk-vacio">Ningún video supera el límite.</p>
                <?php else: ?>
                <div class="tabla-responsiva">
                    <table class="tabla tk-tabla-videos">
                        <thead><tr><th>Video</th><th><?php echo e($g['columna']); ?></th><th>Vistas</th></tr></thead>
                        <tbody>
                        <?php foreach ($res['lista'] as $it): $v = $it['video']; ?>
                            <tr>
                                <td><?php $miniatura($v, 70); ?></td>
                                <td><strong><?php echo $valorFormato($it['valor'], $g['formato']); ?></strong></td>
                                <td><?php echo $compacto($v['vistas']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <p class="tk-nota">Un video extraordinario indica un rendimiento superior al habitual del canal; no explica por qué ocurrió.</p>
    <?php endif; ?>
</section>

<section class="tk-seccion" aria-labelledby="rd-distribucion">
    <h2 class="tk-seccion-titulo" id="rd-distribucion">Cómo se reparten las vistas</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo">
            <div class="tk-lienzo">
                <canvas data-grafico="<?php echo $grafico([
                    'tipo' => 'barra',
                    'etiquetas' => array_column($resumen['distribucion_vistas'], 'etiqueta'),
                    'series' => [['nombre' => 'Videos', 'datos' => array_column($resumen['distribucion_vistas'], 'videos'), 'color' => 'rojo']],
                ]); ?>" role="img" aria-label="Cantidad de videos por rango de vistas"></canvas>
            </div>
        </div>
    </div>
</section>
