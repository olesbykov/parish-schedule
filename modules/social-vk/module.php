<?php
/**
 * VK channel: publishes a finished message on a community wall.
 * Канал ВКонтакте: публикует готовое сообщение на стене сообщества.
 *
 * A channel module: it knows nothing about schedules and receives a finished message.
 * Whether the parish posts at all is decided by the posting module, so a community that
 * does not use VK simply leaves the key empty and loses nothing.
 * Модуль-канал: он ничего не знает о расписании и получает готовое сообщение. Публикует
 * ли приход вообще, решает модуль постинга, поэтому община без ВК просто оставляет ключ
 * пустым и ничего не теряет.
 *
 * The key is a community key (Управление → Работа с API → Ключи доступа). It can post
 * to the wall and attach pictures to a post, into the chat as well; deleting a
 * post still needs a user key of a community administrator. Measured, see
 * lib/Vk.php for the details.
 * Ключ — ключ сообщества (Управление → Работа с API → Ключи доступа). Он умеет
 * публиковать на стену и прикладывать к записи картинки, а также писать в беседу;
 * удаление записи по-прежнему требует ключа пользователя-администратора
 * сообщества. Замерено, подробности — в lib/Vk.php.
 */
declare(strict_types=1);

// Класс канала лежит рядом с манифестом; автозагрузка ядра ищет только core/.
// The channel class lives next to the manifest; the core autoloader looks in core/ only.
require_once __DIR__ . '/lib/Vk.php';

return [
    'id' => 'social-vk',
    'contract' => 1,
    // Версия входит в ключ кеша: правка кода сбрасывает кешированное.
    // The version is part of the cache key: a code change expires the cached copy.
    'version' => '1.5.0',
    'name' => ['ru' => 'ВКонтакте', 'en' => 'VK'],
    'settings_file' => 'config.php',
    // Канал сам ничего не публикует: его вызывает модуль постинга. Без постинга
    // он был бы настроен, но бесполезен, поэтому движок выключает модуль и
    // записывает причину — так состояние видно, а не угадывается.
    // The channel publishes nothing on its own: the posting module calls it.
    // Without posting it would be configured but useless, so the engine disables
    // the module and logs why — the state is visible rather than guessed.
    'needs' => ['posting'],
    // Канал ничего не рисует на странице, поэтому кешировать нечего.
    // The channel draws nothing on the page, so there is nothing to cache.
    'ttl' => 0,

    'settings' => [
        'token' => [
            // secret: панель никогда не показывает сохранённый ключ, только хвост.
            // secret: the panel never shows a stored key, only its tail.
            'type' => 'secret',
            'label' => ['ru' => 'Ключ доступа сообщества', 'en' => 'Community access key'],
            'hint' => [
                'ru' => 'Управление сообществом → Работа с API → Ключи доступа → Создать ключ. Права: запись на стене. Ключ сообщества публикует текст на стене и пишет в беседу с картинками; картинки к стене он прикрепить не может, и удалять записи им нельзя.',
                'en' => 'Community management → API usage → Access keys → Create a key. Rights: wall posting. A community key publishes text on the wall and writes into the chat with pictures; it cannot attach pictures to the wall and cannot delete posts.',
            ],
        ],
        'owner_id' => [
            'type' => 'text',
            'label' => ['ru' => 'Сообщество', 'en' => 'Community'],
            'hint' => [
                'ru' => 'Можно оставить пустым: сообщество определится по ключу. Принимается и ссылка (vk.com/club241988923, vk.com/annenkirche_moscow), и число — минус добавится сам.',
                'en' => 'May be left empty: the community is taken from the key. A link (vk.com/club241988923, vk.com/annenkirche_moscow) and a number are both accepted, and the minus is added automatically.',
            ],
        ],
        'from_group' => [
            'type' => 'bool',
            'label' => ['ru' => 'От имени сообщества', 'en' => 'As the community'],
            'hint' => [
                'ru' => 'Выключите, чтобы запись выходила от имени владельца ключа.',
                'en' => 'Turn off to publish under the name of the key owner.',
            ],
        ],
        'wall_photos' => [
            'type' => 'bool',
            'label' => ['ru' => 'Прикреплять картинки к стене', 'en' => 'Attach pictures to the wall'],
            'hint' => [
                'ru' => 'Только для ключа пользователя-администратора. Ключ сообщества картинки к стене прикрепить не может: ВК молча их выбрасывает, и запись выходит без изображения. При выключенном поле картинки уходят в беседу. С картинками в ВК пока возможны проблемы — результат проверяйте в самом сообществе.',
                'en' => 'Only for a user key of an administrator. A community key cannot attach pictures to the wall: VK silently drops them and the post comes out without an image. While the field is off, pictures go to the chat. Pictures on VK are still unreliable — check the community itself.',
            ],
        ],
        'link_in_text' => [
            'type' => 'bool',
            'label' => ['ru' => 'Ссылка в тексте', 'en' => 'Link in the text'],
            'hint' => [
                'ru' => 'ВК не имеет кнопок, поэтому ссылка идёт отдельной строкой. Карточку с картинкой ВК из неё не строит — проверено на живой записи.',
                'en' => 'VK has no buttons, so the link goes on its own line. VK builds no picture card from it — checked on a live post.',
            ],
        ],
        'chat' => [
            'type' => 'text',
            'label' => ['ru' => 'Беседа сообщества', 'en' => 'Community chat'],
            'hint' => [
                'ru' => 'Peer ID беседы при сообществе: 2000000001 или просто 1. Пусто — постинг в беседу выключен. В беседу прикладывается и картинка: она загружается и уходит вложением.',
                'en' => 'Peer ID of the community chat: 2000000001 or just 1. Empty disables posting to the chat. A picture is attached to a chat message too: it is uploaded and sent as an attachment.',
            ],
        ],
        'replace' => [
            'type' => 'list',
            'label' => ['ru' => 'Автозамены', 'en' => 'Replacements'],
            'hint' => [
                'ru' => 'Свои для каждой сети: в календаре одно, в ВК другое. Например, должность и имя заменить на ник администратора.',
                'en' => 'Own for each network: one wording in the calendar, another in VK. For example, a role and a name replaced by an administrator handle.',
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
                        'ru' => 'Например: По вопросам участия: vk.com/maria',
                        'en' => 'For example: For participation: vk.com/maria',
                    ],
                ],
            ],
        ],
    ],

    'channel' => [
        'label' => ['ru' => 'ВКонтакте', 'en' => 'VK'],
        // ВК умеет две цели: стена для внешней аудитории и беседа сообщества
        // для самой общины. Замерено: ключ сообщества пишет в обе.
        // VK has two targets: the wall for the outside audience and the community
        // chat for the parish itself. Measured: a community key writes to both.
        'targets' => ['channel', 'chat'],
        'send' => static fn(array $message, array $settings): array => Vk::send($message, $settings),
    ],

    'tasks' => [
        // Проверка связи без публикации: название сообщества доказывает, что ключ верный.
        // A connection check without publishing: the community name proves the key is valid.
        'vk:check' => static function (callable $out): string {
            $settings = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
            $settings = is_array($settings) ? $settings : [];
            $result = Vk::check($settings);
            $out($result['detail']);
            return $result['ok'] ? 'ok' : 'failed';
        },
    ],
];
