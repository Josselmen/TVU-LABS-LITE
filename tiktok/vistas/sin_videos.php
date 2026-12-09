<?php
require_once __DIR__ . '/_formato.php';

$titulo_pagina = 'TikTok';
$subtitulo = 'No hay videos en las fechas elegidas';
$con_filtro = false;
require __DIR__ . '/_cabecera.php';
?>

<div class="tarjeta">
    <div class="tarjeta-cuerpo tk-vacio">
        <h2>No hay videos publicados <?php echo e(RangoFechas::texto($rango)); ?></h2>
        <p>Cambia las fechas de arriba o pulsa <strong>Ver todas las fechas</strong>.</p>
    </div>
</div>
