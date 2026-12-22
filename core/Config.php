<?php
/**
 * Typed access to the constants in config.php, with defaults for anything missing.
 * Типизированный доступ к константам config.php с умолчаниями для всего, чего нет в файле.
 *
 * Every constant is optional except CALENDAR_NAME: the engine must keep working with an
 * old config after an update, so each setting has a sane fallback here.
 * Все константы необязательны, кроме CALENDAR_NAME: движок обязан работать со старым
 * конфигом после обновления, поэтому у каждой настройки есть разумное значение по умолчанию.
 */
declare(strict_types=1);

final class Config
{
    /**
     * Default event categories: keywords, weight and bilingual labels.
     * Категории событий по умолчанию: ключевые слова, вес и подписи на двух языках.
     *
     * A parish overrides the whole map with EVENT_CATEGORIES in config.php. One map now
     * serves both purposes that used to be split between EVENT_PRIORITIES and type():
     * the weight decides the featured event, the category id decides the filter.
     * Приход переопределяет всю карту константой EVENT_CATEGORIES. Одна карта теперь
     * делает то, что раньше было разнесено между EVENT_PRIORITIES и type(): вес решает,
     * какое событие главное, а идентификатор категории — какой фильтр его показывает.
     */
    private const DEFAULT_CATEGORIES = [
        'service' => [
            'keywords' => ['богослуж', 'служба', 'литург', 'service', 'mass'],
            'weight' => 100,
            'labels' => ['ru' => 'Богослужения', 'en' => 'Services'],
        ],
        'study' => [
            'keywords' => ['охв', 'основы', 'оглаш', 'catechum'],
            'weight' => 90,
            'labels' => ['ru' => 'Оглашение', 'en' => 'Catechumens'],
        ],
        'bible' => [
            'keywords' => ['библейск', 'групп', 'bible', 'study group'],
            'weight' => 60,
            'labels' => ['ru' => 'Библейские беседы', 'en' => 'Bible study'],
        ],
        'youth' => [
            'keywords' => ['молодёж', 'молодеж', 'youth'],
            'weight' => 50,
            'labels' => ['ru' => 'Молодёжь', 'en' => 'Youth'],
        ],
        'confession' => [
            'keywords' => ['исповед', 'confession'],
            'weight' => 10,
            'labels' => ['ru' => 'Исповедь', 'en' => 'Confession'],
        ],
        'other' => [
            'keywords' => [],
            'weight' => 20,
            'labels' => ['ru' => 'Другое', 'en' => 'Other'],
        ],
    ];

    /**
     * Fixed favicon file names, their declared size and the tag each one needs.
     * Фиксированные имена файлов значков, их размер и нужный тег.
     *
     * The size in the name is a promise to the browser: it picks the variant it wants
     * without downloading all of them. A file that does not match its name still works,
     * the browser only scales it.
     * Размер в имени — обещание браузеру: он выбирает нужный вариант, не скачивая все.
     * Файл, не совпавший с именем по размеру, всё равно работает — браузер его масштабирует.
     */
    private const FAVICON_FILES = [
        ['file' => 'favicon.ico', 'rel' => 'icon', 'sizes' => 'any', 'type' => 'image/x-icon'],
        ['file' => 'favicon-96x96.png', 'rel' => 'icon', 'sizes' => '96x96', 'type' => 'image/png'],
        ['file' => 'favicon-256x256.png', 'rel' => 'icon', 'sizes' => '256x256', 'type' => 'image/png'],
        ['file' => 'apple-touch-icon.png', 'rel' => 'apple-touch-icon', 'sizes' => '180x180', 'type' => 'image/png'],
    ];

    /**
     * Read a constant by name, falling back to a default.
     * Читает константу по имени, при отсутствии возвращает значение по умолчанию.
     */
    public static function get(string $name, mixed $default = null): mixed
    {
        return defined($name) ? constant($name) : $default;
    }

    public static function string(string $name, string $default = ''): string
    {
        $value = self::get($name, $default);
        return is_scalar($value) ? trim((string)$value) : $default;
    }

    public static function int(string $name, int $default = 0): int
    {
        $value = self::get($name, $default);
        return is_numeric($value) ? (int)$value : $default;
    }

    public static function bool(string $name, bool $default = false): bool
    {
        $value = self::get($name, $default);
        return is_bool($value) ? $value : (bool)$value;
    }

    /**
     * @return array<mixed>
     */
    public static function arr(string $name, array $default = []): array
    {
        $value = self::get($name);
        return is_array($value) ? $value : $default;
    }

