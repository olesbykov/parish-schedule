<?php
/**
 * Pages module: any address the parish invents, kept in the database.
 * Модуль страниц: любой адрес, который придумает приход, хранится в базе.
 *
 * Why it exists: a schedule answers "when do we meet", but a parish also needs
 * "who we are", "how to find us", "what we believe" — texts that change rarely and
 * are written by a person, not by a developer.
 * Зачем: расписание отвечает «когда мы встречаемся», но приходу нужны ещё «кто мы»,
 * «как нас найти», «во что мы верим» — тексты, которые меняются редко и пишутся
 * человеком, а не разработчиком.
 *
 * Two roles from one folder: a catch-all page (?p=<slug>) and a tab in the panel
 * (tab=pages). Without a database the module reports it and stays out of the way.
 * Две роли из одной папки: страница по любому адресу (?p=<slug>) и вкладка в панели
 * (tab=pages). Без базы модуль сообщает об этом и не мешает.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/Pages.php';
require_once __DIR__ . '/lib/PagesAdmin.php';

return [
    'id' => 'pages',
    'contract' => 1,
    // Версия входит в ключ кеша: правка кода сбрасывает закешированные страницы.
    // The version is part of the cache key: a code change resets cached pages.
    'version' => '1.0.0',
    'name' => ['ru' => 'Страницы', 'en' => 'Pages'],
    'needs' => [],
    // Страница меняется редко, а панель сбрасывает кеш сама при сохранении.
    // A page changes rarely, and the panel clears the cache on save.
    'ttl' => 300,

    /*
     * «*» отвечает за любой адрес, которого нет в манифестах других модулей.
     * Точное совпадение всегда важнее: если когда-нибудь появится модуль со своей
     * страницей `?p=about`, он выиграет, а страница из базы останется по другому
     * адресу.
     * "*" answers for any address no other manifest lists. An exact match always
     * wins: if a module ever owns `?p=about`, it takes it and the database page keeps
     * another address.
     */
    'pages' => [
        '*' => [
            // Существует ли страница — решает данные, до рендера и до кеша: иначе
            // любой мусорный адрес получал бы 200 с пустым телом.
            // Whether the page exists is decided by the data, before rendering and
            // before the cache: otherwise any junk address would get a 200 with an
            // empty body.
            'exists' => static fn(array $ctx): bool => Pages::find((string)($ctx['slug'] ?? '')) !== null,
            'title' => static function (array $ctx): string {
                $page = Pages::find((string)($ctx['slug'] ?? ''));
                return $page === null ? '' : (string)$page['title'];
            },
            // Описание из поля страницы: поисковику и карточке ссылки нужен
            // осмысленный текст, а не первые сто символов разметки.
            // The description from the page field: a search engine and a link card
            // need a meaningful text, not the first hundred characters of markup.
            'description' => static function (array $ctx): string {
                $page = Pages::find((string)($ctx['slug'] ?? ''));
                return $page === null ? '' : (string)($page['description'] ?? '');
            },
            // Отпечаток данных в ключе кеша: правка в панели меняет ключ, и
            // страница собирается заново сразу, а не через ttl.
            // The data stamp in the cache key: an edit in the panel changes the key
            // and the page is rebuilt at once instead of after the ttl.
            'vary' => static fn(array $ctx): string => Pages::stamp(),
            'render' => static function (array $ctx): string {
                $page = Pages::find((string)($ctx['slug'] ?? ''));
                if ($page === null) {
                    return '';
                }
                return View::module('pages', 'page', [
                    'page' => $page,
                    'html' => Pages::renderText((string)$page['body']),
                ]);
            },
        ],
    ],

    /*
     * Пункты меню: только страницы, у которых отмечено «показывать в меню».
     * Menu items: only pages marked "show in the menu".
     */
    'menu' => static function (array $ctx): array {
        $items = [];
        foreach (Pages::menu() as $page) {
            $items[] = [
                'href' => '?p=' . (string)$page['slug'],
                'label' => (string)$page['title'],
            ];
        }
        return $items;
    },

    /*
     * Стили страницы. Подключаются на любой странице сайта: таблица стилей одна
     * и маленькая, а страница из базы может открыться с любого адреса.
     * The page styles. Linked on every site page: the stylesheet is one small file,
     * and a database page may open at any address.
     */
    'zones' => [
        'head.assets' => static function (array $ctx): string {
            $file = BASE_PATH . '/modules/pages/style.css';
            return '<link rel="stylesheet" href="'
                . h(Request::url('modules/pages/style.css')) . '?v=' . (int)@filemtime($file) . '">';
        },
    ],

    /*
     * Вкладка панели. Панель не знает её имени: она спрашивает список у ядра.
     * A panel tab. The panel does not know its name: it asks the core for the list.
     */
    'admin' => [
        'title' => ['ru' => 'Страницы', 'en' => 'Pages'],
        'render' => static fn(array $ctx): string => PagesAdmin::panel($ctx),
        'action' => static function (string $action, array $ctx): void {
            PagesAdmin::action($action, $ctx);
        },
    ],
];
