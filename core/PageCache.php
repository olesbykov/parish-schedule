<?php
/**
 * Whole-page cache: the finished HTML of a page, not just its fragments.
 * Кеш страницы целиком: готовый HTML, а не только фрагменты.
 *
 * Why it exists: a page with several hundred events costs about 150 ms, and
 * four fifths of that is work nobody asked for — parsing the feed, expanding
 * repeats and rendering the same markup again. The page changes only when the
 * feed, the config or the templates change, so it can be stored as a file.
 * Зачем он нужен: страница с несколькими сотнями событий стоит около 150 мс,
 * и четыре пятых этого времени уходит на работу, которую никто не просил, —
 * разбор потока, раскрытие повторов и повторный рендер той же разметки.
 * Страница меняется только при изменении потока, конфига или шаблонов,
 * поэтому её можно хранить файлом.
 *
 * The key carries every input, so no explicit invalidation is needed: a changed
 * feed produces a different key and the old file is simply never read again.
 * Ключ содержит все входные данные, поэтому явная инвалидация не нужна:
 * изменившийся поток даёт другой ключ, а старый файл просто больше не читается.
 */
declare(strict_types=1);

final class PageCache
{
    private string $dir;

    public function __construct(string $baseDir)
    {
        $this->dir = rtrim($baseDir, '/\\') . '/pages';
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    /**
     * Cache key for a page: everything that changes the HTML goes in here.
     * Ключ страницы: в него входит всё, что меняет HTML.
     *
     * The date belongs to the key, not only the timestamps: the schedule starts
     * at today's midnight and the featured block depends on the current time, so
     * a page cached yesterday must not be served today.
     * Дата входит в ключ, а не только отметки времени: расписание начинается с
     * сегодняшней полуночи, а главный блок зависит от текущего времени, поэтому
     * страницу, сохранённую вчера, нельзя отдавать сегодня.
     */
    public function key(string $scope): string
    {
        return sha1(implode('|', [
            ENGINE_VERSION,
            $scope,
            Lang::current(),
            date('Y-m-d'),
            (string)$this->stamp(),
        ]));
    }

    /**
     * Return the stored page, or null when it is missing or older than the
     * lifetime. A lifetime of zero or less turns the cache off entirely.
     * Возвращает сохранённую страницу или null, если её нет или она старше
     * времени жизни. Время жизни ноль или меньше полностью выключает кеш.
     */
    public function get(string $scope, int $ttl): ?string
    {
        if ($ttl <= 0) {
            return null;
        }
        $file = $this->file($scope);
        if (!is_file($file)) {
            return null;
        }
        $mtime = @filemtime($file);
        if ($mtime === false) {
            return null;
        }
        $age = time() - $mtime;
        // Отрицательный возраст означает, что часы сервера ушли назад: такому файлу
        // доверять нельзя, иначе он жил бы вечно.
        // A negative age means the server clock moved backwards: such a file cannot be
        // trusted, it would otherwise live forever.
        if ($age < 0 || $age >= $ttl) {
            return null;
        }
        $html = @file_get_contents($file);
        return ($html !== false && $html !== '') ? $html : null;
    }

    /**
     * Store the finished page.
     * Сохраняет готовую страницу.
     *
     * Written through a temporary file and renamed: a visitor never reads half a
     * page, even if two requests render at the same moment.
     * Пишется через временный файл и переименование: посетитель никогда не прочитает
     * половину страницы, даже если два запроса собирают её одновременно.
     */
    public function put(string $scope, string $html): void
    {
        if ($html === '') {
            return;
        }
        $file = $this->file($scope);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $html, LOCK_EX) !== false) {
            @rename($tmp, $file);
        } else {
            @unlink($tmp);
        }
        $this->collect();
    }

    public function flush(): int
    {
        $removed = 0;
        foreach (glob($this->dir . '/*.html') ?: [] as $file) {
            if (is_file($file) && @unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /**
     * A fingerprint of every file that changes the HTML.
     * Отпечаток всех файлов, которые меняют HTML.
     *
     * A fingerprint of the whole list, not the newest modification time: with the
     * newest time only, removing a module whose files were older than some other
     * file changed nothing, and the page kept showing a block of a module that no
     * longer existed until the lifetime ran out. The list itself is small (a few
     * dozen files), so hashing names with their times is cheap.
     * Отпечаток всего списка, а не самое свежее время правки: со свежим временем
     * удаление модуля, чьи файлы были старше другого файла, ничего не меняло, и
     * страница продолжала показывать блок несуществующего модуля, пока не истечёт
     * срок жизни. Список небольшой (десятки файлов), поэтому хеш имён с временами
     * стоит дёшево.
     *
     * Without the core and theme files here, an edit to a template would show up
     * only after the lifetime expired — the same trap that once left an old
     * layout on the test site while the config already had the new settings.
     * Без файлов ядра и темы правка шаблона была бы видна только после истечения
     * времени жизни — та же ловушка, из-за которой на тестовом сайте однажды
     * остался старый макет, хотя в конфиге уже были новые настройки.
     */
    private function stamp(): string
    {
        static $stamp = null;
        if ($stamp !== null) {
            return $stamp;
        }
        $patterns = [
            BASE_PATH . '/config.php',
            BASE_PATH . '/core/*.php',
            BASE_PATH . '/theme/*.php',
            BASE_PATH . '/theme/*.css',
            BASE_PATH . '/theme/*.js',
            BASE_PATH . '/lang/*.php',
            BASE_PATH . '/modules/*/module.php',
            BASE_PATH . '/modules/*/config.php',
            BASE_PATH . '/modules/*/templates/*.php',
            BASE_PATH . '/modules/*/style.css',
            Config::path('cache') . '/calendar.ics',
        ];
        $parts = [];
        foreach ($patterns as $pattern) {
            $files = str_contains($pattern, '*') ? (glob($pattern) ?: []) : [$pattern];
            foreach ($files as $file) {
                $mtime = @filemtime($file);
                if ($mtime === false) {
                    continue;
                }
                // Путь относительно корня: абсолютный путь сервера не должен
                // влиять на ключ, иначе перенос сайта сбрасывает весь кеш.
                // A path relative to the root: an absolute server path must not
                // reach the key, otherwise moving the site drops the whole cache.
                $parts[] = str_replace(BASE_PATH . '/', '', $file) . ':' . $mtime;
            }
        }
        // Сортировка делает ключ независимым от порядка glob между файловыми
        // системами.
        // Sorting makes the key independent of the glob order across file systems.
        sort($parts);
        return $stamp = sha1(implode('|', $parts));
    }

    /**
     * Drop files nobody can reach any more. A changed feed or a new day leaves
     * the previous key orphaned, and without this the folder would grow forever.
     * Удаляет файлы, до которых больше не добраться: изменившийся поток или новый
     * день оставляют прежний ключ сиротой, и без этой уборки папка росла бы вечно.
     *
     * Runs at most once an hour, so the check itself costs nothing.
     * Запускается не чаще раза в час, поэтому сама проверка ничего не стоит.
     */
    private function collect(): void
    {
        $mark = $this->dir . '/.last-gc';
        $last = @filemtime($mark);
        if ($last !== false && (time() - $last) < 3600) {
            return;
        }
        @touch($mark);
        $limit = time() - 7 * 86400;
        foreach (glob($this->dir . '/*.html') ?: [] as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $limit) {
                @unlink($file);
            }
        }
    }

    private function file(string $scope): string
    {
        return $this->dir . '/' . $this->key($scope) . '.html';
    }
}
