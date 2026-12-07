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
        // Адрес страницы — один или два сегмента: `?p=news` и `?p=news/nazvanie`.
        // Второй сегмент нужен модулям со списком и отдельной записью; больше двух
        // не бывает, и вложенность глубже не появится от того, что её разрешить.
        // A page address is one or two segments: `?p=news` and `?p=news/title`.
        // The second segment serves modules with a list and a single entry; two is
        // the limit, and deeper nesting does not appear just because it is allowed.
        $page = strtolower(trim($page, "/ \t\n\r\0\x0B"));
        return preg_match('~^[a-z0-9_-]{1,32}(?:/[a-z0-9_-]{1,64})?$~', $page) === 1 ? $page : null;
    }

    /**
     * Event address id (?e=…), or null. Twelve lowercase hex characters.
     * Идентификатор события в адресе (?e=…) или null: двенадцать hex-символов.
     */
    public static function event(): ?string
    {
        $event = $_GET['e'] ?? null;
        if (!is_string($event)) {
            return null;
        }
        $event = strtolower(trim($event));
        return preg_match('~^[0-9a-f]{12}$~', $event) === 1 ? $event : null;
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

    /**
     * Base path of the site: the folder index.php lives in, with a trailing slash.
     * Базовый путь сайта: каталог, в котором лежит index.php, со слешем на конце.
     *
     * Addresses in the theme are built from it, so a page opened at a deep
     * address (/data/missing.xml) still finds the styles and the logo. A
     * relative "theme/style.css" would be looked up inside /data/ and the page
     * would come back unstyled.
     * Адреса в теме строятся от него, поэтому страница, открытая по глубокому
     * адресу (/data/missing.xml), всё равно находит стили и логотип. Относительный
     * "theme/style.css" искался бы внутри /data/, и страница осталась бы без
     * оформления.
     */
    public static function root(): string
    {
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir = str_replace('\\', '/', dirname($script));
        $dir = rtrim($dir, '/');
        return $dir === '' || $dir === '.' ? '/' : $dir . '/';
    }

    /**
     * Address of a page or a file relative to the site root.
     * Адрес страницы или файла относительно корня сайта.
     */
    public static function url(string $path): string
    {
        return self::root() . ltrim($path, '/');
    }

    /**
     * Full address of a file, with every path segment encoded.
     * Полный адрес файла, где каждый сегмент пути закодирован.
     *
     * Telegram and social networks fetch a picture by this address themselves, so it
     * must be absolute: a relative "/data/p.jpg" means nothing outside the site. File
     * names with spaces or Cyrillic ("расписание 02.11.jpeg") also have to be encoded,
     * otherwise the address is cut at the first space and the download fails.
     * Telegram и соцсети скачивают картинку по этому адресу сами, поэтому он должен
     * быть полным: относительный «/data/p.jpg» вне сайта ничего не значит. Имена
     * файлов с пробелами или кириллицей («расписание 02.11.jpeg») тоже нужно
     * кодировать, иначе адрес обрывается на первом пробеле и скачивание падает.
     */
    public static function absolute(string $path): string
    {
        $encoded = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
        $site = rtrim(trim(Config::string('SITE_URL')), '/');
        if ($site !== '') {
            return $site . '/' . $encoded;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
        $host = (string)preg_replace('~[^A-Za-z0-9.\-:\[\]]~', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
        return $scheme . '://' . ($host !== '' ? $host : 'localhost') . self::root() . $encoded;
    }
}
