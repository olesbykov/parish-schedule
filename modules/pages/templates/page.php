<?php
/**
 * One page of the site: a title and the rendered text.
 * Одна страница сайта: заголовок и отрендеренный текст.
 *
 * @var array<string, mixed> $page
 * @var string $html
 */
declare(strict_types=1);

if (!defined('APP_PAGE')) {
    // Прямое обращение к шаблону — 404, как и у остальных подключаемых файлов.
    // A direct request for a template is a 404, like every other includable file.
    http_response_code(404);
    exit;
}
?>
<article class="page-text">
    <h1 class="page-text-title"><?= h((string)$page['title']) ?></h1>
    <div class="page-text-body">
        <?= $html ?>
    </div>
</article>