    /**
     * Site name shown in the header, the footer and the page title.
     * Название сайта в шапке, подвале и заголовке страницы.
     */
    public static function siteName(): string
    {
        $name = self::string('CALENDAR_NAME');
        return $name !== '' ? $name : 'Parish schedule';
    }

    /**
     * Postal address of the parish, as a reader would type it into a map.
     * Почтовый адрес прихода — так, как его вводят в карту.
     */
    public static function contactAddress(): string
    {
        return self::string('CONTACT_ADDRESS');
    }

    /**
     * Phone as written for a human; the tel: link strips the rest.
     * Телефон так, как его пишут человеку; для ссылки tel: остальное срезается.
     */
    public static function contactPhone(): string
    {
        return self::string('CONTACT_PHONE');
    }

    public static function contactEmail(): string
    {
        return self::string('CONTACT_EMAIL');
    }

    /**
     * Ready-to-embed map address. Empty means no map.
     * Готовый адрес карты для вставки во фрейм. Пустая строка — карты нет.
     *
     * Only https is accepted: an iframe with a plain http or javascript address
     * is either blocked by the browser or a hole in the page.
     * Принимается только https: фрейм с http или javascript-адресом либо
     * блокируется браузером, либо становится дырой в странице.
     */
    public static function mapEmbed(): string
    {
        $url = self::string('MAP_EMBED_URL');
        return preg_match('~^https://~i', $url) === 1 ? $url : '';
    }

    /**
     * "Open on the map" link: the configured one, or a search by the address.
     * Ссылка «открыть на карте»: заданная в конфиге или поиск по адресу.
     *
     * The fallback builds an ordinary link, not an embed: it needs no key, no
     * third-party script and works with any provider.
     * Запасной вариант — обычная ссылка, а не вставка: без ключа, без чужого
     * скрипта и с любым поставщиком карт.
     */
    public static function mapLink(): string
    {
        $url = self::string('MAP_LINK_URL');
        if (preg_match('~^https?://~i', $url) === 1) {
            return $url;
        }
        $address = self::contactAddress();
        return $address === ''
            ? ''
            : 'https://yandex.ru/maps/?text=' . rawurlencode($address);
    }

    /**
     * Social links of the parish, in the order the config lists them.
     * Ссылки на соцсети прихода в том порядке, в каком они в конфиге.
     *
     * Anything that is not an http(s) address is dropped: the list ends up in
     * href attributes, and a javascript: entry there would run on click.
     * Всё, что не адрес http(s), отбрасывается: список попадает в href, и
     * запись javascript: выполнилась бы по нажатию.
     *
     * @return list<array{url: string, label: string}>
     */
    public static function socialLinks(): array
    {
        $links = [];
        foreach (self::arr('SOCIAL_LINKS') as $item) {
            if (!is_array($item)) {
                continue;
            }
            $url = trim((string)($item['url'] ?? ''));
            if (preg_match('~^https?://~i', $url) !== 1) {
                continue;
            }
            $label = trim((string)($item['label'] ?? ''));
            // Подпись необязательна: без неё показываем сам адрес, чтобы ссылка
            // не осталась безымянной для незрячего читателя.
            // The label is optional: without it the address is shown, so the link
            // never ends up nameless for a screen reader.
            $links[] = ['url' => $url, 'label' => $label !== '' ? $label : $url];
        }
        return $links;
    }

    /**
     * Site time zone: every date from the feed is converted to it.
     * Часовой пояс сайта: к нему приводятся все даты из календаря.
     */
    public static function timezone(): DateTimeZone
    {
        $name = self::string('TIMEZONE', 'UTC');
        try {
            return new DateTimeZone($name);
        } catch (Throwable) {
            // Опечатка в конфиге не должна ронять сайт: откатываемся на UTC.
            // A typo in the config must not take the site down: fall back to UTC.
            return new DateTimeZone('UTC');
        }
    }

    public static function debug(): bool
    {
        return self::bool('APP_DEBUG', false);
    }

    /**
     * Absolute path of a runtime directory inside the project.
     * Абсолютный путь рабочего каталога внутри проекта.
     */
    public static function path(string $name): string
    {
        $override = self::string(strtoupper($name) . '_PATH');
        if ($override !== '') {
            return str_starts_with($override, '/') ? $override : BASE_PATH . '/' . $override;
        }
        return BASE_PATH . '/' . $name;
    }

