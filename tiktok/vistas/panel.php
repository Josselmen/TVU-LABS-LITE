<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'TikTok' . ($hayDatos ? ' · @' . $resumen['cuenta'] : '');
$subtitulo = $hayDatos
    ? $entero($resumen['total']) . ' videos analizados entre el ' . $fecha($resumen['totales']['primer_video']) . ' y el ' . $fecha($resumen['totales']['ultimo_video'])
    : 'Panel de rendimiento del canal';
require __DIR__ . '/_cabecera.php';
?>

<?php if (!$hayDatos): ?>
<div class="tarjeta">
    <div class="tarjeta-cuerpo tk-vacio">
        <h2>Todavía no hay datos de TikTok</h2>
        <p>Pulsa <strong>Actualizar datos</strong> para traer los videos de la cuenta. La primera vez puede tardar unos minutos.</p>
    </div>
</div>
<?php return; endif; ?>

<?php
$t = $resumen['totales'];
$c = $resumen['comparativa'];
$ex = $resumen['excepciones'];
?>

<section class="tk-kpis" aria-label="Indicadores generales">
    <article class="tk-kpi tk-kpi-principal">
        <span class="tk-kpi-etiqueta">Vistas totales</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['vistas']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $entero($t['vistas']); ?> reproducciones</span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Videos publicados</span>
        <strong class="tk-kpi-valor"><?php echo $entero($t['videos']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $t['fijados']; ?> fijados en el perfil</span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Me gusta</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['likes']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $entero($t['likes']); ?></span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Compartidos</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['compartidos']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $entero($t['compartidos']); ?></span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Guardados</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['guardados']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $entero($t['guardados']); ?></span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Comentarios</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['comentarios']); ?></strong>
        <span class="tk-kpi-detalle"><?php echo $entero($t['comentarios']); ?></span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Interacción <?php echo ayuda_termino('Me gusta, comentarios, compartidos y guardados, divididos entre las vistas. Mide cuánto reacciona la gente.'); ?></span>
        <strong class="tk-kpi-valor"><?php echo $porcentaje($t['engagement'], 2); ?></strong>
        <span class="tk-kpi-detalle">Me gusta, comentarios, compartidos y guardados sobre vistas</span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Vistas por video <?php echo ayuda_termino('Lo que consigue un video normal de la cuenta: la mitad logra más y la mitad menos.'); ?></span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['vistas_mediana']); ?></strong>
        <span class="tk-kpi-detalle">Lo típico: la mitad logra más y la mitad menos</span>
    </article>
</section>

<?php if (!empty($resumen['hallazgos'])): ?>
<section class="tk-seccion" aria-labelledby="tk-hallazgos">
    <h2 class="tk-seccion-titulo" id="tk-hallazgos">Hallazgos principales</h2>
    <div class="tk-hallazgos">
        <?php foreach ($resumen['hallazgos'] as $h): ?>
        <article class="tk-hallazgo">
            <span class="tk-hallazgo-titulo"><?php echo e($h['titulo']); ?></span>
            <strong class="tk-hallazgo-valor"><?php echo e($h['valor']); ?></strong>
            <span class="tk-hallazgo-detalle"><?php echo e($h['detalle']); ?></span>
        </article>
        <?php endforeach; ?>
    </div>
    <p class="tk-nota">Son patrones históricos con tamaño de muestra mínimo de <?php echo Analisis::MINIMO_MUESTRA; ?> videos. Indican qué rindió mejor, no que sea la causa del resultado.</p>
</section>
<?php endif; ?>

