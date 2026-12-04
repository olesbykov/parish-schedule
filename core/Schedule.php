<?php
/**
 * Everything about presenting events: time captions, day grouping, the featured event,
 * the month grid. No HTML here — the theme decides how it looks.
 * Всё о показе событий: подписи времени, группировка по дням, главное событие, сетка
 * месяца. HTML здесь нет — внешний вид решает тема.
 */
declare(strict_types=1);

final class Schedule
{
    /**
     * "11:00–12:00", "11:00 5 дек. — 12:00 6 дек." or "весь день".
     * Время события с датой окончания для многодневных.
     */
    public static function timeLabel(array $event): string
    {
        if ($event['allDay']) {
            return Lang::t('time.allDay');
        }
        $start = $event['start'];
        $end = $event['end'];
        if ($start->format('Y-m-d') === $end->format('Y-m-d')) {
            return $start->format('H:i') . '–' . $end->format('H:i');
        }
        // Конец на другом дне: без даты окончания событие выглядело бы часовым.
        // The end falls on another day: without the end date the event would look one hour long.
        //
        // Время и дата склеены неразрывным пробелом: «11:00 5 дек.» — один
        // кусок, поэтому строка рвётся только перед тире, а не посреди даты.
        // Time and date are joined by a non-breaking space: "11:00 5 дек." is
        // one piece, so a line breaks before the dash only, never inside a date.
        return $start->format('H:i') . "\u{00A0}" . Lang::dateShort($start)
            . ' — ' . $end->format('H:i') . "\u{00A0}" . Lang::dateShort($end);
    }

    /**
     * "Сегодня", "Завтра" or the full date.
     * Подпись дня для заголовка группы.
     */
    public static function dateCaption(DateTimeImmutable $date, DateTimeImmutable $now): string
    {
        $day = $date->format('Y-m-d');
        if ($day === $now->format('Y-m-d')) {
            return Lang::t('day.today');
        }
        if ($day === $now->modify('+1 day')->format('Y-m-d')) {
            return Lang::t('day.tomorrow');
        }
        return Lang::dateFull($date);
    }

    /**
     * Last day of an event. One second is subtracted so midnight of the following day
     * does not count as an extra day.
     * Последний день события: секунда вычитается, чтобы полночь следующего дня не считалась
     * лишним днём.
     */
    public static function lastDay(array $event): string
    {
        return $event['end']->modify('-1 second')->format('Y-m-d');
    }

    /**
     * Short, stable address id of one event occurrence.
     * Короткий постоянный идентификатор одного вхождения события.
     *
     * A repeating event keeps one UID but produces several occurrences, so the
     * start time is part of the id: otherwise "Подробнее" in a post would open
     * the first occurrence instead of the announced one. The id is a hash
     * because a real UID may contain "@", slashes and any length.
     * Повторяющееся событие оставляет один UID, но даёт несколько вхождений,
     * поэтому время начала входит в идентификатор: иначе «Подробнее» в
     * публикации открывало бы первое вхождение вместо объявленного. Это хеш,
     * потому что настоящий UID может содержать «@», слеши и быть любой длины.
     */
    public static function eventId(array $event): string
    {
        $uid = (string)($event['uid'] ?? '');
        $start = $event['start'] instanceof DateTimeInterface ? $event['start']->format('c') : '';
        return substr(sha1($uid . '|' . $start), 0, 12);
    }

    /**
     * The event with the given address id, or null.
     * Событие с указанным идентификатором или null.
     */
    public static function findById(array $events, string $id): ?array
    {
        foreach ($events as $event) {
            if (hash_equals(self::eventId($event), $id)) {
                return $event;
            }
        }
        return null;
    }

