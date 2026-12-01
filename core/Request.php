<?php
/**
 * Request parameters, validated. Nothing from the query string is trusted.
 * Параметры запроса с проверкой. Из строки запроса не берётся ничего без проверки.
 *
 * Every value that reaches the page comes through this class: a whitelist for the view,
 * a whitelist of category ids for the filters and a strict slug pattern for module pages.
 * Каждое значение, попадающее на страницу, проходит через этот класс: белый список для
 * вида, белый список категорий для фильтров и строгий шаблон для адресов страниц-модулей.
 */
declare(strict_types=1);

final class Request
{
    /**
     * Schedule view: list or calendar, anything else falls back to the list.
     * Вид расписания: список или календарь, остальное сводится к списку.
     */
    public static function view(): string
    {
        $view = $_GET['view'] ?? 'list';
        return is_string($view) && $view === 'calendar' ? 'calendar' : 'list';
    }

    /**
     * Selected categories, keeping only ids that exist in the config.
     * Выбранные категории: остаются только идентификаторы, которые есть в конфиге.
     *
     * @param array<int, string> $valid
     * @return array<int, string>
     */
    public static function filters(array $valid): array
    {
        $raw = $_GET['type'] ?? null;
        if (!is_array($raw)) {
            return [];
        }
        $clean = [];
        foreach ($raw as $value) {
            // Массив внутри массива (?type[]=a&type[b]=c) отбрасывается целиком.
            // A nested array (?type[]=a&type[b]=c) is dropped entirely.
            if (is_string($value) && in_array($value, $valid, true) && !in_array($value, $clean, true)) {
                $clean[] = $value;
            }
        }
        return $clean;
    }

    /**
     * Module page slug, or null. One segment, lowercase latin, digits, dash, underscore.
     * Адрес страницы-модуля или null: один сегмент, строчная латиница, цифры, дефис, подчёркивание.
     */
    public static function page(): ?string
    {
        $page = $_GET['p'] ?? null;
        if (!is_string($page)) {
            return null;
        }
        $page = strtolower(trim($page));
        return preg_match('~^[a-z0-9_-]{1,32}$~', $page) === 1 ? $page : null;
    }

    /**
     * Current address with changed parameters — the switcher links are built with it.
     * Текущий адрес с изменёнными параметрами: из него собираются ссылки-переключатели.
     *
     * @param array<string, string|int|null> $changes null removes the parameter
     */
    public static function query(array $changes = []): string
    {
        $params = $_GET;
        foreach ($changes as $key => $value) {
            if ($value === null) {
                unset($params[$key]);
            } else {
                $params[$key] = $value;
            }
        }
        $query = http_build_query($params);
        return $query === '' ? '?' : '?' . $query;
    }

    /**
     * Address of the current page without any query parameters, escaped later by the theme.
     * Адрес текущей страницы без параметров.
     */
    public static function baseUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $host = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
        // Имя хоста приходит из запроса, поэтому оставляем только допустимые символы.
        // The host comes from the request, so only allowed characters are kept.
        $host = preg_replace('~[^A-Za-z0-9.\-:\[\]]~', '', $host) ?: 'localhost';
        $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        return ($https ? 'https' : 'http') . '://' . $host . ($path !== '' ? $path : '/');
    }
}
