<?php
/**
 * Module settings on disk: read, write, and the PHP export in between.
 * Настройки модулей на диске: чтение, запись и экспорт в PHP между ними.
 *
 * A parish has no database, so settings are a PHP file returning an array — the same
 * file the engine has always read. The panel does not invent a second storage: it
 * rewrites that file, leaving every key it does not know untouched.
 * У прихода нет базы, поэтому настройки — PHP-файл, возвращающий массив: тот самый
 * файл, который движок читал всегда. Панель не придумывает второе хранилище: она
 * перезаписывает этот файл, не трогая незнакомые ей ключи.
 */
declare(strict_types=1);

final class Settings
{
    /**
     * Path of a module settings file.
     * Путь к файлу настроек модуля.
     */
    public static function path(string $module): string
    {
        if (preg_match('~^[a-z0-9_-]{1,32}$~', $module) !== 1) {
            throw new RuntimeException('Invalid module id: ' . $module);
        }
        return BASE_PATH . '/modules/' . $module . '/config.php';
    }

    /**
     * Settings of one module; an empty array when the file is missing or broken.
     * Настройки одного модуля; пустой массив, если файла нет или он сломан.
     *
     * @return array<string, mixed>
     */
    public static function read(string $module): array
    {
        $file = self::path($module);
        if (!is_file($file)) {
            return [];
        }
        try {
            $values = require $file;
        } catch (Throwable) {
            // Сломанный файл настроек не должен ронять панель: показываем пустые значения,
            // а сохранить их владелец сможет обычным сохранением.
            // A broken settings file must not take the panel down: empty values are shown,
            // and the owner can save them back with an ordinary save.
            return [];
        }
        return is_array($values) ? $values : [];
    }

    /**
     * Write settings back, keeping a backup of the previous version.
     * Записывает настройки обратно, сохраняя копию предыдущей версии.
     *
     * Two safety rules: the new file is written next to the old one and renamed into
     * place, so a half-written config never becomes live; the previous file is kept as
     * config.php.bak, because a wrong checkbox is easier to undo than to retype.
     * Два правила безопасности: новый файл пишется рядом со старым и переименовывается
     * на место, поэтому недописанный конфиг никогда не станет рабочим; предыдущая
     * версия остаётся как config.php.bak — неверную галочку проще отменить, чем набрать заново.
     *
     * @param array<string, mixed> $values
     * @return array{ok: bool, detail: string}
     */
    public static function write(string $module, array $values): array
    {
        $file = self::path($module);
        $dir = dirname($file);
        if (!is_dir($dir) || !is_writable($dir)) {
            return ['ok' => false, 'detail' => 'папка модуля недоступна для записи'];
        }

        $body = "<?php\n"
            . "/**\n"
            . " * Настройки модуля «" . $module . "», сохранённые панелью управления.\n"
            . " * Settings of the \"" . $module . "\" module saved by the control panel.\n"
            . " *\n"
            . " * Файл можно править руками: панель перезапишет его при следующем сохранении.\n"
            . " * The file may be edited by hand: the panel overwrites it on the next save.\n"
            . " */\n"
            . "declare(strict_types=1);\n\n"
            . 'return ' . self::export($values) . ";\n";

        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $body, LOCK_EX) === false) {
            @unlink($tmp);
            return ['ok' => false, 'detail' => 'не удалось записать временный файл'];
        }

        // Проверка синтаксиса до подмены: сломанный конфиг обнулил бы настройки молча.
        // A syntax check before the swap: a broken config would silently reset the settings.
        if (function_exists('shell_exec')) {
            $check = @shell_exec('php -l ' . escapeshellarg($tmp) . ' 2>&1');
            if (is_string($check) && !str_contains($check, 'No syntax errors')) {
                @unlink($tmp);
                return ['ok' => false, 'detail' => 'получился синтаксически неверный файл, запись отменена'];
            }
        }

        if (is_file($file) && !@copy($file, $file . '.bak')) {
            @unlink($tmp);
            return ['ok' => false, 'detail' => 'не удалось сохранить резервную копию'];
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return ['ok' => false, 'detail' => 'не удалось заменить файл настроек'];
        }
        // Новый файл мог ещё секунду отдаваться из OPcache со старым содержимым:
        // при revalidate_freq > 0 первый рендер после сохранения показывал прежние цвета.
        // The fresh file could still be served from OPcache for a second: with
        // revalidate_freq > 0 the first render after saving showed old colours.
        clearstatcache(true, $file);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        return ['ok' => true, 'detail' => 'сохранено'];
    }

    /**
     * PHP source for a value, short array syntax, one key per line.
     * PHP-исходник значения, короткий синтаксис массива, по ключу на строку.
     *
     * var_export() is not used: it prints array() and a numeric index for every list row,
     * which turns a two-line reminder into eleven unreadable lines. A settings file that a
     * parish may open must stay readable.
     * var_export() не используется: он печатает array() и числовой индекс каждой строки
     * списка, превращая две строки напоминаний в одиннадцать нечитаемых. Файл настроек,
     * который приход может открыть, должен остаться читаемым.
     */
    public static function export(mixed $value, int $depth = 0): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return 'null';
        }
        if (is_int($value)) {
            return (string)$value;
        }
        if (is_float($value)) {
            return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        }
        if (is_string($value)) {
            return self::quote($value);
        }
        if (!is_array($value)) {
            return self::quote((string)$value);
        }
        if ($value === []) {
            return '[]';
        }

        $indent = str_repeat('    ', $depth + 1);
        $close = str_repeat('    ', $depth);
        $isList = array_keys($value) === range(0, count($value) - 1);
        $lines = [];
        foreach ($value as $key => $item) {
            $prefix = $isList ? '' : self::quote((string)$key) . ' => ';
            $lines[] = $indent . $prefix . self::export($item, $depth + 1);
        }
        return "[\n" . implode(",\n", $lines) . ",\n" . $close . ']';
    }

    /**
     * Single-quoted PHP string: only the backslash and the quote itself need escaping.
     * Строка в одинарных кавычках: экранировать нужно только обратный слеш и саму кавычку.
     */
    private static function quote(string $value): string
    {
        return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $value) . "'";
    }
}
