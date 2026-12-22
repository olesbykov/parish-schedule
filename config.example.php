<?php
/**
 * Site configuration. Copy this file to config.php and edit the values.
 * Конфигурация сайта. Скопируйте файл в config.php и поправьте значения.
 *
 * install.php does the copying and asks these questions in a browser; editing by hand is
 * the same thing, only shorter.
 * install.php делает копию сам и задаёт эти вопросы в браузере; правка руками — то же
 * самое, только короче.
 *
 * Every constant is optional: the engine has a fallback for each (see core/Config.php).
 * The two you must set are CALENDAR_NAME and the calendar source.
 * Все константы необязательны: у каждой в движке есть значение по умолчанию
 * (см. core/Config.php). Обязательно задать две — CALENDAR_NAME и источник календаря.
 */
declare(strict_types=1);

/* ------------------------------------------------------------------ *
 * 1. Who the site is about
 * ------------------------------------------------------------------ */

// Название общины: шапка, подвал, заголовок страницы, страница 404.
// The community name: header, footer, page title, 404 page.
const CALENDAR_NAME = 'Расписание общины';

// Язык интерфейса: 'ru' или 'en'. Список языков — в lang/.
// Interface language: 'ru' or 'en'. The languages live in lang/.
const LANGUAGE = 'ru';

// Часовой пояс, в который приводятся все даты из календаря.
// Примеры: Europe/Moscow, Europe/Berlin, Asia/Jerusalem, America/New_York.
// The time zone every feed date is converted to.
// Examples: Europe/Moscow, Europe/Berlin, Asia/Jerusalem, America/New_York.
const TIMEZONE = 'Europe/Moscow';

/* ------------------------------------------------------------------ *
 * 2. Where the events come from
 * ------------------------------------------------------------------ */

// Публичный адрес календаря в формате iCal (.ics).
// Public iCalendar (.ics) address of the calendar.
const CALENDAR_URL = 'https://calendar.google.com/calendar/ical/YOUR_CALENDAR_ID/public/basic.ics';

// Локальный файл .ics: если путь задан, сеть не используется и CALENDAR_URL игнорируется.
// Путь можно писать от корня проекта: 'data/calendar.ics'.
// A local .ics file: when set, no network is used and CALENDAR_URL is ignored.
// A path may start at the project root: 'data/calendar.ics'.
const CALENDAR_FILE = '';

/* ------------------------------------------------------------------ *
 * 3. How much is shown
 * ------------------------------------------------------------------ */

// Сколько секунд скачанный .ics считается свежим, прежде чем сайт пойдёт за ним снова.
// How many seconds a downloaded .ics stays fresh before the site asks for it again.
const CACHE_LIFETIME = 300;

// Сколько секунд ждём ответа источника, прежде чем показать прошлую копию.
// How long to wait for the source before showing the previous copy.
const FETCH_TIMEOUT = 10;

// Сколько секунд готовая страница лежит на диске и отдаётся без сборки.
// Приходу с двумя десятками событий это не нужно, а приходу с четырьмя сотнями
// событий в месяц — разница между 150 мс и 2 мс на каждый просмотр.
// Сброс — автоматический: изменившийся календарь, конфиг или шаблон дают другой
// ключ кеша, и страница собирается заново сразу, не дожидаясь этих секунд.
// Этот срок нужен только для того, чего ключ не видит, — текущего времени:
// главный блок и отметка «сегодня» в сетке зависят от часов.
// 0 выключает кеш страниц: сайт работает как раньше, просто дороже для сервера.
// How many seconds a finished page stays on disk and is served without being built.
// A parish with twenty events does not need it; a parish with four hundred events
// a month gains the difference between 150 ms and 2 ms on every view.
// Invalidation is automatic: a changed feed, config or template produces a different
// cache key and the page is rebuilt at once, without waiting for these seconds.
// The lifetime covers only what the key cannot see — the current time: the featured
// block and the "today" mark on the grid depend on the clock.
// 0 turns the page cache off: the site works as before, only more expensive for the server.
const PAGE_CACHE_TTL = 900;

