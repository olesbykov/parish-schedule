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
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo self::render($template, $vars);
    }
}
