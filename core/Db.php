<?php
/**
 * Database access: one lazy connection, a prefix, and migrations owned by modules.
 * Доступ к базе: одно ленивое подключение, префикс и миграции, которыми владеют модули.
 *
 * The engine needs no database to show a schedule: everything the public page needs
 * lives in files. The database appears only for modules that keep growing data —
 * pages, news, people. So the connection is lazy and optional: with an empty DB_DSN
 * the site works exactly as before, and a module that needs storage reports it and
 * stays off instead of breaking the page.
 * Движку база не нужна, чтобы показать расписание: всё для публичной страницы лежит в
 * файлах. База появляется только у модулей, у которых данные растут — страницы, новости,
 * люди. Поэтому подключение ленивое и необязательное: с пустым DB_DSN сайт работает
 * ровно как раньше, а модуль, которому нужно хранилище, сообщает об этом и выключается,
 * вместо того чтобы ломать страницу.
 *
 * Why PDO and not an ORM: the engine ships as a folder to a parish that has no
 * composer packages of its own. PDO is in every PHP build, and three methods cover
 * everything a parish site does.
 * Почему PDO, а не ORM: движок ставится папкой в приход, у которого нет своих
 * composer-пакетов. PDO есть в любой сборке PHP, а трёх методов хватает всему, что делает
 * приходский сайт.
 */
declare(strict_types=1);

final class Db
{
    /** @var PDO|null|false false means "tried and failed": no second attempt per request */
    private static PDO|false|null $pdo = null;

    private static string $error = '';

    /**
     * Is a database configured at all? A module asks this before touching storage.
     * Настроена ли база вообще. Модуль спрашивает это до обращения к хранилищу.
     */
    public static function available(): bool
    {
        return trim(Config::string('DB_DSN')) !== '';
    }

