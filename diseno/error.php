<div class="tarjeta">
    <div class="tarjeta-cuerpo tk-vacio">
        <p class="inicio-etiqueta">Error <?php echo (int)$codigo; ?></p>
        <h1 class="pagina-titulo"><?php echo (int)$codigo === 404 ? 'No encontramos esa página' : 'Algo salió mal'; ?></h1>
        <p><?php echo e($mensaje); ?></p>
        <p class="acceso-ayuda">Si el problema sigue, cierra el programa y vuelve a abrirlo.</p>
        <a href="<?php echo url('menu'); ?>" class="boton boton-primario">Volver al menú</a>
    </div>
</div>
