<?php
/**
 * Ayudas para quien usa el programa: recorrido de la página, «¿Cómo leo esta pantalla?» y términos con explicación.
 * Los textos están aquí, juntos, para poder revisarlos y corregirlos sin tocar las pantallas.
 */

const REDES_NOMBRE = ['tiktok' => 'TikTok', 'youtube' => 'YouTube', 'facebook' => 'Facebook'];

/** Texto de ayuda de cada pantalla: [clave => [frase de introducción, [puntos]]]. */
function guias_textos(): array
{
    $tipica = '«Vistas típicas» es lo que consigue un video normal de la cuenta: la mitad logra más y la mitad menos. Sirve más que el promedio, que lo suben unos pocos videos muy vistos.';
    $interaccion = '«Interacción» mide cuánto reacciona la gente: me gusta, comentarios, compartidos y guardados, divididos entre las vistas. Un video puede tener pocas vistas y mucha interacción.';
    $virales = 'El interruptor «No contar videos virales» deja fuera de las cifras los videos que se dispararon muy por encima del resto, para que no inflen los promedios. Siguen visibles en la lista de virales.';
    $muestra = 'Para comparar se necesitan al menos 5 videos en cada grupo; si hay menos, se marca «poca muestra» y no se saca conclusión.';

    return [
        'tiktok.panel' => ['Aquí ves cómo va la cuenta en conjunto.', [
            'En «Fechas a analizar» eliges desde y hasta cuándo: todas las pestañas de TikTok usan solo los videos publicados en esas fechas.',
            'Las tarjetas de arriba son totales de los videos analizados.',
            $tipica,
            '«Hallazgos principales» resume cuándo y qué publicar, según el historial.',
            $virales,
        ]],
        'tiktok.rendimiento' => ['Qué videos funcionaron mejor, cuáles peor y cuáles se salen de lo normal.', [
            $interaccion,
            'Los videos recientes todavía están sumando vistas, por eso en los rankings solo entran los que ya cumplieron unos días.',
            'Una publicación «extraordinaria» tiene una cifra muy por encima de lo habitual. Indica que pasó, no por qué pasó.',
        ]],
        'tiktok.horarios' => ['Cuándo conviene publicar.', [
            'Cuanto más oscuro es un cuadro del mapa, más vistas típicas tienen los videos de ese día y hora.',
            $muestra,
            'Las horas son de La Paz.',
        ]],
        'tiktok.contenido' => ['De qué temas se publica y cuáles rinden más.', [
            'Cada video se clasifica solo por tema, según su texto y sus hashtags.',
            'Los hashtags se ordenan por lo que rinden, no solo por cuánto se usan.',
            '«Poco usados que rinden bien» son pistas: hay pocos videos, así que no son una conclusión.',
        ]],
        'tiktok.estrategia' => ['Una ayuda para preparar tu próxima publicación.', [
            'Escribe de qué tratará el video y el programa propone hashtags según lo que funcionó antes.',
            'Cada sugerencia explica por qué se propone.',
            'Son ideas basadas en el pasado de la cuenta; la decisión final es tuya.',
        ]],
        'tiktok.evolucion' => ['Cómo crecen las cifras de un video con el paso de los días.', [
            'Cada vez que se actualizan los datos se guarda una lectura de las vistas y las reacciones.',
            'La curva aparece cuando un video tiene dos lecturas o más.',
            'Los videos nuevos se siguen durante sus primeros 30 días.',
        ]],
        'tiktok.videos' => ['La lista completa de videos.', [
            'Pulsa el título de una columna para ordenar por ella.',
            'Usa la búsqueda y los filtros para encontrar un video; «Limpiar» los quita.',
            'Pulsa el texto de un video para abrirlo en TikTok.',
        ]],

        'youtube.panel' => ['Aquí ves cómo va el canal en conjunto.', [
            'Las tarjetas de arriba son totales de todos los videos leídos.',
            $tipica,
            '«Hallazgos principales» resume qué formato y qué horario rinden mejor.',
            $virales,
        ]],
        'youtube.rendimiento' => ['Qué formatos, duraciones y videos funcionan mejor.', [
            'Separa los videos largos, los Shorts y los directos, porque se comportan distinto.',
            $interaccion,
            $muestra,
        ]],
        'youtube.horarios' => ['Cuándo conviene publicar.', [
            'Cuanto más oscuro es un cuadro del mapa, más vistas típicas tienen los videos de ese día y hora.',
            $muestra,
            'Las horas son de La Paz.',
        ]],
        'youtube.contenido' => ['De qué temas se publica y cuáles rinden más.', [
            'Cada video se clasifica solo por tema, según su título y sus etiquetas.',
            'También se compara usar o no subtítulos, capítulos o etiquetas.',
            'Las cifras con pocos videos son pistas, no conclusiones.',
        ]],
        'youtube.seguimiento' => ['Cómo crece cada video durante su primer mes.', [
            'Cada actualización guarda una lectura de las vistas y los me gusta.',
            '«Vistas por día» es el promedio desde que se publicó; «Ritmo reciente» es lo que ganó entre la primera y la última lectura.',
            'La curva aparece cuando un video tiene dos lecturas o más.',
        ]],
        'youtube.videos' => ['La lista completa de videos.', [
            'Pulsa el título de una columna para ordenar por ella.',
            'Filtra por formato, tema o categoría; «Limpiar» quita los filtros.',
            'En «Videos virales» puedes ver solo los que se dispararon, o esconderlos.',
        ]],
        'youtube.recomendaciones' => ['Ideas para tu próximo video o Short.', [
            'Escribe de qué tratará y el programa sugiere hashtags según lo que funcionó antes.',
            'Las tendencias del día vienen de Google Trends; son búsquedas en crecimiento, no una lista oficial.',
            'Si no hay internet, las tendencias no se actualizan.',
        ]],

        'facebook.panel' => ['Facebook entrega pocos datos de cada publicación, por eso este módulo es sencillo.', [
            'No muestra las vistas de cada publicación: la medida principal son las interacciones (reacciones + comentarios + compartidos).',
            '«Interacciones típicas» es lo que consigue una publicación normal: la mitad logra más y la mitad menos.',
            'Algunas publicaciones solo tienen las reacciones leídas; sus comentarios y compartidos pueden figurar como 0.',
        ]],
        'facebook.horarios' => ['Cuándo mejor responde la audiencia.', [
            'Compara las interacciones típicas según el momento del día y el día de la semana.',
            $muestra,
        ]],
        'facebook.publicaciones' => ['La lista de publicaciones.', [
            'Pulsa el título de una columna para ordenar por ella.',
            'Busca por texto o filtra por formato (foto, video, reel, enlace).',
        ]],
        'facebook.seguimiento' => ['Cómo crecen las publicaciones de los últimos 30 días.', [
            'Cada actualización guarda una lectura de las reacciones, comentarios y compartidos.',
            'La curva aparece cuando una publicación tiene dos lecturas o más.',
        ]],
    ];
}

