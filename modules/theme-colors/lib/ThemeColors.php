<?php
/**
 * Palette presets and CSS variables for the theme-colors module.
 * Наборы палитр и CSS-переменные модуля theme-colors.
 *
 * The module produces only the nine variables the engine already documents for
 * THEME_COLORS and derives the shades from primary and secondary exactly like
 * core/Config::themeColors() does. No theme file is edited: the result is a
 * <style> block printed in the head.assets zone after the theme stylesheet.
 * Модуль отдаёт только девять переменных, которые движок уже документирует для
 * THEME_COLORS, и вычисляет оттенки из primary и secondary так же, как
 * core/Config::themeColors(). Файлы темы не правятся: результат — блок <style>
 * в зоне head.assets после таблицы темы.
 */
declare(strict_types=1);

final class ThemeColors
{
    /** Allowed keys, in the same order as Config::COLOR_KEYS. */
    private const KEYS = ['bg', 'nav', 'surface', 'text', 'primary', 'secondary', 'muted', 'line', 'card'];

    /**
     * Ready palettes. "default" deliberately has no colours: choosing it keeps
     * the engine theme or the platform palette untouched.
     *
     * @var array<string, array<string, string>>
     */
    public const PRESETS = [
        'default' => [],
        // Тёплая схема, проверенная на tt.stannamsk.ru: сливочный фон,
        // сине-серый основной и терракотовый дополнительный цвет.
        'warm' => [
            'bg' => '#fff7e8',
            'nav' => '#f2d9a6',
            'surface' => '#fffcf6',
            'text' => '#354052',
            'primary' => '#56798c',
            'secondary' => '#b95f43',
            'muted' => '#6b625a',
            'line' => 'rgba(185,95,67,.15)',
            'card' => 'rgba(86,121,140,.05)',
        ],
        // Палитра платформы Churchy: бежевый фон, коричневый основной,
        // бордовый дополнительный.
        'churchy' => [
            'bg' => '#f7f4ee',
            'nav' => '#f1ece2',
            'surface' => '#ede7dc',
            'text' => '#2b241c',
            'primary' => '#7a4a2b',
            'secondary' => '#7a2533',
            'muted' => '#6f6657',
            'line' => 'rgba(122,37,51,.14)',
            'card' => 'rgba(122,74,43,.05)',
        ],
        // Православная традиция: глубокий красный (пасхальный) как основной
        // цвет, византийское золото как дополнительный и светлый тёплый фон.
        'orthodox' => [
            'bg' => '#fdf6f3',
            'nav' => '#f0d7a8',
            'surface' => '#fffcf9',
            'text' => '#2e2320',
            'primary' => '#9b2335',
            'secondary' => '#c79a3b',
            'muted' => '#6f5b54',
            'line' => 'rgba(199,154,59,.25)',
            'card' => 'rgba(155,35,53,.05)',
        ],
        // Католическая традиция: светлый холодный фон с лавандовым оттенком,
        // фиолетовый (адвент и Великий пост) как основной и золото как
        // дополнительный. Фон намеренно не песочный, чтобы не повторять базу.
        'catholic' => [
            'bg' => '#f6f4fa',
            'nav' => '#e7dff2',
            'surface' => '#fdfcff',
            'text' => '#2b2635',
            'primary' => '#6b4c8a',
            'secondary' => '#b08a3e',
            'muted' => '#6b6278',
            'line' => 'rgba(107,76,138,.18)',
            'card' => 'rgba(107,76,138,.05)',
        ],
    ];

    /**
     * Palette from module settings: preset first, then non-empty colour fields.
     *
     * @param array<string, mixed> $settings
     * @return array<string, string> key => css value
     */
    public static function palette(array $settings): array
    {
        $preset = is_scalar($settings['preset'] ?? null) ? (string)$settings['preset'] : 'default';
        $colors = self::PRESETS[$preset] ?? [];

        foreach (self::KEYS as $key) {
            $value = $settings[$key] ?? null;
            if (!is_scalar($value)) {
                continue;
            }
            $value = trim((string)$value);
            if ($value === '' || !self::valid($value)) {
                continue;
            }
            $colors[$key] = $value;
        }

        $out = [];
        foreach (self::KEYS as $key) {
            if (isset($colors[$key]) && self::valid($colors[$key])) {
                $out[$key] = trim($colors[$key]);
            }
        }

        return $out;
    }