    /**
     * Calendar source: a local file wins over a URL, both may be empty.
     * Источник календаря: локальный файл важнее адреса, оба могут быть пустыми.
     *
     * @return array{file: string, url: string}
     */
    public static function calendarSource(): array
    {
        $file = self::string('CALENDAR_FILE');
        if ($file !== '' && !str_starts_with($file, '/')) {
            // Относительный путь считается от корня проекта — так удобнее указывать свой .ics.
            // A relative path is resolved from the project root, which makes a local .ics easier to point at.
            $file = BASE_PATH . '/' . $file;
        }
        return [
            'file' => $file,
            'url' => self::string('CALENDAR_URL'),
        ];
    }

    /**
     * Normalized categories: id => ['keywords' => string[], 'weight' => int, 'labels' => array].
     * Нормализованные категории: id => ['keywords' => string[], 'weight' => int, 'labels' => array].
     *
     * @return array<string, array{keywords: array<int, string>, weight: int, labels: array<string, string>}>
     */
    public static function categories(): array
    {
        $raw = self::arr('EVENT_CATEGORIES', self::DEFAULT_CATEGORIES);
        $out = [];
        foreach ($raw as $id => $definition) {
            if (!is_string($id) || !is_array($definition)) {
                continue;
            }
            $keywords = [];
            foreach ((array)($definition['keywords'] ?? []) as $keyword) {
                if (is_scalar($keyword) && trim((string)$keyword) !== '') {
                    $keywords[] = mb_strtolower(trim((string)$keyword));
                }
            }
            $labels = [];
            foreach ((array)($definition['labels'] ?? []) as $code => $label) {
                if (is_scalar($label)) {
                    $labels[(string)$code] = (string)$label;
                }
            }
            $out[$id] = [
                'keywords' => $keywords,
                'weight' => (int)($definition['weight'] ?? 20),
                'labels' => $labels,
            ];
        }
        return $out !== [] ? $out : self::DEFAULT_CATEGORIES;
    }

    /**
     * Category for events that matched no keyword.
     * Категория для событий, не совпавших ни с одним ключевым словом.
     */
    public static function fallbackCategory(): string
    {
        $fallback = self::string('FALLBACK_CATEGORY', 'other');
        $categories = self::categories();
        return isset($categories[$fallback]) ? $fallback : (string)array_key_first($categories);
    }

    public static function recentHours(): int
    {
        return max(0, self::int('RECENT_HOURS', 2));
    }

    /**
     * How far back an event page looks for its event, in days.
     * На сколько дней назад страница события ищет своё событие.
     *
     * A link from a post outlives the event: it is opened in the evening and a
     * few days later, so a two-hour window would answer 404. A week covers the
     * life of an announcement without widening the calendar for ordinary pages.
     * Ссылка из публикации живёт дольше события: её открывают вечером и через
     * несколько дней, поэтому окно в два часа дало бы 404. Неделя покрывает
     * срок жизни анонса и не расширяет календарь для обычных страниц.
     */
    public static function eventLookbackDays(): int
    {
        return max(1, min(90, self::int('EVENT_LOOKBACK_DAYS', 14)));
    }

    public static function cacheLifetime(): int
    {
        return max(0, self::int('CACHE_LIFETIME', 300));
    }

    public static function monthsToShow(): int
    {
        return max(1, min(12, self::int('MONTHS_TO_SHOW', 2)));
    }

    public static function showEmptyMonths(): bool
    {
        return self::bool('SHOW_EMPTY_MONTHS', false);
    }

    public static function titleWrap(): bool
    {
        return self::bool('CALENDAR_TITLE_WRAP', true);
    }

    /**
     * Show the header menu on the 404 page.
     * Показывать меню в шапке на странице 404.
     *
     * Off by default: on an error page the menu competes with the only action
     * that matters — getting back to the schedule.
     * Выключено по умолчанию: на странице ошибки меню спорит с единственным
     * нужным действием — вернуться к расписанию.
     */
    public static function notFoundShowMenu(): bool
    {
        return self::bool('NOTFOUND_SHOW_MENU', false);
    }

    /**
     * Show the footer with the copyright line on the 404 page.
     * Показывать подвал со строкой копирайта на странице 404.
     */
    public static function notFoundShowCopyright(): bool
    {
        return self::bool('NOTFOUND_SHOW_COPYRIGHT', false);
    }

