<?php
/**
 * Posting module: the schedule turned into messages that go out on their own.
 * Модуль постинга: расписание, превращённое в сообщения, которые уходят сами.
 *
 * It renders nothing on the page and owns no address: its whole job happens in cron.
 * A module without a page looks odd only until you remember why it exists — a parish must
 * not open the site for a reminder to be published.
 * Он ничего не рисует на странице и не владеет адресом: вся его работа происходит в cron.
 * Модуль без страницы кажется странным, пока не вспомнишь, зачем он: приход не должен
 * открывать сайт, чтобы напоминание опубликовалось.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/Posting.php';

return [
    'id' => 'posting',
    'contract' => 1,
    'version' => '1.5.0',
    'name' => ['ru' => 'Постинг', 'en' => 'Posting'],
    'settings_file' => 'config.php',
    // Зависимости не объявляем намеренно: постинг должен работать с любым набором каналов,
    // а без каналов он сам сообщает об этом и ничего не делает.
    // No dependencies on purpose: posting must work with any set of channels, and with none
    // it reports that and does nothing.
    'needs' => [],
    'ttl' => 0,

    'settings' => [
        'reminders' => [
            'type' => 'list',
            'label' => ['ru' => 'Напоминания', 'en' => 'Reminders'],
            'hint' => [
                'ru' => 'Пустой список — напоминаний нет. Для каждого срока выбирается, куда публиковать.',
                'en' => 'An empty list means no reminders. Each lead time chooses where to publish.',
            ],
            'item' => [
                'hours' => [
                    'type' => 'number',
                    'label' => ['ru' => 'За сколько часов', 'en' => 'Hours before'],
                    'hint' => ['ru' => 'Например: 24 или 3', 'en' => 'For example: 24 or 3'],
                ],
                'target' => [
                    'type' => 'select',
                    'label' => ['ru' => 'Куда', 'en' => 'Where'],
                    'options' => [
                        'channel' => ['ru' => 'В канал', 'en' => 'To the channel'],
                        'chat' => ['ru' => 'В чат', 'en' => 'To the chat'],
                        'both' => ['ru' => 'В канал и в чат', 'en' => 'To the channel and the chat'],
                    ],
                ],
            ],
        ],

        'digest_enabled' => [
            'type' => 'bool',
            'label' => ['ru' => 'Рассылка расписания', 'en' => 'Schedule digest'],
            'hint' => [
                'ru' => 'Раз в неделю одним постом: что будет в ближайшие дни.',
                'en' => 'Once a week in one post: what is coming in the next days.',
            ],
        ],
        'digest_weekday' => [
            'type' => 'select',
            'label' => ['ru' => 'День рассылки', 'en' => 'Digest day'],
            'options' => [
                '1' => ['ru' => 'Понедельник', 'en' => 'Monday'],
                '2' => ['ru' => 'Вторник', 'en' => 'Tuesday'],
                '3' => ['ru' => 'Среда', 'en' => 'Wednesday'],
                '4' => ['ru' => 'Четверг', 'en' => 'Thursday'],
                '5' => ['ru' => 'Пятница', 'en' => 'Friday'],
                '6' => ['ru' => 'Суббота', 'en' => 'Saturday'],
                '7' => ['ru' => 'Воскресенье', 'en' => 'Sunday'],
            ],
        ],
        'digest_hour' => [
            'type' => 'number',
            'label' => ['ru' => 'Час рассылки', 'en' => 'Digest hour'],
            'hint' => [
                'ru' => 'По часовому поясу сайта, от 0 до 23.',
                'en' => 'In the site time zone, from 0 to 23.',
            ],
        ],
        'digest_days' => [
            'type' => 'number',
            'label' => ['ru' => 'На сколько дней', 'en' => 'How many days ahead'],
        ],
        'digest_title' => [
            'type' => 'text',
            'label' => ['ru' => 'Заголовок рассылки', 'en' => 'Digest title'],
            'hint' => [
                'ru' => 'Пусто — «Расписание на N дней».',
                'en' => 'Empty means "Schedule for the next N days".',
            ],
        ],
        'digest_target' => [
            'type' => 'select',
            'label' => ['ru' => 'Куда публиковать рассылку', 'en' => 'Where to publish the digest'],
            'options' => [
                'channel' => ['ru' => 'В канал', 'en' => 'To the channel'],
                'chat' => ['ru' => 'В чат', 'en' => 'To the chat'],
                'both' => ['ru' => 'В канал и в чат', 'en' => 'To the channel and the chat'],
            ],
        ],

        'template_reminder' => [
            'type' => 'textarea',
            'label' => ['ru' => 'Шаблон напоминания', 'en' => 'Reminder template'],
            'hint' => [
                'ru' => 'Метки: {title}, {date}, {time}, {place}, {description}, {hours}, {site}',
                'en' => 'Placeholders: {title}, {date}, {time}, {place}, {description}, {hours}, {site}',
            ],
        ],
        'template_digest' => [
            'type' => 'textarea',
            'label' => ['ru' => 'Шаблон рассылки', 'en' => 'Digest template'],
            'hint' => [
                'ru' => 'Метки: {title}, {items}, {site}',
                'en' => 'Placeholders: {title}, {items}, {site}',
            ],
        ],
        // Шаблон постов, объявленных другими модулями: сбор на нужды и подобные.
        // Метки те же, что у рассылки, поэтому второй набор учить не нужно.
        // The template for posts declared by other modules: a needs appeal and the
        // like. The placeholders are the ones a digest uses, so there is no second
        // set to learn.
        'template_post' => [
            'type' => 'textarea',
            'label' => ['ru' => 'Шаблон поста из данных модуля', 'en' => 'Template for a module data post'],
            'hint' => [
                'ru' => 'Для постов, которые объявляют другие модули (например, сбор на нужды). Метки: {title}, {body}, {site}',
                'en' => 'For posts declared by other modules (a needs appeal, for example). Placeholders: {title}, {body}, {site}',
            ],
        ],

        'min_lead_minutes' => [
            'type' => 'number',
            'label' => ['ru' => 'Не публиковать, если меньше минут', 'en' => 'Skip when less than minutes left'],
            'hint' => [
                'ru' => 'Защита от «напоминания за сутки» за двадцать минут до начала.',
                'en' => 'Protects from a "one day ahead" reminder twenty minutes before the start.',
            ],
        ],
        // Порог важности: без него в соцсети уходило всё подряд, включая мелкие
        // объявления, которые нужны только знающим. У главного блока сайта такой
        // порог есть давно, и здесь он работает так же.
        // A priority floor: without it a social feed carried everything, including
        // small notices only insiders need. The main block of the site has had one
        // for a long time, and it works the same way here.
        'min_priority' => [
            'type' => 'number',
            'label' => ['ru' => 'Анонсировать от важности', 'en' => 'Announce from priority'],
            'hint' => [
                'ru' => '0 — анонсировать всё. 40 — только то, что сайт показал бы на первом экране. Важность берётся из слов в названии события: веса заданы в EVENT_PRIORITIES в config.php.',
                'en' => '0 announces everything. 40 keeps only what the site would put on its first screen. The weight comes from the words in the event title: the weights live in EVENT_PRIORITIES in config.php.',
            ],
        ],
        'description_limit' => [
            'type' => 'number',
            'label' => ['ru' => 'Длина описания', 'en' => 'Description length'],
        ],
        'poster' => [
            'type' => 'text',
            'label' => ['ru' => 'Общая афиша', 'en' => 'Shared poster'],
            'hint' => [
                'ru' => 'Путь к картинке, например data/poster.jpg. Пусто — публикуем без картинки.',
                'en' => 'A picture path, for example data/poster.jpg. Empty means publish without a picture.',
            ],
        ],
        'poster_dir' => [
            'type' => 'text',
            'label' => ['ru' => 'Папка афиш по событиям', 'en' => 'Folder of per-event posters'],
            'hint' => [
                'ru' => 'Файл с именем UID события: своя афиша без настроек и без генератора.',
                'en' => 'A file named after the event UID: an own poster without settings or a generator.',
            ],
        ],
        'state_file' => [
            'type' => 'text',
            'label' => ['ru' => 'Журнал отправленного', 'en' => 'Publication journal'],
            'hint' => [
                'ru' => 'Пусто — modules/posting/state.json, то есть внутри папки модуля. Не удаляйте его: без журнала напоминания повторятся после сбоя.',
                'en' => 'Empty means modules/posting/state.json, inside the module folder. Do not delete it: without the journal reminders repeat after a failure.',
            ],
        ],
        // Кнопки разделены по типу поста: под напоминанием и под рассылкой нужны
        // разные ссылки. Единый список заставлял владельца выбирать что-то одно.
        // Buttons are split by post kind: a reminder and a digest need different
        // links, and one shared list forced the owner to pick only one of them.
        'directions_url' => [
            'type' => 'text',
            'label' => ['ru' => 'Схема прохода', 'en' => 'Directions'],
            'hint' => [
                'ru' => 'Адрес страницы «как нас найти». Если задан, под каждым напоминанием появляется кнопка «Как добраться».',
                'en' => 'The address of the "how to find us" page. When set, every reminder gets a "Directions" button.',
            ],
        ],
        'calendar_url' => [
            'type' => 'text',
            'label' => ['ru' => 'Ссылка на календарь', 'en' => 'Calendar link'],
            'hint' => [
                'ru' => 'Публичная ссылка Google Календаря прихода. Появляется кнопкой под рассылкой расписания.',
                'en' => 'The parish public Google Calendar link. Appears as a button under the schedule digest.',
            ],
        ],
        'buttons_reminder' => [
            'type' => 'textarea',
            'label' => ['ru' => 'Кнопки напоминания', 'en' => 'Reminder buttons'],
            'hint' => [
                'ru' => 'По одной на строку: Подпись | https://адрес. Например, регистрация на выезд. Кнопка «Подробнее» добавляется сама.',
                'en' => 'One per line: Label | https://address, for example a trip sign-up form. The "More" button is added automatically.',
            ],
        ],
        'buttons_digest' => [
            'type' => 'textarea',
            'label' => ['ru' => 'Кнопки рассылки', 'en' => 'Digest buttons'],
            'hint' => [
                'ru' => 'По одной на строку: Подпись | https://адрес. Например, «Пожертвовать» или «Наш сайт».',
                'en' => 'One per line: Label | https://address, for example "Donate" or "Our site".',
            ],
        ],
        // Старое поле оставлено: приходы, у которых кнопки уже вписаны сюда,
        // продолжат работать после обновления движка.
        // The old field stays: parishes that already filled it keep working after
        // an engine update.
        'extra_buttons' => [
            'type' => 'textarea',
            'label' => ['ru' => 'Общие кнопки (устарело)', 'en' => 'Shared buttons (legacy)'],
            'hint' => [
                'ru' => 'По одной на строку: Подпись | https://адрес. Добавляются и к напоминаниям, и к рассылке. Используйте поля выше.',
                'en' => 'One per line: Label | https://address. Added to both reminders and digests. Prefer the fields above.',
            ],
        ],
    ],

    'tasks' => [
        'posting:run' => static function (callable $out, array $ctx = []): string {
            return Posting::run($ctx, $out);
        },
    ],

    /*
     * Строка для обзора панели: журнал публикаций лежит в папке этого модуля, поэтому
     * путь к нему знает модуль, а не панель. Пустая панель без постинга просто не
     * покажет эту строку.
     * A row for the panel overview: the publication journal lives in this module's
     * folder, so the path is known here rather than in the panel. A panel without
     * posting simply shows no such row.
     */
    'stats' => static function (array $ctx = []): array {
        $file = __DIR__ . '/state.json';
        $value = '0';
        if (is_file($file)) {
            $decoded = json_decode((string)@file_get_contents($file), true);
            if (is_array($decoded)) {
                $last = 0;
                foreach ($decoded as $entry) {
                    $last = max($last, (int)(is_array($entry) ? ($entry['at'] ?? 0) : $entry));
                }
                $value = (string)count($decoded);
                if ($last > 0) {
                    $value .= ' · ' . (new DateTimeImmutable('@' . $last))
                        ->setTimezone(Config::timezone())
                        ->format('d.m.Y H:i');
                }
            }
        }
        return [[
            'label' => ['ru' => 'Публикаций в журнале', 'en' => 'Posts in the journal'],
            'value' => $value,
        ]];
    },
];
