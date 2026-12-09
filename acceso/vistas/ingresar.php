<div class="acceso">
    <section class="acceso-marca" aria-label="Sobre el programa">
        <h2>TV UMSA Lab</h2>
        <p>Entiende cómo responde tu audiencia en redes sociales y decide qué publicar y cuándo.</p>
        <ul>
            <li>TikTok, YouTube y Facebook en un solo lugar</li>
            <li>Mejores horarios y hashtags que rinden</li>
            <li>Seguimiento de cada publicación durante 30 días</li>
        </ul>
    </section>

    <div class="acceso-formulario">
        <h1 class="pagina-titulo">Ingresar</h1>
        <p class="pagina-subtitulo">Escribe tu correo y tu contraseña.</p>
        <form action="<?php echo url('ingresar'); ?>" method="POST" style="margin-top: 1.5rem">
            <?php echo campo_csrf(); ?>
            <div class="campo">
                <label class="campo-etiqueta" for="correo">Correo</label>
                <input type="email" id="correo" name="correo" class="campo-entrada" required autofocus autocomplete="username" placeholder="nombre@correo.com">
            </div>
            <div class="campo">
                <label class="campo-etiqueta" for="clave">Contraseña</label>
                <input type="password" id="clave" name="clave" class="campo-entrada" required autocomplete="current-password">
            </div>
            <button type="submit" class="boton boton-primario boton-ancho boton-grande">Ingresar</button>
        </form>
        <p class="acceso-ayuda">¿Es la primera vez? El correo y la contraseña iniciales están en el archivo LEEME.txt de la carpeta del programa.</p>
    </div>
</div>
