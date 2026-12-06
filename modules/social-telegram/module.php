<?php
/**
 * Telegram channel: sends a finished message to a bot's channel or parish chat.
 * Канал Telegram: отправляет готовое сообщение в канал бота или приходской чат.
 *
 * This module knows nothing about schedules. It receives a message — text, an optional
 * picture, an optional link — and delivers it through the Bot API. What to say and when is
 * decided by the posting module, so a parish can replace Telegram with another network
 * without touching the texts, and edit the texts without touching the network.
 * Этот модуль ничего не знает о расписании. Он получает сообщение — текст, необязательную
 * картинку, необязательную ссылку — и доставляет его через Bot API. Что и когда сказать,
 * решает модуль постинга: приход может заменить Telegram на другую сеть, не трогая тексты,
 * и править тексты, не трогая сеть.
 *
 * Two destinations, because a parish has two audiences: the channel is read from outside,
 * the parish chat is where the community already talks. They get different texts and
 * different replacements.
 * Два получателя, потому что у прихода две аудитории: канал читают снаружи, а в приходском
 * чате община уже общается. Им нужны разные тексты и разные замены.
 */
declare(strict_types=1);

// Класс канала лежит рядом с манифестом; автозагрузка ядра ищет только core/.
// The channel class lives next to the manifest; the core autoloader looks in core/ only.
require_once __DIR__ . '/lib/Telegram.php';

return [
    'id' => 'social-telegram',
    'contract' => 1,
    // Версия входит в ключ кеша: правка кода сбрасывает кешированное.
    // The version is part of the cache key: a code change expires the cached copy.
    'version' => '1.6.0',
    'name' => ['ru' => 'Telegram', 'en' => 'Telegram'],
    'settings_file' => 'config.php',
    // Канал сам ничего не публикует: его вызывает модуль постинга, и другого
    // вызывающего нет. Без постинга он был бы настроен, но бесполезен — движок
    // так и говорит, выключая модуль и записывая причину.
    // The channel publishes nothing on its own: the posting module calls it, and
    // there is no other caller. Without posting it would be configured but useless,
    // so the engine says exactly that, disables the module and logs why.
    'needs' => ['posting'],
    // Канал ничего не рисует на странице, поэтому кешировать нечего.
    // The channel draws nothing on the page, so there is nothing to cache.
    'ttl' => 0,

    'settings' => [
        'token' => [
            // secret: панель никогда не показывает сохранённый токен, только хвост.
            // secret: the panel never shows a stored token, only its tail.
            'type' => 'secret',
            'label' => ['ru' => 'Токен бота', 'en' => 'Bot token'],
            'hint' => [
                'ru' => 'Получить у @BotFather. Бот должен быть администратором канала с правом публикации.',
                'en' => 'Get it from @BotFather. The bot must be a channel administrator with posting rights.',
            ],
        ],
        'channel' => [
            'type' => 'text',
            'label' => ['ru' => 'Канал', 'en' => 'Channel'],
            'hint' => [
                'ru' => 'Адрес вида @parish или числовой идентификатор вида -100…',
                'en' => 'An address like @parish or a numeric id like -100…',
            ],
        ],
        'chat' => [
            'type' => 'text',
            'label' => ['ru' => 'Приходской чат', 'en' => 'Parish chat'],
            'hint' => [
                'ru' => 'Необязательно. Нужен, чтобы напоминания получал ещё и чат.',
                'en' => 'Optional. Needed only to send reminders to the chat as well.',
            ],
        ],
        'parse_mode' => [
            'type' => 'select',
            'label' => ['ru' => 'Разметка', 'en' => 'Markup'],
            'options' => [
                'HTML' => ['ru' => 'HTML', 'en' => 'HTML'],
                'Markdown' => ['ru' => 'Markdown', 'en' => 'Markdown'],
                '' => ['ru' => 'Без разметки', 'en' => 'Plain text'],
            ],
        ],
        'rich' => [
            'type' => 'bool',
            'label' => ['ru' => 'Оформленные сообщения', 'en' => 'Rich messages'],
            'hint' => [
                'ru' => 'Заголовок, абзацы и списки вместо простого текста (Bot API 10.1 и новее). С картинкой движок сначала пробует оформленное сообщение с картинкой внутри; если сервер его не примет, картинка уходит файлом с подписью — тогда оформление теряется, а картинка остаётся.',
                'en' => 'A heading, paragraphs and lists instead of plain text (Bot API 10.1 and newer). With a picture the engine first tries a rich message carrying it inside; if the server refuses, the picture goes as a file with a caption — the layout is lost then, but the picture still arrives.',
            ],
        ],
        'disable_notification' => [
            'type' => 'bool',
            'label' => ['ru' => 'Без звука', 'en' => 'Silent'],
            'hint' => [
                'ru' => 'Публиковать без уведомления участникам.',
                'en' => 'Publish without notifying members.',
            ],
        ],
        'replace' => [
            'type' => 'list',
            'label' => ['ru' => 'Автозамены', 'en' => 'Replacements'],
            'hint' => [
                'ru' => 'Применяются к тексту перед отправкой: в календаре одно, в соцсети другое.',
                'en' => 'Applied to the text before sending: one wording in the calendar, another in the network.',
            ],
            'item' => [
                'from' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Найти', 'en' => 'Find'],
                    'hint' => [
                        'ru' => 'Например: Ответственная — Мария Лютина',
                        'en' => 'For example: Contact person — Maria Lyutina',
                    ],
                ],
                'to' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Заменить на', 'en' => 'Replace with'],
                    'hint' => [
                        'ru' => 'Например: По вопросам участия: @maria',
                        'en' => 'For example: For participation: @maria',
                    ],
                ],
            ],
        ],
    ],

    'channel' => [
        'label' => ['ru' => 'Telegram', 'en' => 'Telegram'],
        'send' => static fn(array $message, array $settings): array => Telegram::send($message, $settings),
    ],

    'tasks' => [
        // Проверка связи без публикации: getMe показывает, что токен верный.
        // A connection check without publishing: getMe shows the token is valid.
        'telegram:check' => static function (callable $out): string {
            $settings = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
            $token = is_array($settings) ? trim((string)($settings['token'] ?? '')) : '';
            if ($token === '') {
                return 'token is not configured';
            }
            $result = Telegram::check($token);
            $out('telegram: ' . $result['detail']);
            return $result['ok'] ? 'ok' : 'failed';
        },
    ],
];