    /**
     * The connection, or null when it is not configured or cannot be opened.
     * Соединение или null, когда оно не настроено или не открывается.
     *
     * A failed connection is remembered for the request: a broken host must not cost
     * one timeout per query.
     * Неудачное подключение запоминается на весь запрос: сломанный хост не должен
     * стоить таймаута на каждый запрос.
     */
    public static function pdo(): ?PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo === false ? null : self::$pdo;
        }
        if (!self::available()) {
            self::$pdo = false;
            return null;
        }
        try {
            $pdo = new PDO(
                Config::string('DB_DSN'),
                Config::string('DB_USER'),
                Config::string('DB_PASSWORD'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    // Короткий таймаут: страница не должна ждать минуту из-за базы.
                    // A short timeout: a page must not wait a minute because of the database.
                    PDO::ATTR_TIMEOUT => 5,
                ]
            );
            self::$pdo = $pdo;
            return $pdo;
        } catch (Throwable $e) {
            self::$error = $e->getMessage();
            self::$pdo = false;
            // Текст исключения может содержать DSN с паролем, поэтому в журнал идёт
            // только код ошибки SQLSTATE.
            // The exception text may carry a DSN with a password, so only the SQLSTATE
            // code reaches the log.
            self::log('database connection failed: ' . (string)($e->errorInfo[0] ?? 'unknown'));
            return null;
        }
    }

    /**
     * Table name with the configured prefix.
     * Имя таблицы с настроенным префиксом.
     */
    public static function table(string $name): string
    {
        $prefix = Config::string('DB_PREFIX', 'ps_');
        return $prefix . $name;
    }

    /**
     * Rows of a query.
     * Строки запроса.
     *
     * @param array<string|int, mixed> $params
     * @return list<array<string, mixed>>
     */
    public static function all(string $sql, array $params = []): array
    {
        $pdo = self::pdo();
        if ($pdo === null) {
            return [];
        }
        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            return $statement->fetchAll();
        } catch (Throwable $e) {
            self::fail('all', $e);
            return [];
        }
    }

    /**
     * First row, or null.
     * Первая строка или null.
     *
     * @param array<string|int, mixed> $params
     * @return array<string, mixed>|null
     */
    public static function one(string $sql, array $params = []): ?array
    {
        $pdo = self::pdo();
        if ($pdo === null) {
            return null;
        }
        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            $row = $statement->fetch();
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            self::fail('one', $e);
            return null;
        }
    }

    /**
     * First column of the first row, or null.
     * Первая колонка первой строки или null.
     *
     * @param array<string|int, mixed> $params
     */
    public static function scalar(string $sql, array $params = []): mixed
    {
        $pdo = self::pdo();
        if ($pdo === null) {
            return null;
        }
        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            $value = $statement->fetchColumn();
            return $value === false ? null : $value;
        } catch (Throwable $e) {
            self::fail('scalar', $e);
            return null;
        }
    }

    /**
     * Run a statement and return the affected row count.
     * Выполняет запрос и возвращает число затронутых строк.
     *
     * @param array<string|int, mixed> $params
     */
    public static function exec(string $sql, array $params = []): int
    {
        $pdo = self::pdo();
        if ($pdo === null) {
            return 0;
        }
        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            return $statement->rowCount();
        } catch (Throwable $e) {
            self::fail('exec', $e);
            return 0;
        }
    }

    /**
     * Last inserted id.
     * Идентификатор последней вставки.
     */
    public static function lastId(): int
    {
        $pdo = self::pdo();
        return $pdo === null ? 0 : (int)$pdo->lastInsertId();
    }

    /**
     * Apply a module's schema once per engine version it declares.
     * Применяет схему модуля один раз на объявленную им версию.
     *
     * The module brings its own CREATE TABLE and a version string. The engine keeps
     * one row per module and version, so a second request never runs DDL again and a
     * bumped version runs it once more — that is how a column gets added later.
     * The callable receives the table prefix and must be idempotent where it can:
     * CREATE TABLE IF NOT EXISTS, ALTER TABLE guarded by a column check.
     * Модуль приносит свой CREATE TABLE и строку версии. Движок хранит по строке на
     * модуль и версию, поэтому второй запрос не выполняет DDL снова, а поднятая версия
     * выполняет его ещё раз — так позже добавляется колонка. Callable получает префикс
     * таблиц и должен быть идемпотентным, где это возможно.
     */
    public static function migrate(string $module, string $version, callable $schema): bool
    {
        $pdo = self::pdo();
        if ($pdo === null) {
            return false;
        }
        $table = self::table('migrations');
        try {
            // Служебная таблица создаётся здесь, а не в установщике: модуль может
            // появиться на уже работающем сайте.
            // The bookkeeping table is created here rather than in the installer: a
            // module may arrive on a site that is already running.
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `' . $table . '` ('
                . ' `module` VARCHAR(64) NOT NULL,'
                . ' `version` VARCHAR(32) NOT NULL,'
                . ' `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
                . ' PRIMARY KEY (`module`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            $current = self::scalar(
                'SELECT `version` FROM `' . $table . '` WHERE `module` = ?',
                [$module]
            );
            if ((string)$current === $version) {
                return true;
            }
            $schema($pdo);
            self::exec(
                'INSERT INTO `' . $table . '` (`module`, `version`) VALUES (?, ?)'
                . ' ON DUPLICATE KEY UPDATE `version` = VALUES(`version`),'
                . ' `applied_at` = CURRENT_TIMESTAMP',
                [$module, $version]
            );
            return true;
        } catch (Throwable $e) {
            self::fail('migrate ' . $module, $e);
            return false;
        }
    }

    /**
     * Why the last call failed, for the panel. Never shown to a visitor.
     * Почему упал последний вызов, для панели. Посетителю не показывается.
     */
    public static function error(): string
    {
        return self::$error;
    }

    private static function fail(string $where, Throwable $e): void
    {
        $code = (string)($e instanceof PDOException ? ($e->errorInfo[0] ?? '') : '');
        self::$error = $where . ': ' . ($code !== '' ? $code : 'error');
        self::log('database ' . self::$error);
    }

    private static function log(string $message): void
    {
        // Журнал модулей принадлежит ядру и лежит рядом с остальными журналами.
        // The module log belongs to the core and lives next to the other logs.
        if (class_exists('Modules', false)) {
            try {
                Modules::instance()->log('core: ' . $message);
                return;
            } catch (Throwable) {
                // Ядро ещё не загружено — пишем в общий журнал.
                // The core is not booted yet — write to the shared log.
            }
        }
        $file = Config::path('logs') . '/modules.log';
        @file_put_contents(
            $file,
            '[' . date('c') . '] core: ' . $message . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}
