<?php
/**
 * News kept in the database: announcements that have a date and go stale.
 * Новости в базе: объявления, у которых есть дата и которые устаревают.
 *
 * Why separate from pages: a page is a permanent text ("who we are"), a news item
 * belongs to a moment ("the trip moved to Saturday"). A list sorted by date needs
 * its own table and its own addresses, and an old item must be able to drop out of
 * the list without being deleted.
 * Почему отдельно от страниц: страница — постоянный текст («кто мы»), новость
 * принадлежит моменту («поездка перенесена на субботу»). Списку по дате нужна своя
 * таблица и свои адреса, а старая новость должна уметь выпасть из списка, не будучи
 * удалённой.
 *
 * The module owns its table, its rendering and its panel tab. The engine knows no
 * names here: it hands over an address like "news/trip" and the module answers.
 * Модуль держит свою таблицу, свой вывод и свою вкладку панели. Ядро не знает
 * здешних имён: оно отдаёт адрес вида «news/trip», а отвечает модуль.
 */
declare(strict_types=1);

final class News
{
    /** Schema version: bump together with the DDL so the migration runs again. */
    private const SCHEMA_VERSION = '1';

    /** How many items one page of the list holds. */
    private const PER_PAGE = 10;

    /**
     * Make sure the table exists. Safe on every request: Db::migrate runs DDL only
     * when the declared version changes.
     * Убеждается, что таблица есть. Безопасно на каждом запросе: Db::migrate
     * выполняет DDL только при смене объявленной версии.
     */
    public static function boot(): bool
    {
        if (!Db::available()) {
            return false;
        }
        return Db::migrate('news', self::SCHEMA_VERSION, static function (PDO $pdo): void {
            $table = Db::table('news');
            // MySQL 5.7 is what a parish host gives: utf8mb4_unicode_ci, not 0900_ai_ci.
            // MySQL 5.7 — то, что даёт приходский хостинг: utf8mb4_unicode_ci, не 0900_ai_ci.
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `' . $table . '` ('
                . ' `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
                . ' `slug` VARCHAR(64) NOT NULL,'
                . ' `title` VARCHAR(200) NOT NULL,'
                . ' `excerpt` VARCHAR(300) NOT NULL DEFAULT \'\','
                . ' `body` MEDIUMTEXT NOT NULL,'
                . ' `image` VARCHAR(255) NOT NULL DEFAULT \'\','
                . ' `published` TINYINT(1) NOT NULL DEFAULT 1,'
                . ' `published_at` DATETIME NULL,'
                . ' `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'
                . '   ON UPDATE CURRENT_TIMESTAMP,'
                . ' PRIMARY KEY (`id`),'
                . ' UNIQUE KEY `slug` (`slug`),'
                . ' KEY `feed` (`published`, `published_at`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        });
    }

    /**
     * Published items, newest first.
     * Опубликованные новости, свежие сверху.
     *
     * @return list<array<string, mixed>>
     */
    public static function page(int $page = 1): array
    {
        if (!self::boot()) {
            return [];
        }
        $page = max(1, $page);
        $offset = ($page - 1) * self::PER_PAGE;
        return Db::all(
            'SELECT * FROM `' . Db::table('news') . '`'
            . ' WHERE `published` = 1'
            . ' ORDER BY `published_at` IS NULL, `published_at` DESC, `id` DESC'
            . ' LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset
        );
    }

    /**
     * How many pages the list has, so the template can show "next".
     * Сколько страниц в списке — шаблону нужен признак «есть ещё».
     */
    public static function pages(): int
    {
        if (!self::boot()) {
            return 0;
        }
        $total = (int)Db::scalar(
            'SELECT COUNT(*) FROM `' . Db::table('news') . '` WHERE `published` = 1'
        );
        return $total > 0 ? (int)ceil($total / self::PER_PAGE) : 0;
    }

    /**
     * One published item by address, or null.
     * Одна опубликованная новость по адресу или null.
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $slug): ?array
    {
        if (!self::boot()) {
            return null;
        }
        return Db::one(
            'SELECT * FROM `' . Db::table('news') . '` WHERE `slug` = ? AND `published` = 1',
            [$slug]
        );
    }

    /**
     * One item by id, drafts included — the panel edits them too.
     * Новость по id вместе с черновиками — панель правит и их.
     *
     * @return array<string, mixed>|null
     */
    public static function byId(int $id): ?array
    {
        if (!self::boot()) {
            return null;
        }
        return Db::one('SELECT * FROM `' . Db::table('news') . '` WHERE `id` = ?', [$id]);
    }

    /**
     * Everything for the panel, newest first.
     * Всё для панели, свежие сверху.
     *
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        if (!self::boot()) {
            return [];
        }
        return Db::all(
            'SELECT * FROM `' . Db::table('news') . '`'
            . ' ORDER BY `published_at` IS NULL, `published_at` DESC, `id` DESC'
        );
    }

    /**
     * The newest published items, for a block on the main page.
     * Свежие опубликованные новости — для блока на главной.
     *
     * @return list<array<string, mixed>>
     */
    public static function latest(int $limit = 3): array
    {
        if (!self::boot()) {
            return [];
        }
        $limit = max(1, min(20, $limit));
        return Db::all(
            'SELECT * FROM `' . Db::table('news') . '`'
            . ' WHERE `published` = 1'
            . ' ORDER BY `published_at` IS NULL, `published_at` DESC, `id` DESC'
            . ' LIMIT ' . $limit
        );
    }

    /**
     * Fingerprint of the stored items for the fragment cache key.
     * Отпечаток хранимых новостей для ключа кеша фрагментов.
     *
     * Without it an edited item would stay the old one until the ttl expired, which
     * the owner would report as "my change did not save".
     * Без него правка показывалась бы старой до истечения срока, и владелец сказал бы
     * «изменение не сохранилось».
     */
    public static function stamp(): string
    {
        if (!Db::available() || !self::boot()) {
            return 'none';
        }
        $row = Db::one(
            'SELECT COUNT(*) AS `total`, IFNULL(MAX(UNIX_TIMESTAMP(`updated_at`)), 0) AS `last`'
            . ' FROM `' . Db::table('news') . '`'
        );
        return (string)($row['total'] ?? '0') . '-' . (string)($row['last'] ?? '0');
    }

    /**
     * Create or update an item. Null on success, or an error key for the panel.
     * Создаёт или правит новость. null при успехе или ключ ошибки для панели.
     *
     * @param array<string, mixed> $data
     */
    public static function save(array $data): ?string
    {
        if (!self::boot()) {
            return 'db';
        }
        $id = (int)($data['id'] ?? 0);
        $slug = Slug::make((string)($data['slug'] ?? ''), 64);
        $title = trim((string)($data['title'] ?? ''));
        $body = (string)($data['body'] ?? '');

        if ($slug === '') {
            return 'slug';
        }
        if ($title === '') {
            return 'title';
        }
        // An item lives under news/<slug>, and the address must stay unique: two items
        // with one address would make the second unreachable.
        // Новость живёт по адресу news/<slug>, и адрес обязан быть уникальным: две
        // новости с одним адресом сделали бы вторую недоступной.
        $taken = Db::scalar(
            'SELECT `id` FROM `' . Db::table('news') . '` WHERE `slug` = ? AND `id` <> ?',
            [$slug, $id]
        );
        if ($taken !== null) {
            return 'taken';
        }

        // An empty date means "today": a volunteer writing an announcement should not
        // have to fill a date field before the item is visible.
        // Пустая дата означает «сегодня»: добровольцу, пишущему объявление, не нужно
        // заполнять поле даты, чтобы новость стала видна.
        $when = trim((string)($data['published_at'] ?? ''));
        $stamp = $when !== '' ? date('Y-m-d H:i:s', (int)strtotime($when)) : date('Y-m-d H:i:s');

        $fields = [
            'slug' => $slug,
            'title' => mb_substr($title, 0, 200),
            'excerpt' => mb_substr(trim((string)($data['excerpt'] ?? '')), 0, 300),
            'body' => $body,
            'image' => mb_substr(trim((string)($data['image'] ?? '')), 0, 255),
            'published' => !empty($data['published']) ? 1 : 0,
            'published_at' => $stamp,
        ];

        $table = Db::table('news');
        if ($id > 0) {
            Db::exec(
                'UPDATE `' . $table . '` SET `slug` = ?, `title` = ?, `excerpt` = ?,'
                . ' `body` = ?, `image` = ?, `published` = ?, `published_at` = ?'
                . ' WHERE `id` = ?',
                [...array_values($fields), $id]
            );
            self::forget();
            return null;
        }
        Db::exec(
            'INSERT INTO `' . $table . '`'
            . ' (`slug`, `title`, `excerpt`, `body`, `image`, `published`, `published_at`)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)',
            array_values($fields)
        );
        self::forget();
        return Db::lastId() > 0 ? null : 'db';
    }

    /**
     * Remove an item.
     * Удаляет новость.
     */
    public static function delete(int $id): void
    {
        if (!self::boot() || $id < 1) {
            return;
        }
        Db::exec('DELETE FROM `' . Db::table('news') . '` WHERE `id` = ?', [$id]);
        self::forget();
    }

    /**
     * Drop the page cache after a change: its key is built from files and knows
     * nothing about rows in a database.
     * Сбрасывает кеш страниц после изменения: его ключ строится по файлам и ничего
     * не знает о строках в базе.
     */
    private static function forget(): void
    {
        try {
            (new PageCache(Config::path('cache')))->flush();
        } catch (Throwable $e) {
            Modules::instance()->log('news: cache flush failed: ' . $e->getMessage());
        }
    }

    /**
     * "news/trip" → "trip": the address the table stores.
     * «news/trip» → «trip»: адрес, который хранится в таблице.
     *
     * The engine hands the whole segment over, prefix included, because the same
     * callback answers for `?p=news/<slug>` and nothing else.
     * Ядро отдаёт сегмент целиком, вместе с префиксом: этот обратный вызов отвечает
     * только за `?p=news/<slug>` и больше ни за что.
     */
    public static function slugOf(string $slug): string
    {
        $slug = trim($slug);
        if (str_starts_with($slug, 'news/')) {
            return substr($slug, 5);
        }
        return $slug;
    }

    /**
     * A short text for the list and the link card.
     * Короткий текст для списка и карточки ссылки.
     */
    public static function summary(array $item): string
    {
        $excerpt = trim((string)($item['excerpt'] ?? ''));
        if ($excerpt !== '') {
            return $excerpt;
        }
        return Text::plain((string)($item['body'] ?? ''), 200);
    }

    /**
     * Render the stored text to safe HTML, with the core renderer.
     * Превращает сохранённый текст в безопасный HTML рендером ядра.
     */
    public static function renderText(string $text): string
    {
        return Text::toHtml($text);
    }

    /**
     * Publication date as a DateTimeImmutable, or null.
     * Дата публикации как DateTimeImmutable или null.
     */
    public static function date(array $item): ?DateTimeImmutable
    {
        $stamp = trim((string)($item['published_at'] ?? ''));
        if ($stamp === '') {
            return null;
        }
        $parsed = date_create_immutable($stamp, Config::timezone());
        return $parsed === false ? null : $parsed;
    }
}
