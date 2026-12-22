<?php
/**
 * Site settings: the constants a parish may change without a programmer.
 * Настройки сайта: константы, которые приход может менять без программиста.
 *
 * The description lives in the core rather than in the panel: config.php belongs to the
 * engine, and a panel that hard-codes which constants exist would have to be edited every
 * time the engine gains one. The panel asks for the schema and draws the fields; it knows
 * no constant names of its own.
 * Описание живёт в ядре, а не в панели: config.php принадлежит движку, и панель с
 * зашитым списком констант пришлось бы править каждый раз, когда движок получает новую.
 * Панель спрашивает схему и рисует поля, своих имён констант она не знает.
 */
declare(strict_types=1);

final class SiteSettings
{
    /** Languages the interface is shipped in. Языки, на которых выпущен интерфейс. */
    private const LANGUAGES = ['ru' => ['ru' => 'Русский', 'en' => 'Russian'], 'en' => ['ru' => 'Английский', 'en' => 'English']];

    /**
     * Weekday names by the ISO number: 1 is Monday, which is what WEEK_START uses.
     * Названия дней по номеру ISO: 1 — понедельник, так и устроена WEEK_START.
     */
    private const WEEKDAYS = [
        1 => ['ru' => 'Понедельник', 'en' => 'Monday'],
        2 => ['ru' => 'Вторник', 'en' => 'Tuesday'],
        3 => ['ru' => 'Среда', 'en' => 'Wednesday'],
        4 => ['ru' => 'Четверг', 'en' => 'Thursday'],
        5 => ['ru' => 'Пятница', 'en' => 'Friday'],
        6 => ['ru' => 'Суббота', 'en' => 'Saturday'],
        7 => ['ru' => 'Воскресенье', 'en' => 'Sunday'],
    ];

    /**
     * Zones a parish is likely to sit in. A zone outside the list is added to it, so a
     * parish in Chile is not forced to pick the nearest big country.
     * Зоны, в которых приход, скорее всего, и находится. Зона вне списка добавляется в
     * него, чтобы приходу в Чили не пришлось выбирать ближайшую крупную страну.
     */
    private const TIMEZONES = [
        'Europe/Moscow' => ['ru' => 'Москва', 'en' => 'Moscow'],
        'Europe/Kaliningrad' => ['ru' => 'Калининград', 'en' => 'Kaliningrad'],
        'Europe/Minsk' => ['ru' => 'Минск', 'en' => 'Minsk'],
        'Europe/Kyiv' => ['ru' => 'Киев', 'en' => 'Kyiv'],
        'Asia/Tbilisi' => ['ru' => 'Тбилиси', 'en' => 'Tbilisi'],
        'Asia/Yerevan' => ['ru' => 'Ереван', 'en' => 'Yerevan'],
        'Asia/Almaty' => ['ru' => 'Алматы', 'en' => 'Almaty'],
        'Asia/Tashkent' => ['ru' => 'Ташкент', 'en' => 'Tashkent'],
        'Asia/Jerusalem' => ['ru' => 'Иерусалим', 'en' => 'Jerusalem'],
        'Asia/Bangkok' => ['ru' => 'Бангкок', 'en' => 'Bangkok'],
        'Europe/Berlin' => ['ru' => 'Берлин', 'en' => 'Berlin'],
        'Europe/Warsaw' => ['ru' => 'Варшава', 'en' => 'Warsaw'],
        'Europe/London' => ['ru' => 'Лондон', 'en' => 'London'],
        'Europe/Lisbon' => ['ru' => 'Лиссабон', 'en' => 'Lisbon'],
        'America/New_York' => ['ru' => 'Нью-Йорк', 'en' => 'New York'],
        'America/Chicago' => ['ru' => 'Чикаго', 'en' => 'Chicago'],
        'America/Denver' => ['ru' => 'Денвер', 'en' => 'Denver'],
        'America/Los_Angeles' => ['ru' => 'Лос-Анджелес', 'en' => 'Los Angeles'],
        'America/Sao_Paulo' => ['ru' => 'Сан-Паулу', 'en' => 'São Paulo'],
        'Asia/Tokyo' => ['ru' => 'Токио', 'en' => 'Tokyo'],
        'Australia/Sydney' => ['ru' => 'Сидней', 'en' => 'Sydney'],
        'UTC' => ['ru' => 'UTC', 'en' => 'UTC'],
    ];