<section class="tk-seccion" aria-labelledby="tk-evolucion">
    <h2 class="tk-seccion-titulo" id="tk-evolucion">Evolución del canal</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta tk-ancho">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Vistas y videos publicados por mes</h3></div>
            <div class="tarjeta-cuerpo">
                <div class="tk-lienzo tk-lienzo-alto">
                    <canvas data-grafico="<?php echo $grafico([
                        'tipo' => 'mixto',
                        'etiquetas' => array_map(fn($m) => $etiquetaMes($m['mes']), $resumen['mensual']),
                        'series' => [
                            ['nombre' => 'Vistas', 'tipo' => 'bar', 'datos' => array_map(fn($m) => (int)$m['vistas'], $resumen['mensual']), 'color' => 'celeste', 'eje' => 'y'],
                            ['nombre' => 'Videos', 'tipo' => 'line', 'datos' => array_map(fn($m) => $m['videos'], $resumen['mensual']), 'color' => 'rojo', 'eje' => 'y1'],
                        ],
                    ]); ?>" role="img" aria-label="Gráfico de vistas y videos por mes"></canvas>
                </div>
            </div>
        </div>
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Resumen por año</h3></div>
            <div class="tarjeta-cuerpo p-0">
                <div class="tabla-responsiva">
                    <table class="tabla">
                        <thead><tr><th>Año</th><th>Videos</th><th>Vistas</th><th>Vistas típicas</th><th>Interacción</th></tr></thead>
                        <tbody>
                        <?php foreach ($resumen['anual'] as $a): ?>
                            <tr>
                                <td><strong><?php echo e($a['anio']); ?></strong></td>
                                <td><?php echo $entero($a['videos']); ?></td>
                                <td><?php echo $compacto($a['vistas']); ?></td>
                                <td><?php echo $compacto($a['mediana']); ?></td>
                                <td><?php echo $porcentaje($a['engagement']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="tk-rejilla tk-rejilla-3">
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo"><?php echo RangoFechas::activo($rango) ? 'Últimos 30 días del período elegido' : 'Últimos 30 días'; ?></h3></div>
            <div class="tarjeta-cuerpo">
                <dl class="tk-datos">
                    <div><dt>Videos publicados</dt><dd><?php echo $c['actual']['videos']; ?> <span class="tk-secundario">(antes <?php echo $c['anterior']['videos']; ?>)</span></dd></div>
                    <div><dt>Vistas acumuladas</dt><dd><?php echo $compacto($c['actual']['vistas']); ?> <span class="tk-secundario">(antes <?php echo $compacto($c['anterior']['vistas']); ?>)</span></dd></div>
                    <div><dt>Vistas típicas por video</dt><dd><?php echo $compacto($c['actual']['mediana']); ?> <span class="tk-secundario">(antes <?php echo $compacto($c['anterior']['mediana']); ?>)</span></dd></div>
                </dl>
                <p class="tk-nota">Los videos recientes siguen sumando vistas, por eso la comparación favorece a los más antiguos.</p>
            </div>
        </div>
    </div>
</section>

<section class="tk-seccion" aria-labelledby="tk-virales">
    <h2 class="tk-seccion-titulo" id="tk-virales">Videos virales</h2>
    <?php if ($ex['cantidad'] === 0): ?>
        <div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio">Ningún video se ha disparado muy por encima del resto.</div></div>
    <?php else: ?>
    <p class="tk-nota tk-nota-superior">
        Son <?php echo $entero($ex['cantidad']); ?> videos que consiguieron <?php echo (int)$ex['umbral']; ?> veces más vistas que un video típico, o más.
        Juntos suman el <?php echo $porcentaje($ex['porcentaje_vistas']); ?> de todas las vistas.
    </p>
    <?php $tablaVideos(array_slice($ex['lista'], 0, 8), 'Los más vistos'); ?>
    <p class="tk-nota"><a href="<?php echo url('tiktok/videos') . '?' . http_build_query(['excepciones' => 'solo', 'orden' => 'vistas']); ?>">Ver todos los virales</a></p>
    <?php endif; ?>
</section>

<section class="tk-seccion" aria-labelledby="tk-recientes">
    <h2 class="tk-seccion-titulo" id="tk-recientes">Publicaciones recientes</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $tablaVideos($resumen['recientes'], 'Últimas publicaciones'); ?>
        <?php if (!empty($resumen['fijados'])): ?>
            <?php $tablaVideos(array_map(fn($v) => $v + ['veces_mediana' => ($t['vistas_mediana'] > 0 && $v['vistas'] !== null) ? $v['vistas'] / $t['vistas_mediana'] : null], $resumen['fijados']), 'Fijados en el perfil'); ?>
        <?php endif; ?>
    </div>
    <p class="tk-nota">«Veces lo típico»: 2× quiere decir el doble de vistas que un video típico del canal (<?php echo $entero($t['vistas_mediana']); ?> vistas).</p>
</section>
