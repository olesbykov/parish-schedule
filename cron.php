<?php
/**
 * Scheduled jobs: the entry point a cron entry calls.
 * Плановые задачи: точка входа, которую вызывает запись в cron.
 *
 * Why a separate entry point instead of doing the work during a page view: a post that
 * must go out at 09:00 cannot depend on somebody opening the site at 09:00. A page view
 * also must never send anything — a visitor would wait for the network of a social
 * network and a repeated refresh would repeat the post.
 * Почему отдельная точка входа, а не работа во время просмотра страницы: пост, который
 * должен уйти в 09:00, не может зависеть от того, что кто-то откроет сайт в 09:00.
 * К тому же просмотр страницы никогда не должен ничего отправлять — посетитель ждал бы
 * сеть соцсети, а повторное обновление повторяло бы публикацию.
 *
 * Two ways to call it / Два способа вызова:
 *   CLI:  php cron.php posting:run
 *   HTTP: https://example.org/cron.php?task=posting:run&key=CRON_KEY
 *
 * Without CRON_KEY the HTTP route answers 404: an open address that posts to a social
 * network on demand is an invitation to spam.
 * Без CRON_KEY адрес по HTTP отвечает 404: открытый адрес, который по запросу публикует
 * в соцсеть, — это приглашение к спаму.
 *
 * Exit code is 0 when every task ran, 1 when at least one failed, so a monitoring system
 * or cron mail notices a broken channel.
 * Код возврата 0, когда все задачи отработали, 1 — когда хоть одна упала: так система
 * мониторинга или письмо от cron заметит сломанный канал.
 */
declare(strict_types=1);

require __DIR__ . '/core/bootstrap.php';

$cli = PHP_SAPI === 'cli';

if (!$cli) {
    $expected = Config::string('CRON_KEY');
    $given = isset($_GET['key']) && is_string($_GET['key']) ? $_GET['key'] : '';
    // hash_equals сравнивает за постоянное время: по времени ответа нельзя подобрать ключ.
    // hash_equals compares in constant time: the key cannot be guessed from the response time.
    if ($expected === '' || $given === '' || !hash_equals($expected, $given)) {
        // 404, а не 403: не подтверждаем существование служебного адреса.
        // 404 rather than 403: the existence of a service address is not confirmed.
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$output = static function (string $line) use ($cli): void {
    echo $line, $cli ? PHP_EOL : "\n";
    // В вебе строку отдаём сразу: длинная задача не должна выглядеть как зависший запрос.
    // On the web the line is flushed at once: a long task must not look like a hung request.
    if (!$cli && function_exists('flush')) {
        @flush();
    }
};

// Задачу можно не указывать: тогда берётся первая объявленная модулями. Жёсткое
// «posting:run» здесь означало, что движок знает имя чужой задачи, а установка
// без модуля постинга падала бы с «unknown task» на каждом запуске cron.
// The task may be omitted: then the first one declared by modules is taken. A
// hard-wired "posting:run" meant the engine knew a foreign task name, and an
// installation without the posting module failed with "unknown task" on every
// cron run.
$task = $cli
    ? (string)($argv[1] ?? '')
    : (string)($_GET['task'] ?? '');

// Одна задача за раз. Две одновременные копии постинга отправили бы одно и то же дважды,
// поэтому второй запуск не ждёт, а сразу выходит с отказом.
// One task at a time. Two overlapping copies of posting would send the same thing twice,
// so the second run does not wait but exits at once with a refusal.
$lockFile = Config::path('logs') . '/cron.lock';
$lock = @fopen($lockFile, 'c');
if ($lock === false) {
    $output('lock: cannot open ' . $lockFile);
    exit(1);
}
if (!@flock($lock, LOCK_EX | LOCK_NB)) {
    $output('busy: another run is in progress, skipped');
    @fclose($lock);
    exit(0);
}

try {
    $cache = new Cache(Config::path('cache'));
    $now = new DateTimeImmutable('now', Config::timezone());

    // Горизонт чтения календаря: напоминания смотрят вперёд, поэтому период шире месяца.
    // The feed reading horizon: reminders look ahead, so the period is wider than a month.
    $horizon = max(1, Config::int('CRON_HORIZON_DAYS', 45));
    $calendar = new Calendar($cache);
    $events = $calendar->events($now->modify('-1 day'), $now->modify('+' . $horizon . ' days'));

    $modules = Modules::boot($cache, [
        'lang' => Lang::current(),
        'siteName' => Config::siteName(),
        'now' => $now,
        'events' => $events,
        'error' => $calendar->error(),
        'cron' => true,
    ]);

    $tasks = $modules->tasks();
    if ($task === '') {
        // Порядок объявления задаёт модуль, а не движок: первая задача — та,
        // которую модули считают основной.
        // The order comes from the modules, not the engine: the first task is the
        // one the modules consider the main one.
        $task = (string)(array_key_first($tasks) ?? '');
    }
    if (!isset($tasks[$task])) {
        $known = implode(', ', array_keys($tasks)) ?: 'none';
        $output(($task === '' ? 'no task declared' : 'unknown task: ' . $task) . ' (known: ' . $known . ')');
        exit(1);
    }

    // Ошибку источника видно в отчёте: иначе «ничего не отправилось» приходит без причины.
    // A feed error is visible in the report: otherwise "nothing was sent" arrives without a reason.
    if ($calendar->error() !== null) {
        $output('calendar: ' . $calendar->errorDetail());
    }

    // Контекст задачи: те же данные, что получает модуль на странице, плюс список каналов.
    // Планировщик не знает, что делает задача, но знает, что ей нужно от сайта.
    // The task context: the same data a module gets on a page, plus the channel list.
    // The scheduler does not know what a task does, but it knows what the task needs from the site.
    $context = [
        'now' => $now,
        'events' => $events,
        'siteName' => Config::siteName(),
        'lang' => Lang::current(),
        'error' => $calendar->error(),
        'channels' => $modules->channels(),
    ];

    $report = (string)$tasks[$task]['run'](static function (string $line) use ($output): void {
        $output($line);
    }, $context);
    if ($report !== '') {
        $output($report);
    }
    $output('ok: ' . $task);
    exit(0);
} catch (Throwable $e) {
    // Посетителю такое не показываем никогда; в cron это единственный способ узнать причину.
    // A visitor never sees this; in cron it is the only way to learn the reason.
    $output('failed: ' . $e->getMessage());
    @file_put_contents(
        Config::path('logs') . '/cron.log',
        sprintf("[%s] %s: %s\n", date('c'), $task, $e->getMessage()),
        FILE_APPEND | LOCK_EX
    );
    exit(1);
} finally {
    @flock($lock, LOCK_UN);
    @fclose($lock);
}
