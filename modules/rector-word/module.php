<?php
/**
 * Rector's word: a short greeting above the schedule.
 * Слово пастора: короткое приветствие над расписанием.
 *
 * A text somebody writes, so a module and not a theme setting. The zone
 * above_schedule is the first thing a visitor reads, therefore the module keeps
 * itself small: a heading, a paragraph or two, a signature and an optional photo.
 * Текст, который кто-то пишет, поэтому модуль, а не настройка темы. Зона
 * above_schedule — первое, что читает посетитель, поэтому модуль держится
 * небольшим: заголовок, один-два абзаца, подпись и необязательная фотография.
 *
 * With an empty text the module draws nothing and the schedule moves up to the
 * top: a greeting that was removed must not leave an empty frame.
 * При пустом тексте модуль ничего не рисует, и расписание поднимается наверх:
 * убранное приветствие не должно оставлять пустую рамку.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/RectorWord.php';

return [
    'id' => 'rector-word',
    'contract' => 1,
    'version' => '1.0.0',
    'name' => ['ru' => 'Слово пастора', 'en' => "Rector's word"],
    'settings_file' => 'config.php',
    'needs' => [],
    // Текст меняется руками пару раз в год; час хранения — с запасом.
    // The text changes by hand a couple of times a year; an hour is generous.
    'ttl' => 3600,

    'settings' => [
        'title' => [
            'type' => 'text',
            'label' => ['ru' => 'Заголовок', 'en' => 'Heading'],
            'hint' => [
                'ru' => 'Пусто — «Слово настоятеля».',
                'en' => 'Empty means "A word from the rector".',
            ],
        ],
        'text' => [
            'type' => 'textarea',
            'label' => ['ru' => 'Текст', 'en' => 'Text'],
            'hint' => [
                'ru' => 'Пустая строка делит текст на абзацы. Пусто — блока нет совсем.',
                'en' => 'A blank line starts a new paragraph. Empty means no block at all.',
            ],
        ],
        'signature' => [
            'type' => 'text',
            'label' => ['ru' => 'Подпись', 'en' => 'Signature'],
            'hint' => ['ru' => 'Например: «Отец Иоанн, настоятель».', 'en' => 'For example: "Fr John, rector".'],
        ],
        'photo' => [
            'type' => 'text',
            'label' => ['ru' => 'Фотография', 'en' => 'Photo'],
            'hint' => [
                'ru' => 'Путь внутри сайта или адрес http(s). Необязательно.',
                'en' => 'A path inside the site or an http(s) address. Optional.',
            ],
        ],
        'link_label' => [
            'type' => 'text',
            'label' => ['ru' => 'Подпись ссылки', 'en' => 'Link label'],
            'hint' => ['ru' => 'Например: «Читать полностью».', 'en' => 'For example: "Read in full".'],
        ],
        'link_url' => [
            'type' => 'text',
            'label' => ['ru' => 'Адрес ссылки', 'en' => 'Link address'],
            'hint' => ['ru' => 'Только http или https.', 'en' => 'http or https only.'],
        ],
    ],

    'zones' => [
        'head.assets' => static function (array $ctx): string {
            if (RectorWord::data($ctx['settings']) === []) {
                return '';
            }
            $id = (string)$ctx['module'];
            $file = BASE_PATH . '/modules/' . $id . '/style.css';
            return '<link rel="stylesheet" href="' . h(Request::url('modules/' . $id . '/style.css'))
                . '?v=' . (int)@filemtime($file) . '">';
        },
        'above_schedule' => static function (array $ctx): string {
            $data = RectorWord::data($ctx['settings']);
            if ($data === []) {
                return '';
            }
            return View::module((string)$ctx['module'], 'rector-word', $data);
        },
    ],
];
