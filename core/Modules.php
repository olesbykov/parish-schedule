<?php
/**
 * Module loader: zones, pages, menu items and failure isolation.
 * Загрузчик модулей: зоны, страницы, пункты меню и изоляция сбоев.
 *
 * A module is a folder under modules/ with a module.php that returns a manifest array.
 * Модуль — папка в modules/ с файлом module.php, который возвращает манифест.
 *
 * Rules the loader enforces:
 * Правила, которые соблюдает загрузчик:
 *  - a module never reads another module, only the core passes data;
 *    модуль никогда не читает другой модуль, данные передаёт только ядро;
 *  - a broken module disappears from the page instead of breaking the site;
 *    сломанный модуль исчезает со страницы, а не ломает сайт;
 *  - the error goes to logs/modules.log and never to the visitor, because the message may
 *    contain a path or part of a token;
 *    ошибка идёт в logs/modules.log и никогда посетителю: сообщение может содержать путь
 *    или часть токена;
 *  - the core caches rendered fragments, the module only declares a lifetime.
 *    ядро кеширует готовые фрагменты, модуль объявляет только время жизни.
 */
declare(strict_types=1);

final class Modules
{
    /**
     * Contract version. A module built for another version is skipped, not guessed at.
     * Версия контракта. Модуль под другую версию пропускается, а не угадывается.
     */
    public const CONTRACT = 1;

    /**
     * Zones a module may attach to. The list is closed on purpose: a theme renders exactly
     * these places, so no module can invent a spot nobody displays.
     * Зоны, к которым может подключаться модуль. Список закрыт намеренно: тема рисует
     * ровно эти места, и модуль не может придумать точку, которую никто не выводит.
     */
    public const ZONES = [
        'head.meta',        // <head>: meta tags, canonical, structured data | мета-теги в <head>
        'head.assets',      // <head>: extra css | дополнительный CSS
        'header.brand',     // inside the header, next to the site name | в шапке рядом с названием
        'nav.header',       // header navigation items | пункты меню в шапке
        'above_schedule',   // before the schedule section | перед разделом расписания
        'below_schedule',   // after the schedule section | после раздела расписания
        'footer.top',       // above the footer text | над подписью в подвале
        'nav.footer',       // footer navigation items | пункты меню в подвале
        'body.end',         // before </body>: counters, scripts | перед </body>
    ];

    private static ?self $instance = null;

    /** @var array<string, array<string, mixed>> id => manifest */
    private array $manifests = [];
    /** @var array<string, mixed> */
    private array $context = [];

    private function __construct(private readonly Cache $cache)
    {
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function boot(Cache $cache, array $context): self
    {
        $self = new self($cache);
        $self->context = $context;
        $self->manifests = $self->discover();
        self::$instance = $self;
        return $self;
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            throw new RuntimeException('Modules::boot() must be called before any module call.');
        }
        return self::$instance;
    }

    /**
     * Rendered HTML of a zone, or an empty string when no module fills it.
     * HTML зоны или пустая строка, если её никто не заполняет.
     *
     * The theme wraps a zone in its own markup only when the result is not empty, so an
     * unfilled zone leaves no empty block behind.
     * Тема оборачивает зону в свою разметку только при непустом результате, поэтому
     * незаполненная зона не оставляет пустой блок.
     */
    public function zone(string $zone): string
    {
        if (!in_array($zone, self::ZONES, true)) {
            $this->log('unknown zone requested: ' . $zone);
            return '';
        }
        $html = '';
        foreach ($this->manifests as $manifest) {
            $render = $manifest['zones'][$zone] ?? null;
            if (!is_callable($render)) {
                continue;
            }
            $html .= $this->render(
                $manifest,
                'zone:' . $zone,
                fn(): string => (string)$render($this->moduleContext($manifest))
            );
        }
        return $html;
    }

