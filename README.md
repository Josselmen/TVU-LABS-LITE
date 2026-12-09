# TV UMSA Lab · Análisis de redes

Panel web para analizar el rendimiento de las redes de la TV universitaria. Solo usa **PHP + MySQL** (XAMPP). **TikTok**, **YouTube** y **Facebook** tienen análisis. Los datos de TikTok los recolecta `recursos/capcher.php` los de YouTube `recursos/youtube/scrap.php` y los de Facebook `recursos/facebook/fb_scroll.php`.

## Datos de conexión a la base de datos

Se configuran en [configuracion.php](configuracion.php) (base `tvumsa_tiktok`, servidor `127.0.0.1`, usuario `root`, sin contraseña; el puerto actual del archivo es `3307`, cámbialo si tu MySQL usa otro). Es el único lugar donde se escribe la conexión.

## Instalación

1. Copia esta carpeta a `C:\xampp\htdocs\TV-UMSA-TIKTOK`.
2. Enciende **Apache** y **MySQL** en XAMPP.
3. Crea la base con `base_datos/crear_base_datos.sql` (phpMyAdmin → Importar, o `C:\xampp\mysql\bin\mysql.exe -u root < base_datos\crear_base_datos.sql`).
4. Inserta usuario y videos: `C:\xampp\php\php.exe base_datos\insertar_datos.php`
5. Abre http://localhost/TV-UMSA-TIKTOK/ e ingresa con `admin@tvumsa.bo` / `admin123` (cambia la contraseña después).

Si ya tenías la base creada no hace falta repetirlo: las tablas nuevas (`metricas_historial` y las de YouTube, `yt_*`) se crean solas.

## Cómo se usa

Portada → **Ingresar** → **Menú** (TikTok, YouTube, Facebook) → TikTok.

Pestañas de TikTok:

| Pestaña | Qué muestra |
|---|---|
| Resumen | Indicadores, hallazgos, evolución por mes y año, videos virales |
| Rendimiento | Promedios, récords por métrica, mejores y peores, publicaciones extraordinarias |
| Horarios | Madrugada/mañana/tarde/noche, días, mapa de calor, mejores franjas, duración |
| Contenido | Clasificación automática por tema, temas emergentes, hashtags (mejores, peores, juntos, poco usados), audio |
| Estrategia | Recomendador de hashtags para una nueva publicación e ideas de contenido según el historial |
| Evolución | Cuánto crece cada video entre una recolección y otra |
| Videos | Explorador con búsqueda, filtro por año, categoría y videos virales |

**Fechas a analizar**: sobre el interruptor, eliges *Desde* y *Hasta*; todas las pestañas de TikTok usan solo los videos publicados en ese rango (se recuerda hasta pulsar *Ver todas las fechas*).

**No contar videos virales**: es el interruptor que está bajo las pestañas y viene **activado**. Deja fuera de las cifras los videos con 20 veces más vistas que un video típico, o más; siguen visibles en el Resumen. El explorador de Videos tiene su propio filtro y muestra todo por defecto. En las pantallas, «vistas típicas» es la mediana: la mitad de los videos logra más y la mitad menos.

**Recolección**: un solo botón (*Recolectar datos* / *Continuar recolección*) y un contador **Recuperados**. Sigue en segundo plano aunque cierres la página.

- Busca los videos nuevos arriba del perfil.
- Si una recolección se cortó a medias, `recoleccion_estado.json` recuerda desde dónde seguir y qué IDs aún no tienen métricas; la siguiente recolección continúa **ID por ID** hasta igualar `videos_info.json` con `video_ids_completo.txt`. El avance se guarda cada pocos videos.
- **Seguimiento del primer mes:** los videos publicados en los últimos 30 días (`ventana_dias`) se vuelven a leer en cada recolección y se guarda una captura de sus métricas (como máximo cada 6 h, aunque no cambien; después del mes solo si cambian). **Cierre del mes:** si un video ya cumplió los 30 días y su última lectura es anterior (no se actualizó a tiempo), se lee una vez más y se guarda esa cifra; los demás antiguos no se vuelven a tocar. Un video recién publicado se detecta y se sigue solo; la curva se ve en la pestaña Evolución.
- **Automática:** al abrir una pantalla de TikTok, si la última recolección tiene más de `auto_horas` (12) se lanza sola. Se apaga con `auto_horas => 0`.
- Un ID que falla 3 veces (video borrado o privado) deja de insistirse.
- Si TikTok bloquea o el archivo queda con menos videos, se restaura el respaldo.