    /**
     * How long a finished page may be served from disk, in seconds.
     * Сколько секунд готовую страницу можно отдавать с диска.
     *
     * It is a freshness limit, not the main invalidation: a changed feed or an
     * edited template produces a different cache key at once. The limit covers
     * the things that key cannot see — the current time, which moves the featured
     * event and the "today" mark on the grid.
     * Это предел свежести, а не основная инвалидация: изменившийся поток или
     * правка шаблона сразу дают другой ключ кеша. Предел покрывает то, чего ключ
     * не видит, — текущее время, от которого зависят главный блок и отметка
     * «сегодня» в сетке.
     *
     * Zero turns the page cache off; the site keeps working, only slower.
     * Ноль выключает кеш страниц; сайт продолжает работать, просто медленнее.
     */
    public static function pageCacheTtl(): int
    {
        return max(0, self::int('PAGE_CACHE_TTL', 900));
    }

    public static function featuredMinPriority(): int
    {
        return self::int('FEATURED_MIN_PRIORITY', 40);
    }

    /**
     * First day of the week in the grid: 1 = Monday … 7 = Sunday.
     * Первый день недели в сетке: 1 = понедельник … 7 = воскресенье.
     */
    public static function weekStart(): int
    {
        return max(1, min(7, self::int('WEEK_START', 1)));
    }

    /**
     * Height of the first screen as a percentage of the viewport: 65 to 100.
     * Высота первого экрана в процентах от высоты окна: от 65 до 100.
     *
     * Anything missing or outside the range falls back to a full screen, so a typo
     * in config.php cannot make the hero disappear or overflow.
     * Отсутствующее или выходящее за пределы значение даёт полный экран, поэтому
     * опечатка в config.php не заставит первый экран исчезнуть или вылезти.
     */
    public static function heroMinHeight(): int
    {
        return max(65, min(100, self::int('HERO_MIN_HEIGHT', 100)));
    }

    /**
     * Colours a parish may override, in the order they are documented.
     * Цвета, которые приход может переопределить, в порядке документации.
     *
     * primary and secondary are the two brand colours; the rest are supporting tones.
     * primary и secondary — два фирменных цвета; остальные — вспомогательные.
     */
    private const COLOR_KEYS = ['bg', 'nav', 'surface', 'text', 'primary', 'secondary', 'muted', 'line', 'card'];

    /**
     * CSS variables for the theme, derived from THEME_COLORS.
     * CSS-переменные темы, вычисленные из THEME_COLORS.
     *
     * Only the colours the parish actually set come back, plus the shades derived from the
     * two brand ones. Anything missing keeps the value written in theme/style.css, so an
     * empty config reproduces the default look exactly.
     * Возвращаются только заданные приходом цвета плюс оттенки, вычисленные из двух
     * фирменных. Всё остальное берёт значение из theme/style.css, поэтому пустой конфиг
     * в точности повторяет исходное оформление.
     *
     * @return array<string, string> css variable name => value
     */
    public static function themeColors(): array
    {
        $raw = self::arr('THEME_COLORS', []);
        // Совместимость: до 1.1 второй фирменный цвет назывался 'accent'. Старый ключ
        // читается как 'secondary', чтобы обновление движка не сбрасывало палитру прихода.
        // Backwards compatibility: before 1.1 the second brand colour was called 'accent'.
        // The old key is read as 'secondary', so upgrading the engine keeps a parish palette.
        if (!isset($raw['secondary']) && isset($raw['accent'])) {
            $raw['secondary'] = $raw['accent'];
        }
        $css = [];
        foreach (self::COLOR_KEYS as $key) {
            $value = $raw[$key] ?? '';
            if (!is_scalar($value)) {
                continue;
            }
            $value = trim((string)$value);
            // Отсекаем всё, что может выйти за пределы значения CSS-переменной.
            // Reject anything that could escape the value of a CSS variable.
            if ($value === '' || preg_match('~^[#a-zA-Z0-9(),.%\s/+*-]+$~', $value) !== 1) {
                continue;
            }
            $css['--' . $key] = $value;
        }

        $primary = self::parseColor($css['--primary'] ?? '');
        if ($primary !== null) {
            // Полупрозрачные оттенки основного цвета: тема использует их для плашек,
            // наведения и пунктирных границ, и они должны следовать за цветом.
            // Translucent shades of the primary colour: the theme uses them for chips,
            // hover states and borders, and they must follow the colour.
            $css['--primary-soft'] = self::rgba($primary, 0.12);
            $css['--primary-faint'] = self::rgba($primary, 0.07);
            $css['--primary-line'] = self::rgba($primary, 0.25);
            $css['--on-primary'] = self::readableOn($primary);
        }

        $secondary = self::parseColor($css['--secondary'] ?? '');
        if ($secondary !== null) {
            $css['--secondary-soft'] = self::rgba($secondary, 0.16);
            // Линия-разделитель по умолчанию tinted secondary; если приход задал её сам, не трогаем.
            // The divider line defaults to a tinted secondary; an explicit value is left alone.
            if (!isset($css['--line'])) {
                $css['--line'] = self::rgba($secondary, 0.15);
            }
        }

        return $css;
    }

