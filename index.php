<?php
/**
 * Front controller: reads the feed, prepares the page and hands it to the theme.
 * Фронт-контроллер: читает поток, готовит страницу и передаёт её теме.
 *
 * The order matters: parameters are validated first, then the page cache is
 * checked, then the feed is read, then the module page is resolved — a request
 * for a page nobody owns costs nothing extra, and a cached page costs no feed
 * parsing at all.
 * Порядок важен: сначала проверяются параметры, затем кеш страницы, затем
 * читается поток, затем ищется страница модуля — запрос к несуществующей
 * странице не тратит лишнего, а страница из кеша не разбирает поток вовсе.
 */
declare(strict_types=1);

require __DIR__ . '/core/bootstrap.php';

$now = new DateTimeImmutable('now', Config::timezone());
$cache = new Cache(Config::path('cache'));

// Что влияет на вывод, то и составляет адрес страницы в кеше: вид расписания,
// выбранные категории и адрес модуля. Всё остальное в строке запроса (метки
// utm, мусор, порядок параметров) на HTML не влияет и в ключ не попадает.
// What affects the output is what addresses the page in the cache: the schedule
// view, the selected categories and the module slug. The rest of the query string
// (utm tags, junk, parameter order) does not change the HTML and is not in the key.
$categories = Config::categories();
$filters = Request::filters(array_keys($categories));
$view = Request::view();
$slug = Request::page();
$eventId = Request::event();

$scope = $eventId !== null
    ? 'event:' . $eventId
    : ($slug !== null
        ? 'page:' . $slug
        : 'schedule:' . $view . ':' . ($filters === [] ? '-' : implode(',', $filters)));

$pages = new PageCache(Config::path('cache'));
$pageTtl = Config::pageCacheTtl();
$etag = '"' . $pages->key($scope) . '"';

$stored = $pages->get($scope, $pageTtl);
if ($stored !== null) {
    // Попадание: ни календаря, ни шаблонов — только чтение файла.
    // A hit: no calendar, no templates — one file read.
    View::sendHtml($stored, 200, $etag);
    exit;
}

$calendar = new Calendar($cache);

// Период показа: с сегодняшней полуночи до конца последнего показываемого месяца.
// The display period: from today's midnight to the end of the last displayed month.
$periodStart = $now->setTime(0, 0);
$currentMonthStart = $now->modify('first day of this month')->setTime(0, 0);
$periodEnd = $currentMonthStart
    ->modify('+' . Config::monthsToShow() . ' months')
    ->modify('-1 second');

// Выборка начинается раньше периода: событие, идущее прямо сейчас, не должно исчезнуть.
// The selection starts before the period: an event running right now must not disappear.
//
// Для страницы события окно шире: ссылка из публикации должна открываться и
// вечером того же дня, когда событие уже прошло, и через несколько дней после
// него. Иначе читатель получал бы 404 по ссылке из анонса.
// For an event page the window is wider: a link from a post must open in the
// evening of the same day and a few days later. Otherwise a reader following an
// announcement would get a 404.
$lookback = $eventId !== null
    ? $now->modify('-' . Config::eventLookbackDays() . ' days')
    : $now->modify('-' . Config::recentHours() . ' hours');
$events = $calendar->events($lookback, $periodEnd);
$error = $calendar->error();

$modules = Modules::boot($cache, [
    'lang' => Lang::current(),
    'siteName' => Config::siteName(),
    'now' => $now,
    'events' => $events,
    'error' => $error,
]);

// Страница события: адрес из публикации в соцсети. Событие ищется по короткому
// идентификатору среди уже прочитанных — отдельного запроса к источнику нет.
// An event page: the address used by a social post. The event is found by its
// short id among the ones already read — no extra request to the source.
if ($eventId !== null) {
    $event = Schedule::findById($events, $eventId);
    if ($event === null) {
        View::send('layout', [
            'title' => Lang::t('notfound.title') . ' · ' . Config::siteName(),
            'description' => Lang::t('notfound.text'),
            'body' => View::render('notfound'),
            'robots' => 'noindex',
        ], 404);
        exit;
    }
    $body = View::render('event', [
        'event' => $event,
        'categories' => $categories,
        'error' => $error,
    ]);
    $html = View::render('layout', [
        'title' => $event['summary'] . ' · ' . Config::siteName(),
        'description' => Schedule::tooltipText($event, $event['start']->format('Y-m-d')),
        'body' => $body,
        'wrap' => true,
    ]);
    if ($error === null) {
        $pages->put($scope, $html);
    }
    View::sendHtml($html, 200, $etag);
    exit;
}

if ($slug !== null) {
    $page = $modules->page($slug);
    if ($page === null) {
        // Модуль не подключён или не знает такого адреса — честная страница 404.
        // Мусорные адреса не кешируем: их может насыпать любой сканер.
        // The module is not installed or does not own the address — a real 404 page.
        // Junk addresses are not cached: any scanner can generate them.
        View::send('layout', [
            'title' => Lang::t('notfound.title') . ' · ' . Config::siteName(),
            'description' => Lang::t('notfound.text'),
            'body' => View::render('notfound'),
            'robots' => 'noindex',
        ], 404);
        exit;
    }
    $html = View::render('layout', [
        'title' => $page['title'] . ' · ' . Config::siteName(),
        'description' => $page['title'] . ' · ' . Config::siteName(),
        'body' => $page['body'],
        // Модуль отдаёт только тело, обёртку страницы даёт оболочка.
        // The module returns the body only; the shell supplies the page wrapper.
        'wrap' => true,
    ]);
    // Модуль с живыми данными (форма, счётчик, персональный вывод) объявляет
    // no_cache в своём ответе и кеш обходит.
    // A module with live data (a form, a counter, personal output) declares
    // no_cache in its answer and skips the cache.
    if (empty($page['no_cache'])) {
        $pages->put($scope, $html);
    }
    View::sendHtml($html, 200, $etag);
    exit;
}

$periodEvents = Schedule::inPeriod($events, $filters, $periodStart, $periodEnd);
$grouped = Schedule::groupByDate($periodEvents);
$featured = Schedule::featured($events, $filters, $now, Config::recentHours());

// Месяцы для сетки: пустой месяц пропускается, кроме текущего — иначе сетка выглядела бы сломанной.
// Months for the grid: an empty month is skipped except the current one, else the grid looks broken.
$months = [];
$monthStart = $currentMonthStart;
for ($index = 0; $index < Config::monthsToShow(); $index++) {
    $grid = Schedule::monthGrid($monthStart, $periodEvents, $now);
    if ($grid['hasEvents'] || Config::showEmptyMonths() || $index === 0) {
        $months[] = $grid;
    }
    $monthStart = $monthStart->modify('+1 month');
}

$body = View::render('schedule', [
    'now' => $now,
    'error' => $error,
    'featured' => $featured,
    'filters' => $filters,
    'view' => $view,
    'categories' => $categories,
    'grouped' => $grouped,
    'months' => $months,
    'titleWrap' => Config::titleWrap(),
    'weekStart' => Config::weekStart(),
]);

$html = View::render('layout', [
    'title' => Config::siteName(),
    'description' => Lang::t('meta.description', ['name' => Config::siteName()]),
    'body' => $body,
]);

// Страницу с ошибкой источника не кешируем: иначе сбой залип бы на всё время
// жизни и посетители видели бы сообщение об ошибке после её устранения.
// A page with a feed error is not cached: otherwise the failure would stick for
// the whole lifetime and visitors would see the error after it was fixed.
if ($error === null) {
    $pages->put($scope, $html);
}

View::sendHtml($html, 200, $etag);