    /**
     * A module page by slug, or null when no module owns it.
     * Страница модуля по адресу или null, если её никто не обслуживает.
     *
     * @return array{title: string, body: string, module: string}|null
     */
    public function page(string $slug): ?array
    {
        foreach ($this->manifests as $id => $manifest) {
            // Точное совпадение важнее общего: модуль вправе держать и `?p=about`
            // как файл, и `*` для страниц из базы. Звёздочка — единственный способ
            // отдать страницу, которой нет в манифесте: её адрес известен только
            // данным, а не коду.
            // An exact match beats the catch-all: a module may own `?p=about` as a
            // file and `*` for pages from the database. The star is the only way to
            // serve a page the manifest does not list: its address is known to the
            // data, not to the code.
            // Приоритет адресов: точное совпадение, затем префикс `news/*`, затем
            // звёздочка на всё остальное. Так статья `?p=news/x` не достанется
            // модулю страниц только потому, что он объявил `*`.
            // Address priority: an exact match, then the `news/*` prefix, then the
            // catch-all. That way an article at `?p=news/x` does not fall to the pages
            // module just because it declared `*`.
            $declared = (array)($manifest['pages'] ?? []);
            $page = $declared[$slug] ?? null;
            if (!is_array($page)) {
                foreach ($declared as $key => $candidate) {
                    if (
                        is_string($key)
                        && str_ends_with($key, '/*')
                        && str_starts_with($slug, substr($key, 0, -1))
                        && is_array($candidate)
                    ) {
                        $page = $candidate;
                        break;
                    }
                }
            }
            if (!is_array($page)) {
                $page = $declared['*'] ?? null;
            }
            if (!is_array($page) || !is_callable($page['render'] ?? null)) {
                continue;
            }
            $context = $this->moduleContext($manifest) + ['slug' => $slug];
            // Страница из данных существует не всегда: «*» отвечает за любой адрес,
            // и модуль должен уметь сказать «такого у меня нет», не отдавая пустую
            // страницу с кодом 200. Проверка идёт до рендера и до кеша.
            // A data page does not always exist: "*" answers for any address, and a
            // module must be able to say "not mine" instead of serving an empty page
            // with code 200. The check runs before rendering and before the cache.
            if (isset($page['exists']) && is_callable($page['exists']) && !$page['exists']($context)) {
                continue;
            }
            $body = $this->render(
                $manifest,
                'page:' . $slug,
                fn(): string => (string)$page['render']($context),
                // Отпечаток данных объявляет сама страница: у страницы из базы он
                // свой, у статической его нет.
                // The data stamp is declared by the page itself: a database page has
                // one, a static page has none.
                is_callable($page['vary'] ?? null) ? $page['vary'] : null
            );
            $title = $page['title'] ?? $manifest['name'] ?? $id;
            if (is_callable($title)) {
                $title = $title($context);
            }
            // Описание для поисковика и карточки ссылки: у страницы из базы оно
            // своё, у остальных берётся из самого текста на месте.
            // The description for a search engine and a link card: a database page
            // brings its own, the others derive it from the body.
            $description = $page['description'] ?? null;
            if (is_callable($description)) {
                $description = $description($context);
            }
            return [
                'title' => is_array($title) ? Lang::pick($title) : (string)$title,
                'body' => $body,
                'description' => is_array($description) ? Lang::pick($description) : (string)($description ?? ''),
                'module' => (string)$id,
                // Страница с живыми данными (форма, вход, персональный вывод) объявляет
                // no_cache: иначе первый же посетитель закешировал бы чужую сессию.
                // A page with live data (a form, a login, personal output) declares
                // no_cache: otherwise the first visitor would cache somebody's session.
                'no_cache' => !empty($page['no_cache']),
            ];
        }
        return null;
    }

    /**
     * Tabs a module adds to the control panel: id => title.
     * Вкладки, которые модуль добавляет в панель управления: id => заголовок.
     *
     * The panel itself knows no module names: it asks this list and renders what it
     * got. A module without an "admin" key adds no tab, and removing its folder
     * removes the tab with it.
     * Панель не знает имён модулей: она спрашивает этот список и рисует то, что
     * получила. Модуль без ключа "admin" вкладку не добавляет, а удаление его папки
     * убирает вкладку вместе с ним.
     *
     * @return array<string, string>
     */
    public function adminTabs(): array
    {
        $tabs = [];
        foreach ($this->manifests as $id => $manifest) {
            $admin = $manifest['admin'] ?? null;
            if (!is_array($admin) || !is_callable($admin['render'] ?? null)) {
                continue;
            }
            $title = $admin['title'] ?? $manifest['name'] ?? $id;
            $tabs[(string)$id] = is_array($title) ? Lang::pick($title) : (string)$title;
        }
        return $tabs;
    }

