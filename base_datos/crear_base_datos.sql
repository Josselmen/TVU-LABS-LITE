CREATE DATABASE IF NOT EXISTS tvumsa_tiktok CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tvumsa_tiktok;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(150) NOT NULL UNIQUE,
    clave VARCHAR(255) NOT NULL,
    intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    bloqueado_hasta DATETIME NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS videos (
    video_id VARCHAR(25) NOT NULL PRIMARY KEY,
    url VARCHAR(255) NULL,
    publicado_en DATETIME NULL,
    descripcion TEXT NULL,
    hashtags TEXT NULL,
    duracion INT UNSIGNED NULL,
    vistas INT UNSIGNED NULL,
    likes INT UNSIGNED NULL,
    comentarios INT UNSIGNED NULL,
    compartidos INT UNSIGNED NULL,
    guardados INT UNSIGNED NULL,
    portada VARCHAR(1000) NULL,
    fijado TINYINT(1) NOT NULL DEFAULT 0,
    sonido VARCHAR(255) NULL,
    sonido_original TINYINT(1) NOT NULL DEFAULT 0,
    cuenta VARCHAR(60) NULL,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_videos_publicado (publicado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS actualizaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inicio DATETIME NOT NULL,
    fin DATETIME NULL,
    estado VARCHAR(20) NOT NULL,
    etapa VARCHAR(30) NOT NULL DEFAULT '',
    mensaje VARCHAR(500) NOT NULL DEFAULT '',
    latido DATETIME NOT NULL,
    videos_total INT UNSIGNED NULL,
    videos_nuevos INT UNSIGNED NULL,
    usuario_id INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS metricas_historial (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    video_id VARCHAR(25) NOT NULL,
    capturado_en DATETIME NOT NULL,
    vistas INT UNSIGNED NULL,
    likes INT UNSIGNED NULL,
    comentarios INT UNSIGNED NULL,
    compartidos INT UNSIGNED NULL,
    guardados INT UNSIGNED NULL,
    INDEX idx_historial_video (video_id, capturado_en),
    INDEX idx_historial_fecha (capturado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- YouTube (tablas propias; TikTok no se toca)

CREATE TABLE IF NOT EXISTS yt_canal (
    canal_id VARCHAR(30) NOT NULL PRIMARY KEY,
    handle VARCHAR(100) NULL,
    titulo VARCHAR(200) NULL,
    descripcion TEXT NULL,
    suscriptores INT UNSIGNED NULL,
    videos_total INT UNSIGNED NULL,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS yt_videos (
    video_id VARCHAR(15) NOT NULL PRIMARY KEY,
    url VARCHAR(255) NULL,
    tipo VARCHAR(12) NOT NULL DEFAULT 'video',
    titulo VARCHAR(300) NULL,
    descripcion TEXT NULL,
    hashtags TEXT NULL,
    etiquetas TEXT NULL,
    publicado_en DATETIME NULL,
    duracion INT UNSIGNED NULL,
    vistas INT UNSIGNED NULL,
    likes INT UNSIGNED NULL,
    comentarios INT UNSIGNED NULL,
    categoria VARCHAR(60) NULL,
    portada VARCHAR(1000) NULL,
    subtitulos TINYINT(1) NOT NULL DEFAULT 0,
    capitulos TINYINT(1) NOT NULL DEFAULT 0,
    resolucion INT UNSIGNED NULL,
    detalle_completo TINYINT(1) NOT NULL DEFAULT 0,
    leido_en DATETIME NULL,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_yt_videos_publicado (publicado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS yt_metricas_historial (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    video_id VARCHAR(15) NOT NULL,
    capturado_en DATETIME NOT NULL,
    vistas INT UNSIGNED NULL,
    likes INT UNSIGNED NULL,
    comentarios INT UNSIGNED NULL,
    INDEX idx_yt_historial_video (video_id, capturado_en),
    INDEX idx_yt_historial_fecha (capturado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS yt_actualizaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inicio DATETIME NOT NULL,
    fin DATETIME NULL,
    estado VARCHAR(20) NOT NULL,
    etapa VARCHAR(30) NOT NULL DEFAULT '',
    mensaje VARCHAR(500) NOT NULL DEFAULT '',
    latido DATETIME NOT NULL,
    videos_total INT UNSIGNED NULL,
    videos_nuevos INT UNSIGNED NULL,
    capturas INT UNSIGNED NULL,
    origen VARCHAR(12) NOT NULL DEFAULT 'manual',
    usuario_id INT UNSIGNED NULL,
    INDEX idx_yt_act_estado (estado, inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Facebook

CREATE TABLE IF NOT EXISTS fb_pagina (
    slug VARCHAR(120) NOT NULL PRIMARY KEY,
    nombre VARCHAR(200) NULL,
    seguidores INT UNSIGNED NULL,
    me_gusta INT UNSIGNED NULL,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fb_posts (
    post_id VARCHAR(120) NOT NULL PRIMARY KEY,
    url VARCHAR(600) NULL,
    tipo VARCHAR(12) NOT NULL DEFAULT 'texto',
    texto TEXT NULL,
    hashtags TEXT NULL,
    publicado_en DATETIME NULL,
    duracion INT UNSIGNED NULL,
    reacciones INT UNSIGNED NULL,
    comentarios INT UNSIGNED NULL,
    compartidos INT UNSIGNED NULL,
    alcance INT UNSIGNED NULL,
    visualizaciones INT UNSIGNED NULL,
    desglose TEXT NULL,
    portada VARCHAR(1000) NULL,
    origen VARCHAR(8) NOT NULL DEFAULT 'scrap',
    leido_en DATETIME NULL,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_fb_posts_publicado (publicado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fb_metricas_historial (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id VARCHAR(120) NOT NULL,
    capturado_en DATETIME NOT NULL,
    reacciones INT UNSIGNED NULL,
    comentarios INT UNSIGNED NULL,
    compartidos INT UNSIGNED NULL,
    INDEX idx_fb_historial_post (post_id, capturado_en),
    INDEX idx_fb_historial_fecha (capturado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fb_actualizaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inicio DATETIME NOT NULL,
    fin DATETIME NULL,
    estado VARCHAR(20) NOT NULL,
    etapa VARCHAR(30) NOT NULL DEFAULT '',
    mensaje VARCHAR(500) NOT NULL DEFAULT '',
    latido DATETIME NOT NULL,
    posts_total INT UNSIGNED NULL,
    posts_nuevos INT UNSIGNED NULL,
    capturas INT UNSIGNED NULL,
    origen VARCHAR(12) NOT NULL DEFAULT 'manual',
    usuario_id INT UNSIGNED NULL,
    INDEX idx_fb_act_estado (estado, inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tendencias del día (Google Trends) para las recomendaciones de hashtags
CREATE TABLE IF NOT EXISTS tendencias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fecha DATE NOT NULL,
    pais CHAR(2) NOT NULL,
    termino VARCHAR(150) NOT NULL,
    hashtag VARCHAR(100) NOT NULL,
    trafico INT UNSIGNED NOT NULL DEFAULT 0,
    noticia VARCHAR(300) NOT NULL DEFAULT '',
    noticia_url VARCHAR(500) NOT NULL DEFAULT '',
    fuente VARCHAR(100) NOT NULL DEFAULT '',
    capturado_en DATETIME NOT NULL,
    UNIQUE KEY uq_tendencia (fecha, pais, hashtag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
