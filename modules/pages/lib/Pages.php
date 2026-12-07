<?php
/**
 * Pages kept in the database: "О нас", "Контакты", "Пожертвования" — anything a parish
 * wants to say beyond the schedule.
 * Страницы в базе: «О нас», «Контакты», «Пожертвования» — всё, что приход хочет
 * сказать сверх расписания.
 *
 * Why a database and not a file per page: a page is edited by a person in the panel,
 * not by a developer in an editor. A file would make every small correction a deploy.
 * Почему база, а не файл на страницу: страницу правит человек в панели, а не
 * разработчик в редакторе. Файл превратил бы каждую мелкую правку в выкладку.
 *
 * The module keeps everything of its own: the schema, the rendering, the panel tab.
 * The engine knows none of its names — it only hands over an unknown slug and lets the
 * module answer or refuse.
 * Модуль держит всё своё: схему, вывод, вкладку панели. Ядро не знает его имён — оно
 * только отдаёт неизвестный адрес и позволяет модулю ответить или отказаться.
 */
declare(strict_types=1);

final class Pages
{
    /** Версия схемы: меняется вместе с DDL, чтобы миграция применилась снова. */
    private const SCHEMA_VERSION = '1';

    /**
     * Make sure the table exists. Safe to call on every request: Db::migrate keeps one
     * row per module and version and runs DDL only when the version differs.
     * Убеждается, что таблица есть. Вызывать можно на каждом запросе: Db::migrate
     * хранит строку на модуль и версию и выполняет DDL только при смене версии.
     */
    public static function boot(): bool
    {
        if (!Db::available()) {
            return false;
        }
        return Db::migrate('pages', self::SCHEMA_VERSION, static function (PDO $pdo): void {
            $table = Db::table('pages');
            // MySQL 5.7: utf8mb4_unicode_ci, а не 0900_ai_ci — второй есть только с 8.0.
            // MySQL 5.7: utf8mb4_unicode_ci rather than 0900_ai_ci, which needs 8.0.
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `' . $table . '` ('
                . ' `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
                . ' `slug` VARCHAR(64) NOT NULL,'
                . ' `title` VARCHAR(200) NOT NULL,'
                . ' `body` MEDIUMTEXT NOT NULL,'
                . ' `description` VARCHAR(300) NOT NULL DEFAULT \'\','
                . ' `published` TINYINT(1) NOT NULL DEFAULT 1,'
                . ' `in_menu` TINYINT(1) NOT NULL DEFAULT 0,'
                . ' `position` INT NOT NULL DEFAULT 0,'
                . ' `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'
                . '   ON UPDATE CURRENT_TIMESTAMP,'
                . ' PRIMARY KEY (`id`),'
                . ' UNIQUE KEY `slug` (`slug`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        });
    }

    /**
     * A published page by its address, or null.
     * Опубликованная страница по адресу или null.
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $slug): ?array
    {
        if (!self::boot()) {
            return null;
        }
        return Db::one(
            'SELECT * FROM `' . Db::table('pages') . '` WHERE `slug` = ? AND `published` = 1',
            [$slug]
        );
    }

    /**
     * A page by id, published or not — the panel edits drafts too.
     * Страница по id, опубликованная или нет — панель правит и черновики.
     *
     * @return array<string, mixed>|null
     */
    public static function byId(int $id): ?array
    {
        if (!self::boot()) {
            return null;
        }
        return Db::one('SELECT * FROM `' . Db::table('pages') . '` WHERE `id` = ?', [$id]);
    }

    /**
     * Every page for the panel, newest edits first.
     * Все страницы для панели, свежие правки сверху.
     *
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        if (!self::boot()) {
            return [];
        }
        return Db::all(
            'SELECT * FROM `' . Db::table('pages') . '`'
            . ' ORDER BY `position` ASC, `slug` ASC'
        );
    }

    /**
     * Fingerprint of the stored pages: changes on every write, delete and publish.
     * Отпечаток хранимых страниц: меняется при каждой записи, удалении и публикации.
     *
     * The engine puts this into the fragment cache key. It is one cheap query over a
     * table with a handful of rows, and it is the difference between "my edit is live"
     * and "my edit appears in an hour".
     * Движок кладёт это в ключ кеша фрагментов. Это один дешёвый запрос по таблице с
     * десятком строк, и именно он отличает «правка видна» от «правка появится через час».
     */
    public static function stamp(): string
    {
        if (!Db::available() || !self::boot()) {
            return 'none';
        }
        $row = Db::one(
            'SELECT COUNT(*) AS `total`, IFNULL(MAX(UNIX_TIMESTAMP(`updated_at`)), 0) AS `last`'
            . ' FROM `' . Db::table('pages') . '`'
        );
        return (string)($row['total'] ?? '0') . '-' . (string)($row['last'] ?? '0');
    }

    /**
     * Pages shown in the site menu.
     * Страницы, которые показываются в меню сайта.
     *
     * @return list<array<string, mixed>>
     */
    public static function menu(): array
    {
        if (!self::boot()) {
            return [];
        }
        return Db::all(
            'SELECT `slug`, `title` FROM `' . Db::table('pages') . '`'
            . ' WHERE `published` = 1 AND `in_menu` = 1'
            . ' ORDER BY `position` ASC, `slug` ASC'
        );
    }

    /**
     * Create or update a page. Returns null on success, or an error key for the panel.
     * Создаёт или правит страницу. Возвращает null при успехе или ключ ошибки для панели.
     *
     * @param array<string, mixed> $data
     */
    public static function save(array $data): ?string
    {
        if (!self::boot()) {
            return 'db';
        }
        $id = (int)($data['id'] ?? 0);
        $slug = self::slug((string)($data['slug'] ?? ''));
        $title = trim((string)($data['title'] ?? ''));
        $body = (string)($data['body'] ?? '');

        if ($slug === '') {
            return 'slug';
        }
        if ($title === '') {
            return 'title';
        }
        // Адрес страницы не должен совпасть с адресом модуля: иначе страница
        // перекроет «Пожертвования» или «Войти» и станет непонятно, кто отвечает.
        // A page address must not collide with a module address: otherwise the page
        // shadows "Donations" or the panel and nobody can tell who answers.
        $taken = Db::scalar(
            'SELECT `id` FROM `' . Db::table('pages') . '` WHERE `slug` = ? AND `id` <> ?',
            [$slug, $id]
        );
        if ($taken !== null) {
            return 'taken';
        }

        $fields = [
            'slug' => $slug,
            'title' => mb_substr($title, 0, 200),
            'body' => $body,
            'description' => mb_substr(trim((string)($data['description'] ?? '')), 0, 300),
            'published' => !empty($data['published']) ? 1 : 0,
            'in_menu' => !empty($data['in_menu']) ? 1 : 0,
            'position' => (int)($data['position'] ?? 0),
        ];

        $table = Db::table('pages');
        if ($id > 0) {
            Db::exec(
                'UPDATE `' . $table . '` SET `slug` = ?, `title` = ?, `body` = ?,'
                . ' `description` = ?, `published` = ?, `in_menu` = ?, `position` = ?'
                . ' WHERE `id` = ?',
                [...array_values($fields), $id]
            );
            self::forget();
            return null;
        }
        Db::exec(
            'INSERT INTO `' . $table . '`'
            . ' (`slug`, `title`, `body`, `description`, `published`, `in_menu`, `position`)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)',
            array_values($fields)
        );
        self::forget();
        return Db::lastId() > 0 ? null : 'db';
    }

    /**
     * Drop cached pages after a change.
     * Сбрасывает закешированные страницы после изменения.
     *
     * The page cache key is built from files — config, modules, the feed — and knows
     * nothing about rows in a database. Without this call an edited page would stay
     * the old one until the cache expired, which is exactly the bug the owner would
     * report as "my change did not save".
     * Ключ кеша страниц строится по файлам — конфиг, модули, поток — и ничего не знает
     * о строках в базе. Без этого вызова правка показывалась бы старой до истечения
     * срока, и владелец сообщил бы именно об этом: «изменение не сохранилось».
     */
    private static function forget(): void
    {
        try {
            (new PageCache(Config::path('cache')))->flush();
        } catch (Throwable $e) {
            // Кеш — не причина отказывать в сохранении: строки уже записаны.
            // A cache is no reason to refuse a save: the rows are already written.
            Modules::instance()->log('pages: cache flush failed: ' . $e->getMessage());
        }
    }

    /**
     * Remove a page.
     * Удаляет страницу.
     */
    public static function delete(int $id): void
    {
        if (!self::boot() || $id < 1) {
            return;
        }
        Db::exec('DELETE FROM `' . Db::table('pages') . '` WHERE `id` = ?', [$id]);
        self::forget();
    }

    /**
     * Turn any input into a safe address segment.
     * Превращает любой ввод в безопасный сегмент адреса.
     *
     * A Cyrillic title gives "o-nas" only through the map below; for anything else
     * the admin types the address by hand — guessing a transliteration is worse than
     * asking.
     * Кириллический заголовок даёт «o-nas» только через карту ниже; в остальных случаях
     * адрес владелец вписывает руками — угадывать транслитерацию хуже, чем спросить.
     */
    public static function slug(string $value): string
    {
        $value = trim(mb_strtolower($value));
        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e',
            'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k',
            'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
            'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'ts',
            'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '',
            'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        ];
        $value = strtr($value, $map);
        $value = (string)preg_replace('~[^a-z0-9]+~', '-', $value);
        return trim($value, '-');
    }

    /**
     * Render the stored text to safe HTML.
     * Превращает сохранённый текст в безопасный HTML.
     *
     * The text is not HTML and is never trusted as HTML: a parish volunteer should not
     * need to know what a script tag is, and the panel has no way to check pasted markup.
     * So the format is a tiny subset of markdown, every value is escaped first, and only
     * the tags built here reach the page.
     * Текст — не HTML и никогда не считается HTML: приходской доброволец не должен
     * знать, что такое script, а панель не может проверить вставленную разметку.
     * Поэтому формат — крошечное подмножество markdown, каждое значение сначала
     * экранируется, и на страницу попадают только теги, собранные здесь.
     */
    public static function renderText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return '';
        }
        $blocks = preg_split("~\n{2,}~", $text) ?: [];
        $html = '';
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            $lines = explode("\n", $block);
            $first = $lines[0];

            if (preg_match('~^###\s+(.+)$~u', $first, $m) === 1) {
                $html .= '<h3>' . self::inline($m[1]) . '</h3>';
                $rest = array_slice($lines, 1);
                $html .= self::paragraph($rest);
                continue;
            }
            if (preg_match('~^##\s+(.+)$~u', $first, $m) === 1) {
                $html .= '<h2>' . self::inline($m[1]) . '</h2>';
                $html .= self::paragraph(array_slice($lines, 1));
                continue;
            }
            if (preg_match('~^#\s+(.+)$~u', $first, $m) === 1) {
                $html .= '<h2>' . self::inline($m[1]) . '</h2>';
                $html .= self::paragraph(array_slice($lines, 1));
                continue;
            }
            if (preg_match('~^>\s?~u', $first) === 1) {
                $quote = [];
                foreach ($lines as $line) {
                    $quote[] = preg_replace('~^>\s?~u', '', $line);
                }
                $html .= '<blockquote>' . self::paragraph($quote) . '</blockquote>';
                continue;
            }
            if (preg_match('~^[-*]\s+~u', $first) === 1) {
                $html .= '<ul>';
                foreach ($lines as $line) {
                    if (preg_match('~^[-*]\s+(.+)$~u', $line, $m) === 1) {
                        $html .= '<li>' . self::inline($m[1]) . '</li>';
                    }
                }
                $html .= '</ul>';
                continue;
            }
            if (preg_match('~^\d+\.\s+~u', $first) === 1) {
                $html .= '<ol>';
                foreach ($lines as $line) {
                    if (preg_match('~^\d+\.\s+(.+)$~u', $line, $m) === 1) {
                        $html .= '<li>' . self::inline($m[1]) . '</li>';
                    }
                }
                $html .= '</ol>';
                continue;
            }
            $html .= self::paragraph($lines);
        }
        return $html;
    }

