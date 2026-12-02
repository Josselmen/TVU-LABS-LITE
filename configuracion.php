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
        // Seguimiento: cada video se vigila durante sus primeros N días; los más antiguos se releen cada «viejos_dias».
        'ventana_dias' => 30,
        'viejos_dias' => 7,
        // La pantalla de YouTube lanza sola una actualización si la última tiene más de estas horas (0 = apagado).
        'auto_horas' => 12,
        // Si la última actualización quedó a medias (por ejemplo, YouTube frenó las lecturas), se reintenta pasadas estas horas.
        'reintento_horas' => 2,
    ],
    'zona_horaria' => 'America/La_Paz',
    'depuracion' => false,
];