`capcher.php` también se puede ejecutar a mano desde `recursos`: `php capcher.php --user=tvu_umsa_lp`. Crea ahí `cookies_jar.txt`: no lo compartas.

## YouTube

Pestañas: **Resumen**, **Rendimiento** (por formato —video, Short, directo—, por duración, ritmo de vistas por día, extraordinarias), **Horarios**, **Contenido** (temas, categoría de YouTube, subtítulos/capítulos/etiquetas, ideas), **Seguimiento** y **Videos** (explorador con filtros por formato, tema y categoría). El interruptor de videos virales funciona igual que en TikTok.

**Seguimiento de 30 días.** Cada actualización busca videos nuevos y vuelve a leer las vistas y los me gusta de todos los videos publicados en los últimos 30 días (`ventana_dias`). **Cierre del mes:** si un video ya cumplió los 30 días y su última lectura es anterior (no se actualizó a tiempo), se lee una vez más; los demás antiguos no se vuelven a tocar (se puede pedir con `viejos_dias`, apagado en 0 porque con miles de videos provoca bloqueos). Cada lectura se guarda como una *captura* en `yt_metricas_historial`: dentro de los 30 días se guarda aunque no haya cambiado (como máximo cada 6 h); después, solo si cambió. La pestaña Seguimiento muestra los videos subidos recientemente, su ritmo y la curva de cada uno.

**Cómo se actualiza (persistente y reanudable):**

- Botón **Actualizar datos** / **Continuar actualización** (corre en segundo plano aunque cierres la página).
- **Automática**: al abrir una pantalla de YouTube, si la última actualización tiene más de `auto_horas` (12) se lanza sola. Se apaga con `auto_horas => 0`.
- **Programador de tareas / cron** (sin abrir la página): `php youtube/ejecutor.php auto`.
- `php youtube/ejecutor.php importar` pasa los JSON de `recursos/youtube/` a la base sin conectarse a YouTube.
- Si se corta a medias, `recursos/youtube/recoleccion_estado.json` guarda el cursor de cada pestaña (videos, shorts, directos) y los IDs sin leer; la siguiente actualización continúa. Cada ejecución desde la web tiene un tope de `minutos_maximos` (120).
- La base solo guarda los videos **leídos por completo**; el análisis se amplía a medida que se leen más (los más recientes primero). La pantalla avisa cuántos faltan.
- Antes de cada captura se respalda `videos_info.json`; si el resultado queda con menos videos, se restaura.
- El análisis calculado se guarda en `recursos/youtube/cache/` (se renueva solo al cambiar los datos).

**Límites de los datos de YouTube:** no hay compartidos ni guardados, y el recolector no lee comentarios, así que la interacción es me gusta sobre vistas. YouTube limita la velocidad de lectura (unos 50 a 500 videos por minuto): un canal con miles de videos tarda varias tandas en completarse.

## Facebook

Es un módulo pequeño, porque Facebook entrega pocos datos de cada publicación. Pestañas:

| Pestaña | Qué muestra |
|---|---|
| Resumen | Interacciones, reacciones, comentarios, compartidos, formatos y las 5 mejores publicaciones |
| Horarios | Momento del día y día de la semana |
| Publicaciones | Lista con búsqueda y filtro por formato |
| Seguimiento | Cómo crecen las publicaciones de los últimos 30 días |

Facebook no publica las vistas de cada publicación, así que la medida principal son las **interacciones** (reacciones + comentarios + compartidos).

**Cómo traer los datos.** En `configuracion.php` pon `facebook → pagina` y deja las cookies de una sesión (formato Netscape) en `recursos/facebook/cookies_fb.txt`. Después: botón *Actualizar datos* o `php facebook/ejecutor.php auto`. Abre Edge o Chrome sin ventana (necesita Node.js 22 o posterior), baja por las pestañas de la página una vez cada 6 segundos y guarda lo que aparece. Tarda hasta unos 25 minutos (`scroll_pausa` y `scroll_bajadas` en la configuración). La actualización automática viene apagada (`auto_horas` = 0).

**Advertencias del recolector:**
- Las cookies dan acceso completo a la cuenta: no las compartas ni las subas (están en `.gitignore`). Usa una cuenta que no sea la personal.
- Automatizar una cuenta va contra las condiciones de Facebook, que puede pedir verificación o restringirla. El navegador no se disfraza; si Facebook pide sesión o verificación, el programa se detiene.
- El perfil temporal del navegador (contiene la sesión) se crea en la carpeta temporal, o en otro disco si queda poco espacio, y se borra al terminar.
- `scrap_fb.php` es el recolector anterior: usaba `mbasic.facebook.com`, que Facebook retiró, y ya no se utiliza.

