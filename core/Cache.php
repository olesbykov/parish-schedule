<?php
/**
 * File cache owned by the core. Modules only declare a lifetime.
 * Файловый кеш, которым владеет ядро. Модули только объявляют время жизни.
 *
 * Why the core and not the module: the key has to know when the calendar was refreshed,
 * when the config changed and which engine version produced the fragment. A module that
 * kept its own cache would have to subscribe to all of that and would do it differently
 * every time, and the core could never cache a whole page — which is the road to static
 * HTML generation that church sites need.
 * Почему ядро, а не модуль: ключ должен знать, когда обновился календарь, когда изменился
 * конфиг и какая версия движка собрала фрагмент. Модуль со своим кешем подписывался бы на
 * всё это по-своему каждый раз, а ядро не смогло бы кешировать страницу целиком — а это и
 * есть путь к генерации статичного HTML, нужной церковным сайтам.
 */
declare(strict_types=1);

final class Cache
{
    private string $dir;

    public function __construct(string $baseDir)
    {
        $this->dir = rtrim($baseDir, '/\\') . '/fragments';
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    /**
     * Cache key for a fragment: everything that must invalidate it goes in here.
     * Ключ фрагмента: в него входит всё, что должно его обесценить.
     */
    public function key(string $name, string $extra = ''): string
    {
        $config = BASE_PATH . '/config.php';
        return sha1(implode('|', [
            ENGINE_VERSION,
            $name,
            $extra,
            Lang::current(),
            is_file($config) ? (string)filemtime($config) : '0',
            (string)$this->calendarStamp(),
        ]));
    }

    /**
     * Return a cached fragment or build, store and return it.
     * Возвращает фрагмент из кеша или собирает, сохраняет и возвращает его.
     *
     * A lifetime of zero or less means "never cache": useful for data that must be live.
     * Время жизни ноль или меньше означает «не кешировать»: нужно для данных, которые
     * обязаны быть актуальными.
     *
     * @param callable(): string $producer
     */
    public function remember(string $name, int $ttl, callable $producer, string $extra = ''): string
    {
        if ($ttl <= 0) {
            return (string)$producer();
        }
        $file = $this->file($name, $extra);
        if (is_file($file)) {
            $mtime = filemtime($file);
            if ($mtime !== false && (time() - $mtime) < $ttl) {
                $cached = file_get_contents($file);
                if ($cached !== false && $cached !== '') {
                    return $cached;
                }
            }
        }
        $value = (string)$producer();
        if ($value !== '') {
            // Пишем через временный файл и переименование: посетитель никогда не прочитает половину.
            // Written through a temporary file and renamed: a visitor never reads half a fragment.
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, $value, LOCK_EX) !== false) {
                @rename($tmp, $file);
            } else {
                @unlink($tmp);
            }
        }
        return $value;
    }

    public function forget(string $name, string $extra = ''): void
    {
        @unlink($this->file($name, $extra));
    }

    public function flush(): int
    {
        $removed = 0;
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            if (is_file($file) && @unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /**
     * Modification time of the downloaded .ics: a refreshed feed expires every fragment
     * that was built from it.
     * Время изменения скачанного .ics: обновлённый календарь обесценивает все фрагменты,
     * которые из него собраны.
     */
    public function calendarStamp(): int
    {
        $ics = Config::path('cache') . '/calendar.ics';
        return is_file($ics) ? (int)filemtime($ics) : 0;
    }

    private function file(string $name, string $extra): string
    {
        return $this->dir . '/' . $this->key($name, $extra) . '.html';
    }
}
