<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'Facebook' . (!empty($pagina_fb['nombre']) ? ' · ' . $pagina_fb['nombre'] : '');
$subtitulo = $hayDatos
    ? $entero($resumen['totales']['videos']) . ' publicaciones entre el ' . $fecha($resumen['totales']['primer_video']) . ' y el ' . $fecha($resumen['totales']['ultimo_video'])
    : 'Panel de rendimiento de la página';
require __DIR__ . '/_cabecera.php';

if (!$hayDatos): ?>
<div class="tarjeta">
    <div class="tarjeta-cuerpo">
        <h2>Todavía no hay publicaciones de Facebook</h2>
        <p>Indica la página en <code>configuracion.php</code>, deja las cookies de una sesión en <code>recursos/facebook/cookies_fb.txt</code> y pulsa <strong>Actualizar datos</strong>. Automatizar una cuenta va contra las condiciones de Facebook y puede hacer que la restrinjan.</p>
        <?php if ($falta_configurar !== ''): ?><p class="tk-nota">Estado del recolector: <?php echo e($falta_configurar); ?></p><?php endif; ?>
    </div>
</div>
<?php return; endif;

$t = $resumen['totales'];
?>

<section class="tk-kpis" aria-label="Indicadores generales">
    <article class="tk-kpi tk-kpi-principal">
        <span class="tk-kpi-etiqueta">Interacciones <?php echo ayuda_termino('Reacciones + comentarios + compartidos.'); ?></span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['vistas']); ?></strong>
        <span class="tk-kpi-detalle">Reacciones + comentarios + compartidos</span>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Reacciones</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['likes']); ?></strong>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Comentarios</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['comentarios']); ?></strong>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Compartidos</span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['compartidos']); ?></strong>
    </article>
    <article class="tk-kpi">
        <span class="tk-kpi-etiqueta">Por publicación <?php echo ayuda_termino('Lo que consigue una publicación normal: la mitad logra más interacciones y la mitad menos.'); ?></span>
        <strong class="tk-kpi-valor"><?php echo $compacto($t['vistas_mediana']); ?></strong>
        <span class="tk-kpi-detalle">Interacciones típicas: la mitad logra más y la mitad menos</span>
    </article>
</section>

<?php if ($solo_reacciones > 0): ?>
<p class="tk-nota"><?php echo $entero($solo_reacciones); ?> publicaciones solo tienen reacciones: comentarios, compartidos e interacciones quedan por debajo de la cifra real.</p>
<?php endif; ?>

<?php if ($resumen['hallazgos']): ?>
<section class="tk-seccion">
    <div class="tk-hallazgos">
        <?php foreach ($resumen['hallazgos'] as $h): ?>
        <article class="tk-hallazgo">
            <span class="tk-hallazgo-titulo"><?php echo e($h['titulo']); ?></span>
            <strong class="tk-hallazgo-valor"><?php echo e($h['valor']); ?></strong>
            <span class="tk-hallazgo-detalle"><?php echo e($h['detalle']); ?></span>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Por formato</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th>Formato</th><th>Publicaciones</th><th>Interacciones típicas</th></tr></thead>
                    <tbody>
                    <?php foreach ($resumen['formatos'] as $f): ?>
                        <tr>
                            <td><strong><?php echo e($f['nombre']); ?></strong></td>
                            <td><?php echo $entero($f['videos']); ?><?php if (!$f['confiable']): ?> <span class="badge badge-info">poca muestra</span><?php endif; ?></td>
                            <td><?php echo $compacto($f['mediana']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<section class="tk-seccion">
    <?php $tablaFb($resumen['mejores'], 'Mejores publicaciones', [
        'Interacciones' => fn($v) => $entero($v['vistas']),
        'Reacciones' => fn($v) => $entero($v['likes']),
    ]); ?>
</section>
