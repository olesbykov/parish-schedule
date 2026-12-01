<?php
/**
 * Front controller: reads the feed, prepares the page and hands it to the theme.
 * Фронт-контроллер: читает поток, готовит страницу и передаёт её теме.
 *
 * The order matters: parameters are validated first, then the feed is read, then the
 * module page is resolved — so a request for a page nobody owns costs nothing extra.
 * Порядок важен: сначала проверяются параметры, затем читается поток, затем ищется
 * страница модуля — запрос к несуществующей странице не тратит лишнего.
 */
declare(strict_types=1);

require __DIR__ . '/core/bootstrap.php';

$now = new DateTimeImmutable('now', Config::timezone());
$cache = new Cache(Config::path('cache'));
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
$events = $calendar->events($now->modify('-' . Config::recentHours() . ' hours'), $periodEnd);
$error = $calendar->error();

$categories = Config::categories();
$filters = Request::filters(array_keys($categories));
$view = Request::view();

$modules = Modules::boot($cache, [
    'lang' => Lang::current(),
    'siteName' => Config::siteName(),
    'now' => $now,
    'events' => $events,
    'error' => $error,
]);

$slug = Request::page();
if ($slug !== null) {
    $page = $modules->page($slug);
    if ($page === null) {
        // Модуль не подключён или не знает такого адреса — честная страница 404.
        // The module is not installed or does not own the address — a real 404 page.
        View::send('layout', [
            'title' => Lang::t('notfound.title') . ' · ' . Config::siteName(),
            'description' => Lang::t('notfound.text'),
            'body' => View::render('notfound'),
            'robots' => 'noindex',
        ], 404);
        exit;
    }
    View::send('layout', [
        'title' => $page['title'] . ' · ' . Config::siteName(),
        'description' => $page['title'] . ' · ' . Config::siteName(),
        'body' => $page['body'],
        // Модуль отдаёт только тело, обёртку страницы даёт оболочка.
        // The module returns the body only; the shell supplies the page wrapper.
        'wrap' => true,
    ]);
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

View::send('layout', [
    'title' => Config::siteName(),
    'description' => Lang::t('meta.description', ['name' => Config::siteName()]),
    'body' => $body,
]);
