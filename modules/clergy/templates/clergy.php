<?php
/**
 * Clergy block under the schedule.
 * Блок служителей под расписанием.
 *
 * @var string $title
 * @var string $intro
 * @var list<array<string, string>> $people
 */
declare(strict_types=1);
?>
<?php // id="clergy" — якорь для меню: расписание бывает на год вперёд, и без него
// до блока служителей не долистать. Пункт меню объявлен в манифесте модуля.
// id="clergy" is the menu anchor: a schedule may span a year, and without it
// the clergy block cannot be reached. The menu item is declared in the manifest.
?>
<section class="clergy" id="clergy">
    <h2 class="clergy-title"><?= h($title) ?></h2>
    <?php if ($intro !== ''): ?>
        <p class="clergy-intro"><?= nl2br(h($intro)) ?></p>
    <?php endif; ?>
    <div class="clergy-grid">
        <?php foreach ($people as $person): ?>
            <article class="clergy-card">
                <?php if ($person['photo'] !== ''): ?>
                    <img class="clergy-photo" src="<?= h($person['photo']) ?>" alt="<?= h($person['name']) ?>" loading="lazy">
                <?php endif; ?>
                <h3 class="clergy-name"><?= h($person['name']) ?></h3>
                <?php if ($person['role'] !== ''): ?>
                    <p class="clergy-role"><?= h($person['role']) ?></p>
                <?php endif; ?>
                <?php if ($person['note'] !== ''): ?>
                    <p class="clergy-note"><?= nl2br(h($person['note'])) ?></p>
                <?php endif; ?>
                <?php if ($person['contactHref'] !== ''): ?>
                    <a class="clergy-contact" href="<?= h($person['contactHref']) ?>" rel="noopener noreferrer"><?= h($person['contactLabel']) ?></a>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
