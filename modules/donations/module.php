<?php
/**
 * Donations module — the reference implementation of the module contract.
 * Модуль пожертвований — образец реализации контракта модуля.
 *
 * What it demonstrates / Что он показывает:
 *  - two roles at once: a block inside the page (zone below_schedule) and its own page
 *    (?p=donations), both from one settings file;
 *    две роли сразу: блок внутри страницы (зона below_schedule) и своя страница
 *    (?p=donations) из одного файла настроек;
 *  - switching itself off: with no configured ways to donate the block renders nothing;
 *    the page still explains that no ways are configured yet;
 *    самовыключение: без настроенных способов блок не выводится, а страница объясняет,
 *    что способы пока не указаны;
 *  - caching through the core: it only declares ttl, the core owns the key and the storage.
 *    кеширование через ядро: модуль объявляет только ttl, ключ и хранилище — за ядром;
 *  - everything it ships lives in this folder: manifest, templates, styles, translations.
 *    всё, что он содержит, лежит в этой папке: манифест, шаблоны, стили, переводы.
 */
declare(strict_types=1);

return [
    'id' => 'donations',
    // Версия контракта, под который написан модуль. Несовпадение — модуль не загружается.
    // The contract version the module was written for. A mismatch means it is not loaded.
    'contract' => 1,
    // Версия самого модуля: входит в ключ кеша, поэтому обновление кода сбрасывает фрагмент.
    // The module's own version: part of the cache key, so updated code rebuilds the fragment.
    'version' => '1.1.0',
    'name' => ['ru' => 'Пожертвования', 'en' => 'Donations'],
    // Настройки лежат рядом с модулем и не попадают в репозиторий.
    // Settings live next to the module and are not committed.
    'settings_file' => 'config.php',
    'needs' => [],
    // Донаты меняются редко, а календарь их не касается: пять минут — разумный срок.
    // Donation details change rarely and the feed does not affect them: five minutes is sane.
    'ttl' => 300,

    'zones' => [
        // Стили модуля подключаются только при настроенных способах: сайт без донатов
        // не скачивает лишний файл.
        // Module styles are linked only when ways are configured: a site without donations
        // does not download an extra file.
        'head.assets' => static function (array $ctx): string {
            $ways = $ctx['settings']['ways'] ?? [];
            if (!is_array($ways) || $ways === []) {
                return '';
            }
            $id = (string)$ctx['module'];
            $file = BASE_PATH . '/modules/' . $id . '/style.css';
            return '<link rel="stylesheet" href="modules/' . h($id) . '/style.css?v=' . (int)@filemtime($file) . '">';
        },
        'below_schedule' => static function (array $ctx): string {
            $ways = $ctx['settings']['ways'] ?? [];
            if (!is_array($ways) || $ways === []) {
                return '';
            }
            return View::module((string)$ctx['module'], 'donations', [
                'ways' => $ways,
                'compact' => true,
                'title' => Lang::t('donations.title'),
                'intro' => Lang::t('donations.intro'),
                'moreHref' => '?p=donations',
                'moreLabel' => Lang::t('donations.more'),
            ]);
        },
    ],

    'pages' => [
        'donations' => [
            'title' => ['ru' => 'Пожертвования', 'en' => 'Donations'],
            'render' => static function (array $ctx): string {
                $ways = $ctx['settings']['ways'] ?? [];
                return View::module((string)$ctx['module'], 'donations', [
                    'ways' => is_array($ways) ? $ways : [],
                    'compact' => false,
                    'title' => Lang::t('donations.title'),
                    'intro' => Lang::t('donations.intro'),
                    'moreHref' => '',
                    'moreLabel' => '',
                ]);
            },
        ],
    ],

    'menu' => [
        ['href' => '?p=donations', 'label' => ['ru' => 'Пожертвования', 'en' => 'Donations']],
    ],
];