    /**
     * The form as groups of fields, in the order they are shown.
     * Форма как группы полей, в порядке вывода.
     *
     * Keys are the constant names, so the panel needs no mapping table: what it renders
     * is what gets written.
     * Ключи — имена констант, поэтому панели не нужна таблица соответствий: что она
     * нарисовала, то и записано.
     *
     * @return array<string, array{label: array<string, string>, hint: array<string, string>, fields: array<string, array<string, mixed>>}>
     */
    public static function groups(): array
    {
        return [
            'main' => [
                'label' => ['ru' => 'Сайт', 'en' => 'Site'],
                'hint' => [
                    'ru' => 'Название видно в шапке, в подвале и в заголовке вкладки.',
                    'en' => 'The name appears in the header, the footer and the browser tab.',
                ],
                'fields' => [
                    'CALENDAR_NAME' => [
                        'type' => 'text',
                        'label' => ['ru' => 'Название общины', 'en' => 'Parish name'],
                        'default' => '',
                        'hint' => ['ru' => 'Например: Община церкви Святой Анны в Москве', 'en' => 'For example: St Anne’s congregation in Moscow'],
                    ],
                    'LANGUAGE' => [
                        'type' => 'select',
                        'label' => ['ru' => 'Язык сайта', 'en' => 'Site language'],
                        'options' => self::LANGUAGES,
                        'default' => 'ru',
                        'hint' => [
                            'ru' => 'Меняет подписи интерфейса, а не язык событий из календаря.',
                            'en' => 'Changes the interface labels, not the language of the calendar events.',
                        ],
                    ],
                    'TIMEZONE' => [
                        'type' => 'select',
                        'label' => ['ru' => 'Часовой пояс', 'en' => 'Time zone'],
                        'options' => self::timezoneOptions(),
                        // Умолчание именно UTC: так ведёт себя Config без строки в
                        // конфиге, и форма не должна показывать другое.
                        // The default is UTC on purpose: that is what Config does
                        // without a config line, and the form must not show otherwise.
                        'default' => 'UTC',
                        'hint' => [
                            'ru' => 'От него зависят и время событий, и день, в который они попадают.',
                            'en' => 'Event times and the day they fall on both depend on it.',
                        ],
                    ],
                    'WEEK_START' => [
                        'type' => 'select',
                        'label' => ['ru' => 'Первый день недели', 'en' => 'First day of the week'],
                        'options' => self::weekdayOptions(),
                        'default' => 1,
                        'hint' => [
                            'ru' => 'С этого дня начинаются недели в сетке календаря.',
                            'en' => 'Weeks in the calendar grid start with this day.',
                        ],
                    ],
                ],
            ],
            'appearance' => [
                'label' => ['ru' => 'Внешний вид', 'en' => 'Appearance'],
                'hint' => [
                    'ru' => 'Оформление первого экрана. Цвета и шрифты меняются в config.php и в настройках модуля «Цвета сайта».',
                    'en' => 'The first screen. Colours and fonts live in config.php and in the site colours module.',
                ],
                'fields' => [
                    'BRAND_LOGO' => [
                        'type' => 'text',
                        'label' => ['ru' => 'Логотип', 'en' => 'Logo'],
                        'default' => '',
                        'hint' => [
                            'ru' => 'Путь от корня сайта (data/logo.png) или полный адрес https://…. Пустое поле — логотипа нет.',
                            'en' => 'A path from the site root (data/logo.png) or a full https://… address. Empty means no logo.',
                        ],
                    ],
                    'BRAND_FAVICON' => [
                        'type' => 'text',
                        'label' => ['ru' => 'Значок сайта (favicon)', 'en' => 'Site icon (favicon)'],
                        'default' => '',
                        'hint' => [
                            'ru' => 'Путь или адрес файла значка. Пусто — берётся логотип, а без логотипа движок рисует значок в цвете заголовков с первой буквой названия.',
                            'en' => 'A path or address of the icon file. Empty uses the logo; with no logo the engine draws an icon in the heading colour with the first letter of the site name.',
                        ],
                    ],
                    'HERO_MIN_HEIGHT' => [
                        'type' => 'number',
                        'label' => ['ru' => 'Высота первого экрана, %', 'en' => 'First screen height, %'],
                        'default' => 100,
                        'hint' => [
                            'ru' => 'От 65 до 100: сколько высоты окна занимает первый экран. 100 — во весь экран.',
                            'en' => 'From 65 to 100: how much of the window height the first screen takes. 100 fills the screen.',
                        ],
                    ],
                ],
            ],
            'schedule' => [
                'label' => ['ru' => 'Расписание', 'en' => 'Schedule'],
                'hint' => [
                    'ru' => 'Сколько месяцев вперёд показывается сетка и что делать с пустыми.',
                    'en' => 'How many months ahead the grid shows and what to do with empty ones.',
                ],
                'fields' => [
                    'MONTHS_TO_SHOW' => [
                        'type' => 'number',
                        'label' => ['ru' => 'Месяцев вперёд', 'en' => 'Months ahead'],
                        'default' => 2,
                        'hint' => ['ru' => 'От 1 до 12. Влияет только на вид «календарь».', 'en' => 'From 1 to 12. Affects the calendar view only.'],
                    ],
                    'SHOW_EMPTY_MONTHS' => [
                        'type' => 'bool',
                        'label' => ['ru' => 'Показывать пустые месяцы', 'en' => 'Show empty months'],
                        'default' => false,
                        'hint' => [
                            'ru' => 'Выключено — месяц без событий пропускается, и афиша не выглядит закончившейся. Текущий месяц показывается всегда.',
                            'en' => 'Off — a month without events is skipped, so the schedule does not look finished. The current month is always shown.',
                        ],
                    ],
                    'CALENDAR_TITLE_WRAP' => [
                        'type' => 'bool',
                        'label' => ['ru' => 'Переносить длинные названия', 'en' => 'Wrap long titles'],
                        'default' => true,
                        'hint' => [
                            'ru' => 'Выключено — название в плашке обрезается многоточием в одну строку.',
                            'en' => 'Off — a title in a chip is cut with an ellipsis on one line.',
                        ],
                    ],
                ],
            ],
            'calendar' => [
                'label' => ['ru' => 'Источник календаря', 'en' => 'Calendar source'],
                'hint' => [
                    'ru' => 'Нужен ровно один источник: адрес или файл. Если заполнить оба, панель откажется сохранять — иначе непонятно, какой из них главнее.',
                    'en' => 'Exactly one source is needed: an address or a file. Filling both makes the panel refuse to save, otherwise it is unclear which one wins.',
                ],
                'fields' => [
                    'CALENDAR_URL' => [
                        'type' => 'text',
                        'label' => ['ru' => 'Ссылка на .ics', 'en' => '.ics address'],
                        'default' => '',
                        'hint' => [
                            'ru' => 'Публичный адрес календаря: Google, Яндекс, iCloud или свой сервер. Заканчивается на .ics или на /basic.ics.',
                            'en' => 'A public calendar address: Google, Yandex, iCloud or your own server. It ends with .ics or /basic.ics.',
                        ],
                    ],
                    'CALENDAR_FILE' => [
                        'type' => 'text',
                        'label' => ['ru' => 'Файл внутри сайта', 'en' => 'A file inside the site'],
                        'default' => '',
                        'hint' => [
                            'ru' => 'Путь от корня сайта, например data/calendar.ics. Загрузить файл можно ниже — тогда путь подставится сам.',
                            'en' => 'A path from the site root, for example data/calendar.ics. Uploading a file below fills this in automatically.',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Flattened schema of every group.
     * Плоская схема всех групп.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schema(): array
    {
        $fields = [];
        foreach (self::groups() as $group) {
            foreach ((array)$group['fields'] as $key => $field) {
                $fields[$key] = $field;
            }
        }
        return $fields;
    }

    /**
     * Values that are really in force, not the ones the form happens to offer.
     * Значения, которые действительно действуют, а не те, что предлагает форма.
     *
     * Read through Config, not through constant(): several settings have an engine
     * fallback that differs from the form default (no TIMEZONE line means UTC, while
     * the list offers Moscow first). Showing the form default would tell the owner the
     * site is in Moscow while it actually runs in UTC.
     * Читаем через Config, а не через constant(): у части настроек умолчание ядра
     * отличается от того, что первым стоит в списке (без строки TIMEZONE сайт живёт в
     * UTC, а в списке первая Москва). Показ умолчания формы сказал бы владельцу, что
     * сайт в Москве, хотя он в UTC.
     *
     * @return array<string, mixed>
     */
    public static function values(): array
    {
        $values = [];
        foreach (self::schema() as $key => $field) {
            $values[$key] = match ($key) {
                // Пустая строка, а не siteName(): иначе в конфиг попало бы английское
                // «Parish schedule» — заглушка движка, а не название прихода.
                // An empty string rather than siteName(): otherwise the engine's English
                // placeholder "Parish schedule" would be written as the parish name.
                'CALENDAR_NAME' => Config::string('CALENDAR_NAME'),
                'LANGUAGE' => Config::string('LANGUAGE', 'ru'),
                'TIMEZONE' => Config::string('TIMEZONE', 'UTC'),
                'WEEK_START' => Config::weekStart(),
                'HERO_MIN_HEIGHT' => Config::heroMinHeight(),
                'MONTHS_TO_SHOW' => Config::monthsToShow(),
                'SHOW_EMPTY_MONTHS' => Config::showEmptyMonths(),
                'CALENDAR_TITLE_WRAP' => Config::titleWrap(),
                'CALENDAR_URL' => Config::string('CALENDAR_URL'),
                'CALENDAR_FILE' => Config::string('CALENDAR_FILE'),
                default => defined($key) ? constant($key) : ($field['default'] ?? ''),
            };
        }
        return $values;
    }

    /**
     * Validate the submitted form and write it into config.php.
     * Проверяет присланную форму и записывает её в config.php.
     *
     * @param array<string, mixed> $input values as the form sent them
     * @return array{ok: bool, detail: string}
     */
    public static function save(array $input): array
    {
        $values = self::collect($input);
        if ($values['ok'] !== true) {
            return ['ok' => false, 'detail' => (string)$values['detail']];
        }

        /** @var array<string, string|int|bool> $patch */
        $patch = $values['values'];

        // Пишутся все объявленные константы, а не только отличающиеся от умолчания:
        // «умолчание ядра» и «умолчание формы» не обязаны совпадать (часовой пояс без
        // строки в конфиге — UTC, а в форме первым стоит Москва), и попытка убрать
        // «лишнюю» строку молча переключила бы сайт на другое значение.
        // Every declared constant is written, not only the ones differing from a default:
        // the engine default and the form default need not match (without a config line
        // the zone is UTC, while the form offers Moscow first), and dropping the
        // "redundant" line would silently switch the site to another value.
        $result = ConfigFile::patch($patch);
        if ($result['ok'] !== true) {
            return ['ok' => false, 'detail' => self::writeError($result['error'])];
        }

        // Календарь перечитывается сразу: иначе загруженный файл не подхватился бы
        // до истечения срока кеша, и владелец решил бы, что загрузка не сработала.
        // The calendar is re-read at once: otherwise an uploaded file would not be
        // picked up before the cache expires, and the owner would think the upload
        // failed.
        self::flushRuntime();

        return [
            'ok' => true,
            'detail' => $result['changed'] === []
                ? Lang::t('admin.site.nothing')
                : Lang::t('admin.site.changed', ['list' => implode(', ', $result['changed'])]),
        ];
    }

    /**
     * Human text for a write failure, in the panel's language.
     * Человеческий текст ошибки записи на языке панели.
     */
    private static function writeError(string $code): string
    {
        $key = 'admin.site.err.' . ($code !== '' ? $code : 'unknown');
        $text = Lang::t($key);
        // Неизвестный код не должен показывать владельцу "admin.site.err.x".
        // An unknown code must not show the owner "admin.site.err.x".
        return $text === $key ? Lang::t('admin.site.err.unknown') : $text;
    }

    /**
     * Store an uploaded .ics and point the site at it.
     * Сохраняет загруженный .ics и переключает сайт на него.
     *
     * @param array<string, mixed>|null $file one entry of $_FILES
     * @return array{ok: bool, detail: string}
     */
    public static function storeCalendar(?array $file): array
    {
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'detail' => Lang::t('admin.cal.nofile')];
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'detail' => Lang::t('admin.cal.nofile')];
        }
        // Размер проверяется до чтения: приход шлёт выгрузку из календаря, а не
        // гигабайт; всё, что больше пяти мегабайт, — точно не .ics.
        // The size is checked before reading: a parish sends a calendar export, not a
        // gigabyte, and anything over five megabytes is certainly not an .ics.
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            return ['ok' => false, 'detail' => Lang::t('admin.cal.size')];
        }
        $data = (string)@file_get_contents($tmp);
        // Проверка содержимого, а не расширения: расширение задаёт браузер, а
        // BEGIN:VCALENDAR — сам файл. Без этой проверки в папку данных попал бы
        // любой текст, переименованный в .ics.
        // The content is checked, not the extension: the browser supplies the extension,
        // BEGIN:VCALENDAR comes from the file itself. Without it any text renamed to .ics
        // would land in the data folder.
        if (!str_contains($data, 'BEGIN:VCALENDAR')) {
            return ['ok' => false, 'detail' => Lang::t('admin.cal.notics')];
        }

        $dir = Config::path('data');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'detail' => Lang::t('admin.cal.nowrite')];
        }
        $target = $dir . '/calendar.ics';
        if (@file_put_contents($target, $data, LOCK_EX) === false) {
            return ['ok' => false, 'detail' => Lang::t('admin.cal.nowrite')];
        }

        // Один источник за раз: адрес очищается, иначе он остался бы в конфиге и
        // вводил в заблуждение — файл-то главнее.
        // One source at a time: the address is cleared, otherwise it would stay in the
        // config and mislead — the file wins anyway.
        $result = ConfigFile::patch([
            'CALENDAR_FILE' => 'data/calendar.ics',
            'CALENDAR_URL' => '',
        ]);
        if ($result['ok'] !== true) {
            return ['ok' => false, 'detail' => self::writeError($result['error'])];
        }
        self::flushRuntime();

        $events = self::countEvents($data);
        return [
            'ok' => true,
            'detail' => Lang::t('admin.cal.stored', ['n' => $events, 'size' => self::human($size)]),
        ];
    }

