<?php
require_once __DIR__ . '/_formato.php';

$titulo_pagina = 'Seguimiento';
$subtitulo = 'Cómo crecen las interacciones de cada publicación durante sus primeros ' . $ventana_dias . ' días';
$con_filtro = false;
require __DIR__ . '/_cabecera.php';

$estados = ['completado' => 'Completada', 'parcial' => 'Parcial', 'error' => 'Con error', 'ejecutando' => 'En curso'];
$origenes = ['auto' => 'Automática', 'manual' => 'Manual', 'csv' => 'CSV'];
?>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Capturas guardadas</h2>
    <div class="tk-kpis">
        <article class="tk-kpi tk-kpi-principal">
            <span class="tk-kpi-etiqueta">En seguimiento</span>
            <strong class="tk-kpi-valor"><?php echo $entero(count($seguidos)); ?></strong>
            <span class="tk-kpi-detalle">Publicadas en los últimos <?php echo (int)$ventana_dias; ?> días</span>
        </article>
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Capturas</span>
            <strong class="tk-kpi-valor"><?php echo $entero($historial['capturas']); ?></strong>
            <span class="tk-kpi-detalle"><?php echo $entero($historial['posts']); ?> publicaciones</span>
        </article>
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Última captura</span>
            <strong class="tk-kpi-valor tk-kpi-valor-chico"><?php echo $fechaHora($historial['ultima']); ?></strong>
            <span class="tk-kpi-detalle"><?php echo $entero($historial['fechas']); ?> día(s) con lecturas</span>
        </article>
    </div>
    <p class="tk-nota">Cada actualización o CSV importado guarda una captura. La curva aparece cuando una publicación tiene al menos dos.</p>
</section>

<?php if (!$seguidos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>No hay publicaciones de los últimos <?php echo (int)$ventana_dias; ?> días.</p></div></div>
<?php else: ?>
<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Publicadas recientemente</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla tk-tabla-videos">
                    <thead><tr><th>Publicación</th><th>Fecha</th><th>Interacciones</th><th>Por día</th><th>Ritmo reciente</th><th>Capturas</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($seguidos as $s): $v = $s['post']; ?>
                        <tr>
                            <td><?php $publicacion($v, 70); ?> <span class="badge badge-info"><?php echo e($tipoNombre[$v['tipo']] ?? ''); ?></span></td>
                            <td><?php echo $fecha($v['fecha']); ?></td>
                            <td><strong><?php echo $entero($v['vistas']); ?></strong></td>
                            <td><?php echo $decimal($s['ritmo_historico'], 1); ?></td>
                            <td><?php if ($s['ritmo_dia'] !== null): ?><?php echo $decimal($s['ritmo_dia'], 1); ?> / día <span class="tk-secundario">(+<?php echo $entero($s['ganadas']); ?>)</span><?php else: ?><span class="tk-secundario">Esperando una 2.ª captura</span><?php endif; ?></td>
                            <td><?php echo $entero($s['capturas']); ?></td>
                            <td><a class="boton boton-pequeno boton-secundario" href="<?php echo url('facebook/seguimiento') . '?post=' . urlencode($v['id']); ?>">Ver evolución</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($elegido && $serie): ?>
<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Evolución de una publicación</h2>
    <?php $publicacion($elegido, 140); ?>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta">
            <div class="tarjeta-cuerpo">
                <?php if (count($serie) >= 2): ?>
                <div class="tk-lienzo">
                    <canvas data-grafico="<?php echo $grafico([
                        'tipo' => 'mixto',
                        'etiquetas' => array_map(fn($s) => date('d/m H:i', strtotime($s['capturado_en'])), $serie),
                        'series' => [
                            ['nombre' => 'Interacciones', 'tipo' => 'line', 'datos' => array_map(fn($s) => (int)$s['total'], $serie), 'color' => 'azul', 'eje' => 'y'],
                            ['nombre' => 'Compartidos', 'tipo' => 'line', 'datos' => array_map(fn($s) => (int)$s['compartidos'], $serie), 'color' => 'rojo', 'eje' => 'y1'],
                        ],
                    ]); ?>" role="img" aria-label="Evolución de la publicación"></canvas>
                </div>
                <?php else: ?>
                <p class="tk-vacio">Solo hay una captura de esta publicación.</p>
                <?php endif; ?>
            </div>
        </div>
        <div class="tarjeta">
            <div class="tarjeta-cuerpo p-0">
                <table class="tabla">
                    <thead><tr><th>Fecha</th><th>Reacciones</th><th>Comentarios</th><th>Compartidos</th></tr></thead>
                    <tbody>
                    <?php foreach (array_reverse($serie) as $s): ?>
                        <tr><td><?php echo $fechaHora($s['capturado_en']); ?></td><td><?php echo $entero($s['reacciones']); ?></td><td><?php echo $entero($s['comentarios']); ?></td><td><?php echo $entero($s['compartidos']); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Últimas actualizaciones</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo p-0">
            <?php if (!$corridas): ?>
                <p class="tk-vacio">Todavía no hay actualizaciones.</p>
            <?php else: ?>
            <table class="tabla">
                <thead><tr><th>Inicio</th><th>Origen</th><th>Estado</th><th>Resultado</th></tr></thead>
                <tbody>
                <?php foreach ($corridas as $c): ?>
                    <tr><td><?php echo $fechaHora($c['inicio']); ?></td><td><?php echo e($origenes[$c['origen']] ?? $c['origen']); ?></td><td><?php echo e($estados[$c['estado']] ?? $c['estado']); ?></td><td><?php echo e($c['mensaje']); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
</section>
