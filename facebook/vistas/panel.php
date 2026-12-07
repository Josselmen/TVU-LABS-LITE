<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'Facebook' . (!empty($pagina_fb['nombre']) ? ' · ' . $pagina_fb['nombre'] : '');
$subtitulo = $hayDatos
    ? $entero($resumen['total']) . ' publicaciones analizadas entre el ' . $fecha($resumen['totales']['primer_video']) . ' y el ' . $fecha($resumen['totales']['ultimo_video'])
    : 'Panel de rendimiento de la página';
require __DIR__ . '/_cabecera.php';

if (!$hayDatos): ?>
<div class="tarjeta">
    <div class="tarjeta-cuerpo">
        <h2>Todavía no hay publicaciones de Facebook</h2>
        <p>Hay dos formas de traer los datos:</p>
        <ol>
            <li><strong>Importar CSV (recomendado, vía oficial):</strong> en Meta Business Suite, en las estadísticas de contenido, exporta las publicaciones a CSV y súbelo con el botón <strong>Importar CSV</strong>.</li>
            <li><strong>Recolector automático:</strong> indica la página en <code>configuracion.php</code> y deja las cookies de una sesión en <code>recursos/facebook/cookies_fb.txt</code>; luego pulsa <strong>Actualizar datos</strong>. Baja poco a poco por la página con un navegador automatizado y puede tardar unos 25 minutos. Automatizar una cuenta va contra las condiciones de Facebook y puede hacer que la restrinjan.</li>
        </ol>
        <?php if ($falta_configurar !== ''): ?><p class="tk-nota">Estado del recolector: <?php echo e($falta_configurar); ?></p><?php endif; ?>
    </div>
</div>
<?php return; endif;

$t = $resumen['totales'];
$c = $resumen['comparativa'];
$ex = $resumen['excepciones'];
$conversacion = $t['vistas'] > 0 ? ($t['comentarios'] + $t['compartidos']) / $t['vistas'] : null;
?>

<?php if ($resumen['ignorando_excepciones']): ?>
<p class="tk-nota tk-nota-modo">
    Cifras calculadas con <?php echo $entero($resumen['total']); ?> de <?php echo $entero($resumen['total_canal']); ?> publicaciones: se excluyen las excepciones, que siguen visibles más abajo.
</p>
<?php endif; ?>

<section class="tk-kpis" aria-label="Indicadores generales">
    <article class="tk-kpi tk-kpi-principal">
        <span class="tk-kpi-etiqueta">Interacciones totales</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['vistas']); ?></strong>
        <span class="tk-kpi-detalle">Reacciones + comentarios + compartidos</span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Publicaciones</span>
        <strong class="tk-kpi-valor"><?php echo $entero($t['videos']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo e(implode(' · ', array_map(fn($f) => $f['videos'] . ' ' . mb_strtolower($f['nombre']), $resumen['formatos']))); ?></span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Reacciones</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['likes']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $entero($t['likes']); ?></span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Comentarios</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['comentarios']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $entero($t['comentarios']); ?></span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Compartidos</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['compartidos']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $entero($t['compartidos']); ?></span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Conversación</span>
        <strong class="tk-kpi-valor"><?php echo $porcentaje($conversacion); ?></strong>
        <span class="tk-kpi-detalle">Comentarios y compartidos sobre el total</span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Por publicación</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['vistas_mediana']); ?></strong>
        <span class="tk-kpi-detalle">Mediana · promedio <?php echo $decimal($t['vistas_promedio'], 1); ?></span>
    </article>
    <?php if ($resumen['alcance']): ?>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Alcance mediano</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($resumen['alcance']['mediana']); ?></strong>
        <span class="tk-kpi-detalle">En <?php echo $entero($resumen['alcance']['publicaciones']); ?> publicaciones con dato</span>
    </article>
    <?php endif; ?>
</section>