    /**
     * Body of a module's panel tab, or null when the module has none.
     * Тело вкладки модуля в панели или null, когда вкладки нет.
     */
    public function adminPage(string $id, array $context = []): ?string
    {
        $manifest = $this->manifests[$id] ?? null;
        if ($manifest === null) {
            return null;
        }
        $admin = $manifest['admin'] ?? null;
        if (!is_array($admin) || !is_callable($admin['render'] ?? null)) {
            return null;
        }
        return (string)$admin['render']($this->moduleContext($manifest) + $context);
    }

    /**
     * Hand a panel action to the module that owns it, or report that nobody does.
     * Передаёт действие панели модулю-владельцу или сообщает, что владельца нет.
     *
     * The action name is "<module>:<what>". The panel stays a dispatcher and never
     * grows a case per module; a module that is not installed simply has no handler,
     * and the panel shows the login screen or the overview as usual.
     * Имя действия — "<модуль>:<что>". Панель остаётся диспетчером и не растёт
     * case-ом на каждый модуль; у неустановленного модуля обработчика просто нет, и
     * панель показывает обычный экран.
     */
    public function adminAction(string $action, array $context = []): bool
    {
        $id = str_contains($action, ':') ? substr($action, 0, (int)strpos($action, ':')) : '';
        $manifest = $id !== '' ? ($this->manifests[$id] ?? null) : null;
        if ($manifest === null) {
            return false;
        }
        $admin = $manifest['admin'] ?? null;
        if (!is_array($admin) || !is_callable($admin['action'] ?? null)) {
            return false;
        }
        ($admin['action'])($action, $this->moduleContext($manifest) + $context);
        return true;
    }

    /**
     * Publication channels declared by modules: how to reach a social network.
     * Каналы публикации, объявленные модулями: как добраться до соцсети.
     *
     * A channel module (social-telegram, social-vk, social-rss) knows nothing about
     * schedules: it receives a finished message and sends it. The sending module (posting)
     * knows nothing about networks: it asks this list and sends to whatever is installed.
     * Removing a channel module silently removes the network from publication; removing the
     * sending module leaves the channels configured but unused.
     * Модуль-канал (social-telegram, social-vk, social-rss) ничего не знает о расписании:
     * он получает готовое сообщение и отправляет его. Модуль-отправщик (posting) ничего не
     * знает о сетях: он спрашивает этот список и отправляет во всё, что установлено.
     * Удалили модуль-канал — сеть молча выпала из публикации; удалили отправщик — каналы
     * остались настроенными, но неиспользуемыми.
     *
     * A channel that failed to configure itself (no token, no address) reports
     * ready = false and is skipped instead of failing on every run.
     * Канал, который не смог себя настроить (нет токена, нет адреса), сообщает
     * ready = false и пропускается, а не падает на каждом запуске.
     *
     * @return array<string, array{id: string, label: string, settings: array<string, mixed>, send: callable}>
     */
    public function channels(): array
    {
        $channels = [];
        foreach ($this->manifests as $id => $manifest) {
            $channel = $manifest['channel'] ?? null;
            if (!is_array($channel) || !is_callable($channel['send'] ?? null)) {
                continue;
            }
            $label = $channel['label'] ?? $id;
            // Цели, которые канал умеет обслуживать. Telegram умеет и канал, и чат;
            // ВК — только стену. Пустой список означает «любую цель», чтобы старые
            // манифесты вели себя как раньше.
            // The targets a channel can serve. Telegram serves both a channel and a
            // chat; VK serves a wall only. An empty list means "any target", so older
            // manifests behave as before.
            $targets = $channel['targets'] ?? [];
            $channels[(string)$id] = [
                'id' => (string)$id,
                'label' => is_array($label) ? Lang::pick($label) : (string)$label,
                'settings' => $manifest['settings'] ?? [],
                'targets' => is_array($targets) ? array_values(array_filter(
                    $targets,
                    static fn(mixed $target): bool => is_string($target) && $target !== ''
                )) : [],
                'send' => $channel['send'],
            ];
        }
        return $channels;
    }

