<?php
require_once __DIR__ . '/_formato.php';

$titulo_pagina = 'Recomendaciones';
$subtitulo = 'Shorts, hashtags y tendencias del día para tu próximo video';
$con_filtro = false;
require __DIR__ . '/_cabecera.php';
?>

<section class="tk-seccion" aria-labelledby="re-estado">
    <h2 class="tk-seccion-titulo" id="re-estado">Lo que conviene corregir</h2>
    <?php if (!$diagnostico): ?>
        <div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio">Todavía no hay videos para analizar.</div></div>
    <?php else: ?>
    <div class="tk-ideas">
        <?php foreach ($diagnostico as $d): ?>
        <article class="tarjeta tk-idea">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo"><?php echo e($d['titulo']); ?></h3></div>
            <div class="tarjeta-cuerpo"><p><?php echo e($d['detalle']); ?></p></div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<section class="tk-seccion" aria-labelledby="re-hashtags">
    <h2 class="tk-seccion-titulo" id="re-hashtags">Hashtags para tu próximo video</h2>
    <form action="<?php echo url('youtube/recomendaciones'); ?>" method="GET" class="tarjeta tk-recomendador">
        <div class="campo">
            <label class="campo-etiqueta" for="re-texto">Describe el video</label>
            <textarea id="re-texto" name="texto" class="campo-entrada tk-textarea" rows="3" maxlength="600" placeholder="Ej.: Feria de ciencia y tecnología de la UMSA en El Alto"><?php echo e($texto); ?></textarea>
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="re-formato">Formato</label>
            <select id="re-formato" name="formato" class="campo-select">
                <option value="video"<?php echo $formato === 'video' ? ' selected' : ''; ?>>Video</option>
                <option value="short"<?php echo $formato === 'short' ? ' selected' : ''; ?>>Short (vertical)</option>
            </select>
        </div>
        <button type="submit" class="boton boton-primario">Sugerir hashtags</button>
    </form>

    <?php if ($sugerencia !== null): ?>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Listos para copiar</h3></div>
        <div class="tarjeta-cuerpo">
            <?php if (!$sugerencia['linea']): ?>
                <p class="tk-vacio">No encontré hashtags relacionados. Describe el video con más detalle.</p>
            <?php else: ?>
                <p class="tk-comando" id="re-linea"><?php echo e(implode(' ', $sugerencia['linea'])); ?></p>
                <button type="button" class="boton boton-secundario boton-pequeno" data-copiar="re-linea">Copiar</button>
            <?php endif; ?>
            <p class="tk-nota"><?php echo e($sugerencia['consejo']); ?></p>
        </div>
    </div>

    <?php if ($sugerencia['hashtags']): ?>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Por qué esos (historial del canal)</h3></div>
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th>Hashtag</th><th>Motivo</th><th>Usado en</th><th>Mediana de vistas</th><th>Frente al canal</th></tr></thead>
                    <tbody>
                    <?php foreach ($sugerencia['hashtags'] as $h): ?>
                        <tr>
                            <td><strong>#<?php echo e($h['hashtag']); ?></strong></td>
                            <td><?php echo e(implode(' · ', $h['motivos'])); ?></td>
                            <td><?php echo $entero($h['videos']); ?><?php if ($h['muestra_pequena']): ?> <span class="badge badge-info">poca muestra</span><?php endif; ?></td>
                            <td><?php echo $compacto($h['mediana']); ?></td>
                            <td><?php echo $decimal($h['veces_mediana'], 1); ?>×</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="tk-nota tk-nota-tabla">Que un hashtag haya funcionado antes no garantiza que funcione en un video nuevo.</p>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</section>

<?php
$volver_a = 'youtube/recomendaciones';
require RAIZ . '/tendencias/bloque.php';
