<?php
/**
 * RSS channel: writes the schedule as a feed that other services can import.
 * Канал RSS: записывает расписание лентой, которую могут импортировать другие сервисы.
 *
 * A channel module with no network of its own: it produces a file. That is exactly what
 * makes it portable — the same feed feeds a social network importer, a Telegram bot of a
 * third party, a parish newsletter robot or a reader app.
 * Модуль-канал без собственной сети: он производит файл. Именно это и делает его
 * переносимым — одна и та же лента кормит импортёр соцсети, чужого телеграм-бота,
 * робота приходской рассылки или приложение-читалку.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/RssFeed.php';

return [
    'id' => 'social-rss',
    'contract' => 1,
    'version' => '1.0.0',
    'name' => ['ru' => 'RSS-лента', 'en' => 'RSS feed'],
    'settings_file' => 'config.php',
    'needs' => [],
    'ttl' => 0,

    'settings' => [
        'path' => [
            'type' => 'text',
            'label' => ['ru' => 'Файл ленты', 'en' => 'Feed file'],
            'hint' => [
                'ru' => 'Путь внутри сайта, например data/feed.xml. Папку data/ движок не закрывает от чтения.',
                'en' => 'A path inside the site, for example data/feed.xml. The engine does not close data/ for reading.',
            ],
        ],
        'site_url' => [
            'type' => 'url',
            'label' => ['ru' => 'Адрес сайта', 'en' => 'Site address'],
            'hint' => [
                'ru' => 'Нужен для абсолютных ссылок в ленте. Пусто — берётся SITE_URL из config.php.',
                'en' => 'Needed for absolute links in the feed. Empty — SITE_URL from config.php is used.',
            ],
        ],
        'title' => [
            'type' => 'text',
            'label' => ['ru' => 'Название ленты', 'en' => 'Feed title'],
            'hint' => [
                'ru' => 'Пусто — название сайта из конфига.',
                'en' => 'Empty — the site name from the config.',
            ],
        ],
        'description' => [
            'type' => 'text',
            'label' => ['ru' => 'Описание ленты', 'en' => 'Feed description'],
        ],
        'limit' => [
            'type' => 'number',
            'label' => ['ru' => 'Сколько событий', 'en' => 'How many events'],
            'hint' => [
                'ru' => 'От 1 до 200. Больше 50 обычно не нужно: импортёр всё равно берёт первые.',
                'en' => 'From 1 to 200. More than 50 is rarely needed: an importer takes the first ones anyway.',
            ],
        ],
        'horizon_days' => [
            'type' => 'number',
            'label' => ['ru' => 'Горизонт, дней', 'en' => 'Horizon, days'],
            'hint' => [
                'ru' => 'Насколько вперёд попадают события в ленту.',
                'en' => 'How far ahead events get into the feed.',
            ],
        ],
    ],

    'tasks' => [
        // Лента собирается по расписанию, а не при просмотре: файл должен быть готов
        // к моменту, когда его заберёт робот соцсети.
        // The feed is built on a schedule, not on a page view: the file must be ready when
        // the social network robot fetches it.
        'rss:build' => static function (callable $out, array $ctx = []): string {
            $settings = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
            $settings = is_array($settings) ? $settings : [];
            $events = (array)($ctx['events'] ?? []);
            $now = $ctx['now'] instanceof DateTimeImmutable ? $ctx['now'] : new DateTimeImmutable('now', Config::timezone());

            $result = RssFeed::build($events, $settings, $now);
            $out('rss: ' . ($result['ok'] ? $result['count'] . ' events to ' . $result['detail'] : 'failed: ' . $result['detail']));
            return $result['ok'] ? 'ok' : 'failed';
        },
    ],
];
