<?php
require_once __DIR__ . '/_formato.php';

$titulo_pagina = 'Seguimiento';
$subtitulo = 'Cómo crecen las publicaciones de los últimos ' . $ventana_dias . ' días. La curva aparece con dos lecturas o más.';
require __DIR__ . '/_cabecera.php';
?>

<?php if ($elegido && count($serie) >= 2): ?>
<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Evolución de una publicación</h2>
    <?php $publicacion($elegido, 140); ?>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta">
            <div class="tarjeta-cuerpo">
                <div class="tk-lienzo">
                    <canvas data-grafico="<?php echo $grafico([
                        'tipo' => 'mixto',
                        'etiquetas' => array_map(fn($s) => date('d/m H:i', strtotime($s['capturado_en'])), $serie),
                        'series' => [['nombre' => 'Interacciones', 'tipo' => 'line', 'datos' => array_map(fn($s) => (int)$s['total'], $serie), 'color' => 'azul', 'eje' => 'y']],
                    ]); ?>" role="img" aria-label="Evolución de la publicación"></canvas>
                </div>
            </div>
        </div>
        <div class="tarjeta">
            <div class="tarjeta-cuerpo p-0">
                <table class="tabla">
                    <thead><tr><th>Lectura</th><th>Reacciones</th><th>Comentarios</th><th>Compartidos</th></tr></thead>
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

<?php if (!$seguidos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>No hay publicaciones de los últimos <?php echo (int)$ventana_dias; ?> días.</p></div></div>
<?php return; endif; ?>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Publicadas recientemente (<?php echo $entero(count($seguidos)); ?>)</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla tk-tabla-videos">
                    <thead><tr><th>Publicación</th><th>Fecha</th><th>Interacciones</th><th>Ganadas desde la 1.ª lectura</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($seguidos as $s): $v = $s['post']; ?>
                        <tr>
                            <td><?php $publicacion($v, 70); ?></td>
                            <td><?php echo $fecha($v['fecha']); ?></td>
                            <td><strong><?php echo $entero($v['vistas']); ?></strong></td>
                            <td><?php if ($s['ganadas'] !== null): ?>+<?php echo $entero($s['ganadas']); ?><?php else: ?><span class="tk-secundario">Una sola lectura</span><?php endif; ?></td>
                            <td><?php if ($s['capturas'] >= 2): ?><a class="boton boton-pequeno boton-secundario" href="<?php echo url('facebook/seguimiento') . '?post=' . urlencode($v['id']); ?>">Ver evolución</a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