// Насколько далеко в прошлое ещё показываем события: идущее сейчас не должно исчезать.
// How far into the past events are still shown: an ongoing one must not vanish.
const RECENT_HOURS = 2;

// Насколько глубоко страница события ищет своё событие: ссылка из публикации в
// соцсети должна открываться и через несколько дней после него.
// How deep an event page looks for its event: a link from a social post must
// open a few days after it too.
const EVENT_LOOKBACK_DAYS = 14;

// Сколько месяцев рисует сетка календаря.
// How many months the calendar grid draws.
const MONTHS_TO_SHOW = 2;

// Показывать месяцы без событий (текущий месяц виден всегда).
// Show months without events (the current month is always visible).
const SHOW_EMPTY_MONTHS = false;

// Первый день недели в сетке: 1 — понедельник, 7 — воскресенье.
// The first day of the week in the grid: 1 is Monday, 7 is Sunday.
const WEEK_START = 1;

// Длинное название в плашке: true — переносить, false — обрезать многоточием.
// A long chip title: true wraps it, false cuts it with an ellipsis.
const CALENDAR_TITLE_WRAP = true;

// Сколько символов описания попадает в подсказку.
// How many description characters fit into the tooltip.
const TOOLTIP_DESCRIPTION_LIMIT = 300;

/* ------------------------------------------------------------------ *
 * 4. What counts as important
 * ------------------------------------------------------------------ */

/*
 * Категории событий — одна карта на две задачи: фильтры на странице и выбор главного
 * события на первом экране.
 * Event categories — one map for two jobs: the page filters and the featured event on the
 * first screen.
 *
 * id       — попадает в адрес (?type[]=service), менять не стоит | goes into the URL, do not rename
 * keywords — фрагменты названия в нижнем регистре | lowercase title fragments
 * weight   — чем выше, тем важнее событие | the higher, the more important
 * labels   — подпись для каждого языка | a label per language
 *
 * Событие попадает в категорию с наибольшим весом среди совпавших слов, поэтому порядок
 * записей не важен.
 * An event lands in the category with the highest weight among the matched words, so the
 * order of the entries does not matter.
 */
const EVENT_CATEGORIES = [
    'service' => [
        'keywords' => ['богослуж', 'служба', 'литург'],
        'weight' => 100,
        'labels' => ['ru' => 'Богослужения', 'en' => 'Services'],
    ],
    'study' => [
        'keywords' => ['охв', 'основы', 'оглаш'],
        'weight' => 90,
        'labels' => ['ru' => 'Оглашение', 'en' => 'Catechumens'],
    ],
    'bible' => [
        'keywords' => ['библейск', 'групп'],
        'weight' => 60,
        'labels' => ['ru' => 'Библейские беседы', 'en' => 'Bible study'],
    ],
    'youth' => [
        'keywords' => ['молодёж', 'молодеж'],
        'weight' => 50,
        'labels' => ['ru' => 'Молодёжь', 'en' => 'Youth'],
    ],
    'confession' => [
        'keywords' => ['исповед'],
        'weight' => 10,
        'labels' => ['ru' => 'Исповедь', 'en' => 'Confession'],
    ],
    // Категория для всего, что не совпало ни с одним словом выше.
    // The category for anything that matched no keyword above.
    'other' => [
        'keywords' => [],
        'weight' => 20,
        'labels' => ['ru' => 'Другое', 'en' => 'Other'],
    ],
];

// Категория по умолчанию для событий без совпадений.
// The default category for events without a match.
const FALLBACK_CATEGORY = 'other';

// Ниже этого веса событие не выбирается главным на первый экран.
// Below this weight an event is never chosen as the featured one.
const FEATURED_MIN_PRIORITY = 40;

/* ------------------------------------------------------------------ *
 * 5. Appearance
 * ------------------------------------------------------------------ */

