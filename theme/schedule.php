<?php
/**
 * Schedule page body: first screen, list, month grid. No queries here — everything is
 * prepared by the controller.
 * Тело страницы расписания: первый экран, список, сетка месяцев. Запросов здесь нет —
 * всё подготовлено контроллером.
 */
declare(strict_types=1);

$modules = Modules::instance();
$todayKey = $now->format('Y-m-d');
?>
<section class="hero" id="top">
    <div class="hero-inner">
        <div class="eyebrow"><?php
            // Надпись над заголовком зависит от того, что выбрано главным событием.
            // The eyebrow depends on what was chosen as the featured event.
            if ($featured === null) {
                echo h(Lang::t('hero.schedule'));
            } elseif ($featured['start']->format('Y-m-d') === $todayKey) {
                echo h(Lang::t('hero.today'));
            } else {
                echo h(Lang::t('hero.upcoming'));
            }
        ?></div>
        <?php if ($featured !== null): ?>
            <div class="hero-event"><a href="<?= h(Request::root() . '?e=' . Schedule::eventId($featured)) ?>"><?= h($featured['summary']) ?></a></div>
            <div class="hero-date"><?= h(Schedule::dateCaption($featured['start'], $now)) ?></div>
            <div class="hero-time"><?= h(Schedule::timeLabel($featured)) ?></div>
            <?php if ($featured['location'] !== ''): ?>
                <div class="hero-meta"><?= h($featured['location']) ?></div>
            <?php endif; ?>
            <?php if ($featured['description'] !== ''): ?>
                <div class="hero-meta"><?= nl2br(h($featured['description'])) ?></div>
            <?php endif; ?>
        <?php else: ?>
            <h1><?= h(Config::siteName()) ?></h1>
            <?php // Сбой загрузки нельзя выдавать за пустое расписание: посетитель должен понимать разницу | A load failure must not look like an empty schedule ?>
            <div class="hero-meta<?= $error !== null ? ' message' : '' ?>">
                <?= h($error ?? Lang::t('hero.none')) ?>
            </div>
        <?php endif; ?>
    </div>
    <a class="scroll" href="#month"><?= h(Lang::t('scroll')) ?></a>
</section>

<main class="wrap">
    <?= $modules->zone('above_schedule') ?>

    <section class="section" id="month">
        <div class="section-title">
            <h2><?= h(Lang::t('section.schedule')) ?></h2>
            <div class="switch">
                <?php foreach (['list', 'calendar'] as $mode): ?>
                    <a class="<?= $view === $mode ? 'active' : '' ?>" href="<?= h(Request::query(['view' => $mode])) ?>"><?= h(Lang::t('view.' . $mode)) ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <div id="filters" class="filters">
            <?php foreach ($categories as $id => $category): ?>
                <?php
                $selected = in_array($id, $filters, true);
                // Нажатие на категорию либо добавляет её к фильтру, либо убирает из него.
                // A category click either adds it to the filter or removes it.
                $next = $selected
                    ? array_values(array_diff($filters, [$id]))
                    : array_merge($filters, [$id]);
                ?>
                <a class="filter <?= $selected ? 'active' : '' ?>" href="<?= h(Request::query(['type' => $next === [] ? null : $next])) ?>"><?= h(Lang::pick($category['labels'])) ?></a>
            <?php endforeach; ?>
            <a class="filter <?= $filters !== [] ? '' : 'active' ?>" href="<?= h(Request::query(['type' => null])) ?>"><?= h(Lang::t('filter.all')) ?></a>
        </div>

        <?php if ($view === 'list'): ?>
            <?php if ($grouped === []): ?>
                <div class="empty"><?= h($error ?? Lang::t('empty.filter')) ?></div>
            <?php endif; ?>
            <?php foreach ($grouped as $dateKey => $dayEvents): ?>
                <?php $date = new DateTimeImmutable($dateKey, Config::timezone()); ?>
                <div class="day">
                    <div class="day-title"><?= h(Schedule::dateCaption($date, $now)) ?></div>
                    <?php foreach ($dayEvents as $event): ?>
                        <article class="event">
                            <div class="time"><?= h(Schedule::timeLabel($event)) ?></div>
                            <div>
                                <div class="event-title">
                                    <?php // Название ведёт на страницу события: там описание и место, которых в списке нет ?>
                                    <?php // The title leads to the event page: it carries the description and the place the list omits ?>
                                    <a href="<?= h(Request::root() . '?e=' . Schedule::eventId($event)) ?>"><?= h($event['summary']) ?></a>
                                </div>
                                <?php if ($event['location'] !== ''): ?>
                                    <div class="details"><?= h($event['location']) ?></div>
                                <?php endif; ?>
                                <?php if ($event['description'] !== ''): ?>
                                    <div class="details"><?= nl2br(h($event['description'])) ?></div>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <?php foreach ($months as $month): ?>
                <div class="calendar-month">
                    <h3 class="calendar-month-title"><?= h($month['title']) ?> <?= $month['year'] ?></h3>
                    <div class="calendar<?= $titleWrap ? ' title-wrap' : '' ?>">
                        <?php for ($i = 0; $i < 7; $i++): ?>
                            <?php $weekday = (($weekStart - 1 + $i) % 7) + 1; ?>
                            <div class="cal-head"><?= h(Lang::weekdayShort($weekday)) ?></div>
                        <?php endfor; ?>
                        <?php foreach ($month['weeks'] as $week): ?>
                            <?php foreach ($week as $cell): ?>
                                <?php if ($cell['day'] === null): ?>
                                    <div class="cal-cell cal-empty cal-past"></div>
                                    <?php continue; ?>
                                <?php endif; ?>
                                <div class="cal-cell<?= $cell['past'] ? ' cal-past' : '' ?><?= !empty($cell['isToday']) ? ' cal-today' : '' ?>">
                                    <div class="cal-day"><?= (int)$cell['day'] ?></div>
                                    <?php foreach ($cell['events'] as $event): ?>
                                        <?php $role = Schedule::dayRole($event, $cell['dateKey']); ?>
                                        <?php // Плашка — ссылка: подсказка обрезана клеткой, а подробности ждут на странице события ?>
                                        <?php // The chip is a link: the tooltip is limited by the cell, the details wait on the event page ?>
                                        <a class="cal-event<?= $role !== 'single' ? ' cal-multi cal-multi-' . $role : '' ?>"
                                           href="<?= h(Request::root() . '?e=' . Schedule::eventId($event)) ?>"
                                           data-tip="<?= h(Schedule::tooltipText($event, $cell['dateKey'])) ?>">
                                            <span class="cal-event-text"><?= h(Schedule::chipText($event, $cell['dateKey'])) ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <?= $modules->zone('below_schedule') ?>
</main>
