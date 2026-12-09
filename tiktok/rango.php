<?php

/**
 * Rango de fechas de publicación que entra en el análisis de TikTok.
 * Se recuerda en la sesión para que valga en todas las pestañas hasta que se quite.
 * Un rango es ['desde' => 'AAAA-MM-DD' o '', 'hasta' => 'AAAA-MM-DD' o ''].
 */
class RangoFechas
{
    private const CLAVE = 'tk_rango';

    /** Aplica lo que venga en la dirección (?desde=&hasta= o ?rango=todo) y devuelve el rango vigente. */
    public static function actual(): array
    {
        if (($_GET['rango'] ?? '') === 'todo') {
            unset($_SESSION[self::CLAVE]);
        } elseif (isset($_GET['desde']) || isset($_GET['hasta'])) {
            $_SESSION[self::CLAVE] = self::crear($_GET['desde'] ?? '', $_GET['hasta'] ?? '');
        }

        return $_SESSION[self::CLAVE] ?? ['desde' => '', 'hasta' => ''];
    }

    /** Descarta fechas mal escritas y, si vienen al revés, las intercambia. */
    public static function crear($desde, $hasta): array
    {
        $desde = self::fechaValida($desde);
        $hasta = self::fechaValida($hasta);
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        return ['desde' => $desde, 'hasta' => $hasta];
    }

    private static function fechaValida($valor): string
    {
        if (!is_string($valor) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m)) {
            return '';
        }

        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $valor : '';
    }

    public static function activo(array $rango): bool
    {
        return $rango['desde'] !== '' || $rango['hasta'] !== '';
    }

    /** Videos publicados dentro del rango (los dos días de los extremos incluidos). */
    public static function filtrar(array $videos, array $rango): array
    {
        if (!self::activo($rango)) {
            return $videos;
        }

        return array_values(array_filter($videos, fn($v) => $v['fecha'] !== ''
            && ($rango['desde'] === '' || $v['fecha'] >= $rango['desde'])
            && ($rango['hasta'] === '' || $v['fecha'] <= $rango['hasta'])));
    }

    /** «del 01/03/2026 al 31/03/2026», «desde el …» o «hasta el …». */
    public static function texto(array $rango): string
    {
        $f = fn(string $fecha) => date('d/m/Y', strtotime($fecha));

        if ($rango['desde'] !== '' && $rango['hasta'] !== '') {
            return 'del ' . $f($rango['desde']) . ' al ' . $f($rango['hasta']);
        }
        if ($rango['desde'] !== '') {
            return 'desde el ' . $f($rango['desde']);
        }

        return $rango['hasta'] !== '' ? 'hasta el ' . $f($rango['hasta']) : '';
    }
}
