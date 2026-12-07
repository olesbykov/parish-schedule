<?php
/**
 * Contacts: address, phone, mail, map and social links in the footer.
 * Контакты: адрес, телефон, почта, карта и соцсети в подвале.
 *
 * Why a module and not a theme setting: contacts are data somebody fills in, not
 * a look. The theme draws the footer itself and asks this module for its block;
 * with the module removed the footer simply has no contacts block.
 * Почему модуль, а не настройка темы: контакты — это данные, которые кто-то
 * заполняет, а не оформление. Тема рисует подвал сама и просит у модуля блок;
 * без модуля в подвале просто нет блока контактов.
 *
 * Old sites keep working: when a field is empty here, the value falls back to the
 * CONTACT_* constants of config.php, so moving to the module needs no migration.
 * Старые сайты продолжают работать: если поле пустое, значение берётся из
 * констант CONTACT_* в config.php, поэтому переезд в модуль не требует миграции.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/Contacts.php';

return [
    'id' => 'contacts',
    'contract' => 1,
    // Версия входит в ключ кеша: правка кода сбрасывает фрагмент.
    // The version is part of the cache key: a code change drops the fragment.
    'version' => '1.0.0',
    'name' => ['ru' => 'Контакты', 'en' => 'Contacts'],
    'settings_file' => 'config.php',
    'needs' => [],
    // Контакты меняются редко: полчаса — разумный срок хранения фрагмента.
    // Contacts change rarely: half an hour is a sane fragment lifetime.
    'ttl' => 1800,

    'settings' => [
        'address' => [
            'type' => 'text',
            'label' => ['ru' => 'Адрес', 'en' => 'Address'],
            'hint' => [
                'ru' => 'Как показывать в подвале. Пусто — берётся CONTACT_ADDRESS из config.php.',
                'en' => 'Shown in the footer. Empty means CONTACT_ADDRESS from config.php is used.',
            ],
        ],
        'phone' => [
            'type' => 'text',
            'label' => ['ru' => 'Телефон', 'en' => 'Phone'],
            'hint' => [
                'ru' => 'В любом виде: ссылка tel: собирается сама. Пусто — CONTACT_PHONE.',
                'en' => 'Any format: the tel: link is built from it. Empty means CONTACT_PHONE.',
            ],
        ],
        'email' => [
            'type' => 'text',
            'label' => ['ru' => 'Электронная почта', 'en' => 'Email'],
            'hint' => ['ru' => 'Пусто — CONTACT_EMAIL.', 'en' => 'Empty means CONTACT_EMAIL.'],
        ],
        'map' => [
            'type' => 'text',
            'label' => ['ru' => 'Ссылка на карту', 'en' => 'Map link'],
            'hint' => [
                'ru' => 'Адрес станет ссылкой на карту. Пусто — берётся MAP_URL или собирается из адреса.',
                'en' => 'The address becomes a link to the map. Empty means MAP_URL or a map built from the address.',
            ],
        ],
        'title' => [
            'type' => 'text',
            'label' => ['ru' => 'Заголовок блока', 'en' => 'Block title'],
            'hint' => ['ru' => 'Пусто — «Связаться с нами».', 'en' => 'Empty means "Contact us".'],
        ],
        'social_title' => [
            'type' => 'text',
            'label' => ['ru' => 'Заголовок соцсетей', 'en' => 'Social title'],
            'hint' => ['ru' => 'Пусто — «Мы в соцсетях».', 'en' => 'Empty means "We are on social media".'],
        ],
        // Список ссылок: подпись и адрес. Порядок — порядок вывода.
        // A list of links: a label and an address. The order is the output order.
        'social' => [
            'type' => 'list',
            'label' => ['ru' => 'Соцсети', 'en' => 'Social links'],
            'hint' => [
                'ru' => 'Подпись и адрес. Пусто — берётся SOCIAL_LINKS из config.php.',
                'en' => 'A label and an address. Empty means SOCIAL_LINKS from config.php.',
            ],
            'item' => [
                'label' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Подпись', 'en' => 'Label'],
                ],
                'url' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Адрес', 'en' => 'Address'],
                    'hint' => ['ru' => 'Только http или https.', 'en' => 'http or https only.'],
                ],
            ],
        ],
    ],

    // Пункт меню только при настроенных контактах: пустая ссылка хуже её
    // отсутствия. Подвал есть на каждой странице, поэтому якорь работает везде.
    // A menu item only when contacts are configured: an empty link is worse than
    // none. The footer sits on every page, so the anchor works everywhere.
    'menu' => static function (array $ctx): array {
        return Contacts::data((array)($ctx['settings'] ?? [])) === [] ? [] : [
            ['href' => '#contacts', 'label' => Lang::t('contacts.menu')],
        ];
    },

    'zones' => [
        // Стили подключаются только когда есть что показывать: сайт без
        // контактов не скачивает лишний файл.
        // Styles are linked only when there is something to show: a site without
        // contacts does not download an extra file.
        'head.assets' => static function (array $ctx): string {
            if (Contacts::data($ctx['settings']) === []) {
                return '';
            }
            $id = (string)$ctx['module'];
            $file = BASE_PATH . '/modules/' . $id . '/style.css';
            return '<link rel="stylesheet" href="' . h(Request::url('modules/' . $id . '/style.css'))
                . '?v=' . (int)@filemtime($file) . '">';
        },
        'footer.top' => static function (array $ctx): string {
            $data = Contacts::data($ctx['settings']);
            if ($data === []) {
                return '';
            }
            return View::module((string)$ctx['module'], 'contacts', $data);
        },
    ],
];
