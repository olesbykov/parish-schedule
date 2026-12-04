<?php
/**
 * Builds an RSS 2.0 feed of upcoming events.
 * Собирает ленту RSS 2.0 из предстоящих событий.
 *
 * Why RSS at all: some networks cannot be posted to directly without an application, a
 * review or a user token, but almost all of them can import a feed. A feed is also the
 * cheapest integration that exists — no keys, no quotas, no accounts to expire.
 * Почему RSS вообще: в некоторые сети нельзя публиковать напрямую без приложения, проверки
 * или пользовательского токена, но почти все умеют импортировать ленту. Лента ещё и самая
 * дешёвая интеграция из возможных — без ключей, квот и аккаунтов, которые истекают.
 *
 * The feed is a file, not a page: a static file is served by the web server without PHP,
 * survives a traffic spike and can be fetched by a robot as often as it likes.
 * Лента — файл, а не страница: статический файл отдаёт веб-сервер без PHP, он переживает
 * всплеск трафика, и робот может забирать его сколько угодно часто.
 *
 * guid is the event UID from the calendar, so an importer that remembers what it published
 * will not repeat a service that has not changed.
 * guid — это UID события из календаря, поэтому импортёр, помнящий опубликованное, не
 * повторит службу, которая не менялась.
 */
declare(strict_types=1);

