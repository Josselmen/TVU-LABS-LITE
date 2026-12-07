<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'Rendimiento';
$subtitulo = 'Qué formatos y publicaciones generan más respuesta';
require __DIR__ . '/_cabecera.php';

if (!$hayDatos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>Todavía no hay datos para analizar.</p></div></div>
<?php return; endif;

$ext = $resumen['extraordinarias'];
$colInteracciones = ['Interacciones' => fn($v) => $entero($v['vistas']), 'Frente a la mediana' => fn($v) => $v['veces_mediana'] !== null ? $decimal($v['veces_mediana'], 1) . '×' : '—'];
$grupos = function (array $lista, string $titulo, string $primera) use ($entero, $compacto, $porcentaje, $decimal) {
    ?>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo"><?php echo e($titulo); ?></h3></div>
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th><?php echo e($primera); ?></th><th>Publicaciones</th><th>Mediana</th><th>Promedio</th><th>Conversación</th></tr></thead>
                    <tbody>
                    <?php foreach ($lista as $g): if ($g['videos'] === 0) { continue; } ?>
                        <tr>
                            <td><strong><?php echo e($g['nombre'] ?? $g['etiqueta']); ?></strong></td>
                            <td><?php echo $entero($g['videos']); ?><?php if (!$g['confiable']): ?> <span class="badge badge-info">poca muestra</span><?php endif; ?></td>
                            <td><?php echo $compacto($g['mediana']); ?></td>
                            <td><?php echo $decimal($g['promedio'], 1); ?></td>
                            <td><?php echo $porcentaje($g['engagement']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
};
?>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Por formato y duración</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $grupos($resumen['formatos'], 'Fotos, videos, reels, enlaces y texto', 'Formato'); ?>
        <?php if (array_sum(array_column($resumen['duraciones'], 'videos')) > 0) { $grupos($resumen['duraciones'], 'Videos y reels por duración', 'Duración'); } ?>
    </div>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Los que lideran cada métrica</h2>
    <div class="tk-records">
        <?php foreach ($resumen['records'] as $rec): $v = $rec['video']; ?>
        <article class="tk-record">
            <span class="tk-record-titulo"><?php echo e($rec['titulo']); ?></span>
            <strong class="tk-record-valor"><?php echo $entero($rec['valor']); ?></strong>
            <?php $publicacion($v, 70); ?>
            <span class="tk-secundario"><?php echo $fecha($v['fecha']); ?> · <?php echo $entero($v['vistas']); ?> interacciones</span>
        </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Ranking de publicaciones</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $tablaFb($resumen['top_vistas'], 'Más interacciones', $colInteracciones); ?>
        <?php $tablaFb($resumen['top_conversacion'], 'Más conversación (desde ' . FbAnalisis::MINIMO_CONVERSACION . ' interacciones)', ['Conversación' => fn($v) => $porcentaje($v['engagement']), 'Interacciones' => fn($v) => $entero($v['vistas'])]); ?>
        <?php $tablaFb($resumen['top_compartidos'], 'Más compartidas', ['Compartidos' => fn($v) => $entero($v['compartidos'])]); ?>
        <?php $tablaFb($resumen['top_comentarios'], 'Más comentadas', ['Comentarios' => fn($v) => $entero($v['comentarios'])]); ?>
        <?php $tablaFb($resumen['rendimiento']['peores_vistas'], 'Menos interacciones', $colInteracciones, 'Solo publicaciones con más de ' . $resumen['rendimiento']['dias_ranking'] . ' días.'); ?>
        <?php $tablaFb($resumen['ritmo'], 'Mejor ritmo (interacciones por día)', ['Por día' => fn($v) => $decimal($v['por_dia'], 1), 'Total' => fn($v) => $entero($v['vistas'])]); ?>
    </div>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Publicaciones extraordinarias</h2>
    <?php if (empty($ext['grupos'])): ?>
        <div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio">No hay suficientes publicaciones para calcular lo que es habitual.</div></div>
    <?php else: foreach ($ext['grupos'] as $g): ?>
        <?php $tablaFb(array_map(fn($it) => $it['video'], $g['resultado']['lista']), $g['titulo'] . ' (' . $g['resultado']['total'] . ')',
            ['Interacciones' => fn($v) => $entero($v['vistas'])], $g['detalle'] . ' Límite: ' . $entero($g['limite']) . '.'); ?>
    <?php endforeach; endif; ?>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Cómo se reparten las interacciones</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo">
            <div class="tk-lienzo">
                <canvas data-grafico="<?php echo $grafico([
                    'tipo' => 'barra',
                    'etiquetas' => array_column($resumen['distribucion_vistas'], 'etiqueta'),
                    'series' => [['nombre' => 'Publicaciones', 'datos' => array_column($resumen['distribucion_vistas'], 'videos'), 'color' => 'azul']],
                ]); ?>" role="img" aria-label="Publicaciones por rango de interacciones"></canvas>
            </div>
        </div>
    </div>
</section>
