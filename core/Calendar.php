<?php
/**
 * Reads an iCalendar (.ics) feed and turns it into a plain list of events.
 * Читает поток iCalendar (.ics) и превращает его в простой список событий.
 *
 * The feed may come from a URL or from a local file: a parish without a public calendar
 * address can upload an exported .ics, and a developer can test the engine without network.
 * Поток может прийти по адресу или из локального файла: приход без публичного адреса
 * календаря может положить выгруженный .ics, а разработчик — проверить движок без сети.
 *
 * The class never renders anything and never prints an error: it collects a translated
 * message for the visitor and a technical detail for the log.
 * Класс ничего не рисует и не печатает ошибок: он собирает переведённое сообщение для
 * посетителя и техническую подробность для журнала.
 */
declare(strict_types=1);

use Sabre\VObject;

final class Calendar
{
    private string $icsFile;
    /**
     * When the source was last checked, whatever the outcome.
     * Когда источник проверяли в последний раз — независимо от результата.
     *
     * Kept apart from calendar.ics on purpose: the file's modification time is what
     * expires every cached fragment, so touching it on an unchanged feed would rebuild
     * the whole page every five minutes for nothing.
     * Хранится отдельно от calendar.ics намеренно: время изменения файла обесценивает
     * все кешированные фрагменты, поэтому трогать его при неизменном календаре значило
     * бы пересобирать всю страницу каждые пять минут впустую.
     */
    private string $checkFile;
    private ?string $errorKey = null;
    private string $errorDetail = '';
    private bool $stale = false;

    public function __construct(private readonly Cache $cache)
    {
        $this->icsFile = Config::path('cache') . '/calendar.ics';
        $this->checkFile = Config::path('cache') . '/calendar.checked';
    }

    /**
     * Events of the [from; to] period, chronologically sorted.
     * События периода [from; to], отсортированные по времени.
     *
     * Recurring events (RRULE) are expanded inside the period, so a weekly service
     * becomes separate events with real dates.
     * Повторяющиеся события (RRULE) раскрываются внутри периода, поэтому еженедельная
     * служба превращается в отдельные события с настоящими датами.
     *
     * @return array<int, array<string, mixed>>
     */
    public function events(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        try {
            $ics = $this->readIcs();
        } catch (Throwable $e) {
            $this->errorKey = $this->errorKey ?? 'error.calendar';
            $this->errorDetail = $e->getMessage();
            $this->log($e->getMessage());
            return [];
        }

        try {
            $calendar = VObject\Reader::read($ics);
            $expanded = $calendar->expand($from, $to);
        } catch (Throwable $e) {
            // Битый .ics или неожиданный формат: страница покажет сообщение, подробность уйдёт в журнал.
            // A broken .ics or an unexpected format: the page shows a message, the detail goes to the log.
            $this->errorKey = 'error.calendar';
            $this->errorDetail = $e->getMessage();
            $this->log('parse: ' . $e->getMessage());
            return [];
        }

        $tz = Config::timezone();
        $events = [];

        foreach ($expanded->VEVENT as $item) {
            if (!isset($item->DTSTART)) {
                continue;
            }
            $start = $item->DTSTART->getDateTime();
            if (!$start instanceof DateTimeInterface) {
                continue;
            }
            $start = DateTimeImmutable::createFromInterface($start);

            // Признак «на весь день» читается до перевода зоны: от него зависит способ перевода.
            // The all-day flag is read before the time zone conversion: it decides how to convert.
            $allDay = isset($item->DTSTART['VALUE']) && (string)$item->DTSTART['VALUE'] === 'DATE';

            if ($allDay) {
                // У даты без времени sabre отдаёт полночь UTC; перевод в местную зону сдвинул бы
                // событие на несколько часов и даже на другой день.
                // For a date without time sabre returns UTC midnight; converting to the local zone
                // would shift the event by hours and sometimes onto another day.
                $start = new DateTimeImmutable($start->format('Y-m-d'), $tz);
            } else {
                $start = $start->setTimezone($tz);
            }

            if (isset($item->DTEND)) {
                $end = $item->DTEND->getDateTime();
                $end = $end instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($end) : null;
                if ($end === null) {
                    $end = $allDay ? $start->modify('+1 day') : $start->modify('+1 hour');
                } elseif ($allDay) {
                    $end = new DateTimeImmutable($end->format('Y-m-d'), $tz);
                } else {
                    $end = $end->setTimezone($tz);
                }
            } else {
                // Нет даты окончания — подставляем разумное умолчание по типу события.
                // No end date — fall back to a sane default depending on the event kind.
                $end = $allDay ? $start->modify('+1 day') : $start->modify('+1 hour');
            }

            $summary = trim((string)($item->SUMMARY ?? ''));
            if ($summary === '') {
                $summary = Lang::t('event.untitled');
            }

            $url = trim((string)($item->URL ?? ''));
            if ($url !== '' && !preg_match('~^https?://~i', $url)) {
                // Календарь может содержать javascript:, data: или относительный адрес —
                // такие ссылки опасны в href. Лучше показать название без ссылки.
                // The feed may hold javascript:, data: or a relative address — unsafe in href.
                // A plain title is better than a link that runs foreign code.
                $url = '';
            }

            [$type, $priority] = $this->classify($summary);

            $events[] = [
                'uid' => (string)($item->UID ?? md5($summary . $start->format('c'))),
                'summary' => $summary,
                'description' => trim((string)($item->DESCRIPTION ?? '')),
                'location' => trim((string)($item->LOCATION ?? '')),
                'url' => $url,
                'start' => $start,
                'end' => $end,
                'allDay' => $allDay,
                'type' => $type,
                'priority' => $priority,
            ];
        }

        usort($events, static fn(array $a, array $b): int => $a['start'] <=> $b['start']);
        return $events;
    }