final class RssFeed
{
    /**
     * Build the feed and write it to the configured file.
     * Собирает ленту и записывает её в настроенный файл.
     *
     * @param array<int, array<string, mixed>> $events
     * @param array<string, mixed> $settings
     * @return array{ok: bool, detail: string, count: int, file: string}
     */
    public static function build(array $events, array $settings, DateTimeImmutable $now): array
    {
        $path = trim((string)($settings['path'] ?? 'data/feed.xml'));
        if ($path === '' || str_contains($path, '..')) {
            return ['ok' => false, 'detail' => 'invalid feed path', 'count' => 0, 'file' => ''];
        }
        $file = str_starts_with($path, '/') ? $path : BASE_PATH . '/' . $path;
        $root = realpath(dirname($file));
        if ($root === false) {
            // Каталога ещё нет — создаём: лента должна появиться при первом запуске.
            // The folder does not exist yet — create it: the feed must appear on the first run.
            @mkdir(dirname($file), 0775, true);
        }

        $limit = max(1, min(200, (int)($settings['limit'] ?? 50)));
        $horizon = max(1, (int)($settings['horizon_days'] ?? 60));
        $until = $now->modify('+' . $horizon . ' days');

        $items = [];
        foreach ($events as $event) {
            if (!$event['start'] instanceof DateTimeImmutable) {
                continue;
            }
            // Прошедшее в ленту не попадает: импортёр опубликует его как новость сегодня,
            // и пост будет выглядеть опоздавшим.
            // The past is left out: an importer would publish it as news today, and the post
            // would look late.
            if ($event['end'] < $now || $event['start'] > $until) {
                continue;
            }
            $items[] = $event;
            if (count($items) >= $limit) {
                break;
            }
        }

        $site = self::siteUrl($settings);
        $xml = self::render($items, $settings, $site, $now);

        // Пишем через временный файл и переименование: робот никогда не прочитает половину ленты.
        // Written through a temporary file and renamed: the robot never reads half a feed.
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $xml, LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            return ['ok' => false, 'detail' => 'cannot write ' . $path, 'count' => 0, 'file' => ''];
        }
        return ['ok' => true, 'detail' => $path, 'count' => count($items), 'file' => $file];
    }

    /**
     * Public address of the site, needed for absolute links inside the feed.
     * Публичный адрес сайта, нужный для абсолютных ссылок внутри ленты.
     *
     * An RSS reader has no idea where it fetched the file from, so every link must be absolute.
     * RSS-читатель не знает, откуда взят файл, поэтому все ссылки обязаны быть абсолютными.
     *
     * @param array<string, mixed> $settings
     */
    private static function siteUrl(array $settings): string
    {
        $url = trim((string)($settings['site_url'] ?? ''));
        if ($url === '') {
            $url = Config::string('SITE_URL');
        }
        return rtrim($url, '/');
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $settings
     */
    private static function render(array $items, array $settings, string $site, DateTimeImmutable $now): string
    {
        $name = trim((string)($settings['title'] ?? '')) ?: Config::siteName();
        $description = trim((string)($settings['description'] ?? '')) ?: $name;
        $self = $site . '/data/feed.xml';

        $lines = [];
        $lines[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $lines[] = '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">';
        $lines[] = '  <channel>';
        $lines[] = '    <title>' . self::xml($name) . '</title>';
        $lines[] = '    <link>' . self::xml($site . '/') . '</link>';
        $lines[] = '    <description>' . self::xml($description) . '</description>';
        $lines[] = '    <language>' . self::xml(Lang::current()) . '</language>';
        // RFC 822 — формат даты, который понимают все читатели RSS.
        // RFC 822 is the date format every RSS reader understands.
        $lines[] = '    <lastBuildDate>' . self::xml($now->format(DATE_RSS)) . '</lastBuildDate>';
        $lines[] = '    <generator>' . self::xml(ENGINE_NAME . ' ' . ENGINE_VERSION) . '</generator>';
        if ($site !== '') {
            $lines[] = '    <atom:link href="' . self::xml($self) . '" rel="self" type="application/rss+xml"/>';
        }

        foreach ($items as $event) {
            $title = (string)$event['summary'];
            $start = $event['start'];
            // Ссылка ведёт на страницу события, а не на внешний адрес из
            // календаря: в ленте нужны подробности — время, место, описание, —
            // а внешняя ссылка может вести куда угодно. Внутри страницы уже
            // есть кнопка на первоисточник.
            // The link leads to the event page, not to the address from the
            // calendar: the feed has to carry the details (time, place,
            // description), while an external link may lead anywhere. The page
            // itself offers a button to the original source.
            $link = $site . '/?e=' . Schedule::eventId($event);
            $lines[] = '    <item>';
            $lines[] = '      <title>' . self::xml($title) . '</title>';
            $lines[] = '      <link>' . self::xml($link) . '</link>';
            // guid — идентификатор вхождения: у повторяющегося события UID один,
            // и импортёр считал бы разные встречи одной и той же записью.
            // guid is the occurrence id: a repeating event keeps one UID, and an
            // importer would treat different meetings as the same entry.
            $lines[] = '      <guid isPermaLink="false">' . self::xml(Schedule::eventId($event)) . '</guid>';
            $lines[] = '      <pubDate>' . self::xml($start->format(DATE_RSS)) . '</pubDate>';
            $lines[] = '      <description>' . self::xml(self::describe($event)) . '</description>';
            $lines[] = '    </item>';
        }

        $lines[] = '  </channel>';
        $lines[] = '</rss>';
        return implode("\n", $lines) . "\n";
    }

    /**
     * Item body: when, where, what.
     * Тело элемента: когда, где, что.
     *
     * The description is plain text with line breaks, not HTML: an importer that renders
     * HTML would show the tags, and one that strips them would lose the structure anyway.
     * Описание — обычный текст с переводами строк, не HTML: импортёр, показывающий HTML,
     * показал бы теги, а вырезающий их всё равно потерял бы структуру.
     */
    private static function describe(array $event): string
    {
        $lines = [];
        $lines[] = Schedule::dateCaption($event['start'], $event['start']) . ', ' . Schedule::timeLabel($event);
        if ($event['location'] !== '') {
            $lines[] = $event['location'];
        }
        if ($event['description'] !== '') {
            $lines[] = '';
            $lines[] = $event['description'];
        }
        return implode("\n", $lines);
    }

    /**
     * Escape for XML. ENT_XML1 keeps quotes and apostrophes valid inside attributes.
     * Экранирование для XML: ENT_XML1 оставляет кавычки и апострофы допустимыми в атрибутах.
     */
    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