    /**
     * Drop every cached artefact that depends on the calendar or on the site settings.
     * Убирает всё закешированное, что зависит от календаря или настроек сайта.
     *
     * The page cache does notice a new config.php by its time stamp, but the fragment
     * cache and the downloaded feed do not, so they are removed here.
     * Кеш страниц замечает новый config.php по времени правки, а кеш фрагментов и
     * скачанный поток — нет, поэтому они удаляются здесь.
     */
    private static function flushRuntime(): void
    {
        $root = Config::path('cache');
        (new PageCache($root))->flush();
        (new Cache($root))->flush();
        foreach (['calendar.ics', 'calendar.checked'] as $name) {
            $file = $root . '/' . $name;
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Validate one submitted value against its field.
     * Проверяет одно присланное значение по его полю.
     *
     * @param array<string, mixed> $field
     * @return array{ok: bool, value?: string|int|bool, detail?: string}
     */
    private static function check(string $key, array $field, mixed $submitted): array
    {
        $type = (string)($field['type'] ?? 'text');

        if ($type === 'bool') {
            return ['ok' => true, 'value' => !empty($submitted)];
        }
        $value = is_scalar($submitted) ? trim((string)$submitted) : '';

        if ($type === 'number') {
            if (preg_match('~^\d{1,3}$~', $value) !== 1) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.number', ['field' => self::label($field)])];
            }
            $number = (int)$value;
            if ($key === 'MONTHS_TO_SHOW' && ($number < 1 || $number > 12)) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.range', ['field' => self::label($field), 'min' => '1', 'max' => '12'])];
            }
            if ($key === 'HERO_MIN_HEIGHT' && ($number < 65 || $number > 100)) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.range', ['field' => self::label($field), 'min' => '65', 'max' => '100'])];
            }
            return ['ok' => true, 'value' => $number];
        }
        if ($type === 'select') {
            $options = array_map('strval', array_keys((array)($field['options'] ?? [])));
            if (!in_array($value, $options, true)) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.option', ['field' => self::label($field)])];
            }
            return ['ok' => true, 'value' => $key === 'WEEK_START' ? (int)$value : $value];
        }
        if ($key === 'CALENDAR_NAME') {
            if ($value === '' || mb_strlen($value) > 120) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.name')];
            }
            return ['ok' => true, 'value' => $value];
        }
        if ($key === 'CALENDAR_URL') {
            if ($value !== '' && (filter_var($value, FILTER_VALIDATE_URL) === false || preg_match('~^https?://~i', $value) !== 1)) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.url')];
            }
            return ['ok' => true, 'value' => $value];
        }
        if ($key === 'CALENDAR_FILE') {
            if ($value === '') {
                return ['ok' => true, 'value' => ''];
            }
            if (str_contains($value, '..') || preg_match('~^[a-z]+:~i', $value) === 1) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.path')];
            }
            $full = str_starts_with($value, '/') ? $value : BASE_PATH . '/' . ltrim($value, '/');
            if (!is_file($full)) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.nofile', ['path' => $value])];
            }
            return ['ok' => true, 'value' => ltrim($value, '/')];
        }
        if ($key === 'BRAND_LOGO' || $key === 'BRAND_FAVICON') {
            if ($value === '') {
                return ['ok' => true, 'value' => ''];
            }
            if (preg_match('~^https?://~i', $value) === 1) {
                if (filter_var($value, FILTER_VALIDATE_URL) === false) {
                    return ['ok' => false, 'detail' => Lang::t('admin.err.url')];
                }
                return ['ok' => true, 'value' => $value];
            }
            $path = ltrim($value, '/');
            if (str_contains($path, '..') || preg_match('~^[a-z]+:~i', $path) === 1
                || preg_match('~^(cache|logs)/~', $path) === 1) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.path')];
            }
            if (!is_file(BASE_PATH . '/' . $path)) {
                return ['ok' => false, 'detail' => Lang::t('admin.err.nofile', ['path' => $value])];
            }
            return ['ok' => true, 'value' => $path];
        }
        return ['ok' => true, 'value' => $value];
    }

    /**
     * Whole form: every value checked, and the two calendar sources kept apart.
     * Вся форма: каждое значение проверено, а два источника календаря разведены.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, values?: array<string, string|int|bool>, detail?: string}
     */
    private static function collect(array $input): array
    {
        $values = [];
        foreach (self::schema() as $key => $field) {
            $checked = self::check($key, $field, $input[$key] ?? null);
            if ($checked['ok'] !== true) {
                return ['ok' => false, 'detail' => (string)$checked['detail']];
            }
            $values[$key] = $checked['value'];
        }

        if ($values['CALENDAR_URL'] !== '' && $values['CALENDAR_FILE'] !== '') {
            return ['ok' => false, 'detail' => Lang::t('admin.err.twosources')];
        }
        if ($values['CALENDAR_URL'] === '' && $values['CALENDAR_FILE'] === '') {
            return ['ok' => false, 'detail' => Lang::t('admin.err.nosource')];
        }
        return ['ok' => true, 'values' => $values];
    }

    /**
     * Human label of a field, in the current language.
     * Подпись поля на текущем языке.
     *
     * @param array<string, mixed> $field
     */
    private static function label(array $field): string
    {
        $label = $field['label'] ?? '';
        if (is_array($label)) {
            return (string)Lang::pick($label);
        }
        return (string)$label;
    }

    /**
     * Zones of the list plus the one the site actually uses.
     * Зоны из списка плюс та, что реально стоит на сайте.
     *
     * @return array<string, array<string, string>>
     */
    private static function timezoneOptions(): array
    {
        $options = self::TIMEZONES;
        $current = Config::string('TIMEZONE', 'Europe/Moscow');
        if ($current !== '' && !isset($options[$current])) {
            $options[$current] = ['ru' => $current, 'en' => $current];
        }
        return $options;
    }

    /**
     * Weekday options, 1 to 7.
     * Дни недели, от 1 до 7.
     *
     * @return array<int, array<string, string>>
     */
    private static function weekdayOptions(): array
    {
        return self::WEEKDAYS;
    }

    /**
     * How many events an .ics holds: worth showing after a replacement.
     * Сколько событий в .ics: стоит показать после замены.
     */
    private static function countEvents(string $ics): int
    {
        return max(0, substr_count($ics, 'BEGIN:VEVENT'));
    }

    /**
     * Bytes as a short human string.
     * Байты короткой человеческой строкой.
     */
    private static function human(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' МБ';
        }
        return max(1, (int)round($bytes / 1024)) . ' КБ';
    }
}