    /**
     * Translated message for the visitor, or null when everything went fine.
     * Переведённое сообщение для посетителя или null, если всё в порядке.
     */
    public function error(): ?string
    {
        return $this->errorKey !== null ? Lang::t($this->errorKey) : null;
    }

    /**
     * Technical reason, for the log only — never for the page.
     * Техническая причина, только для журнала — никогда для страницы.
     */
    public function errorDetail(): string
    {
        return $this->errorDetail;
    }

    /**
     * True when the shown data comes from an old cache after a failed refresh.
     * Истина, когда показанные данные взяты из старого кеша после неудачного обновления.
     */
    public function isStale(): bool
    {
        return $this->stale;
    }

    /**
     * Category id and weight of an event, from one shared map.
     * Идентификатор категории и вес события из одной общей карты.
     *
     * The category with the highest weight wins, which also fixes the old mismatch where
     * the weight took the maximum but the type took the first keyword in map order.
     * Побеждает категория с наибольшим весом — это же чинит прежнее расхождение, когда вес
     * брался максимальный, а тип определялся первым совпавшим словом по порядку карты.
     *
     * The search starts below every possible weight, not at the fallback one: a category
     * lighter than the fallback (confession, 10 against other's 20) could never win while
     * the loop compared against it, and every confession stayed "other".
     * Отсчёт идёт ниже любого возможного веса, а не от веса категории-умолчания: категория
     * легче умолчания (исповедь — 10 против 20 у «другого») не могла победить, пока цикл
     * сравнивал с ним, и любая исповедь оставалась «другим».
     *
     * @return array{0: string, 1: int}
     */
    private function classify(string $summary): array
    {
        $text = mb_strtolower($summary);
        $categories = Config::categories();
        $winner = null;
        $weight = PHP_INT_MIN;

        foreach ($categories as $id => $category) {
            // Порядок ключей в карте ни на что не влияет: сравниваются веса, а не позиции.
            // The key order in the map matters not at all: weights are compared, not positions.
            if ($category['keywords'] === [] || $category['weight'] <= $weight) {
                continue;
            }
            foreach ($category['keywords'] as $keyword) {
                if (mb_stripos($text, $keyword) !== false) {
                    $winner = (string)$id;
                    $weight = $category['weight'];
                    break;
                }
            }
        }

        if ($winner === null) {
            // Ни одного совпадения — категория-умолчание со своим весом.
            // No keyword matched — the fallback category with its own weight.
            $fallback = Config::fallbackCategory();
            return [$fallback, (int)($categories[$fallback]['weight'] ?? 20)];
        }
        return [$winner, $weight];
    }

