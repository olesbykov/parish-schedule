<?php
/**
 * Theme colours: palette presets and custom colours without editing the theme.
 * Цвета темы: наборы палитр и свои цвета без правки темы.
 *
 * The engine already turns THEME_COLORS into CSS variables; this module gives a
 * parish the same variables through the settings form and prints them after the
 * theme stylesheet. With the default preset it prints nothing, so the base look
 * of the engine stays untouched until a palette is chosen.
 * Движок уже превращает THEME_COLORS в CSS-переменные; этот модуль даёт приходу
 * те же переменные через форму настроек и выводит их после таблицы темы. С
 * набором по умолчанию он ничего не печатает, поэтому базовый вид движка не
 * меняется, пока палитра не выбрана.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/ThemeColors.php';

return [
    'id' => 'theme-colors',
    'contract' => 1,
    // The version is part of the cache key: a code change resets cached pages.
    // Версия входит в ключ кеша: правка кода сбрасывает закешированные страницы.
    'version' => '1.0.3',
    'name' => ['ru' => 'Цвета сайта', 'en' => 'Site colours'],
    'settings_file' => 'config.php',
    'needs' => [],
    'ttl' => 3600,

    'settings' => [
        'preset' => [
            'type' => 'select',
            'label' => ['ru' => 'Набор цветов', 'en' => 'Colour preset'],
            'hint' => [
                'ru' => 'Готовые палитры. «Без изменений» оставляет цвет базовой темы или настройки сайта.',
                'en' => 'Ready palettes. "No changes" keeps the base theme or site palette.',
            ],
            'options' => [
                'default' => ['ru' => 'Без изменений', 'en' => 'No changes'],
                'warm' => ['ru' => 'Тёплая классика (как на tt.stannamsk.ru)', 'en' => 'Warm classic (as on tt.stannamsk.ru)'],
                'churchy' => ['ru' => 'Churchy: бежевый, коричневый, бордовый', 'en' => 'Churchy: beige, brown, burgundy'],
                'orthodox' => ['ru' => 'Православная: красный, золото', 'en' => 'Orthodox: red, gold'],
                'catholic' => ['ru' => 'Католическая: фиолетовый, золото', 'en' => 'Catholic: purple, gold'],
                'custom' => ['ru' => 'Свои цвета (ниже)', 'en' => 'Custom colours (below)'],
            ],
        ],
        'primary' => [
            'type' => 'text',
            'label' => ['ru' => 'Основной цвет', 'en' => 'Primary colour'],
            'css_var' => '--primary',
            'hint' => [
                'ru' => 'Например #56798c. Пусто — берётся из набора.',
                'en' => 'For example #56798c. Empty takes the preset value.',
            ],
        ],
        'secondary' => [
            'type' => 'text',
            'label' => ['ru' => 'Дополнительный цвет', 'en' => 'Secondary colour'],
            'css_var' => '--secondary',
            'hint' => [
                'ru' => 'Например #b95f43. Пусто — берётся из набора.',
                'en' => 'For example #b95f43. Empty takes the preset value.',
            ],
        ],
        'bg' => [
            'type' => 'text',
            'label' => ['ru' => 'Фон страницы', 'en' => 'Page background'],
            'css_var' => '--bg',
            'hint' => ['ru' => 'Например #fff7e8.', 'en' => 'For example #fff7e8.'],
        ],
        'nav' => [
            'type' => 'text',
            'label' => ['ru' => 'Фон шапки и меню', 'en' => 'Header and menu background'],
            'css_var' => '--nav',
            'hint' => ['ru' => 'Например #f2d9a6.', 'en' => 'For example #f2d9a6.'],
        ],
        'surface' => [
            'type' => 'text',
            'label' => ['ru' => 'Фон плашек и переключателей', 'en' => 'Chips and switcher background'],
            'css_var' => '--surface',
            'hint' => ['ru' => 'Например #fffcf6.', 'en' => 'For example #fffcf6.'],
        ],
        'text' => [
            'type' => 'text',
            'label' => ['ru' => 'Основной текст', 'en' => 'Body text'],
            'css_var' => '--text',
            'hint' => ['ru' => 'Например #354052.', 'en' => 'For example #354052.'],
        ],
        'muted' => [
            'type' => 'text',
            'label' => ['ru' => 'Приглушённый текст', 'en' => 'Muted text'],
            'css_var' => '--muted',
            'hint' => ['ru' => 'Например #6b625a.', 'en' => 'For example #6b625a.'],
        ],
        'line' => [
            'type' => 'text',
            'label' => ['ru' => 'Разделители', 'en' => 'Dividers'],
            'css_var' => '--line',
            'hint' => [
                'ru' => 'Например rgba(185,95,67,.15). Пусто — из дополнительного цвета.',
                'en' => 'For example rgba(185,95,67,.15). Empty derives from secondary.',
            ],
        ],
        'card' => [
            'type' => 'text',
            'label' => ['ru' => 'Фон карточек событий', 'en' => 'Event card background'],
            'css_var' => '--card',
            'hint' => [
                'ru' => 'Например rgba(86,121,140,.05).',
                'en' => 'For example rgba(86,121,140,.05).',
            ],
        ],
        'hero_height' => [
            'type' => 'number',
            'label' => ['ru' => 'Высота первого экрана, %', 'en' => 'First screen height, %'],
            'css_var' => '--hero-min-height',
            'default' => 0,
            'hint' => [
                'ru' => 'От 65 до 100: сколько высоты окна занимает первый экран. 0 — не менять, остаётся значение из config.php.',
                'en' => 'From 65 to 100: how much of the window height the first screen takes. 0 leaves the config.php value as it is.',
            ],
        ],
    ],

    'zones' => [
        // Цвета выводятся после theme/style.css тем же способом, что и
        // THEME_COLORS из config.php: те же переменные, объявленные позже.
        // Colours are printed after theme/style.css the same way THEME_COLORS from
        // config.php works: the same variables declared later.
        'head.assets' => static function (array $ctx): string {
            $css = ThemeColors::style((array)($ctx['settings'] ?? []));
            return $css === '' ? '' : '<style>' . $css . '</style>';
        },
    ],
];