    /**
     * The same variables as a ready <style> body, or an empty string when nothing is set.
     * Те же переменные готовым телом <style> или пустая строка, если ничего не задано.
     */
    public static function themeStyle(): string
    {
        $colors = self::themeColors();
        // Высота первого экрана выводится той же таблицей переменных: тема берёт
        // --hero-min-height в .hero, и файл темы править не нужно.
        // The hero height comes through the same variable block: the theme reads
        // --hero-min-height in .hero, so the theme file stays untouched.
        if (defined('HERO_MIN_HEIGHT')) {
            $colors['--hero-min-height'] = self::heroMinHeight() . 'svh';
        }
        if ($colors === []) {
            return '';
        }
        $pairs = [];
        foreach ($colors as $name => $value) {
            $pairs[] = $name . ':' . $value;
        }
        return ':root{' . implode(';', $pairs) . '}';
    }

    /**
     * Favicon variants: a fixed file name per size, printed only when the file exists.
     * Варианты значка: фиксированное имя файла на каждый размер, выводится только при
     * наличии файла.
     *
     * A parish drops ready-made images into FAVICON_DIR and gets the right <link> tags
     * without touching the theme. Names are fixed so the engine never guesses: an
     * arbitrary set of image files would have no reliable size or purpose.
     * Приход кладёт готовые картинки в FAVICON_DIR и получает нужные теги <link>, не
     * трогая тему. Имена фиксированы, чтобы движок ничего не угадывал: по произвольному
     * набору файлов нельзя надёжно понять ни размер, ни назначение.
     *
     * @return array<int, array{href: string, rel: string, sizes: string, type: string}>
     */
    public static function favicons(): array
    {
        // Полный адрес в FAVICON_DIR не поддерживается: проверить существование файла
        // по чужому URL нельзя, а тег со битой ссылкой хуже отсутствия тега.
        // A full address in FAVICON_DIR is not supported: the existence of a file behind
        // a foreign URL cannot be checked, and a tag with a broken link is worse than none.
        $dir = trim(self::string('FAVICON_DIR', 'data/favicon'), '/');
        if ($dir === '' || preg_match('~^https?://~i', $dir) === 1) {
            $dir = '';
        }

        $out = [];
        foreach ($dir === '' ? [] : self::FAVICON_FILES as $variant) {
            $file = BASE_PATH . '/' . $dir . '/' . $variant['file'];
            if (!is_file($file)) {
                continue;
            }
            $out[] = [
                // Метка времени сбрасывает кеш браузера после замены картинки: имя файла
                // постоянное, поэтому без неё старая иконка жила бы месяцами.
                // The timestamp busts the browser cache after a replacement: the file name
                // never changes, so without it an old icon would live for months.
                'href' => $dir . '/' . $variant['file'] . '?v=' . (int)filemtime($file),
                'rel' => $variant['rel'],
                'sizes' => $variant['sizes'],
                'type' => $variant['type'],
            ];
        }
        if ($out !== []) {
            return $out;
        }
        return self::fallbackFavicons();
    }

    /**
     * Favicon when the folder holds no ready-made icons: BRAND_FAVICON, then the
     * logo, then a square rounded SVG in the heading colour with the first letter
     * of the site name.
     * Значок, когда в папке нет готовых файлов: BRAND_FAVICON, затем логотип,
     * затем квадратный SVG со скруглёнными углами в цвете заголовков с первой
     * буквой названия сайта.
     *
     * @return array<int, array{href: string, rel: string, sizes: string, type: string}>
     */
    private static function fallbackFavicons(): array
    {
        foreach (['BRAND_FAVICON', 'BRAND_LOGO'] as $name) {
            $ref = self::brandRef($name);
            if ($ref !== null) {
                return [[
                    'href' => $ref['href'],
                    'rel' => 'icon',
                    'sizes' => 'any',
                    'type' => $ref['type'],
                ]];
            }
        }
        return [self::generatedFavicon()];
    }

