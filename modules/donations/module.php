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
    'version' => '1.4.0',
    'name' => ['ru' => 'Пожертвования', 'en' => 'Donations'],
    // Настройки лежат рядом с модулем и не попадают в репозиторий.
    // Settings live next to the module and are not committed.
    'settings_file' => 'config.php',
    'needs' => [],
    // Донаты меняются редко, а календарь их не касается: пять минут — разумный срок.
    // Donation details change rarely and the feed does not affect them: five minutes is sane.
    'ttl' => 300,

    /*
     * Готовые посты для панели постинга. Модуль объявляет их сам, поэтому модуль
     * постинга не знает его имени: удалили эту папку — вид поста исчез из панели.
     * Ready-made posts for the posting panel. A module declares them itself, so the
     * posting module does not know its name: remove this folder and the post kind
     * disappears from the panel.
     *
     * Замыкание получает контекст этого модуля, то есть свои же настройки: чужие
     * данные оно не читает.
     * The closure gets this module's context, that is its own settings: it reads no
     * foreign data.
     */
    'posts' => [
        'donations' => [
            'label' => ['ru' => 'Сбор на нужды', 'en' => 'Needs appeal'],
            'vars' => static function (array $ctx): ?array {
                $settings = (array)($ctx['settings'] ?? []);
                $needs = array_values(array_filter((array)($settings['needs'] ?? []), 'is_array'));
                $ways = array_values(array_filter((array)($settings['ways'] ?? []), 'is_array'));

                $lines = [];
                foreach ($needs as $need) {
                    $title = trim((string)($need['title'] ?? ''));
                    if ($title === '') {
                        continue;
                    }
                    $amount = trim((string)($need['amount'] ?? ''));
                    $lines[] = '• ' . $title . ($amount !== '' ? ' — ' . $amount : '');
                    $note = trim((string)($need['note'] ?? ''));
                    if ($note !== '') {
                        $lines[] = '  ' . $note;
                    }
                }

                // Способы оплаты попадают в пост только ссылками: реквизиты в
                // социальной сети читают с телефона, и копировать оттуда двадцать
                // цифр счёта никто не станет.
                // Payment ways reach the post as links only: bank details are read
                // from a phone in a social network, and nobody copies twenty digits
                // of an account from there.
                $links = [];
                foreach ($ways as $way) {
                    $value = trim((string)($way['value'] ?? ''));
                    if (preg_match('~^https?://~i', $value) !== 1) {
                        continue;
                    }
                    $kind = $way['kind'] ?? '';
                    $kind = is_array($kind) ? Lang::pick($kind) : trim((string)$kind);
                    $links[] = '• ' . ($kind !== '' ? $kind . ': ' : '') . $value;
                }
                if ($links !== []) {
                    $lines[] = '';
                    $lines[] = Lang::t('donations.postWays');
                    $lines = array_merge($lines, $links);
                }

                if ($lines === []) {
                    return null;
                }

                // Адрес страницы пожертвований: SITE_URL знает домен и подпапку, а
                // корень сайта — путь внутри неё. Если SITE_URL уже содержит этот
                // путь, второй раз он не добавляется.
                // The donations page address: SITE_URL knows the domain and a
                // subfolder, the site root knows the path inside it. When SITE_URL
                // already ends with that path it is not added twice.
                $base = rtrim(trim(Config::string('SITE_URL')), '/');
                // SITE_URL может быть пустым — тогда схема и хост берутся из
                // запроса. Кнопка без адреса хуже отсутствующей кнопки: пост
                // остался бы без ссылки на сбор.
                // SITE_URL may be empty — then the scheme and host come from the
                // request. A button without an address is worse than no button: the
                // post would end up without a link to the fundraiser.
                if ($base === '') {
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = (string)preg_replace('~[^A-Za-z0-9.\-:\[\]]~', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
                    $base = $host !== '' ? $scheme . '://' . $host : '';
                }
                $root = rtrim(Request::root(), '/');
                if ($root !== '' && str_ends_with($base, $root)) {
                    $base = substr($base, 0, -strlen($root));
                }
                $url = $base . $root . '/?p=donations';

                return [
                    'title' => Lang::t('donations.postTitle'),
                    'body' => implode("\n", $lines),
                    'url' => $url,
                    'url_label' => Lang::t('donations.postButton'),
                    'image' => trim((string)($settings['post_image'] ?? '')),
                ];
            },
        ],
    ],

    /*
     * Схема настроек: по ней install.php и будущая админка рисуют поля сами, без кода
     * под каждый модуль. Типы: text, url, number, bool, select, textarea, list.
     * A settings schema: install.php and the future admin panel render the fields from
     * it, without per-module code. Types: text, url, number, bool, select, textarea, list.
     */
    'settings' => [
        'ways' => [
            'type' => 'list',
            'label' => ['ru' => 'Способы пожертвования', 'en' => 'Ways to donate'],
            'hint' => [
                'ru' => 'Пустой список выключает модуль: ни блока, ни страницы, ни стилей.',
                'en' => 'An empty list switches the module off: no block, no page, no styles.',
            ],
            'item' => [
                'kind' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Подпись', 'en' => 'Caption'],
                    'hint' => ['ru' => 'Например: СБП по ссылке, Банковские реквизиты', 'en' => 'For example: payment link, bank details'],
                ],
                'value' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Ссылка или реквизиты одной строкой', 'en' => 'Link or details on one line'],
                    'hint' => ['ru' => 'Ссылка http/https станет кнопкой, остальное — кодом', 'en' => 'An http/https link becomes a link, the rest is shown as code'],
                ],
                'qr' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Путь к картинке QR', 'en' => 'QR image path'],
                    'hint' => ['ru' => 'Готовый файл внутри папки модуля, например modules/donations/qr.png', 'en' => 'A ready file inside the module folder'],
                ],
                'note' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Пояснение', 'en' => 'Note'],
                ],
                'fields' => [
                    'type' => 'list',
                    'label' => ['ru' => 'Реквизиты по полям', 'en' => 'Details field by field'],
                    'hint' => ['ru' => 'Необязательно: если заполнено, выводится таблицей «подпись — значение»', 'en' => 'Optional: when filled, shown as a label - value table'],
                    'item' => [
                        'key' => [
                            'type' => 'select',
                            'label' => ['ru' => 'Поле', 'en' => 'Field'],
                            // Пустой вариант обязателен: без него новая строка
                            // приходит с уже выбранным «Получателем» и не считается
                            // пустой, поэтому мусорные строки копились при каждом
                            // сохранении.
                            // The empty option is required: without it a new row arrives
                            // with "Recipient" already selected and is never treated as
                            // empty, so junk rows piled up on every save.
                            'options' => [
                                '' => ['ru' => '— не выбрано —', 'en' => '— not chosen —'],
                                'recipient' => ['ru' => 'Получатель', 'en' => 'Recipient'],
                                'account' => ['ru' => 'Расчётный счёт', 'en' => 'Account'],
                                'corr_account' => ['ru' => 'Корреспондентский счёт', 'en' => 'Correspondent account'],
                                'bik' => ['ru' => 'БИК', 'en' => 'BIC'],
                                'bank' => ['ru' => 'Банк', 'en' => 'Bank'],
                                'inn' => ['ru' => 'ИНН', 'en' => 'Tax ID'],
                                'kpp' => ['ru' => 'КПП', 'en' => 'Tax registration code'],
                                'purpose' => ['ru' => 'Назначение платежа', 'en' => 'Payment purpose'],
                                'iban' => ['ru' => 'IBAN', 'en' => 'IBAN'],
                                'swift' => ['ru' => 'SWIFT', 'en' => 'SWIFT'],
                                'phone' => ['ru' => 'Телефон', 'en' => 'Phone'],
                            ],
                        ],
                        // Своё название нужно для того, чего нет в списке: номер
                        // счёта в банке другой страны, номер карты, код получателя.
                        // An own label covers what the list does not: an account
                        // number of a foreign bank, a card number, a payee code.
                        'title' => [
                            'type' => 'text',
                            'label' => ['ru' => 'Своё название (необязательно)', 'en' => 'Own label (optional)'],
                            'hint' => [
                                'ru' => 'Если заполнено, выводится вместо названия из списка слева.',
                                'en' => 'When filled, it replaces the name chosen on the left.',
                            ],
                        ],
                        'value' => [
                            'type' => 'text',
                            'label' => ['ru' => 'Значение', 'en' => 'Value'],
                        ],
                    ],
                ],
            ],
        ],

        // Нужды общины: «на что собираем». Публикуются отдельным блоком на странице
        // пожертвований, потому что человек жертвует охотнее, когда видит цель.
        // Parish needs: "what we are raising for". They appear as a separate block on
        // the donations page, because a person gives more readily when the goal is
        // visible.
        'needs' => [
            'type' => 'list',
            'label' => ['ru' => 'Нужды общины', 'en' => 'Parish needs'],
            'hint' => [
                'ru' => 'Пустой список — блока нет. Это не способы оплаты, а цели: ремонт, отопление, помощь.',
                'en' => 'An empty list hides the block. These are goals, not payment ways: repairs, heating, aid.',
            ],
            'item' => [
                'title' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Название', 'en' => 'Title'],
                ],
                'amount' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Сумма', 'en' => 'Amount'],
                    'hint' => [
                        'ru' => 'Свободный текст: «120 000 ₽», «собрано 40 из 100 тыс.». Можно оставить пустым.',
                        'en' => 'Free text: "120 000 ₽", "40 of 100k raised". May stay empty.',
                    ],
                ],
                'note' => [
                    'type' => 'textarea',
                    'label' => ['ru' => 'Пояснение', 'en' => 'Note'],
                    'hint' => [
                        'ru' => 'Пара предложений: зачем и на какой срок.',
                        'en' => 'A couple of sentences: why and by when.',
                    ],
                ],
                'url' => [
                    'type' => 'text',
                    'label' => ['ru' => 'Ссылка', 'en' => 'Link'],
                    'hint' => [
                        'ru' => 'Необязательно: страница сбора или пост о нём. Только http или https.',
                        'en' => 'Optional: a fundraising page or a post about it. Only http or https.',
                    ],
                ],
            ],
        ],
        // Афиша, которая идёт с постом о сборе. Пусто — пост уходит без картинки,
        // и это нормально: текст со ссылкой тоже работает.
        // The poster that goes with the appeal post. Empty means the post goes
        // without a picture, which is fine: a text with a link works too.
        'post_image' => [
            'type' => 'text',
            'label' => ['ru' => 'Афиша для поста о сборе', 'en' => 'Poster for the appeal post'],
            'hint' => [
                'ru' => 'Путь к файлу внутри сайта (например data/img-posts/sbor.jpg) или адрес http(s). Пусто — без картинки.',
                'en' => 'A file path inside the site (for example data/img-posts/sbor.jpg) or an http(s) address. Empty means no picture.',
            ],
        ],
    ],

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
            return '<link rel="stylesheet" href="' . h(Request::url('modules/' . $id . '/style.css'))
                . '?v=' . (int)@filemtime($file) . '">';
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
                $needs = $ctx['settings']['needs'] ?? [];
                return View::module((string)$ctx['module'], 'donations', [
                    'ways' => is_array($ways) ? $ways : [],
                    // Нужды показываются только на полной странице: в блоке под
                    // расписанием они отвлекали бы от времени и места встречи.
                    // Needs appear on the full page only: inside the block under the
                    // schedule they would distract from the time and the place.
                    'needs' => is_array($needs) ? $needs : [],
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
