<?php
/**
 * 404 entry point. Apache sends unknown addresses here (ErrorDocument), and a module page
 * that nobody owns ends up here too.
 * Точка входа 404: сюда Apache отправляет неизвестные адреса (ErrorDocument), и сюда же
 * попадает страница-модуль, которой никто не владеет.
 */
declare(strict_types=1);

require __DIR__ . '/core/bootstrap.php';

$now = new DateTimeImmutable('now', Config::timezone());
$cache = new Cache(Config::path('cache'));

// Календарь на странице ошибки не читаем: 404 не должен стоить запроса к источнику.
// The feed is not read on an error page: a 404 must not cost a request to the source.
Modules::boot($cache, [
    'lang' => Lang::current(),
    'siteName' => Config::siteName(),
    'now' => $now,
    'events' => [],
    'error' => null,
]);

View::send('layout', [
    'title' => Lang::t('notfound.title') . ' · ' . Config::siteName(),
    'description' => Lang::t('notfound.text'),
    'body' => View::render('notfound'),
    'robots' => 'noindex',
    'show_nav' => Config::notFoundShowMenu(),
    'show_footer' => Config::notFoundShowCopyright(),
], 404);
