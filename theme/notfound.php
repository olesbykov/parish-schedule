<?php
/**
 * 404 page body, wrapped by the usual layout.
 * Тело страницы 404, оборачивается обычной оболочкой.
 */
declare(strict_types=1);
?>
<section class="wrap notfound">
    <p class="code">404</p>
    <h1><?= h(Lang::t('notfound.title')) ?></h1>
    <p><?= h(Lang::t('notfound.text')) ?></p>
    <a class="button" href="<?= h(Request::root()) ?>"><?= h(Lang::t('notfound.home')) ?></a>
</section>