// Шапка: 'text' — название словами, 'logo' — только картинка из BRAND_LOGO,
// 'both' — картинка и название рядом.
// Если в режиме 'logo' файл не найден, показывается название: пустой шапки не бывает.
// Header: 'text' prints the name, 'logo' shows the image from BRAND_LOGO only,
// 'both' puts the image and the name side by side.
// When 'logo' points at a missing file the name is shown instead: the header is never empty.
const BRAND_MODE = 'text';

// Логотип: путь от корня сайта (можно с ведущим слешем) или полный адрес https://…
// Пропорции сохраняются автоматически, картинка вписывается в высоту шапки.
// Файл из установщика лежит в data/ — эту папку не надо закрывать от веба.
// Папки cache/ и logs/ закрыты правилами .htaccess: картинка оттуда не загрузится.
// Logo: a path from the site root (a leading slash is fine) or a full https://… address.
// Proportions are preserved automatically and the image fits the header height.
// A file uploaded by the installer lives in data/, which must stay open to the web.
// The cache/ and logs/ folders are closed by .htaccess, so an image there never loads.
const BRAND_LOGO = '';

// Значок сайта (favicon): путь от корня сайта или полный адрес https://…
// Если не задан, берётся BRAND_LOGO; если нет и логотипа — движок рисует
// квадратный SVG со скруглёнными углами в цвете заголовков с первой буквой
// названия. Готовые файлы в FAVICON_DIR важнее этой настройки.
// The site icon (favicon): a path from the site root or a full https://… address.
// When empty, BRAND_LOGO is used instead; with no logo either the engine draws a
// rounded square SVG in the heading colour with the first letter of the site name.
// Ready files in FAVICON_DIR take precedence over this setting.
const BRAND_FAVICON = '';

// Показывать меню ещё и в подвале.
// Show the menu in the footer as well.
const MENU_IN_FOOTER = true;

// Меню в шапке на странице 404. По умолчанию выключено: на ошибке меню
// отвлекает от единственного нужного действия — вернуться к расписанию.
// The header menu on the 404 page. Off by default: on an error page the menu
// distracts from the only action that matters — going back to the schedule.
const NOTFOUND_SHOW_MENU = false;

// Подвал со строкой копирайта на странице 404.
// The footer with the copyright line on the 404 page.
const NOTFOUND_SHOW_COPYRIGHT = false;

// ---------------------------------------------------------------------------
// Контакты · Contacts
// ---------------------------------------------------------------------------
// Всё необязательное: незаданное просто не выводится. Контакты попадают в
// подвал, а адрес, карта и телефон — ещё и на страницу события: именно их ищет
// читатель, открыв анонс.
// Everything is optional: what is not set is simply not printed. Contacts go to
// the footer; the address, the map and the phone also appear on the event page —
// that is what a reader looks for after opening an announcement.

// Адрес словами, как его вводят в карту.
// The address as one would type it into a map.
const CONTACT_ADDRESS = '';

// Телефон в привычном виде: +7 (999) 123-45-67. Буквы и скобки в ссылку tel:
// не попадут — ссылка собирается из одних цифр.
// The phone as people write it: +7 (999) 123-45-67. Letters and brackets never
// reach the tel: link — it is built from digits only.
const CONTACT_PHONE = '';

const CONTACT_EMAIL = '';

// Готовый адрес карты для вставки во фрейм. Только https: адрес http или
// javascript отклоняется. Пустая строка — карты не будет.
// A ready map address to embed as a frame. https only: an http or javascript
// address is rejected. An empty string means no map.
//
// Примеры · Examples:
//   https://yandex.ru/map-widget/v1/?text=Москва%2C%20улица%20Наличная%2C%201
//   https://www.google.com/maps?q=Москва,+улица+Наличная,+1&output=embed
const MAP_EMBED_URL = '';

// Ссылка «открыть на карте» для адреса в подвале и на странице события. Пусто —
// строится сама из CONTACT_ADDRESS: обычный поиск по адресу, без ключа и без
// чужого скрипта.
// The "open on the map" link for the address in the footer and on the event
// page. Empty — it is built from CONTACT_ADDRESS: a plain search by address, no
// key and no third-party script.
const MAP_LINK_URL = '';

