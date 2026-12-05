<?php
/**
 * Theme rendering: a template file plus variables, captured into a string.
 * Рендер темы: файл шаблона и переменные, результат собирается в строку.
 *
 * Templates live in theme/ and never receive anything they were not given: no globals,
 * no constants to read by accident except through Config.
 * Шаблоны лежат в theme/ и не получают ничего лишнего: никаких глобальных переменных,
 * константы читаются только через Config.
 */
declare(strict_types=1);

final class View
{
    /**
     * Render theme/<template>.php with $vars and return the HTML.
     * Рендер theme/<template>.php с переменными, на выходе HTML.
     *
     * @param array<string, mixed> $vars
     */
    public static function render(string $template, array $vars = []): string
    {
        if (preg_match('~^[a-z][a-z0-9_-]*$~i', $template) !== 1) {
            throw new RuntimeException('Invalid theme template name: ' . $template);
        }
        return self::renderFile(BASE_PATH . '/theme/' . $template . '.php', $vars);
    }

    /**
     * Render a template that belongs to a module: modules/<id>/templates/<name>.php.
     * Рендер шаблона, принадлежащего модулю.
     *
     * A module's markup lives inside the module folder, so removing the module removes its
     * templates too and the theme never mentions a module by name.
     * Разметка модуля лежит внутри его папки: удалили модуль — ушли и его шаблоны, а тема
     * никогда не упоминает модуль по имени.
     *
     * @param array<string, mixed> $vars
     */
    public static function module(string $module, string $template, array $vars = []): string
    {
        $valid = '~^[a-z][a-z0-9_-]*$~i';
        if (preg_match($valid, $module) !== 1 || preg_match($valid, $template) !== 1) {
            throw new RuntimeException('Invalid module template: ' . $module . '/' . $template);
        }
        $file = BASE_PATH . '/modules/' . $module . '/templates/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('Module template not found: ' . $module . '/' . $template);
        }
        return self::renderFile($file, $vars);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private static function renderFile(string $file, array $vars): string
    {
        if (!is_file($file)) {
            throw new RuntimeException('Template not found: ' . $file);
        }
        // Шаблон не должен видеть переменные цикла вызывающего кода.
        // A template must not see the loop variables of the calling code.
        $vars = array_filter(
            $vars,
            static fn(string $key): bool => preg_match('~^[a-z][a-z0-9_]*$~i', $key) === 1,
            ARRAY_FILTER_USE_KEY
        );
        extract($vars, EXTR_SKIP);

        ob_start();
        try {
            require $file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string)ob_get_clean();
    }

    /**
     * Render a template and send it with the given status code.
     * Рендер шаблона и отправка с нужным кодом ответа.
     *
     * @param array<string, mixed> $vars
     */
    public static function send(string $template, array $vars = [], int $status = 200): void
    {
        self::sendHtml(self::render($template, $vars), $status);
    }

    /**
     * Send the 404 page and stop. One place for every "not found" branch.
     * Отправляет страницу 404 и завершает работу. Одно место на все ветки
     * «не найдено».
     *
     * The header menu and the copyright line are usually noise on an error page,
     * so both are hidden unless the parish asks for them in config.
     * Меню в шапке и строка копирайта на странице ошибки обычно лишние, поэтому
     * оба скрыты, если приход не включил их в конфиге.
     *
     * The page is sent with noindex and is never written to the page cache: a
     * scanner can generate thousands of junk addresses.
     * Страница отдаётся с noindex и никогда не попадает в кеш страниц: сканер
     * способен породить тысячи мусорных адресов.
     */
    public static function notFound(): never
    {
        $html = self::render('layout', [
            'title' => Lang::t('notfound.title') . ' · ' . Config::siteName(),
            'description' => Lang::t('notfound.text'),
            'body' => self::render('notfound'),
            'robots' => 'noindex',
            'show_nav' => Config::notFoundShowMenu(),
            'show_footer' => Config::notFoundShowCopyright(),
        ]);
        self::sendHtml($html, 404);
        exit;
    }

    /**
     * Send HTML that is already built, with an entity tag for cheap repeat visits.
     * Отправляет уже собранный HTML с меткой для дешёвых повторных заходов.
     *
     * The tag is the page cache key, so it changes exactly when the page changes
     * and a returning visitor gets an empty 304 instead of 200 KB.
     * Метка — это ключ кеша страницы, поэтому она меняется ровно тогда же, когда
     * и страница, а вернувшийся посетитель получает пустой 304 вместо 200 КБ.
     */
    public static function sendHtml(string $html, int $status = 200, string $etag = ''): void
    {
        $etag = $etag !== '' ? $etag : '"' . sha1($html) . '"';
        if (headers_sent()) {
            echo $html;
            return;
        }
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('ETag: ' . $etag);
        // Афиша меняется редко, поэтому минута браузерного кеша безопасна и снимает
        // часть запросов вовсе.
        // A schedule changes rarely, so a minute of browser cache is safe and removes
        // some requests altogether.
        header('Cache-Control: public, max-age=60');
        $sent = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        if ($status === 200 && $sent !== '' && $sent === $etag) {
            http_response_code(304);
            return;
        }
        echo $html;
    }
}
