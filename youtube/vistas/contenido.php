<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'Contenido';
$subtitulo = 'Qué temas se publican, cuáles rinden más y qué etiquetas los acompañan';
require __DIR__ . '/_cabecera.php';

if (!$hayDatos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>Todavía no hay datos para analizar.</p></div></div>
<?php return; endif;

$cl = $resumen['clasificacion'];
$categorias = $cl['categorias'];
$ht = $resumen['hashtags'];
$ideas = $resumen['ideas'];
$tiposIdea = ['rinde' => 'Rinde bien', 'oportunidad' => 'Poco explotado', 'emergente' => 'Tema emergente'];

/** Categoría que lidera una métrica entre las que tienen muestra suficiente («Otros» no cuenta). */
$lider = function (string $campo, bool $mayor = true) use ($categorias) {
    $validas = array_values(array_filter($categorias, fn($c) => $c['confiable'] && $c['nombre'] !== Clasificador::SIN_CATEGORIA && $c[$campo] !== null));
    if (!$validas) {
        return null;
    }
    usort($validas, fn($a, $b) => $mayor ? $b[$campo] <=> $a[$campo] : $a[$campo] <=> $b[$campo]);
    return $validas[0];
};
$respuestas = [
    ['¿Qué categoría genera más vistas?', $lider('mediana'), fn($c) => $compacto($c['mediana']) . ' vistas típicas'],
    ['¿Cuál tiene mayor interacción?', $lider('engagement'), fn($c) => $porcentaje($c['engagement'], 2)],
    ['¿Qué tema se publica con más frecuencia?', $lider('videos'), fn($c) => $entero($c['videos']) . ' videos (' . $porcentaje($c['porcentaje']) . ')'],
    ['¿Cuál tiene menor rendimiento?', $lider('mediana', false), fn($c) => $compacto($c['mediana']) . ' vistas típicas'],
];

$tablaEtiquetas = function (array $lista, string $titulo, array $columnas) use ($entero) {
    ?>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo"><?php echo e($titulo); ?></h3></div>
        <div class="tarjeta-cuerpo p-0">
            <?php if (!$lista): ?>
                <p class="tk-vacio">Sin datos suficientes.</p>
            <?php else: ?>
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th>Etiqueta</th><th>Videos</th><?php foreach ($columnas as $c): ?><th><?php echo e($c[0]); ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php foreach ($lista as $h): ?>
                        <tr>
                            <td><strong><?php echo e($h['nombre']); ?></strong></td>
                            <td><?php echo $entero($h['videos']); ?></td>
                            <?php foreach ($columnas as $c): ?><td><?php echo $c[1]($h); ?></td><?php endforeach; ?>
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
$colMediana = ['Vistas típicas', fn($h) => $compacto($h['mediana'])];
$colInteraccion = ['Interacción', fn($h) => $porcentaje($h['engagement'])];
?>

<section class="tk-seccion" aria-labelledby="ct-categorias">
    <h2 class="tk-seccion-titulo" id="ct-categorias">Temas de las publicaciones</h2>
    <p class="tk-nota tk-nota-superior">
        Cada video se clasifica automáticamente leyendo su título y sus etiquetas, con un diccionario de palabras clave (sin IA externa, todo en este servidor).
        Se clasifica el texto, no lo que se ve en el video. <?php echo $entero($cl['sin_clasificar']); ?> videos no encajaron en ninguna categoría («<?php echo e(Clasificador::SIN_CATEGORIA); ?>»).
    </p>

    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Videos y vistas típicas por categoría</h3></div>
            <div class="tarjeta-cuerpo">
                <div class="tk-lienzo tk-lienzo-alto">
                    <canvas data-grafico="<?php echo $grafico([
                        'tipo' => 'mixto',
                        'etiquetas' => array_column($categorias, 'nombre'),
                        'series' => [
                            ['nombre' => 'Videos', 'tipo' => 'bar', 'datos' => array_column($categorias, 'videos'), 'color' => 'celeste', 'eje' => 'y'],
                            ['nombre' => 'Vistas típicas', 'tipo' => 'line', 'datos' => array_map(fn($c) => (int)$c['mediana'], $categorias), 'color' => 'rojo', 'eje' => 'y1'],
                        ],
                    ]); ?>" role="img" aria-label="Videos y vistas típicas por categoría"></canvas>
                </div>
            </div>
        </div>
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Respuestas rápidas</h3></div>
            <div class="tarjeta-cuerpo">
                <dl class="tk-datos">
                    <?php foreach ($respuestas as [$pregunta, $categoria, $formato]): ?>
                        <div>
                            <dt><?php echo e($pregunta); ?></dt>
                            <dd><?php echo $categoria ? e($categoria['nombre']) . ' <span class="tk-secundario">· ' . e($formato($categoria)) . '</span>' : '—'; ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
                <p class="tk-nota">Solo cuentan las categorías con al menos <?php echo Analisis::MINIMO_MUESTRA; ?> videos.</p>
            </div>
        </div>
    </div>

    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Rendimiento por categoría</h3></div>
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead>
                        <tr><th>Categoría</th><th>Videos</th><th>% del total</th><th>Vistas</th><th>Vistas típicas</th><th>Interacción</th><th>Me gusta prom.</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($categorias as $c): ?>
                        <tr>
                            <td><strong><?php echo e($c['nombre']); ?></strong></td>
                            <td><?php echo $entero($c['videos']); ?><?php if (!$c['confiable']): ?> <span class="badge badge-info" title="Menos de <?php echo Analisis::MINIMO_MUESTRA; ?> videos">poca muestra</span><?php endif; ?></td>
                            <td><?php echo $porcentaje($c['porcentaje']); ?></td>
                            <td><?php echo $compacto($c['vistas']); ?></td>
                            <td><?php echo $compacto($c['mediana']); ?></td>
                            <td><?php echo $porcentaje($c['engagement'], 2); ?></td>
                            <td><?php echo $decimal($c['videos'] > 0 ? $c['likes'] / $c['videos'] : null, 1); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="tk-nota tk-nota-tabla">
                Para revisar los videos de una categoría, ábrelos en <a href="<?php echo url('youtube/videos'); ?>">Videos</a> y filtra por tema.
            </p>
        </div>
    </div>

    <?php if (!empty($cl['emergentes'])): ?>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Temas emergentes</h3></div>
        <div class="tarjeta-cuerpo p-0">
            <p class="tk-nota tk-nota-tabla">Términos que se repiten en videos sin categoría y que no son típicos de todo el canal. Podrían ser nuevas categorías (programas o secciones).</p>
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th>Término</th><th>Videos sin categoría</th><th>Videos en total</th><th>Vistas típicas</th><th>Interacción</th></tr></thead>
                    <tbody>
                    <?php foreach ($cl['emergentes'] as $t): ?>
                        <tr>
                            <td><strong><?php echo e($t['termino']); ?></strong></td>
                            <td><?php echo $entero($t['videos_sin_categoria']); ?></td>
                            <td><?php echo $entero($t['videos_total']); ?></td>
                            <td><?php echo $compacto($t['mediana']); ?></td>
                            <td><?php echo $porcentaje($t['engagement']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</section>

<section class="tk-seccion" aria-labelledby="ct-yt">
    <h2 class="tk-seccion-titulo" id="ct-yt">Categoría de YouTube y optimización</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Categoría que declara cada video en YouTube</h3></div>
            <div class="tarjeta-cuerpo p-0">
                <div class="tabla-responsiva">
                    <table class="tabla">
                        <thead><tr><th>Categoría</th><th>Videos</th><th>% del total</th><th>Vistas típicas</th><th>Interacción</th></tr></thead>
                        <tbody>
                        <?php foreach ($resumen['categorias_yt'] as $c): ?>
                            <tr>
                                <td><strong><?php echo e($c['nombre']); ?></strong></td>
                                <td><?php echo $entero($c['videos']); ?></td>
                                <td><?php echo $porcentaje($c['porcentaje']); ?></td>
                                <td><?php echo $compacto($c['mediana']); ?></td>
                                <td><?php echo $porcentaje($c['engagement']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="tk-nota tk-nota-tabla">Es la categoría que se eligió al subir el video; no siempre coincide con el tema real.</p>
            </div>
        </div>
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Subtítulos, capítulos y etiquetas</h3></div>
            <div class="tarjeta-cuerpo p-0">
                <div class="tabla-responsiva">
                    <table class="tabla">
                        <thead><tr><th>Elemento</th><th>Lo usan</th><th>Vistas típicas con él</th><th>Vistas típicas sin él</th></tr></thead>
                        <tbody>
                        <?php foreach ($resumen['optimizacion'] as $o): ?>
                            <tr>
                                <td><strong><?php echo e($o['nombre']); ?></strong></td>
                                <td><?php echo $porcentaje($o['porcentaje'], 0); ?> <span class="tk-secundario">(<?php echo $entero($o['con']['videos']); ?>)</span></td>
                                <td><?php echo $o['con']['confiable'] ? $compacto($o['con']['mediana']) : '—'; ?></td>
                                <td><?php echo $o['sin']['confiable'] ? $compacto($o['sin']['mediana']) : '—'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="tk-nota tk-nota-tabla">«—» indica menos de <?php echo Analisis::MINIMO_MUESTRA; ?> videos en el grupo. Que un grupo rinda más no prueba que el elemento sea la causa: puede ser que se use en los videos más importantes.</p>
            </div>
        </div>
    </div>
</section>

<section class="tk-seccion" aria-labelledby="ct-etiquetas">
    <h2 class="tk-seccion-titulo" id="ct-etiquetas">Etiquetas y hashtags</h2>
    <p class="tk-nota tk-nota-superior"><?php echo $entero($ht['distintos']); ?> etiquetas distintas (hashtags y keywords del video); las tablas muestran las que aparecen en al menos <?php echo Analisis::MINIMO_MUESTRA; ?> videos.</p>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $tablaEtiquetas($ht['mas_usados'], 'Más usadas', [$colMediana, $colInteraccion]); ?>
        <?php $tablaEtiquetas($ht['por_rendimiento'], 'Mejor rendimiento', [$colMediana, $colInteraccion]); ?>
    </div>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $tablaEtiquetas($ht['por_interaccion'], 'Mayor interacción', [$colInteraccion, $colMediana]); ?>
        <?php $tablaEtiquetas($ht['peores'], 'Los que menos rinden', [$colMediana, $colInteraccion]); ?>
    </div>
    <?php if (!empty($ht['poco_usados'])): ?>
    <div class="tk-rejilla tk-rejilla-2">
        <?php $tablaEtiquetas($ht['poco_usados'], 'Poco usadas que rinden bien', [$colMediana, ['Veces lo típico', fn($h) => $decimal($h['veces_mediana'], 1) . '×']]); ?>
    </div>
    <?php endif; ?>

    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Etiquetas que aparecen juntas</h3></div>
        <div class="tarjeta-cuerpo p-0">
            <?php if (empty($ht['coocurrencia'])): ?>
                <p class="tk-vacio">No hay pares que se repitan en al menos <?php echo Analisis::MINIMO_PAR_HASHTAGS; ?> videos.</p>
            <?php else: ?>
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th>Par</th><th>Videos</th><th>Vistas típicas</th><th>Interacción</th></tr></thead>
                    <tbody>
                    <?php foreach ($ht['coocurrencia'] as $par): ?>
                        <tr>
                            <td><strong><?php echo e($par['a']); ?></strong> + <strong><?php echo e($par['b']); ?></strong></td>
                            <td><?php echo $entero($par['videos']); ?></td>
                            <td><?php echo $compacto($par['mediana']); ?></td>
                            <td><?php echo $porcentaje($par['engagement']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="tk-seccion" aria-labelledby="ct-ideas">
    <h2 class="tk-seccion-titulo" id="ct-ideas">Ideas de contenido</h2>
    <?php if (!$ideas): ?>
        <div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio">Todavía no hay suficiente historial por categoría para proponer ideas.</div></div>
    <?php else: ?>
    <div class="tk-ideas">
        <?php foreach ($ideas as $idea): ?>
        <article class="tarjeta tk-idea">
            <div class="tarjeta-cabecera">
                <h3 class="tarjeta-titulo"><?php echo e($idea['tema']); ?></h3>
                <span class="badge <?php echo $idea['tipo'] === 'rinde' ? 'badge-ok' : 'badge-alerta'; ?>"><?php echo e($tiposIdea[$idea['tipo']] ?? ''); ?></span>
            </div>
            <div class="tarjeta-cuerpo">
                <p class="tk-idea-texto">«<?php echo e($idea['idea']); ?>»</p>
                <?php if ($idea['hashtags']): ?>
                    <p class="tk-idea-tags"><?php foreach ($idea['hashtags'] as $tag): ?><span class="tk-etiqueta"><?php echo e($tag); ?></span><?php endforeach; ?></p>
                <?php endif; ?>
                <dl class="tk-datos tk-datos-lista">
                    <div><dt>Por qué</dt><dd><?php echo e($idea['justificacion']); ?></dd></div>
                    <div><dt>Recomendación</dt><dd><?php echo e($idea['recomendacion']); ?></dd></div>
                </dl>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <p class="tk-nota">Son propuestas ilustrativas construidas con el historial del canal (qué temas rinden y cuáles se publican poco). No son una predicción de visualizaciones.</p>
    <?php endif; ?>
</section>
