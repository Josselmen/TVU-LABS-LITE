<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'Contenido';
$subtitulo = 'Qué temas y hashtags generan más respuesta';
require __DIR__ . '/_cabecera.php';

if (!$hayDatos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>Todavía no hay datos para analizar.</p></div></div>
<?php return; endif;

$cl = $resumen['clasificacion'];
$ht = $resumen['hashtags'];
$tiposIdea = ['rinde' => 'Rinde bien', 'oportunidad' => 'Poco explotado', 'emergente' => 'Tema emergente'];
$tabla = function (array $lista, string $titulo, string $primera, callable $nombre) use ($entero, $compacto, $porcentaje) {
    ?>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo"><?php echo e($titulo); ?></h3></div>
        <div class="tarjeta-cuerpo p-0">
            <?php if (!$lista): ?>
                <p class="tk-vacio">Sin datos suficientes.</p>
            <?php else: ?>
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th><?php echo e($primera); ?></th><th>Publicaciones</th><th>Mediana de interacciones</th><th>Conversación</th></tr></thead>
                    <tbody>
                    <?php foreach ($lista as $f): ?>
                        <tr>
                            <td><strong><?php echo e($nombre($f)); ?></strong></td>
                            <td><?php echo $entero($f['videos'] ?? $f['videos_total'] ?? null); ?></td>
                            <td><?php echo $compacto($f['mediana']); ?></td>
                            <td><?php echo $porcentaje($f['engagement']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
};
?>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Temas de las publicaciones</h2>
    <p class="tk-nota tk-nota-superior">Clasificación automática por palabras clave del texto (sin IA externa). <?php echo $entero($cl['sin_clasificar']); ?> publicaciones quedaron en «<?php echo e(Clasificador::SIN_CATEGORIA); ?>».</p>
    <?php $tabla($cl['categorias'], 'Rendimiento por categoría', 'Categoría', fn($f) => $f['nombre']); ?>
    <?php if (!empty($cl['emergentes'])) { $tabla($cl['emergentes'], 'Temas emergentes', 'Término', fn($f) => $f['termino']); } ?>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Hashtags</h2>
    <p class="tk-nota tk-nota-superior"><?php echo $entero($ht['distintos']); ?> hashtags distintos; se comparan los usados en al menos <?php echo Analisis::MINIMO_MUESTRA; ?> publicaciones.</p>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $tabla($ht['mas_usados'], 'Más usados', 'Hashtag', fn($f) => '#' . $f['nombre']); ?>
        <?php $tabla($ht['por_rendimiento'], 'Mejor rendimiento', 'Hashtag', fn($f) => '#' . $f['nombre']); ?>
        <?php $tabla($ht['peores'], 'No están rindiendo', 'Hashtag', fn($f) => '#' . $f['nombre']); ?>
        <?php $tabla($ht['coocurrencia'], 'Hashtags que aparecen juntos', 'Par', fn($f) => '#' . $f['a'] . ' + #' . $f['b']); ?>
    </div>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Ideas de contenido</h2>
    <?php if (!$resumen['ideas']): ?>
        <div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio">Todavía no hay suficiente historial por categoría para proponer ideas.</div></div>
    <?php else: ?>
    <div class="tk-ideas">
        <?php foreach ($resumen['ideas'] as $idea): ?>
        <article class="tarjeta tk-idea">
            <div class="tarjeta-cabecera">
                <h3 class="tarjeta-titulo"><?php echo e($idea['tema']); ?></h3>
                <span class="badge <?php echo $idea['tipo'] === 'rinde' ? 'badge-ok' : 'badge-alerta'; ?>"><?php echo e($tiposIdea[$idea['tipo']] ?? ''); ?></span>
            </div>
            <div class="tarjeta-cuerpo">
                <p class="tk-idea-texto">«<?php echo e($idea['idea']); ?>»</p>
                <?php if ($idea['hashtags']): ?><p class="tk-idea-tags"><?php foreach ($idea['hashtags'] as $tag): ?><span class="tk-etiqueta"><?php echo e($tag); ?></span><?php endforeach; ?></p><?php endif; ?>
                <p class="tk-nota"><?php echo e($idea['justificacion']); ?></p>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <p class="tk-nota">Propuestas ilustrativas a partir del historial de la página; no son una predicción.</p>
    <?php endif; ?>
</section>
