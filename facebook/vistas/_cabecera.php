<?php
/**
 * Cabecera común de Facebook: título, actualizar y pestañas.
 * Variables: $seccion, $titulo_pagina, $subtitulo.
 */
require_once __DIR__ . '/_formato.php';

$estadoActual = $actualizacion['estado'];
$enCurso = $estadoActual === 'ejecutando';
$clasesEstado = ['completado' => 'tk-recoleccion-ok', 'parcial' => 'tk-recoleccion-aviso', 'error' => 'tk-recoleccion-error', 'ejecutando' => 'tk-recoleccion-curso'];

if ($enCurso || $estadoActual === 'error') {
    $textoEstado = $actualizacion['mensaje'];
} elseif ($ultima_actualizacion !== null) {
    $textoEstado = 'Actualizado ' . $hace($ultima_actualizacion);
} else {
    $textoEstado = '';
}

$pestanas = [
    'panel' => ['Resumen', 'facebook'],
    'horarios' => ['Horarios', 'facebook/horarios'],
    'publicaciones' => ['Publicaciones', 'facebook/publicaciones'],
    'seguimiento' => ['Seguimiento', 'facebook/seguimiento'],
];
?>
<div class="pagina-cabecera">
    <div>
        <?php echo migas_html($seccion === 'panel' ? [['Facebook', null]] : [['Facebook', 'facebook'], [$pestanas[$seccion][0] ?? $titulo_pagina, null]]); ?>
        <h1 class="pagina-titulo"><?php echo e($titulo_pagina); ?></h1>
        <p class="pagina-subtitulo"><?php echo e($subtitulo); ?></p>
    </div>

    <div class="tk-recoleccion <?php echo e($clasesEstado[$estadoActual] ?? ''); ?>"
         data-actualizacion
         data-url="<?php echo url('facebook/estado'); ?>"
         data-estado="<?php echo e($estadoActual); ?>">
        <form action="<?php echo url('facebook/actualizar'); ?>" method="POST" class="tk-formulario-linea" data-confirmar="Se bajará poco a poco por la página usando tu sesión (puede tardar unos 25 minutos). Facebook puede restringir cuentas automatizadas. ¿Continuar?">
            <?php echo campo_csrf(); ?>
            <button type="submit" class="boton boton-primario" data-boton-recolectar <?php echo ($enCurso || $falta_configurar !== '') ? 'disabled' : ''; ?> title="<?php echo e($falta_configurar); ?>">Actualizar datos</button>
        </form>
        <?php if ($textoEstado !== ''): ?>
            <span class="tk-recuperados" data-actualizacion-mensaje role="status" aria-live="polite">
                <?php if ($enCurso): ?><span class="tk-rueda" aria-hidden="true"></span><?php endif; ?>
                <span data-actualizacion-texto><?php echo e($textoEstado); ?></span>
            </span>
        <?php endif; ?>
    </div>
</div>

<nav class="tk-pestanas" aria-label="Secciones de Facebook">
    <?php foreach ($pestanas as $clave => [$nombre, $ruta]): ?>
        <a href="<?php echo url($ruta); ?>"<?php echo $seccion === $clave ? ' aria-current="page"' : ''; ?>><?php echo e($nombre); ?></a>
    <?php endforeach; ?>
</nav>

<?php echo guia_html('facebook', $seccion); ?>