<?php if ($resumen['hallazgos']): ?>
<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Hallazgos principales</h2>
    <div class="tk-hallazgos">
        <?php foreach ($resumen['hallazgos'] as $h): ?>
        <article class="tk-hallazgo">
            <span class="tk-hallazgo-titulo"><?php echo e($h['titulo']); ?></span>
            <strong class="tk-hallazgo-valor"><?php echo e($h['valor']); ?></strong>
            <span class="tk-hallazgo-detalle"><?php echo e($h['detalle']); ?></span>
        </article>
        <?php endforeach; ?>
    </div>
    <p class="tk-nota">Patrones históricos con al menos <?php echo Analisis::MINIMO_MUESTRA; ?> publicaciones. Indican qué rindió mejor, no la causa.</p>
</section>
<?php endif; ?>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Evolución de la página</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta tk-ancho">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Interacciones y publicaciones por mes</h3></div>
            <div class="tarjeta-cuerpo">
                <div class="tk-lienzo tk-lienzo-alto">
                    <canvas data-grafico="<?php echo $grafico([
                        'tipo' => 'mixto',
                        'etiquetas' => array_map(fn($m) => $etiquetaMes($m['mes']), $resumen['mensual']),
                        'series' => [
                            ['nombre' => 'Interacciones', 'tipo' => 'bar', 'datos' => array_map(fn($m) => (int)$m['vistas'], $resumen['mensual']), 'color' => 'celeste', 'eje' => 'y'],
                            ['nombre' => 'Publicaciones', 'tipo' => 'line', 'datos' => array_map(fn($m) => $m['videos'], $resumen['mensual']), 'color' => 'rojo', 'eje' => 'y1'],
                        ],
                    ]); ?>" role="img" aria-label="Interacciones y publicaciones por mes"></canvas>
                </div>
            </div>
        </div>
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Últimos 30 días</h3></div>
            <div class="tarjeta-cuerpo">
                <dl class="tk-datos">
                    <div><dt>Publicaciones</dt><dd><?php echo $c['actual']['videos']; ?> <span class="tk-secundario">(antes <?php echo $c['anterior']['videos']; ?>)</span></dd></div>
                    <div><dt>Interacciones</dt><dd><?php echo $compacto($c['actual']['vistas']); ?> <span class="tk-secundario">(antes <?php echo $compacto($c['anterior']['vistas']); ?>)</span></dd></div>
                    <div><dt>Mediana</dt><dd><?php echo $compacto($c['actual']['mediana']); ?> <span class="tk-secundario">(antes <?php echo $compacto($c['anterior']['mediana']); ?>)</span></dd></div>
                </dl>
            </div>
        </div>
        <?php if ($resumen['desglose']): ?>
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Tipos de reacción</h3></div>
            <div class="tarjeta-cuerpo">
                <dl class="tk-datos">
                    <?php foreach (array_slice($resumen['desglose'], 0, 7, true) as $nombre => $n): ?>
                        <div><dt><?php echo e($nombre); ?></dt><dd><?php echo $entero($n); ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Excepciones (one-hit)</h2>
    <?php if ($ex['cantidad'] === 0): ?>
        <div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio">Ninguna publicación supera <?php echo $ex['umbral']; ?> veces la mediana.</div></div>
    <?php else: ?>
        <?php $tablaFb(array_slice($ex['lista'], 0, 8), $ex['cantidad'] . ' publicaciones excepcionales', [
            'Interacciones' => fn($v) => $entero($v['vistas']),
            'Veces la mediana' => fn($v) => $decimal($v['veces_mediana'], 0) . '×',
        ], 'Concentran el ' . $porcentaje($ex['porcentaje_vistas']) . ' de las interacciones.'); ?>
    <?php endif; ?>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Publicaciones recientes</h2>
    <?php $tablaFb($resumen['recientes'], 'Últimas publicaciones', [
        'Interacciones' => fn($v) => $entero($v['vistas']),
        'Comentarios' => fn($v) => $entero($v['comentarios']),
        'Compartidos' => fn($v) => $entero($v['compartidos']),
    ]); ?>
</section>