## Recomendaciones, Shorts y tendencias

- **Shorts.** Un video es Short si YouTube lo lista en la pestaña Shorts del canal, o si es vertical y corto (hasta 3 minutos desde el 15/10/2024, 1 minuto antes). La duración sola no basta.
- **YouTube → Recomendaciones:** estado de los Shorts y de los hashtags, sugerencia de hashtags para un video descrito en texto y una línea lista para copiar. TikTok → Estrategia tiene la misma línea y las mismas tendencias.
- **Tendencias del día:** se leen del canal RSS público de Google Trends del país indicado en `configuracion.php` (`tendencias → pais`). La primera vez que se abre una de esas pantallas cada día se guarda la lista nueva. Para que se guarde aunque nadie entre, programa `php tendencias/ejecutor.php` una vez al día. Son búsquedas en crecimiento, no una lista oficial de hashtags virales: úsalas solo si la publicación trata de ese tema.

## Análisis y sus límites

- La **clasificación por tema** lee descripción y hashtags con un diccionario de palabras clave (en `tiktok/clasificador.php`, editable). No usa IA externa ni envía datos a ningún servicio, y no ve el contenido audiovisual.
- Los **hashtags sugeridos** y las **ideas** salen del historial de la cuenta. Muestran evidencia, no predicen visualizaciones.
- Las comparaciones piden una muestra mínima de 5 videos; con menos se marca «poca muestra».
- La **evolución** empieza a llenarse desde la primera recolección posterior a esta versión; se guarda una captura solo si las métricas cambiaron.
- No se analizan comentarios (el panel tiene su cantidad, no su texto) ni retención de reproducción.

## Programa para Windows (instalador)

Para usar la aplicación en otras computadoras sin XAMPP ni servidor: un instalador para Windows 10/11 de 64 bits que lleva PHP, Apache, MariaDB y Node.js dentro.

```
powershell -ExecutionPolicy Bypass -File empaquetado\construir.ps1              (incluye las cookies de Facebook)
powershell -ExecutionPolicy Bypass -File empaquetado\construir.ps1 -SinCookies
```

Requisitos en el equipo que arma: XAMPP con MySQL encendido, Node.js 22 o posterior, Inno Setup (`-Iscc` indica dónde está) y git. El resultado queda en `D:\TVUMSALab_build\salida` (`-Destino` lo cambia). Se copian los archivos del proyecto que están en git, los datos recolectados y la base de datos actual.

En el equipo del usuario, `TVUMSALab.exe` enciende todo, escucha solo en `127.0.0.1`, guarda un respaldo en cada apertura (conserva 14) y apaga la base al salir. Cada equipo tiene sus propios datos. Las instrucciones para quien lo usa están en `empaquetado/LEEME.txt`.

**El instalador con cookies da acceso completo a la cuenta de Facebook a quien lo tenga.** No lo publiques ni lo envíes fuera del equipo de trabajo.

## Estructura

```
index.php            entrada única y rutas
configuracion.php    base de datos, cuenta de TikTok, zona horaria
nucleo/              conexión a MySQL y funciones comunes
acceso/              inicio de sesión
inicio/              portada, menú de redes y apartados vacíos (YouTube, Facebook)
tiktok/              controlador, modelo (SQL), analisis, clasificador, rendimiento,
                     estrategia, historial, actualizador y vistas
youtube/             lo mismo para YouTube (reutiliza el motor de análisis de TikTok)
facebook/            versión reducida para Facebook
diseno/              plantilla, estilos, JavaScript y Chart.js
recursos/            capcher.php (TikTok), youtube/scrap.php y facebook/fb_scroll.php + scroll.js, con sus datos
base_datos/          crear_base_datos.sql e insertar_datos.php
pruebas/             probar.php (TikTok), probar_youtube.php y probar_facebook.php
```

## Base de datos

`usuarios`, `videos`, `actualizaciones` (estado de cada recolección) y `metricas_historial` (capturas de métricas en el tiempo).
YouTube: `yt_canal`, `yt_videos`, `yt_actualizaciones` y `yt_metricas_historial`.
Facebook: `fb_pagina`, `fb_posts`, `fb_actualizaciones` y `fb_metricas_historial`.

## Pruebas

`C:\xampp\php\php.exe pruebas\probar.php` (usan la base de datos y deshacen todo lo que escriben). Para YouTube: `pruebas/probar_youtube.php`.