    /**
     * Height of the first screen from the module settings, or null when it is unset
     * or outside the allowed 65..100 range.
     * Высота первого экрана из настроек модуля или null, если она не задана или
     * выходит за допустимые пределы 65..100.
     *
     * @param array<string, mixed> $settings
     */
    public static function heroHeight(array $settings): ?int
    {
        $value = $settings['hero_height'] ?? null;
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string)$value);
        if (preg_match('~^\d{1,3}$~', $value) !== 1) {
            return null;
        }
        $height = (int)$value;

        return ($height >= 65 && $height <= 100) ? $height : null;
    }

    /**
     * CSS body for the selected palette and hero height, or an empty string when
     * nothing changes.
     * CSS-тело для выбранной палитры и высоты первого экрана или пустая строка,
     * когда менять нечего.
     *
     * @param array<string, mixed> $settings
     */
    public static function style(array $settings): string
    {
        $palette = self::palette($settings);
        $css = [];
        foreach ($palette as $key => $value) {
            $css['--' . $key] = $value;
        }
        $heroHeight = self::heroHeight($settings);
        if ($heroHeight !== null) {
            $css['--hero-min-height'] = $heroHeight . 'svh';
        }
        if ($css === []) {
            return '';
        }

        $primary = self::parseColor($css['--primary'] ?? '');
        if ($primary !== null) {
            $css['--primary-soft'] = self::rgba($primary, 0.12);
            $css['--primary-faint'] = self::rgba($primary, 0.07);
            $css['--primary-line'] = self::rgba($primary, 0.25);
            $css['--on-primary'] = self::readableOn($primary);
        }

        $secondary = self::parseColor($css['--secondary'] ?? '');
        if ($secondary !== null) {
            $css['--secondary-soft'] = self::rgba($secondary, 0.16);
            if (!isset($css['--line'])) {
                $css['--line'] = self::rgba($secondary, 0.15);
            }
        }

        $pairs = [];
        foreach ($css as $name => $value) {
            $pairs[] = $name . ':' . $value;
        }

        return ':root{' . implode(';', $pairs) . '}';
    }

    /**
     * Same safe subset as Config::themeColors(): a value cannot leave the CSS
     * variable declaration.
     */
    private static function valid(string $value): bool
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 80) {
            return false;
        }
        // #rgb, #rrggbb
        if (preg_match('~^#([0-9a-f]{3}|[0-9a-f]{6})$~i', $value) === 1) {
            return true;
        }
        // Только rgb()/rgba() с числами: url(), var() и прочие функции не нужны.
        // Only rgb()/rgba() with plain numbers: url(), var() and other functions are not needed.
        if (preg_match(
            '~^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(?:,\s*(?:0|1|0?\.\d+)\s*)?\)$~i',
            $value
        ) === 1) {
            return true;
        }
        // Имя цвета CSS (red, transparent): только буквы, без функций.
        // A CSS colour name (red, transparent): letters only, no functions.
        if (preg_match('~^[a-z]{3,20}$~i', $value) === 1) {
            return !in_array(strtolower($value), ['url', 'var', 'expression', 'import'], true);
        }

        return false;
    }

    /**
     * #rgb or #rrggbb to [r, g, b]; null for anything else.
     *
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function parseColor(string $value): ?array
    {
        if (preg_match('~^#([0-9a-f]{3}|[0-9a-f]{6})$~i', $value, $match) !== 1) {
            return null;
        }
        $hex = $match[1];
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return [
            (int)hexdec(substr($hex, 0, 2)),
            (int)hexdec(substr($hex, 2, 2)),
            (int)hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private static function rgba(array $rgb, float $alpha): string
    {
        return 'rgba(' . $rgb[0] . ',' . $rgb[1] . ',' . $rgb[2] . ',' . $alpha . ')';
    }

    /**
     * Dark or light text on top of the given colour, whichever stays readable.
     *
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private static function readableOn(array $rgb): string
    {
        $luma = 0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2];

        return $luma > 150 ? '#393838' : '#ffffff';
    }
}