/** Recuadro plegable «¿Cómo leo esta pantalla?». Se abre solo la primera vez que se visita cada pantalla. */
function guia_html(string $red, string $seccion): string
{
    $guia = guias_textos()[$red . '.' . $seccion] ?? null;
    if ($guia === null) {
        return '';
    }

    $puntos = '';
    foreach ($guia[1] as $punto) {
        $puntos .= '<li>' . e($punto) . '</li>';
    }

    return '<details class="guia" data-guia="' . e($red . '.' . $seccion) . '">'
        . '<summary>¿Cómo leo esta pantalla?</summary>'
        . '<div class="guia-cuerpo"><p>' . e($guia[0]) . '</p><ul>' . $puntos . '</ul></div>'
        . '</details>';
}

/** Recorrido «Menú › TikTok › Rendimiento». $niveles: [[texto, ruta|null], …]; el último no lleva enlace. */
function migas_html(array $niveles): string
{
    $html = '<nav class="migas" aria-label="Dónde estás"><a href="' . e(url('menu')) . '">Menú</a>';
    $ultimo = count($niveles) - 1;
    foreach ($niveles as $i => [$texto, $ruta]) {
        $html .= '<span class="migas-separador" aria-hidden="true">›</span>';
        $html .= ($ruta !== null && $i !== $ultimo)
            ? '<a href="' . e(url($ruta)) . '">' . e($texto) . '</a>'
            : '<span aria-current="page">' . e($texto) . '</span>';
    }
    return $html . '</nav>';
}

/** Circulito «?» que explica un término al pasar el cursor o con el teclado. */
function ayuda_termino(string $texto): string
{
    return '<span class="ayuda" tabindex="0" role="note" aria-label="' . e($texto) . '" data-ayuda="' . e($texto) . '">?</span>';
}

/** «hace 3 h», «hace 2 d»… a partir de una fecha de la base de datos. */
function hace_tiempo(?string $fecha): string
{
    if (!$fecha) {
        return '—';
    }
    $s = max(0, time() - (int)strtotime($fecha));
    if ($s < 90) {
        return 'hace un momento';
    }
    if ($s < 3600) {
        return 'hace ' . intdiv($s, 60) . ' min';
    }
    return $s < 86400 ? 'hace ' . intdiv($s, 3600) . ' h' : 'hace ' . intdiv($s, 86400) . ' d';
}
