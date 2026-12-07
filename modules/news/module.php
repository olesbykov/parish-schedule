<?php
/**
 * News module: dated announcements with their own addresses.
 * Модуль новостей: объявления с датой и собственными адресами.
 *
 * Two public pages from one folder: `?p=news` — the list, `?p=news/<slug>` — one
 * item. Plus a tab in the panel and an optional block under the schedule.
 * Две публичные страницы из одной папки: `?p=news` — список, `?p=news/<slug>` —
 * одна новость. Плюс вкладка в панели и необязательный блок под расписанием.
 *
 * Without a database the module says so and stays out of the way: the engine knows
 * none of its names.
 * Без базы модуль сообщает об этом и не мешает: ядро не знает его имён.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/News.php';
require_once __DIR__ . '/lib/NewsAdmin.php';

return [
    'id' => 'news',
    'contract' => 1,
    // The version is part of the cache key: a code change resets cached pages.
    // Версия входит в ключ кеша: правка кода сбрасывает закешированные страницы.
    'version' => '1.0.0',
    'name' => ['ru' => 'Новости', 'en' => 'News'],
    'needs' => [],
    'ttl' => 300,

    'pages' => [
        // Точный адрес списка: `?p=news`.
        // The exact address of the list: `?p=news`.
        'news' => [
            // Раздел существует, пока настроена база: пустой список показывает
            // «новостей пока нет», а не 404. Иначе ссылка из закладки ломается
            // в день, когда владелец убрал последнюю новость.
            // The section exists while a database is configured: an empty list says
            // "no news yet" rather than 404. Otherwise a bookmarked link breaks on
            // the day the owner removes the last item.
            'exists' => static fn(array $ctx): bool => Db::available(),
            'title' => static fn(array $ctx): string => Lang::t('news.title'),
            'description' => static fn(array $ctx): string => Lang::t('news.intro'),
            // Данные в ключе кеша: правка в панели пересобирает список сразу.
            // The data stamp in the cache key: an edit in the panel rebuilds the list at once.
            'vary' => static fn(array $ctx): string => News::stamp(),
            'render' => static function (array $ctx): string {
                $page = isset($_GET['page']) && is_string($_GET['page']) ? (int)$_GET['page'] : 1;
                $page = max(1, $page);
                return View::module('news', 'list', [
                    'items' => News::page($page),
                    'page' => $page,
                    'pages' => News::pages(),
                    'title' => Lang::t('news.title'),
                    'intro' => Lang::t('news.intro'),
                ]);
            },
        ],
        // Префикс: `?p=news/<slug>`. Точное совпадение всегда важнее, поэтому
        // список объявлен отдельно.
        // The prefix: `?p=news/<slug>`. An exact match always wins, so the list is
        // declared separately.
        'news/*' => [
            'exists' => static function (array $ctx): bool {
                return News::find(News::slugOf((string)($ctx['slug'] ?? ''))) !== null;
            },
            'title' => static function (array $ctx): string {
                $item = News::find(News::slugOf((string)($ctx['slug'] ?? '')));
                return $item === null ? '' : (string)$item['title'];
            },
            'description' => static function (array $ctx): string {
                $item = News::find(News::slugOf((string)($ctx['slug'] ?? '')));
                return $item === null ? '' : News::summary($item);
            },
            'vary' => static fn(array $ctx): string => News::stamp(),
            'render' => static function (array $ctx): string {
                $item = News::find(News::slugOf((string)($ctx['slug'] ?? '')));
                if ($item === null) {
                    return '';
                }
                return View::module('news', 'item', [
                    'item' => $item,
                    'html' => News::renderText((string)$item['body']),
                    'date' => News::date($item),
                    'backHref' => '?p=news',
                    'backLabel' => Lang::t('news.back'),
                ]);
            },
        ],
    ],

    /*
     * Пункт меню: только когда есть что показать.
     * A menu item: only when there is something to show.
     */
    'menu' => static function (array $ctx): array {
        if (!Db::available() || News::pages() < 1) {
            return [];
        }
        return [['href' => '?p=news', 'label' => Lang::t('news.menu')]];
    },

    /*
     * Стили подключаются на всех страницах: список и новость могут открыться с
     * любого адреса, а файл маленький.
     * The styles are linked on every page: the list and an item may open at any
     * address, and the file is small.
     */
    'zones' => [
        'head.assets' => static function (array $ctx): string {
            $file = BASE_PATH . '/modules/news/style.css';
            return '<link rel="stylesheet" href="'
                . h(Request::url('modules/news/style.css')) . '?v=' . (int)@filemtime($file) . '">';
        },
        // Необязательный блок под расписанием: три свежие новости.
        // An optional block under the schedule: the three newest items.
        'below_schedule' => static function (array $ctx): string {
            if (!Db::available()) {
                return '';
            }
            $items = News::latest(3);
            if ($items === []) {
                return '';
            }
            return View::module('news', 'teaser', [
                'items' => $items,
                'title' => Lang::t('news.teaser'),
                'moreHref' => '?p=news',
                'moreLabel' => Lang::t('news.more'),
            ]);
        },
    ],

    'admin' => [
        'title' => ['ru' => 'Новости', 'en' => 'News'],
        'render' => static fn(array $ctx): string => NewsAdmin::panel($ctx),
        'action' => static function (string $action, array $ctx): void {
            NewsAdmin::action($action, $ctx);
        },
    ],
];