    /**
     * @param list<string> $lines
     */
    private static function paragraph(array $lines): string
    {
        $lines = array_values(array_filter($lines, static fn(string $line): bool => trim($line) !== ''));
        if ($lines === []) {
            return '';
        }
        return '<p>' . implode('<br>', array_map([self::class, 'inline'], $lines)) . '</p>';
    }

    /**
     * Inline markup: bold, italic, code and links. Everything is escaped first.
     * Строчная разметка: жирный, курсив, код и ссылки. Всё сначала экранируется.
     */
    private static function inline(string $line): string
    {
        $safe = h($line);
        // Ссылка: [текст](https://адрес). Допустимы только http и https — иначе
        // javascript: стал бы кликабельным.
        // A link: [text](https://address). Only http and https are allowed — otherwise
        // javascript: would become clickable.
        $safe = (string)preg_replace_callback(
            '~\[([^\]]{1,200})\]\((https?://[^\s)]{1,500})\)~u',
            static fn(array $m): string => '<a href="' . $m[2] . '" rel="noopener noreferrer nofollow">'
                . $m[1] . '</a>',
            $safe
        );
        $safe = (string)preg_replace('~\*\*([^*]{1,300})\*\*~u', '<strong>$1</strong>', $safe);
        $safe = (string)preg_replace('~(?<!\*)\*([^*\n]{1,300})\*(?!\*)~u', '<em>$1</em>', $safe);
        return (string)preg_replace('~`([^`]{1,200})`~u', '<code>$1</code>', $safe);
    }
}
