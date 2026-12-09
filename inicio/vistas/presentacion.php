<section class="inicio-hero">
    <div>
        <p class="inicio-etiqueta">Televisión Universitaria · UMSA</p>
        <h1 class="inicio-titulo">Entiende a tu audiencia y decide <em>qué publicar</em></h1>
        <p class="inicio-lema">Mira cómo responde la gente en TikTok, YouTube y Facebook, y averigua cuándo publicar y con qué hashtags.</p>
        <div class="inicio-acciones">
            <?php if ($con_sesion): ?>
                <a href="<?php echo url('menu'); ?>" class="boton boton-primario boton-grande">Ir al menú</a>
            <?php else: ?>
                <a href="<?php echo url('ingresar'); ?>" class="boton boton-primario boton-grande">Ingresar</a>
            <?php endif; ?>
            <a href="#como-empezar" class="boton boton-secundario boton-grande">Cómo empezar</a>
        </div>
        <p class="inicio-nota">Funciona con los datos guardados en este equipo, aunque no haya internet.</p>
    </div>

    <div class="inicio-arte" aria-hidden="true">
        <svg viewBox="0 0 520 440" focusable="false">
            <defs>
                <pattern id="arte-rojo" width="16" height="16" patternUnits="userSpaceOnUse"><circle cx="3" cy="3" r="1.8" fill="#d72638"/></pattern>
                <pattern id="arte-azul" width="16" height="16" patternUnits="userSpaceOnUse"><circle cx="3" cy="3" r="1.8" fill="#1b2f66"/></pattern>
                <filter id="arte-sombra" x="-20%" y="-20%" width="140%" height="150%"><feDropShadow dx="0" dy="14" stdDeviation="16" flood-color="#0b1b3f" flood-opacity=".28"/></filter>
            </defs>
            <rect x="0" y="10" width="170" height="140" fill="url(#arte-rojo)" opacity=".6"/>
            <rect x="370" y="310" width="140" height="120" fill="url(#arte-azul)" opacity=".4"/>
            <circle cx="320" cy="215" r="168" fill="#0b1b3f"/>
            <circle cx="458" cy="84" r="58" fill="#d72638"/>
            <path d="M40 392c-34-62 14-118 76-120 58-2 92 52 62 108-26 48-100 58-138 12z" fill="#d72638" opacity=".92"/>
            <g transform="rotate(-4 270 215)" filter="url(#arte-sombra)">
                <rect x="104" y="104" width="326" height="216" rx="22" fill="#fff"/>
                <rect x="130" y="130" width="112" height="11" rx="5.5" fill="#e4e7f0"/>
                <rect x="130" y="150" width="70" height="8" rx="4" fill="#eff1f7"/>
                <circle cx="404" cy="136" r="9" fill="#d72638"/>
                <rect x="132" y="250" width="26" height="40" rx="6" fill="#bdd0f2"/>
                <rect x="170" y="226" width="26" height="64" rx="6" fill="#7b9fe0"/>
                <rect x="208" y="238" width="26" height="52" rx="6" fill="#bdd0f2"/>
                <rect x="246" y="196" width="26" height="94" rx="6" fill="#1b2f66"/>
                <rect x="284" y="214" width="26" height="76" rx="6" fill="#7b9fe0"/>
                <rect x="322" y="172" width="26" height="118" rx="6" fill="#d72638"/>
                <rect x="360" y="206" width="26" height="84" rx="6" fill="#bdd0f2"/>
                <polyline points="145,238 183,214 221,226 259,184 297,200 335,160 373,194" fill="none" stroke="#0b1b3f" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            </g>
            <g filter="url(#arte-sombra)">
                <rect x="352" y="292" width="148" height="76" rx="18" fill="#fff"/>
                <circle cx="384" cy="330" r="14" fill="#e3f5ea"/>
                <path d="M377 330l5 5 9-10" fill="none" stroke="#1f9d55" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>
                <rect x="408" y="318" width="68" height="9" rx="4.5" fill="#e4e7f0"/>
                <rect x="408" y="334" width="44" height="8" rx="4" fill="#eff1f7"/>
            </g>
        </svg>
    </div>
</section>

<section class="inicio-seccion" id="como-empezar" aria-labelledby="inicio-pasos">
    <h2 class="tk-seccion-titulo" id="inicio-pasos">Cómo empezar</h2>
    <ol class="pasos">
        <li class="paso">
            <h3>Elige una red</h3>
            <p>En el menú están TikTok, YouTube y Facebook. Cada una tiene su propio análisis.</p>
        </li>
        <li class="paso">
            <h3>Actualiza los datos</h3>
            <p>Pulsa «Actualizar datos». Necesita internet y puede tardar unos minutos; sigue aunque cierres la página.</p>
        </li>
        <li class="paso">
            <h3>Lee y decide</h3>
            <p>Empieza por el Resumen y los Horarios. Cada pantalla tiene una guía «¿Cómo leo esta pantalla?».</p>
        </li>
    </ol>
</section>

<section class="inicio-seccion" aria-labelledby="inicio-que">
    <h2 class="tk-seccion-titulo" id="inicio-que">Qué encontrarás</h2>
    <div class="inicio-rejilla">
        <article class="inicio-dato">
            <h3>Rendimiento</h3>
            <p>Qué publicaciones funcionan mejor y peor, con vistas e interacción por separado para no confundir alcance con respuesta.</p>
        </article>
        <article class="inicio-dato">
            <h3>Mejores horarios</h3>
            <p>Mapa de calor por día y hora, y comparación entre mañana, tarde y noche.</p>
        </article>
        <article class="inicio-dato">
            <h3>Contenido y hashtags</h3>
            <p>Clasificación automática por temática, hashtags que rinden y los que aparecen juntos.</p>
        </article>
        <article class="inicio-dato">
            <h3>Seguimiento de 30 días</h3>
            <p>Cómo crece cada publicación nueva durante su primer mes.</p>
        </article>
    </div>
</section>

<section class="inicio-seccion" aria-labelledby="inicio-redes">
    <h2 class="tk-seccion-titulo" id="inicio-redes">Redes disponibles</h2>
    <ul class="inicio-redes">
        <?php foreach ($plataformas as $clave => $p): ?>
            <li class="inicio-red">
                <span class="inicio-red-icono"><?php echo Inicio::icono($clave); ?></span>
                <strong><?php echo e($p['nombre']); ?></strong>
                <span class="badge <?php echo $p['activa'] ? 'badge-ok' : 'badge-info'; ?>"><?php echo $p['activa'] ? 'Disponible' : 'Próximamente'; ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
