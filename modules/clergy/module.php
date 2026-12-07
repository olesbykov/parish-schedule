<?php
/**
 * Clergy: the people of the parish under the schedule.
 * Служители: люди общины под расписанием.
 *
 * The list is data somebody fills in, so it is a module and not a theme setting.
 * The zone below_schedule belongs to this module: the theme draws the schedule and
 * asks whoever is installed for a block underneath it.
 * Список — это данные, которые кто-то заполняет, поэтому это модуль, а не
 * настройка темы. Зона below_schedule принадлежит модулю: тема рисует расписание
 * и спрашивает у установленных модулей блок под ним.
 *
 * No database: a parish has a handful of people, and a list in a settings file is
 * enough. When a parish grows to dozens, this module becomes the first customer of
 * the data layer, and nothing else has to change.
 * Базы нет: людей у прихода единицы, и списка в файле настроек достаточно. Когда
 * приход вырастет до десятков, этот модуль станет первым клиентом слоя данных, и
 * больше ничего менять не придётся.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/Clergy.php';

return [
    'id' => 'clergy',
    'contract' => 1,
    'version' => '1.0.0',
    'name' => ['ru' => 'Служители', 'en' => 'Clergy'],
    'settings_file' => 'config.php',
    'needs' => [],
    // Люди меняются редко, календарь на них не влияет: час — спокойный срок.
    // People change rarely and the feed does not affect them: an hour is calm.
    'ttl' => 3600,

    'settings' => [
        'title' => [
            'type' => 'text',
            'label' => ['ru' => 'Заголовок блока', 'en' => 'Block title'],
            'hint' => ['ru' => 'Пусто — «Служители общины».', 'en' => 'Empty means "The clergy of the parish".'],
        ],
        'intro' => [
            'type' => 'textarea',
            'label' => ['ru' => 'Вступление', 'en' => 'Intro'],
            'hint' => [
                'ru' => 'Одна-две строки перед списком. Необязательно.',
                'en' => 'A line or two before the list. Optional.',
            ],
        ],
        'limit' => [
            'type' => 'number',
            'label' => ['ru' => 'Сколько человек показывать', 'en' => 'How many people to show'],
            'hint' => [
                'ru' => '0 — все. На главной обычно хватает четырёх.',
                'en' => '0 means all. Four is usually enough on the main page.',
            ],
        ],
        'show_contacts' => [
            'type' => 'bool',
            'label' => ['ru' => 'Показывать контакты', 'en' => 'Show contacts'],
            'hint' => [
                'ru' => 'Ссылка под карточкой: «По вопросам участия — @ник».',
                'en' => 'A link under a card: "For participation — @handle".',
            ],
        ],
        // Список: одна строка — один человек. Порядок строк — порядок вывода.
        // A list: one row is one person. The row order is the output order.
        'members' => [
            'type' => 'list',
            'label' => ['ru' => 'Люди', 'en' => 'People'],
            'hint' => [
                'ru' => 'Пустой список выключает модуль целиком.',
                'en' => 'An empty list switches the module off entirely.',
            ],
            'item' => [
                'name' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Имя', 'en' => 'Name'],
                ],
                'role' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Сан или должность', 'en' => 'Title or role'],
                    'hint' => [
                        'ru' => 'Например: настоятель, диакон, регент, ответственный за молодёжь.',
                        'en' => 'For example: rector, deacon, choirmaster, youth leader.',
                    ],
                ],
                'photo' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Фотография', 'en' => 'Photo'],
                    'hint' => [
                        'ru' => 'Путь внутри сайта или адрес http(s). Необязательно.',
                        'en' => 'A path inside the site or an http(s) address. Optional.',
                    ],
                ],
                'note' => [
                    'type' => 'textarea',
                    'label' => ['ru' => 'О человеке', 'en' => 'About'],
                    'hint' => [
                        'ru' => 'Две-три строки. Необязательно.',
                        'en' => 'Two or three lines. Optional.',
                    ],
                ],
                'contact_label' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Подпись ссылки', 'en' => 'Link label'],
                    'hint' => [
                        'ru' => 'Например: «По вопросам участия».',
                        'en' => 'For example: "For participation".',
                    ],
                ],
                'contact_url' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Адрес ссылки', 'en' => 'Link address'],
                    'hint' => [
                        'ru' => 'http(s) или mailto:. Пусто — ссылки нет.',
                        'en' => 'http(s) or mailto:. Empty means no link.',
                    ],
                ],
            ],
        ],
    ],

    // Пункт меню появляется только вместе с блоком: у прихода без настроенных
    // служителей ссылка вела бы в пустоту. Зона below_schedule выводится на
    // странице расписания, поэтому адрес — якорь #clergy.
    // The menu item appears together with the block: with no clergy configured the
    // link would lead nowhere. The below_schedule zone is rendered on the schedule
    // page, hence the anchor address #clergy.
    'menu' => static function (array $ctx): array {
        return Clergy::people((array)($ctx['settings'] ?? [])) === [] ? [] : [
            ['href' => '#clergy', 'label' => Lang::t('clergy.menu')],
        ];
    },

    'zones' => [
        'head.assets' => static function (array $ctx): string {
            if (Clergy::people($ctx['settings']) === []) {
                return '';
            }
            $id = (string)$ctx['module'];
            $file = BASE_PATH . '/modules/' . $id . '/style.css';
            return '<link rel="stylesheet" href="' . h(Request::url('modules/' . $id . '/style.css'))
                . '?v=' . (int)@filemtime($file) . '">';
        },
        'below_schedule' => static function (array $ctx): string {
            $people = Clergy::people($ctx['settings']);
            if ($people === []) {
                return '';
            }
            return View::module((string)$ctx['module'], 'clergy', [
                'title' => Clergy::text($ctx['settings'], 'title', Lang::t('clergy.title')),
                'intro' => Clergy::text($ctx['settings'], 'intro', ''),
                'people' => $people,
            ]);
        },
    ],
];