// Соцсети прихода: подпись и адрес. Порядок — как в списке. Подпись можно не
// указывать, тогда выводится адрес. Всё, что не http(s), отбрасывается.
// Social links of the parish: a label and an address. The order is kept. The
// label may be omitted, then the address is shown. Anything but http(s) is
// dropped.
const SOCIAL_LINKS = [
    // ['label' => 'Telegram', 'url' => 'https://t.me/annenkirche_moscow'],
    // ['label' => 'ВКонтакте', 'url' => 'https://vk.com/annenkirche_moscow'],
    // ['label' => 'YouTube', 'url' => 'https://www.youtube.com/@annenkirche'],
];

// Адрес таблицы стилей с веб-шрифтами. Пустая строка — работать на системных.
// URL of the web fonts stylesheet. An empty string keeps the system fonts.
//
// Это не украшение: тема набрана узким Roboto Condensed, и без него браузер
// подставляет системный шрифт шире на четверть. Подписи времени перестают
// влезать в отведённую ширину и ломаются на лишнюю строку.
// This is not decoration: the theme is set in the narrow Roboto Condensed, and
// without it the browser substitutes a system font about a quarter wider. Time
// captions stop fitting their width and break into an extra line.
//
// Свой адрес нужен приходу, который держит шрифты у себя (приватность, скорость,
// недоступность внешнего CDN): положите файлы в тему и укажите путь к вашему CSS.
// A parish keeping the fonts locally (privacy, speed, an unreachable CDN) sets
// its own address: put the files into the theme and point this at your CSS.
const FONTS_URL = 'https://fonts.googleapis.com/css2?family=Ubuntu+Sans:wght@100..800&family=Roboto+Condensed:wght@300..700&display=swap';

/*
 * Папка со значками сайта (favicon). Необязательна: нет папки — нет тегов.
 * The folder with the site icons (favicon). Optional: no folder means no tags.
 *
 * Имена файлов фиксированы, размер в имени — обещание браузеру, а не требование:
 * файл другого размера тоже покажется, браузер его масштабирует. Тег выводится
 * только для тех файлов, которые реально лежат в папке.
 * The file names are fixed; the size in a name is a promise to the browser rather than
 * a requirement: a file of another size still shows, the browser scales it. A tag is
 * printed only for the files that really exist in the folder.
 *
 *   favicon.ico             — старые браузеры, вкладка | old browsers, the tab
 *   favicon-96x96.png       — вкладка, закладки | tab, bookmarks
 *   favicon-256x256.png     — экран «Домой», ярлыки | home screen, shortcuts
 *   apple-touch-icon.png    — 180×180, iOS «на экран Домой» | iOS add to home screen
 *
 * Папка должна быть открыта вебу: data/ подходит, cache/ и logs/ закрыты.
 * The folder must stay open to the web: data/ is fine, cache/ and logs/ are closed.
 */
const FAVICON_DIR = 'data/favicon';

/*
 * Цвета сайта. Меняются здесь, файл темы править не нужно.
 * The colours of the site. Changed here; the theme file stays untouched.
 *
 * Задавайте только те ключи, которые отличаются от оформления по умолчанию: не
 * указанный цвет берёт значение из theme/style.css, поэтому пустой массив повторяет
 * исходный вид один в один.
 * Set only the keys that differ from the default look: an omitted colour takes its value
 * from theme/style.css, so an empty array reproduces the original appearance exactly.
 *
 * Формат — hex (#rrggbb или #rgb). Оттенки для плашек, наведения и разделителей
 * вычисляются из primary и secondary автоматически, а цвет текста поверх primary
 * подбирается по контрасту. Именованный цвет или rgba() тоже примется, но тогда
 * производные оттенки останутся исходными — задайте их сами, если нужно.
 * The format is hex (#rrggbb or #rgb). The shades used by chips, hover states and
 * dividers are computed from primary and secondary, and the text colour on top of primary
 * follows the contrast. A named colour or rgba() is accepted too, but then the derived
 * shades keep their defaults — set them yourself when that matters.
 *
 * Ключи: bg — фон страницы, nav — шапка, surface — плашки и переключатели,
 * text — основной текст, primary — основной цвет прихода (время, фильтры, кнопки),
 * secondary — дополнительный цвет (заголовки и название в шапке), muted — приглушённый текст,
 * line — разделители, card — фон карточек событий.
 * Keys: bg is the page background, nav the header, surface the chips and switchers,
 * text the body text, primary the main colour of the parish (time, filters, buttons),
 * secondary the second brand colour (headings and the header name), muted the muted text,
 * line the dividers, card the background of event cards.
 */
