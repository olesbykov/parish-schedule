<?php
/**
 * Three newest items under the schedule.
 * Три свежие новости под расписанием.
 *
 * @var list<array<string, mixed>> $items
 * @var string $title
 * @var string $moreHref
 * @var string $moreLabel
 */
declare(strict_types=1);

if (!defined('APP_PAGE')) {
    http_response_code(404);
    exit;
}
?>
<section class="news news-teaser">
    <div class="news-teaser-head">
        <h2 class="news-teaser-title"><?= h($title) ?></h2>
        <a class="news-teaser-more" href="<?= h($moreHref) ?>"><?= h($moreLabel) ?></a>
    </div>
    <div class="news-list news-list-teaser">
        <?php foreach ($items as $item): ?>
            <?php
            $date = News::date($item);
            $href = '?p=news/' . rawurlencode((string)$item['slug']);
            ?>
            <article class="news-card">
                <div class="news-card-body">
                    <?php if ($date !== null): ?>
                        <time class="news-date" datetime="<?= h($date->format('Y-m-d')) ?>">
                            <?= h(Lang::dateShort($date)) ?>
                        </time>
                    <?php endif; ?>
                    <h3 class="news-card-title">
                        <a href="<?= h($href) ?>"><?= h((string)$item['title']) ?></a>
                    </h3>
                    <p class="news-card-text"><?= h(News::summary($item)) ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
