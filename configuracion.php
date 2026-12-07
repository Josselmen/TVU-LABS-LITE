<?php

return [
    'base_datos' => [
        'host' => '127.0.0.1',
        'puerto' => 3307,
        'nombre' => 'tvumsa_tiktok',
        'usuario' => 'root',
        'clave' => '',
    ],
    'tiktok' => [
        'cuenta' => 'tvu_umsa_lp',
        'minutos_maximos' => 45,
        // Seguimiento: un video recién publicado se vuelve a leer en cada actualización durante sus primeros N días.
        'ventana_dias' => 30,
        // La pantalla de TikTok lanza sola una actualización si la última tiene más de estas horas (0 = apagado).
        'auto_horas' => 12,
    ],
    'youtube' => [
        'canal' => '@televisionuniversitarialap6757',
        'minutos_maximos' => 120,
        // Seguimiento: cada video se lee durante sus primeros N días y, si al cumplirlos faltó la lectura, una vez más.
        'ventana_dias' => 30,
        // Además, releer los ya cerrados cada tantos días (0 = no; con miles de videos provoca bloqueos de YouTube).
        'viejos_dias' => 0,
        // La pantalla de YouTube lanza sola una actualización si la última tiene más de estas horas (0 = apagado).
        'auto_horas' => 12,
        // Si la última actualización quedó a medias (por ejemplo, YouTube frenó las lecturas), se reintenta pasadas estas horas.
        'reintento_horas' => 2,
    ],
    'facebook' => [
        // Nombre de la página tal como aparece en su dirección: facebook.com/ESTE_NOMBRE
        'pagina' => 'TVU.UMSA.LP',
        // Cookies de una sesión de Facebook (formato Netscape). Es la llave de la cuenta: no se sube a Git ni se comparte.
        'cookies' => 'recursos/facebook/cookies_fb.txt',
        'minutos_maximos' => 60,
        // Recolección por scroll: segundos entre una bajada y otra (mínimo 4) y tope de bajadas por pestaña.
        'scroll_pausa' => 6,
        'scroll_bajadas' => 60,
        'ventana_dias' => 30,
        'viejos_dias' => 7,
        // Actualización automática al abrir el panel (solo si hay página y cookies). 0 = apagado.
        // Apagada: cada corrida usa tu cuenta; mejor lanzarla a mano con «Actualizar datos».
        'auto_horas' => 0,
        'reintento_horas' => 6,
    ],
    'tendencias' => [
        // País (código de 2 letras) del que se leen las búsquedas del día en Google Trends.
        'pais' => 'BO',
    ],
    'zona_horaria' => 'America/La_Paz',
    'depuracion' => false,
];