const THEME_COLORS = [
    'bg' => '#fff7e8',
    'nav' => '#f2d9a6',
    'surface' => '#fffcf6',
    'text' => '#354052',
    'primary' => '#56798c',
    'secondary' => '#b95f43',
    'muted' => '#6b625a',
    // Пустая строка — вычислить из secondary | An empty string derives it from secondary
    'line' => '',
    'card' => '',
];

/*
 * Высота первого экрана в процентах от высоты окна: целое число от 65 до 100.
 * 100 — прежний вид, первый экран во всю высоту; меньшее значение подтягивает
 * расписание ближе к шапке.
 * The first screen height as a percentage of the viewport height: an integer from
 * 65 to 100. 100 keeps the previous full-height look; a smaller value brings the
 * schedule closer to the header.
 *
 * Значение попадает в CSS-переменную --hero-min-height (например 70svh), которую
 * тема берёт в .hero; файл темы править не нужно. Значение вне диапазона
 * считается опечаткой и даёт полный экран.
 * The value becomes the CSS variable --hero-min-height (for example 70svh), read
 * by the theme in .hero; the theme file stays untouched. A value outside the range
 * is treated as a typo and falls back to a full screen.
 */
const HERO_MIN_HEIGHT = 100;

/* ------------------------------------------------------------------ *
 * 6. Publication pictures
 * ------------------------------------------------------------------ */

// Предел размера картинки, загружаемой через панель, в килобайтах. Слишком
// большой файл отклоняется с понятным сообщением, а не «нет временного файла».
// The size limit of a picture uploaded through the panel, in kilobytes. An
// oversized file is refused with a clear message rather than "no temporary file".
const POSTER_MAX_KB = 5120;

/* ------------------------------------------------------------------ *
 * 7. Database (optional)
 * ------------------------------------------------------------------ */

// База нужна только модулям, у которых данные растут: страницы, новости, люди.
// Расписание, донаты и публикация работают без неё. Пустой DB_DSN выключает слой
// базы целиком: модуль, которому нужно хранилище, честно сообщит об этом и не
// тронет страницу.
// The database is needed only by modules whose data grows: pages, news, people.
// The schedule, donations and publishing work without it. An empty DB_DSN turns
// the database layer off: a module that needs storage says so and leaves the page
// alone.
//
// На общем хостинге база обычно доступна только с localhost, поэтому внешний
// адрес в DSN работать не будет — это нормально, движок живёт на том же сервере.
// On shared hosting the database is usually reachable from localhost only, so an
// external address in the DSN will not work — which is fine, the engine lives on
// the same server.
const DB_DSN = '';
// Пример: 'mysql:host=localhost;port=3306;dbname=parish;charset=utf8mb4'
const DB_USER = '';
const DB_PASSWORD = '';
// Префикс таблиц: на одном хостинге может жить несколько копий движка в одной базе.
// The table prefix: one database may hold several copies of the engine.
const DB_PREFIX = 'ps_';

/* ------------------------------------------------------------------ *
 * 8. Troubleshooting
 * ------------------------------------------------------------------ */

// Показывать ошибки PHP на странице. На рабочем сайте должно быть false.
// Show PHP errors on the page. Must be false on a live site.
const APP_DEBUG = false;
