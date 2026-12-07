<?php
/**
 * The list of news: a card per item, newest first.
 * Список новостей: карточка на новость, свежие сверху.
 *
 * @var list<array<string, mixed>> $items
 * @var int $page
 * @var int $pages
 * @var string $title
 * @var string $intro
 */
declare(strict_types=1);

if (!defined('APP_PAGE')) {
    http_response_code(404);
    exit;
}
?>
<section class="news">
    <h1 class="news-title"><?= h($title) ?></h1>
    <?php if ($intro !== ''): ?>
        <p class="news-intro"><?= h($intro) ?></p>
    <?php endif; ?>

    <?php if ($items === []): ?>
        <p class="news-empty"><?= h(Lang::t('news.empty')) ?></p>
    <?php else: ?>
        <div class="news-list">
            <?php foreach ($items as $item): ?>
                <?php
                $date = News::date($item);
                $href = '?p=news/' . rawurlencode((string)$item['slug']);
                $image = trim((string)($item['image'] ?? ''));
                ?>
                <article class="news-card">
                    <?php if ($image !== ''): ?>
                        <a class="news-card-image" href="<?= h($href) ?>">
                            <img src="<?= h(Request::url($image)) ?>" alt="" loading="lazy">
                        </a>
                    <?php endif; ?>
                    <div class="news-card-body">
                        <?php if ($date !== null): ?>
                            <time class="news-date" datetime="<?= h($date->format('Y-m-d')) ?>">
                                <?= h(Lang::dateFull($date)) ?>
                            </time>
                        <?php endif; ?>
                        <h2 class="news-card-title">
                            <a href="<?= h($href) ?>"><?= h((string)$item['title']) ?></a>
                        </h2>
                        <p class="news-card-text"><?= h(News::summary($item)) ?></p>
                        <a class="news-card-more" href="<?= h($href) ?>"><?= h(Lang::t('news.read')) ?></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="news-pager">
                <?php if ($page > 1): ?>
                    <a class="news-pager-link" href="?p=news&amp;page=<?= $page - 1 ?>">
                        <?= h(Lang::t('news.prev')) ?>
                    </a>
                <?php endif; ?>
                <span class="news-pager-count"><?= h(Lang::t('news.page', ['n' => $page, 'total' => $pages])) ?></span>
                <?php if ($page < $pages): ?>
                    <a class="news-pager-link" href="?p=news&amp;page=<?= $page + 1 ?>">
                        <?= h(Lang::t('news.next')) ?>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
