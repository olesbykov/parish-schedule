<?php
/**
 * Interface strings and date names for one language.
 * Строки интерфейса и названия дат для одного языка.
 *
 * The engine never prints a Russian word directly: every caption goes through Lang::t(),
 * so a parish can switch the language with one constant, and a module gets the same
 * translation table as the core.
 * Движок нигде не печатает русское слово напрямую: любая подпись идёт через Lang::t(),
 * поэтому язык переключается одной константой, а модуль получает ту же таблицу переводов.
 */
declare(strict_types=1);

final class Lang
{
    private static string $code = 'ru';
    /** @var array<string, mixed> */
    private static array $strings = [];

    /**
     * Languages the engine ships with: code => native name.
     * Языки, которые движок содержит: код => название на самом языке.
     */
    private const AVAILABLE = [
        'ru' => 'Русский',
        'en' => 'English',
    ];

    public static function init(string $code): void
    {
        $code = strtolower(trim($code));
        if (!isset(self::AVAILABLE[$code])) {
            // Неизвестный язык в конфиге не должен ломать страницу: берём русский.
            // An unknown language in the config must not break the page: Russian is used.
            $code = 'ru';
        }
        self::$code = $code;
        $file = BASE_PATH . '/lang/' . $code . '.php';
        self::$strings = is_file($file) ? (array)require $file : [];
    }

    /**
     * Merge a module's own dictionary into the current one.
     * Добавляет словарь модуля в текущий.
     *
     * A module keeps its strings next to itself (modules/<id>/lang/<code>.php), so enabling
     * or removing the module never leaves unused keys in the core language files.
     * The core dictionary wins on a key collision: a module must not silently replace an
     * interface caption of the engine.
     * Модуль держит свои строки рядом с собой, поэтому подключение или удаление модуля
     * не оставляет лишних ключей в словарях ядра. При совпадении ключа побеждает ядро:
     * модуль не должен молча подменять подпись интерфейса движка.
     */
    public static function loadModule(string $dir): void
    {
        $file = rtrim($dir, '/') . '/lang/' . self::$code . '.php';
        if (!is_file($file)) {
            return;
        }
        try {
            $strings = require $file;
        } catch (Throwable) {
            // Сломанный словарь модуля не должен ронять страницу.
            // A broken module dictionary must not take the page down.
            return;
        }
        if (is_array($strings)) {
            self::$strings = array_merge($strings, self::$strings);
        }
    }

    public static function current(): string
    {
        return self::$code;
    }

    /**
     * @return array<string, string>
     */
    public static function available(): array
    {
        return self::AVAILABLE;
    }

    /**
     * Translate a key, substituting {placeholders}.
     * Перевод по ключу с подстановкой {меток}.
     *
     * A missing key returns the key itself: a visible "hero.none" is easier to spot and fix
     * than an empty gap on the page.
     * Отсутствующий ключ возвращает сам ключ: заметная строка "hero.none" чинится быстрее,
     * чем пустое место на странице.
     *
     * @param array<string, string|int> $vars
     */
    public static function t(string $key, array $vars = []): string
    {
        $text = self::$strings[$key] ?? $key;
        if (!is_string($text)) {
            return $key;
        }
        foreach ($vars as $name => $value) {
            $text = str_replace('{' . $name . '}', (string)$value, $text);
        }
        return $text;
    }

    /**
     * Pick a label from a per-language map such as ['ru' => '…', 'en' => '…'].
     * Выбирает подпись из карты языков, например ['ru' => '…', 'en' => '…'].
     *
     * @param array<string, string> $labels
     */
    public static function pick(array $labels): string
    {
        return $labels[self::$code] ?? $labels['ru'] ?? (string)reset($labels);
    }

    /**
     * "пятница, 5 декабря" / "Friday, 5 December".
     * Полная подпись дня.
     */
    public static function dateFull(DateTimeImmutable $date): string
    {
        $weekday = self::name('weekdays', (int)$date->format('N'));
        $month = self::name('months', (int)$date->format('n'));
        return $weekday . ', ' . $date->format('j') . ' ' . $month;
    }

    /**
     * "5 дек." / "5 Dec" — the short form used for multi-day events.
     * Короткая форма для многодневных событий.
     */
    public static function dateShort(DateTimeImmutable $date): string
    {
        // Неразрывный пробел: число и месяц — одно целое, «5 дек.» не должно
        // разъезжаться по разным строкам в узкой колонке.
        // A non-breaking space keeps the number and the month together: "5 дек."
        // must not split across lines in a narrow column.
        return $date->format('j') . "\u{00A0}" . self::name('months_short', (int)$date->format('n'));
    }

    /**
     * Month heading of the grid: "Декабрь" / "December".
     * Заголовок месяца в сетке.
     */
    public static function monthTitle(int $month): string
    {
        return self::name('months_title', $month);
    }

    /**
     * Short weekday for the grid header: "Пн" / "Mon".
     * Короткий день недели для шапки сетки.
     */
    public static function weekdayShort(int $weekday): string
    {
        return self::name('weekdays_short', $weekday);
    }

    private static function name(string $group, int $index): string
    {
        $list = self::$strings[$group] ?? [];
        return is_array($list) && isset($list[$index]) ? (string)$list[$index] : '';
    }
}
