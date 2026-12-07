<?php
/**
 * Bloque de tendencias que comparten las pantallas de recomendación.
 * Variables: $tendencias, $tendencias_captura, $en_alza, $volver_a, y $entero / $decimal del _formato.php de la red.
 */
?>
<section class="tk-seccion" aria-labelledby="tn-hoy">
    <h2 class="tk-seccion-titulo" id="tn-hoy">Tendencias de hoy en Bolivia</h2>
    <form action="<?php echo url('tendencias/actualizar'); ?>" method="POST" class="tk-formulario-linea">
        <?php echo campo_csrf(); ?>
        <input type="hidden" name="volver" value="<?php echo e($volver_a); ?>">
        <button type="submit" class="boton boton-secundario boton-pequeno">Actualizar tendencias</button>
    </form>
    <p class="tk-nota tk-nota-superior">
        <?php echo $tendencias_captura ? 'Última lectura: ' . e(date('d/m/Y H:i', strtotime($tendencias_captura))) . '.' : 'Todavía no se pudo leer ninguna lista.'; ?>
        Se renueva sola la primera vez que se abre esta pantalla cada día. Son las búsquedas de Google que están creciendo, no una lista oficial de hashtags:
        usa uno solo si tu publicación trata de ese tema, porque las redes penalizan las etiquetas que no corresponden.
    </p>

    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Lo que se está buscando</h3></div>
            <div class="tarjeta-cuerpo p-0">
                <?php if (!$tendencias): ?>
                    <p class="tk-vacio">Sin tendencias guardadas. Revisa la conexión a internet y pulsa «Actualizar tendencias».</p>
                <?php else: ?>
                <div class="tabla-responsiva">
                    <table class="tabla">
                        <thead><tr><th>Hashtag</th><th>Búsquedas</th><th>De qué trata</th></tr></thead>
                        <tbody>
                        <?php foreach ($tendencias as $t): ?>
                            <tr>
                                <td>
                                    <strong>#<?php echo e($t['hashtag']); ?></strong>
                                    <?php if (!empty($t['relacionado'])): ?> <span class="badge badge-ok">Va con tu tema</span><?php endif; ?>
                                    <?php if ((int)$t['dias'] > 1): ?> <span class="badge badge-info"><?php echo (int)$t['dias']; ?> días seguidos o más de la semana</span><?php endif; ?>
                                </td>
                                <td><?php echo $t['trafico'] > 0 ? $entero((int)$t['trafico']) . '+' : '—'; ?></td>
                                <td>
                                    <?php if ($t['noticia_url'] !== ''): ?>
                                        <a href="<?php echo e($t['noticia_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($t['noticia'] !== '' ? $t['noticia'] : $t['termino']); ?></a>
                                    <?php else: echo e($t['noticia'] !== '' ? $t['noticia'] : $t['termino']); endif; ?>
                                    <?php if ($t['fuente'] !== ''): ?> <span class="tk-secundario">· <?php echo e($t['fuente']); ?></span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Tus hashtags en alza (últimos <?php echo Tendencias::DIAS_ALZA; ?> días)</h3></div>
            <div class="tarjeta-cuerpo p-0">
                <?php if (!$en_alza): ?>
                    <p class="tk-vacio">Ningún hashtag con al menos 3 usos supera las vistas típicas de su red en este periodo.</p>
                <?php else: ?>
                <div class="tabla-responsiva">
                    <table class="tabla">
                        <thead><tr><th>Hashtag</th><th>Red</th><th>Usos</th><th>Veces lo típico</th></tr></thead>
                        <tbody>
                        <?php foreach ($en_alza as $h): ?>
                            <tr>
                                <td><strong>#<?php echo e($h['hashtag']); ?></strong></td>
                                <td><?php echo e($h['red']); ?></td>
                                <td><?php echo $entero($h['usos']); ?></td>
                                <td><?php echo $decimal($h['veces'], 1); ?>×</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <p class="tk-nota tk-nota-tabla">Salen de tus propias publicaciones (en Facebook se comparan interacciones). Con pocos usos es una pista, no una conclusión.</p>
            </div>
        </div>
    </div>
</section>
