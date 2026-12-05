<?php
/**
 * One event on its own page: everything the feed knows about it.
 * Одно событие на своей странице: всё, что известно о нём из календаря.
 *
 * This is the address a social post leads to, so it has to answer the questions
 * a reader has after the announcement: when exactly, where, and what it is
 * about. The shell supplies the header, the footer and the page width.
 * Это адрес, на который ведёт публикация в соцсети, поэтому страница отвечает
 * на вопросы читателя после анонса: когда именно, где и о чём. Шапку, подвал и
 * ширину страницы даёт оболочка.
 */
declare(strict_types=1);

$type = (string)($event['type'] ?? 'other');
$category = $categories[$type] ?? null;
$start = $event['start'];
$end = $event['end'];
$lastDay = Schedule::lastDay($event);
$startsToday = $start->format('Y-m-d') === $lastDay;
?>
<article class="event-single">
    <p class="crumb">
        <a href="<?= h(Request::root()) ?>">← <?= h(Lang::t('event.back')) ?></a>
    </p>

    <h1><?= h($event['summary']) ?></h1>

    <?php if ($category !== null): ?>
        <p class="event-tag"><?= h(Lang::pick($category['labels'])) ?></p>
    <?php endif; ?>

    <dl class="event-facts">
        <dt><?= h(Lang::t('event.when')) ?></dt>
        <dd>
            <?php if ($event['allDay']): ?>
                <?php // Событие «на весь день»: время не печатаем, но даты окончания не скрываем ?>
                <?php // An all-day event: no clock time, but the end date is still shown ?>
                <?= h(Lang::dateFull($start)) ?>
                <?php if (!$startsToday): ?>
                    — <?= h(Lang::dateFull($end->modify('-1 day'))) ?>
                <?php endif; ?>
                <span class="event-note"><?= h(Lang::t('time.allDay')) ?></span>
            <?php elseif ($startsToday): ?>
                <?= h(Lang::dateFull($start)) ?>, <?= h($start->format('H:i')) ?>–<?= h($end->format('H:i')) ?>
            <?php else: ?>
                <?= h(Lang::dateFull($start)) ?>, <?= h($start->format('H:i')) ?>
                — <?= h(Lang::dateFull($end)) ?>, <?= h($end->format('H:i')) ?>
            <?php endif; ?>
        </dd>

        <?php if ($event['location'] !== ''): ?>
            <dt><?= h(Lang::t('event.where')) ?></dt>
            <dd><?= h($event['location']) ?></dd>
        <?php endif; ?>
    </dl>

    <?php
    // Общие сведения прихода: адрес, карта, телефон. Они не относятся к
    // конкретному событию, но именно их ищет читатель, открыв анонс. Блок
    // собирается только из того, что задано в конфиге.
    // Parish-wide details: address, map, phone. They are not about one event,
    // but that is what a reader looks for after opening an announcement. The
    // block is built only from what the config holds.
    $howAddress = Config::contactAddress();
    $howPhone = Config::contactPhone();
    $howMap = Config::mapEmbed();
    $howMapLink = Config::mapLink();
    ?>
    <?php if ($howAddress !== '' || $howPhone !== '' || $howMap !== ''): ?>
    <section class="event-howto">
        <h2 class="event-subtitle"><?= h(Lang::t('event.howToGet')) ?></h2>
        <?php if ($howAddress !== ''): ?>
            <p class="event-howto-address">
                <?= h($howAddress) ?>
                <?php if ($howMapLink !== ''): ?>
                    · <a href="<?= h($howMapLink) ?>" target="_blank" rel="noopener noreferrer"><?= h(Lang::t('event.openMap')) ?></a>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if ($howPhone !== ''): ?>
            <p class="event-howto-phone">
                <?= h(Lang::t('event.phone')) ?>:
                <a href="<?= h('tel:+' . preg_replace('~[^0-9]~', '', $howPhone)) ?>"><?= h($howPhone) ?></a>
            </p>
        <?php endif; ?>
        <?php if ($howMap !== ''): ?>
            <?php // Карта грузится лениво и без передачи адреса страницы наружу ?>
            <?php // The map loads lazily and does not pass the page address to the provider ?>
            <div class="event-map">
                <iframe src="<?= h($howMap) ?>" title="<?= h(Lang::t('event.howToGet')) ?>"
                        loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                        allowfullscreen></iframe>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($event['description'] !== ''): ?>
        <h2 class="event-subtitle"><?= h(Lang::t('event.about')) ?></h2>
        <?php // Описание приходит из календаря как текст: сначала экранирование, потом переносы ?>
        <?php // The description arrives from the feed as text: escaping first, line breaks after ?>
        <div class="event-text"><?= nl2br(h($event['description'])) ?></div>
    <?php endif; ?>

    <?php if ($event['url'] !== ''): ?>
        <?php // rel="noopener" не даёт чужой вкладке управлять этой страницей ?>
        <?php // rel="noopener" keeps the new tab from controlling this page ?>
        <p class="event-actions">
            <a class="button" href="<?= h($event['url']) ?>" target="_blank" rel="noopener noreferrer">
                <?= h(Lang::t('event.external')) ?>
            </a>
        </p>
    <?php endif; ?>
</article>