    /**
     * Ready-made post kinds contributed by modules, keyed by kind.
     * Готовые виды постов, которые объявляют модули, по имени вида.
     *
     * A module that owns data worth publishing — the parish needs, a notice — declares
     * it here instead of making the posting module know its name. Posting asks the core
     * for the list and renders whatever it finds: remove the donating module and its
     * post kind disappears from the panel without a line of code changing.
     * Модуль, у которого есть данные для публикации — нужды общины, объявление —
     * объявляет их здесь, вместо того чтобы модуль постинга знал его имя. Постинг
     * спрашивает список у ядра и рисует то, что нашёл: удалили модуль пожертвований —
     * его вид поста исчез из панели, и ни одна строка кода не изменилась.
     *
     * The callback receives the OWNER module's context, so it reads its own settings
     * and never somebody else's data through the core.
     * Замыкание получает контекст модуля-владельца, поэтому читает свои настройки и
     * никогда — чужие данные через ядро.
     *
     * @return array<string, array{id: string, module: string, label: string, vars: callable, context: array<string, mixed>}>
     */
    public function posts(): array
    {
        $posts = [];
        foreach ($this->manifests as $id => $manifest) {
            foreach ((array)($manifest['posts'] ?? []) as $kind => $post) {
                if (!is_array($post) || !is_callable($post['vars'] ?? null)) {
                    continue;
                }
                $label = $post['label'] ?? $kind;
                $posts[(string)$kind] = [
                    'id' => (string)$kind,
                    'module' => (string)$id,
                    'label' => is_array($label) ? Lang::pick($label) : (string)$label,
                    'vars' => $post['vars'],
                    'context' => $this->moduleContext($manifest),
                ];
            }
        }
        return $posts;
    }

    /**
     * Background jobs declared by modules, keyed by task name.
     * Фоновые задачи, объявленные модулями, по имени задачи.
     *
     * A task is a callable that does its work and returns a short report line. The core
     * does not know what the task does or how often it should run: the cron entry names
     * the task, so an operator sees the schedule in crontab, not in code.
     * Задача — вызываемое, которое делает работу и возвращает короткую строку отчёта.
     * Ядро не знает, что задача делает и как часто её запускать: расписание задаёт запись
     * cron, поэтому расписание видно в crontab, а не в коде.
     *
     * @return array<string, array{name: string, run: callable}>
     */
    public function tasks(): array
    {
        $tasks = [];
        foreach ($this->manifests as $id => $manifest) {
            foreach ((array)($manifest['tasks'] ?? []) as $name => $run) {
                if (!is_callable($run)) {
                    continue;
                }
                $tasks[(string)$name] = ['name' => (string)$name, 'run' => $run];
            }
        }
        return $tasks;
    }

    /**
     * Menu items contributed by modules, for the header or the footer.
     * Пункты меню от модулей для шапки или подвала.
     *
     * @return array<int, array{href: string, label: string}>
     */
    public function menu(): array
    {
        $items = [];
        foreach ($this->manifests as $manifest) {
            // Меню может быть функцией: у страниц из базы пункты известны только
            // данным, а не манифесту.
            // The menu may be a function: for pages from the database the items are
            // known to the data, not to the manifest.
            $declared = $manifest['menu'] ?? [];
            if (is_callable($declared)) {
                try {
                    $declared = $declared($this->moduleContext($manifest));
                } catch (Throwable $e) {
                    $this->log((string)($manifest['id'] ?? '?') . ': menu failed: ' . $e->getMessage());
                    $declared = [];
                }
            }
            foreach ((array)$declared as $item) {
                if (!is_array($item) || !isset($item['href'])) {
                    continue;
                }
                $label = $item['label'] ?? '';
                $items[] = [
                    'href' => (string)$item['href'],
                    'label' => is_array($label) ? Lang::pick($label) : (string)$label,
                ];
            }
        }
        return $items;
    }

    /**
     * Loaded module ids — useful for the admin panel and for tests.
     * Идентификаторы загруженных модулей — для админки и тестов.
     *
     * @return array<int, string>
     */
    public function loaded(): array
    {
        return array_keys($this->manifests);
    }

