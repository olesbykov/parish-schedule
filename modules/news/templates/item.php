<?php
/**
 * One news item: date, picture, text.
 * Одна новость: дата, картинка, текст.
 *
 * @var array<string, mixed> $item
 * @var string $html
 * @var DateTimeImmutable|null $date
 * @var string $backHref
 * @var string $backLabel
 */
declare(strict_types=1);

if (!defined('APP_PAGE')) {
    http_response_code(404);
    exit;
}

$image = trim((string)($item['image'] ?? ''));
?>
<article class="news-item">
    <?php if ($date !== null): ?>
        <time class="news-date" datetime="<?= h($date->format('Y-m-d')) ?>">
            <?= h(Lang::dateFull($date)) ?>
        </time>
    <?php endif; ?>
    <h1 class="news-title"><?= h((string)$item['title']) ?></h1>

    <?php if ($image !== ''): ?>
        <img class="news-item-image" src="<?= h(Request::url($image)) ?>" alt="" loading="lazy">
    <?php endif; ?>

    <div class="news-body">
        <?= $html ?>
    </div>

    <p class="news-back">
        <a href="<?= h($backHref) ?>"><?= h($backLabel) ?></a>
    </p>
</article>