    /**
     * The .ics text: fresh cache, then the source, then a stale cache as a last resort.
     * Текст .ics: свежий кеш, затем источник, затем устаревший кеш как последний шанс.
     */
    private function readIcs(): string
    {
        // Свежесть считается по метке проверки, а не по времени файла: календарь может
        // не меняться неделями, и тогда его mtime остаётся старым, но проверять источник
        // чаще, чем раз в CACHE_LIFETIME, всё равно незачем.
        // Freshness is counted from the check stamp, not the file time: a feed may stay
        // unchanged for weeks, so its mtime stays old, and the source still needs no
        // checking more often than once per CACHE_LIFETIME.
        if (is_file($this->icsFile) && (time() - $this->checkedAt()) < Config::cacheLifetime()) {
            $cached = (string)file_get_contents($this->icsFile);
            if (trim($cached) !== '') {
                return $cached;
            }
        }

        $source = Config::calendarSource();
        $data = '';
        if ($source['file'] !== '') {
            if (!is_file($source['file']) || !is_readable($source['file'])) {
                $this->errorKey = 'error.calendar';
                throw new RuntimeException('Calendar file is not readable: ' . $source['file']);
            }
            $data = (string)file_get_contents($source['file']);
        } elseif ($source['url'] !== '') {
            $data = $this->fetch($source['url']);
        } else {
            $this->errorKey = 'error.noSource';
            throw new RuntimeException('No calendar source configured (CALENDAR_URL or CALENDAR_FILE).');
        }

        if (trim($data) === '') {
            $this->errorKey = 'error.calendar';
            throw new RuntimeException('Calendar source returned no data.');
        }

        if (!str_contains($data, 'BEGIN:VCALENDAR')) {
            // Не .ics, а, например, страница входа в календарь: предупреждаем сразу.
            // Not an .ics but, for instance, a calendar sign-in page: warn right away.
            $this->errorKey = 'error.calendar';
            throw new RuntimeException('Source is not an iCalendar feed (BEGIN:VCALENDAR is missing).');
        }

        // Файл пишется, только если содержимое изменилось. Иначе его mtime остаётся
        // прежним, ключи фрагментов не меняются, и страница не пересобирается зря.
        // The file is written only when its contents differ. Otherwise its mtime stays
        // the same, fragment keys do not change, and the page is not rebuilt for nothing.
        $existing = is_file($this->icsFile) ? (string)file_get_contents($this->icsFile) : null;
        if ($existing !== $data) {
            @file_put_contents($this->icsFile, $data, LOCK_EX);
        }
        $this->markChecked();
        return $data;
    }

    /**
     * When the source was last checked, or 0 when it never was.
     * Когда источник проверяли в последний раз, или 0, если ещё ни разу.
     */
    private function checkedAt(): int
    {
        if (is_file($this->checkFile)) {
            return (int)filemtime($this->checkFile);
        }
        // Старый кеш без метки: считаем проверкой время самого файла, чтобы обновление
        // движка не заставляло качать календарь на первом же запросе.
        // An old cache without a stamp: the file time counts as the check time, so an
        // engine update does not force a download on the very first request.
        return is_file($this->icsFile) ? (int)filemtime($this->icsFile) : 0;
    }

    /**
     * Record that the source was checked now.
     * Отметить, что источник проверен сейчас.
     */
    private function markChecked(): void
    {
        // touch() дешевле записи содержимого и меняет только время.
        // touch() is cheaper than writing contents and changes the time alone.
        if (!@touch($this->checkFile)) {
            @file_put_contents($this->checkFile, (string)time(), LOCK_EX);
        }
    }

    private function fetch(string $url): string
    {
        if (!preg_match('~^https?://~i', $url)) {
            $this->errorKey = 'error.calendar';
            throw new RuntimeException('Unsupported calendar URL scheme.');
        }
        $context = stream_context_create([
            'http' => [
                'timeout' => max(3, Config::int('FETCH_TIMEOUT', 10)),
                'user_agent' => ENGINE_NAME . '/' . ENGINE_VERSION,
            ],
            'ssl' => [
                // Проверку сертификата не отключаем: адрес задаёт владелец сайта, но HTTPS
                // должен оставаться настоящим.
                // Certificate verification stays on: the owner sets the address, but HTTPS
                // must stay real.
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $data = @file_get_contents($url, false, $context);
        if ($data === false || trim((string)$data) === '') {
            // Сеть не ответила: если в кеше есть прошлая копия, покажем её и пометим как устаревшую.
            // The network did not answer: if a previous copy is cached, show it and mark it stale.
            if (is_file($this->icsFile)) {
                $stale = (string)file_get_contents($this->icsFile);
                if (trim($stale) !== '') {
                    $this->stale = true;
                    $this->log('fetch failed, serving cached copy: ' . $url);
                    return $stale;
                }
            }
            $this->errorKey = 'error.calendar';
            $last = error_get_last();
            throw new RuntimeException('Fetch failed: ' . ($last['message'] ?? 'unknown error'));
        }
        return (string)$data;
    }

    private function log(string $message): void
    {
        $line = sprintf("[%s] %s\n", date('c'), $message);
        @file_put_contents(Config::path('logs') . '/calendar.log', $line, FILE_APPEND | LOCK_EX);
    }
}