    /**
     * Every loaded manifest, keyed by module id — the admin panel builds forms from these.
     * Все загруженные манифесты по идентификатору модуля — из них админка строит формы.
     *
     * Read-only on purpose: a copy of the array, so a panel cannot change the loader state.
     * Только чтение: копия массива, поэтому панель не может изменить состояние загрузчика.
     *
     * @return array<string, array<string, mixed>>
     */
    public function manifests(): array
    {
        return $this->manifests;
    }

    /**
     * Read every module.php inside modules/, validate it and drop what cannot run.
     * Читает каждый module.php внутри modules/, проверяет и отбрасывает то, что не может работать.
     *
     * @return array<string, array<string, mixed>>
     */
    private function discover(): array
    {
        $found = [];
        $dirs = glob(BASE_PATH . '/modules/*', GLOB_ONLYDIR) ?: [];
        sort($dirs);

        foreach ($dirs as $dir) {
            $file = $dir . '/module.php';
            if (!is_file($file)) {
                continue;
            }
            try {
                $manifest = require $file;
            } catch (Throwable $e) {
                $this->log(basename($dir) . ': manifest failed: ' . $e->getMessage());
                continue;
            }
            if (!is_array($manifest)) {
                $this->log(basename($dir) . ': manifest is not an array');
                continue;
            }
            if ((int)($manifest['contract'] ?? 0) !== self::CONTRACT) {
                $this->log(basename($dir) . ': contract ' . (string)($manifest['contract'] ?? '?') . ' is not supported');
                continue;
            }
            $id = (string)($manifest['id'] ?? basename($dir));
            $manifest['id'] = $id;
            $manifest['dir'] = $dir;
            // Словарь модуля подключается до первого рендера: его строки нужны и зонам, и страницам.
            // The module dictionary is loaded before the first render: zones and pages need it.
            Lang::loadModule($dir);
            // Схема из манифеста и значения из config.php — разные вещи, и раньше они
            // схлопывались в один ключ: после загрузки «settings» оказывались значениями,
            // а описание полей исчезало. Панель и установщик строят форму по схеме.
            // The schema from the manifest and the values from config.php are different
            // things, and they used to collapse into one key: after loading, "settings" were
            // the values and the field description was gone. The panel and the installer
            // build a form from the schema.
            $manifest['schema'] = (array)($manifest['settings'] ?? []);
            $manifest['settings'] = $this->settings($dir, $manifest);
            $found[$id] = $manifest;
        }

        // Зависимости проверяем вторым проходом: модуль вправе требовать модуль, объявленный позже.
        // Dependencies are checked in a second pass: a module may need one declared later.
        foreach ($found as $id => $manifest) {
            foreach ((array)($manifest['needs'] ?? []) as $need) {
                if (!isset($found[$need])) {
                    $this->log($id . ': disabled, missing dependency ' . (string)$need);
                    unset($found[$id]);
                    break;
                }
            }
        }
        return $found;
    }

    /**
     * Module settings: modules/<id>/config.php when the manifest points at one.
     * Настройки модуля: modules/<id>/config.php, если манифест на него указывает.
     *
     * @return array<string, mixed>
     */
    private function settings(string $dir, array $manifest): array
    {
        $name = $manifest['settings_file'] ?? 'config.php';
        $file = $dir . '/' . $name;
        if (!is_file($file)) {
            return [];
        }
        try {
            $settings = require $file;
        } catch (Throwable $e) {
            $this->log(basename($dir) . ': settings failed: ' . $e->getMessage());
            return [];
        }
        return is_array($settings) ? $settings : [];
    }

    /**
     * What a module gets from the site: data, never file access.
     * Что модуль получает от сайта: данные, но не доступ к файлам.
     *
     * @return array<string, mixed>
     */
    private function moduleContext(array $manifest): array
    {
        return $this->context + [
            'module' => $manifest['id'],
            // Копия событий: модуль не может изменить расписание, которое увидит страница.
            // A copy of the events: a module cannot change the schedule the page will show.
            'events' => $this->context['events'] ?? [],
            'settings' => $manifest['settings'] ?? [],
            // Установленные каналы публикации: отправщик не ищет сети сам.
            // The installed publication channels: the sender does not look for networks itself.
            'channels' => $this->channels(),
        ];
    }

