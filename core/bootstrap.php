<?php
/**
 * Engine bootstrap: paths, autoloading, configuration, runtime directories.
 * Загрузчик движка: пути, автозагрузка, конфигурация, рабочие каталоги.
 *
 * Include this file once, at the very top of every entry point (index.php, 404.php).
 * Подключается один раз, в самом начале каждой точки входа.
 */
declare(strict_types=1);

const ENGINE_NAME = 'Parish Schedule';
// Версия движка. Меняется при релизе: по ней ядро сбрасывает кеш фрагментов.
// Engine version. Bumped on release: the core resets cached fragments with it.
const ENGINE_VERSION = '0.1.0';

define('BASE_PATH', dirname(__DIR__));
// Каталог проекта — родитель этого файла, то есть место, где лежит config.php.
// The project directory — the parent of this file, where config.php lives.

spl_autoload_register(static function (string $class): void {
    // Классы ядра лежат по одному в core/Имя.php; имя проверяем, чтобы не искать по чужому пути.
    // Core classes live one per file in core/Name.php; the name is validated so no foreign path is searched.
    if (preg_match('~^[A-Za-z][A-Za-z0-9]*$~', $class) !== 1) {
        return;
    }
    $file = __DIR__ . '/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

if (!is_file(BASE_PATH . '/vendor/autoload.php')) {
    // Без зависимостей движок не разберёт .ics: говорим об этом прямо, а не белым экраном.
    // Without dependencies the engine cannot parse .ics: say so instead of showing a blank page.
    http_response_code(500);
    exit('Dependencies are missing. Run "composer install" in ' . BASE_PATH);
}
require BASE_PATH . '/vendor/autoload.php';

if (!is_file(BASE_PATH . '/config.php')) {
    // Конфига нет — первый запуск. В вебе отправляем в установщик, в консоли подсказываем команду.
    // No config yet — first run. In the web we redirect to the installer, in the console we print a hint.
    if (PHP_SAPI !== 'cli' && is_file(BASE_PATH . '/install.php')) {
        header('Location: install.php', true, 302);
        exit;
    }
    http_response_code(503);
    exit('Configuration missing. Copy config.example.php to config.php, or run install.php in a browser.');
}
require BASE_PATH . '/config.php';

foreach ([Config::path('cache'), Config::path('logs')] as $runtimeDir) {
    // Рабочие каталоги создаём при первом запуске: на новом хостинге их нет.
    // Runtime directories are created on first run: a fresh host does not have them.
    if (!is_dir($runtimeDir)) {
        @mkdir($runtimeDir, 0775, true);
    }
}

date_default_timezone_set(Config::timezone()->getName());
// Часовой пояс задаётся в конфиге, а не в php.ini: результат не зависит от настроек сервера.
// The time zone comes from the config, not php.ini: the result never depends on the server setup.

error_reporting(E_ALL);
ini_set('display_errors', Config::debug() ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', Config::path('logs') . '/php.log');
// Ошибки пишем в файл, а посетителю показываем только при включённом отладчике.
// Errors go to a file; a visitor sees them only when debugging is on.

Lang::init(Config::string('LANGUAGE', 'ru'));

define('APP_PAGE', true);
// Метка «страницу собрал движок». Её проверяют подключаемые файлы (счётчики, шаблоны),
// чтобы при прямом обращении отдать 404 вместо куска страницы.
// The "the engine rendered the page" marker. Includable files (counters, templates) check it
// and answer 404 when requested directly instead of serving a fragment.

/**
 * Escape a value for HTML output.
 * Экранирование значения для вывода в HTML.
 */
function h(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
