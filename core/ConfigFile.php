<?php
/**
 * Editing site constants in config.php without rewriting the file.
 * Правка констант сайта в config.php без перезаписи файла.
 *
 * install.php generates config.php from scratch because it starts from nothing.
 * The panel cannot do that: the owner already has a hand-edited file with colours,
 * contacts and favicons, and regenerating it would silently drop everything the
 * installer does not know about. So a single constant is replaced in place, and
 * every other byte of the file stays as it was.
 * install.php создаёт config.php с нуля, потому что начинает с пустого места.
 * Панель так не может: у владельца уже есть файл, правленный руками — цвета,
 * контакты, значки, — и пересоздание молча выбросило бы всё, чего установщик не
 * знает. Поэтому заменяется одна константа, а остальные байты файла остаются как
 * были.
 */
declare(strict_types=1);

final class ConfigFile
{
    /**
     * Name a caller may patch. Guards against a foreign key reaching the regex.
     * Имя, которое вызывающий может править. Защищает регулярку от чужого ключа.
     */
    private const NAME = '~^[A-Z][A-Z0-9_]*$~';

    /**
     * Replace several scalar constants at once, keeping the rest of the file.
     * Заменяет несколько скалярных констант сразу, сохраняя остальной файл.
     *
     * Only scalars are accepted: an array constant (THEME_COLORS) is written by the
     * installer and must not be flattened by a panel field.
     * Принимаются только скаляры: константу-массив (THEME_COLORS) пишет установщик,
     * и поле панели не должно её сплющивать.
     *
     * @param array<string, string|int|bool> $constants name => value
     * @return array{ok: bool, error: string, changed: list<string>}
     */
    public static function patch(array $constants): array
    {
        $file = BASE_PATH . '/config.php';
        if (!is_file($file)) {
            return ['ok' => false, 'error' => 'missing', 'changed' => []];
        }
        if (!is_writable($file)) {
            return ['ok' => false, 'error' => 'readonly', 'changed' => []];
        }
        $source = (string)@file_get_contents($file);
        if ($source === '') {
            return ['ok' => false, 'error' => 'empty', 'changed' => []];
        }

        $changed = [];
        foreach ($constants as $name => $value) {
            $name = (string)$name;
            if (preg_match(self::NAME, $name) !== 1 || !is_scalar($value)) {
                continue;
            }
            $literal = self::literal($value);
            $newLine = 'const ' . $name . ' = ' . $literal . ';';
            $pattern = '~^const\s+' . $name . '\s*=\s*[^;\n]*;~m';
            if (preg_match($pattern, $source, $current) === 1) {
                // Строка уже такая — в список изменений её не берём: иначе после
                // сохранения формы панель перечисляет все девять констант, и
                // владелец не видит, что именно он поменял.
                // The line already reads that way, so it is not reported as changed:
                // otherwise saving the form lists all nine constants and the owner
                // cannot see what he actually changed.
                if (trim($current[0]) === $newLine) {
                    continue;
                }
                // Замена с callback: в литерале могут быть $ и \, и preg_replace
                // истолковал бы их как ссылки.
                // A callback replacement: the literal may contain $ and \, which
                // preg_replace would read as back-references.
                $source = (string)preg_replace_callback(
                    $pattern,
                    static fn(array $match): string => $newLine,
                    $source,
                    1
                );
            } elseif (self::hasValue($name, $value)) {
                // Константы нет, но действующее значение и так совпадает: молча
                // оставляем умолчание из ядра вместо лишней строки в конфиге.
                // The constant is absent but the running value already matches: the
                // core default is left alone instead of adding a redundant line.
                continue;
            } else {
                $source = self::insert($source, $newLine);
            }
            $changed[] = $name;
        }

        if ($changed === []) {
            return ['ok' => true, 'error' => '', 'changed' => []];
        }

        return self::write($file, $source, $changed);
    }

    /**
     * PHP literal for a scalar, readable in a file a person may open.
     * PHP-литерал скаляра, читаемый в файле, который человек может открыть.
     */
    private static function literal(string|int|bool $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string)$value;
        }
        // var_export даёт одинарные кавычки и экранирует ровно то, что нужно.
        // var_export gives single quotes and escapes exactly what is needed.
        return (string)var_export($value, true);
    }

    /**
     * Is the running value already what we are about to write?
     * Совпадает ли действующее значение с тем, что пишем?
     *
     * Used only to keep the "nothing changed" answer honest; a constant missing from
     * config.php is always written, because the engine default it would fall back to is
     * not necessarily the same value.
     * Нужен только для честного ответа «изменений нет»; отсутствующая в config.php
     * константа пишется всегда, потому что умолчание ядра не обязано совпадать.
     */
    private static function hasValue(string $name, string|int|bool $value): bool
    {
        if (!defined($name)) {
            return false;
        }
        $current = constant($name);
        if (is_bool($value)) {
            return (bool)$current === $value;
        }
        if (is_int($value)) {
            return (string)$current === (string)$value;
        }
        return (string)$current === $value;
    }

    /**
     * Add a new constant before the closing tag, or at the end of the file.
     * Добавляет новую константу перед закрывающим тегом или в конец файла.
     */
    private static function insert(string $source, string $line): string
    {
        $position = strrpos($source, '?>');
        if ($position === false) {
            return rtrim($source, "\n") . "\n\n" . $line . "\n";
        }
        $before = rtrim(substr($source, 0, $position), "\n");
        $after = substr($source, $position);
        return $before . "\n" . $line . "\n" . $after;
    }

    /**
     * Write through a temporary file after a syntax check, keeping a backup.
     * Пишет через временный файл после проверки синтаксиса, сохраняя копию.
     *
     * @param list<string> $changed
     * @return array{ok: bool, error: string, changed: list<string>}
     */
    private static function write(string $file, string $source, array $changed): array
    {
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $source, LOCK_EX) === false) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'tmp', 'changed' => []];
        }
        // Сломанный config.php означает белый экран у всего сайта, поэтому
        // синтаксис проверяется до подмены.
        // A broken config.php means a blank screen for the whole site, so the syntax
        // is checked before the swap.
        if (function_exists('shell_exec')) {
            $check = @shell_exec('php -l ' . escapeshellarg($tmp) . ' 2>&1');
            if (is_string($check) && !str_contains($check, 'No syntax errors')) {
                @unlink($tmp);
                return ['ok' => false, 'error' => 'syntax', 'changed' => []];
            }
        }
        if (!@copy($file, $file . '.bak')) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'backup', 'changed' => []];
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'rename', 'changed' => []];
        }
        // Права после rename: временный файл мог получить 0600 и стать
        // нечитаемым для веб-пользователя при другом владельце.
        // Permissions after the rename: the temporary file may end up as 0600 and
        // unreadable for the web user under another owner.
        @chmod($file, 0644);
        return ['ok' => true, 'error' => '', 'changed' => $changed];
    }
}
