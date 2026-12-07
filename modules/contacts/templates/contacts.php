<?php
/**
 * Footer contacts block.
 * Блок контактов в подвале.
 *
 * Rendered by the module, wrapped by the theme: the module knows nothing about
 * the page around it, the theme knows nothing about contact fields.
 * Рисует модуль, оборачивает тема: модуль не знает о странице вокруг, тема —
 * о полях контактов.
 *
 * @var array<string, mixed> $address
 * @var array<string, mixed> $map
 * @var array<string, mixed> $phone
 * @var array<string, mixed> $phoneHref
 * @var array<string, mixed> $email
 * @var array<string, mixed> $social
 * @var array<string, mixed> $title
 * @var array<string, mixed> $socialTitle
 */
declare(strict_types=1);
?>
<?php // id="contacts" — якорь для меню: подвал далеко от начала длинного
// расписания, и ссылка из шапки должна вести прямо сюда.
// id="contacts" is the menu anchor: the footer is far from the top of a long
// schedule, and the header link must land right here.
?>
<div class="contacts" id="contacts">
    <?php if ($address !== '' || $phone !== '' || $email !== ''): ?>
        <div class="contacts-block">
            <span class="contacts-title"><?= h((string)$title) ?></span>
            <?php if ($address !== ''): ?>
                <?php // Адрес ведёт на карту, когда карта есть: нажать проще, чем копировать.
                // The address leads to the map when a map is set: tapping beats copying. ?>
                <?php if ($map !== ''): ?>
                    <a href="<?= h((string)$map) ?>" target="_blank" rel="noopener noreferrer"><?= h((string)$address) ?></a>
                <?php else: ?>
                    <span><?= h((string)$address) ?></span>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($phone !== '' && $phoneHref !== ''): ?>
                <a href="<?= h((string)$phoneHref) ?>"><?= h((string)$phone) ?></a>
            <?php elseif ($phone !== ''): ?>
                <span><?= h((string)$phone) ?></span>
            <?php endif; ?>
            <?php if ($email !== ''): ?>
                <a href="mailto:<?= h((string)$email) ?>"><?= h((string)$email) ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($social !== []): ?>
        <div class="contacts-block">
            <span class="contacts-title"><?= h((string)$socialTitle) ?></span>
            <div class="contacts-social">
                <?php foreach ((array)$social as $link): ?>
                    <a href="<?= h((string)$link['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h((string)$link['label']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