    /**
     * Render one fragment through the cache, catching any module failure.
     * Рендер одного фрагмента через кеш с перехватом любого сбоя модуля.
     */
    private function render(array $manifest, string $name, callable $producer, ?callable $vary = null): string
    {
        $ttl = (int)($manifest['ttl'] ?? 0);
        // Версия модуля и время правки его настроек входят в ключ: обновили код или
        // поменяли ссылку в config.php — фрагмент соберётся заново, не дожидаясь ttl.
        // The module version and its settings mtime are part of the key: updated code or an
        // edited config.php rebuilds the fragment instead of waiting for the ttl.
        $settingsFile = (string)($manifest['dir'] ?? '') . '/' . (string)($manifest['settings_file'] ?? 'config.php');
        $extra = $manifest['id']
            . '@' . (string)($manifest['version'] ?? '0')
            . '@' . (is_file($settingsFile) ? (string)filemtime($settingsFile) : '0')
            // Правка любого файла модуля (стили, шаблон, переводы) тоже сбрасывает фрагмент:
            // иначе ссылка на style.css осталась бы со старым mtime и правка не дошла до браузера.
            // Editing any file of the module (styles, template, translations) also expires the
            // fragment: otherwise the style.css link would keep its old mtime and the change
            // would never reach the browser.
            . '@' . $this->dirStamp((string)($manifest['dir'] ?? ''));
        // Данные, которых нет ни в одном файле, тоже стареют: строка в базе
        // меняется без правки кода, и без отпечатка данных фрагмент показывал бы
        // вчерашний текст до истечения ttl. Модуль объявляет отпечаток сам — ядро
        // не знает ни таблиц, ни полей.
        // Data that lives in no file grows stale too: a row changes without a code
        // edit, and without a data stamp the fragment would show yesterday's text
        // until the ttl expired. The module declares the stamp itself — the core
        // knows neither tables nor columns.
        if ($vary !== null) {
            try {
                $extra .= '@vary:' . (string)$vary($this->moduleContext($manifest));
            } catch (Throwable $e) {
                // Не смогли получить отпечаток — считаем данные изменившимися:
                // лишний рендер дешевле устаревшей страницы.
                // No stamp — treat the data as changed: an extra render is cheaper
                // than a stale page.
                $this->log($manifest['id'] . ' vary failed in ' . $name . ': ' . $e->getMessage());
                $extra .= '@vary:' . uniqid('', true);
            }
        }
        try {
            return $this->cache->remember($name . ':' . $manifest['id'], $ttl, $producer, $extra);
        } catch (Throwable $e) {
            $this->log($manifest['id'] . ' failed in ' . $name . ': ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Newest modification time inside a module folder, one level of subfolders deep.
     * Самое свежее время правки внутри папки модуля, на один уровень вложенности.
     *
     * A module is a handful of files, so the scan is cheap and keeps the cache honest.
     * В модуле несколько файлов, поэтому обход дешёвый и кеш остаётся честным.
     */
    private function dirStamp(string $dir): string
    {
        if ($dir === '' || !is_dir($dir)) {
            return '0';
        }
        $stamp = 0;
        $entries = @scandir($dir);
        if ($entries === false) {
            return '0';
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_file($path)) {
                $stamp = max($stamp, (int)@filemtime($path));
                continue;
            }
            if (!is_dir($path)) {
                continue;
            }
            foreach ((array)@scandir($path) as $child) {
                if ($child === '.' || $child === '..') {
                    continue;
                }
                $nested = $path . '/' . $child;
                if (is_file($nested)) {
                    $stamp = max($stamp, (int)@filemtime($nested));
                }
            }
        }
        return (string)$stamp;
    }

    /**
     * Append a line to the module log. Public so a module or the panel can report a
     * failure without showing it to a visitor.
     * Дописывает строку в журнал модулей. Публичный, чтобы модуль или панель могли
     * сообщить об ошибке, не показывая её посетителю.
     */
    public function log(string $message): void
    {
        $line = sprintf("[%s] %s\n", date('c'), $message);
        @file_put_contents(Config::path('logs') . '/modules.log', $line, FILE_APPEND | LOCK_EX);
    }
}