    /**
     * Events running on a given day, including the ones that started earlier.
     * События, идущие в указанный день, включая начавшиеся раньше.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function onDay(array $events, string $dateKey): array
    {
        return array_values(array_filter(
            $events,
            static fn(array $event): bool =>
                $event['start']->format('Y-m-d') <= $dateKey && $dateKey <= self::lastDay($event)
        ));
    }

    /**
     * Group events by their start day: 'YYYY-MM-DD' => events.
     * Группировка событий по дню начала.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function groupByDate(array $events): array
    {
        $out = [];
        foreach ($events as $event) {
            $out[$event['start']->format('Y-m-d')][] = $event;
        }
        return $out;
    }

    /**
     * Role of a day inside an event: single, first, middle or last.
     * Роль дня внутри события: единственный, первый, средний или последний.
     */
    public static function dayRole(array $event, string $dateKey): string
    {
        $first = $event['start']->format('Y-m-d');
        $last = self::lastDay($event);
        if ($first === $last) {
            return 'single';
        }
        return match ($dateKey) {
            $first => 'first',
            $last => 'last',
            default => 'middle',
        };
    }

    /**
     * Chip text in the grid. On a multi-day event the arrows show that it continues.
     * Текст плашки в сетке: у многодневного события стрелки показывают продолжение.
     */
    public static function chipText(array $event, string $dateKey): string
    {
        $role = self::dayRole($event, $dateKey);
        $time = $event['allDay'] ? '' : $event['start']->format('H:i');
        $title = $event['summary'];

        return match ($role) {
            'first' => trim($time . ' ' . $title) . ' →',
            'middle' => '→ ' . $title . ' →',
            'last' => $event['allDay']
                ? '→ ' . $title
                : '→ ' . $event['end']->format('H:i') . ' ' . $title,
            default => $event['allDay'] ? $title : $time . ' ' . $title,
        };
    }

    /**
     * Tooltip: whatever does not fit the cell — full time, venue, description.
     * Подсказка при наведении: то, что не влезло в клетку.
     */
    public static function tooltipText(array $event, string $dateKey): string
    {
        $lines = [$event['summary'], self::timeLabel($event)];

        $role = self::dayRole($event, $dateKey);
        if ($role !== 'single') {
            $lines[] = match ($role) {
                'first' => Lang::t('tip.start'),
                'last' => Lang::t('tip.end'),
                default => Lang::t('tip.continue'),
            };
        }
        if ($event['location'] !== '') {
            $lines[] = $event['location'];
        }
        if ($event['description'] !== '') {
            $max = max(80, Config::int('TOOLTIP_DESCRIPTION_LIMIT', 300));
            $description = $event['description'];
            if (mb_strlen($description) > $max) {
                $description = mb_substr($description, 0, $max) . '…';
            }
            $lines[] = $description;
        }
        // Переводы строк браузер показывает отдельными строками даже в нативном title.
        // Line breaks are rendered as separate lines by the browser, even in a native title.
        return implode("\n", $lines);
    }

    public static function matches(array $event, array $filters): bool
    {
        return $filters === [] || in_array($event['type'], $filters, true);
    }

    /**
     * Events inside the display period, filtered by category.
     * События внутри периода показа, отобранные по категориям.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function inPeriod(array $events, array $filters, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return array_values(array_filter(
            $events,
            static fn(array $event): bool =>
                self::matches($event, $filters)
                && $event['start'] >= $from
                && $event['start'] <= $to
        ));
    }

    /**
     * The featured event of the first screen.
     * Главное событие первого экрана.
     *
     * Deliberately not filtered when something is running right now: the point of the first
     * screen is to show what matters most nearby, and a filter is a way to browse the list,
     * not a way to hide an ongoing service. A future switch (`?hero=filtered`) will make
     * this a setting rather than a decision.
     * Намеренно не фильтруется, когда что-то идёт прямо сейчас: первый экран показывает
     * самое важное из ближайшего, а фильтр — способ листать список, не прятать текущую
     * службу. Будущий переключатель (`?hero=filtered`) сделает это настройкой.
     */
    public static function featured(
        array $events,
        array $filters,
        DateTimeImmutable $now,
        int $recentHours
    ): ?array {
        $recentLimit = $now->modify('-' . max(0, $recentHours) . ' hours');
        $active = array_values(array_filter(
            $events,
            static fn(array $event): bool => $event['start'] <= $now && $event['end'] >= $recentLimit
        ));
        if ($active !== []) {
            return self::mostImportant($active);
        }

        $today = $now->format('Y-m-d');
        $todayCandidates = array_values(array_filter(
            $events,
            static fn(array $event): bool =>
                $event['start']->format('Y-m-d') === $today
                && $event['priority'] >= Config::featuredMinPriority()
                && self::matches($event, $filters)
        ));
        if ($todayCandidates !== []) {
            return self::mostImportant($todayCandidates);
        }

        $future = array_values(array_filter(
            $events,
            static fn(array $event): bool => $event['start'] > $now && self::matches($event, $filters)
        ));
        return $future[0] ?? null;
    }

