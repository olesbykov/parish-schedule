<?php
/**
 * 404 page body, wrapped by the usual layout.
 * Тело страницы 404, оборачивается обычной оболочкой.
 *
 * The page fills the screen and centres its content, with the same soft glow
 * the hero block uses, so an error page looks like part of the site rather than
 * a bare message.
 * Страница занимает экран и центрирует содержимое, со тем же мягким свечением,
 * что и у главного блока: страница ошибки выглядит частью сайта, а не голым
 * сообщением.
 */
declare(strict_types=1);
?>
<section class="notfound">
    <?php // Свечение вынесено в отдельный слой, чтобы не мешать нажатиям | The glow sits in its own layer so it never blocks clicks ?>
    <span class="notfound-glow" aria-hidden="true"></span>
    <div class="wrap notfound-inner">
        <p class="code">404</p>
        <h1><?= h(Lang::t('notfound.title')) ?></h1>
        <p class="notfound-text"><?= h(Lang::t('notfound.text')) ?></p>
        <a class="button" href="<?= h(Request::root()) ?>"><?= h(Lang::t('notfound.home')) ?></a>
    </div>
</section>