    /**
     * BRAND_FAVICON or BRAND_LOGO as an icon reference: a full https://… address
     * or an existing file inside the site.
     * Ссылка BRAND_FAVICON или BRAND_LOGO как значок: полный адрес https://… или
     * существующий файл внутри сайта.
     *
     * @return array{href: string, type: string}|null
     */
    private static function brandRef(string $name): ?array
    {
        $path = trim(self::string($name, ''));
        if ($path === '') {
            return null;
        }
        if (preg_match('~^https?://~i', $path) === 1) {
            return ['href' => $path, 'type' => self::iconType($path)];
        }
        $relative = ltrim($path, '/');
        if ($relative === '' || str_contains($relative, '..')
            || preg_match('~^(cache|logs)/~', $relative) === 1) {
            return null;
        }
        $file = BASE_PATH . '/' . $relative;
        if (!is_file($file)) {
            return null;
        }
        return [
            // Метка времени сбрасывает кеш браузера после замены файла.
            'href' => $relative . '?v=' . (int)filemtime($file),
            'type' => self::iconType($relative),
        ];
    }

    /** MIME type of an icon by its file extension. */
    private static function iconType(string $path): string
    {
        $urlPath = parse_url($path, PHP_URL_PATH);
        $ext = strtolower(pathinfo(is_string($urlPath) ? $urlPath : $path, PATHINFO_EXTENSION));
        return match ($ext) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'ico' => 'image/x-icon',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/x-icon',
        };
    }

    /**
     * Generated icon: a rounded square in the heading colour with the first letter
     * of the site name. Returned as an inline SVG data URI so no file is needed.
     * Сгенерированный значок: скруглённый квадрат в цвете заголовков с первой
     * буквой названия. Отдаётся как data URI SVG, чтобы не создавать файл.
     *
     * @return array{href: string, rel: string, sizes: string, type: string}
     */
    private static function generatedFavicon(): array
    {
        $colors = self::themeColors();
        $bg = $colors['--secondary'] ?? '#b95f43';
        $rgb = self::parseColor($bg);
        if ($rgb === null) {
            $bg = '#b95f43';
            $rgb = [185, 95, 67];
        }
        $fg = self::readableOn($rgb);
        $letter = mb_strtoupper(mb_substr(self::siteName(), 0, 1));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            . '<rect width="64" height="64" rx="14" fill="' . $bg . '"/>'
            . '<text x="32" y="33" text-anchor="middle" dominant-baseline="middle" '
            . 'font-family="Georgia, Times, serif" font-weight="700" font-size="34" fill="' . $fg . '">'
            . htmlspecialchars($letter, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            . '</text></svg>';
        return [
            'href' => 'data:image/svg+xml,' . rawurlencode($svg),
            'rel' => 'icon',
            'sizes' => 'any',
            'type' => 'image/svg+xml',
        ];
    }

    /**
     * Colour of the browser address bar on mobile: the page background.
     * Цвет адресной строки мобильного браузера: фон страницы.
     *
     * Falls back to the theme default when the parish set no background colour.
     * Без заданного приходом цвета берётся значение из темы.
     */
    public static function themeColor(): string
    {
        $colors = self::themeColors();
        return $colors['--bg'] ?? '#fff7e8';
    }

    /**
     * #rgb or #rrggbb to [r, g, b]; null for anything else.
     * #rgb или #rrggbb в [r, g, b]; null для всего остального.
     *
     * A named colour or rgba() is accepted as a variable value but gets no derived shades:
     * the theme then falls back to its own.
     * Именованный цвет или rgba() принимается как значение переменной, но производных
     * оттенков не получает: тема берёт свои.
     *
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function parseColor(string $value): ?array
    {
        if (preg_match('~^#([0-9a-f]{3}|[0-9a-f]{6})$~i', $value, $match) !== 1) {
            return null;
        }
        $hex = $match[1];
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return [
            (int)hexdec(substr($hex, 0, 2)),
            (int)hexdec(substr($hex, 2, 2)),
            (int)hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private static function rgba(array $rgb, float $alpha): string
    {
        return 'rgba(' . $rgb[0] . ',' . $rgb[1] . ',' . $rgb[2] . ',' . $alpha . ')';
    }

    /**
     * Dark or light text on top of the given colour, whichever stays readable.
     * Тёмный или светлый текст поверх заданного цвета — что читается.
     *
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private static function readableOn(array $rgb): string
    {
        // Воспринимаемая яркость: зелёный весит больше красного и синего.
        // Perceived brightness: green weighs more than red and blue.
        $luma = 0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2];
        return $luma > 150 ? '#393838' : '#ffffff';
    }
}