    /**
     * Weight descending, then the earlier start.
     * Вес по убыванию, при равенстве — более раннее начало.
     */
    private static function mostImportant(array $events): ?array
    {
        usort(
            $events,
            static fn(array $a, array $b): int =>
                [$b['priority'], $a['start']->getTimestamp()] <=> [$a['priority'], $b['start']->getTimestamp()]
        );
        return $events[0] ?? null;
    }

    /**
     * One month of the grid, ready for the theme: whole weeks of seven cells.
     * Один месяц сетки, готовый для темы: целые недели по семь ячеек.
     *
     * A cell is ['day' => int|null, 'dateKey' => string, 'past' => bool, 'events' => array].
     * The padding cells carry day = null.
     * Ячейка — ['day' => int|null, 'dateKey' => string, 'past' => bool, 'events' => array],
     * у ячеек-заполнителей day = null.
     *
     * @return array{title: string, year: int, weeks: array<int, array<int, array<string, mixed>>>, hasEvents: bool}
     */
    public static function monthGrid(
        DateTimeImmutable $monthStart,
        array $events,
        DateTimeImmutable $now
    ): array {
        $daysInMonth = (int)$monthStart->format('t');
        $monthEnd = $monthStart->modify('+1 month');
        $hasEvents = false;
        foreach ($events as $event) {
            if ($event['start'] >= $monthStart && $event['start'] < $monthEnd) {
                $hasEvents = true;
                break;
            }
        }

        // Сдвиг до первого дня недели, выбранного в конфиге: в Израиле неделя начинается
        // в воскресенье, и жёсткий понедельник читался бы неправильно.
        // The offset to the configured first day of the week: in Israel the week starts on
        // Sunday, and a hard-coded Monday would read wrong.
        $weekStart = Config::weekStart();
        $offset = ((int)$monthStart->format('N') - $weekStart + 7) % 7;

        $today = $now->format('Y-m-d');
        $cells = [];
        for ($i = 0; $i < $offset; $i++) {
            $cells[] = ['day' => null, 'dateKey' => '', 'past' => true, 'events' => []];
        }
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = $monthStart->modify('+' . ($day - 1) . ' days');
            $dateKey = $date->format('Y-m-d');
            $past = $dateKey < $today;
            $cells[] = [
                'day' => $day,
                'dateKey' => $dateKey,
                'past' => $past,
                // Прошедшие дни событий не показывают: расписание нужно вперёд.
                // Past days show no events: a schedule is about what comes next.
                'events' => $past ? [] : self::onDay($events, $dateKey),
                'isToday' => $dateKey === $today,
            ];
        }
        while (count($cells) % 7 !== 0) {
            $cells[] = ['day' => null, 'dateKey' => '', 'past' => true, 'events' => []];
        }

        return [
            'title' => Lang::monthTitle((int)$monthStart->format('n')),
            'year' => (int)$monthStart->format('Y'),
            'weeks' => array_chunk($cells, 7),
            'hasEvents' => $hasEvents,
        ];
    }
}
