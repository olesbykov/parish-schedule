<?php
/**
 * Rector's word block above the schedule.
 * Блок слова настоятеля над расписанием.
 *
 * @var string $title
 * @var list<string> $paragraphs
 * @var string $signature
 * @var string $photo
 * @var string $linkLabel
 * @var string $linkUrl
 */
declare(strict_types=1);
?>
<section class="rector">
    <div class="rector-text">
        <h2 class="rector-title"><?= h($title) ?></h2>
        <?php foreach ($paragraphs as $paragraph): ?>
            <p class="rector-paragraph"><?= nl2br(h($paragraph)) ?></p>
        <?php endforeach; ?>
        <?php if ($signature !== ''): ?>
            <p class="rector-signature"><?= h($signature) ?></p>
        <?php endif; ?>
        <?php if ($linkUrl !== '' && $linkLabel !== ''): ?>
            <a class="rector-link" href="<?= h($linkUrl) ?>" rel="noopener noreferrer"><?= h($linkLabel) ?></a>
        <?php endif; ?>
    </div>
    <?php if ($photo !== ''): ?>
        <img class="rector-photo" src="<?= h($photo) ?>" alt="<?= h($signature !== '' ? $signature : $title) ?>" loading="lazy">
    <?php endif; ?>
</section>
