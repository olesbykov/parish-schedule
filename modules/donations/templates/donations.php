<?php
/**
 * Donations block and page — the module's own markup.
 * Блок и страница пожертвований — собственная разметка модуля.
 *
 * Why it lives here and not in theme/: the theme must not know that donations exist. Remove
 * the module folder and nothing on the site mentions donations any more — no dead template,
 * no unused CSS, no leftover class names.
 * Почему шаблон здесь, а не в theme/: тема не должна знать о пожертвованиях. Удалили папку
 * модуля — на сайте о них больше ничего не напоминает: ни мёртвого шаблона, ни лишнего CSS.
 *
 * @var array<int, array<string, mixed>> $ways   configured ways to donate | настроенные способы
 * @var bool                             $compact true inside the page | true при выводе в странице
 * @var string                           $title
 * @var string                           $intro
 * @var string                           $moreHref  link to the full page | ссылка на полную страницу
 * @var string                           $moreLabel
 */
declare(strict_types=1);

$ways = is_array($ways ?? null) ? $ways : [];
$compact = (bool)($compact ?? false);
$title = (string)($title ?? '');
$intro = (string)($intro ?? '');
$moreHref = (string)($moreHref ?? '');
$moreLabel = (string)($moreLabel ?? '');

// Внутри страницы блок — часть документа, поэтому заголовок третьего уровня. На своей
// странице он единственный заголовок и должен быть первого уровня.
// Inside the page the block is part of the document, so a third-level heading. On its own
// page it is the only heading and must be the first level.
$headingTag = $compact ? 'h3' : 'h1';
?>
<section class="donations<?= $compact ? ' donations-compact' : '' ?>">
    <<?= $headingTag ?>><?= h($title) ?></<?= $headingTag ?>>
    <?php if ($ways === []): ?>
        <p class="intro"><?= h(Lang::t('donations.empty')) ?></p>
    <?php else: ?>
        <?php if ($intro !== ''): ?>
            <p class="intro"><?= h($intro) ?></p>
        <?php endif; ?>
        <ul>
            <?php foreach ($ways as $way): ?>
                <?php
                if (!is_array($way)) {
                    continue;
                }
                // Подпись способа может быть картой языков, как в манифесте модуля.
                // A way label may be a per-language map, like everywhere else in a manifest.
                $kind = $way['kind'] ?? '';
                $kind = is_array($kind) ? Lang::pick($kind) : (string)$kind;
                $value = trim((string)($way['value'] ?? ''));
                $note = $way['note'] ?? '';
                $note = is_array($note) ? Lang::pick($note) : (string)$note;
                // В href попадают только http и https: прочие схемы отбрасываются.
                // Only http and https reach href: every other scheme is dropped.
                $isLink = preg_match('~^https?://~i', $value) === 1;
                ?>
                <li>
                    <?php if ($kind !== ''): ?>
                        <span class="kind"><?= h($kind) ?></span>
                    <?php endif; ?>
                    <?php if ($value !== ''): ?>
                        <?php if ($isLink): ?>
                            <a href="<?= h($value) ?>" rel="noopener noreferrer nofollow"><?= h($value) ?></a>
                        <?php else: ?>
                            <code><?= h($value) ?></code>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php
                    // Реквизиты можно перечислить по полям, а не одной строкой: тогда выходит
                    // таблица «подпись — значение», удобная для сверки и для копирования.
                    // Details may be listed field by field instead of a single line: the page
                    // then shows a "label - value" table that is easy to check and to copy.
                    $fields = $way['fields'] ?? [];
                    ?>
                    <?php if (is_array($fields) && $fields !== []): ?>
                        <dl class="requisites">
                            <?php foreach ($fields as $field): ?>
                                <?php
                                if (!is_array($field)) {
                                    continue;
                                }
                                $fieldValue = trim((string)($field['value'] ?? ''));
                                if ($fieldValue === '') {
                                    continue;
                                }
                                // Подпись: заданная в настройках, затем стандартная по ключу
                                // поля, в крайнем случае — сам ключ.
                                // Label: the configured one, then the standard one for a known
                                // field key, and the bare key as the last resort.
                                // Порядок: своё название, затем подпись из настроек,
                                // затем стандартный перевод по ключу поля.
                                // Order: the own label, then a configured label, then
                                // the standard translation for the field key.
                                $label = $field['title'] ?? ($field['label'] ?? null);
                                $label = is_array($label) ? Lang::pick($label) : $label;
                                $label = $label === null ? '' : trim((string)$label);
                                if ($label === '') {
                                    $fieldKey = trim((string)($field['key'] ?? ''));
                                    $translated = $fieldKey === '' ? '' : Lang::t('donations.field.' . $fieldKey);
                                    // Lang::t возвращает ключ, если перевода нет: показываем ключ.
                                    // Lang::t returns the key when there is no translation.
                                    $label = $translated === 'donations.field.' . $fieldKey ? $fieldKey : $translated;
                                }
                                ?>
                                <?php if ($label !== ''): ?>
                                    <dt><?= h($label) ?></dt>
                                    <dd><?= h($fieldValue) ?></dd>
                                <?php else: ?>
                                    <dd class="requisite-wide"><?= h($fieldValue) ?></dd>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>
                    <?php if ($note !== ''): ?>
                        <span class="note"><?= h($note) ?></span>
                    <?php endif; ?>
                    <?php
                    // QR — только готовый локальный файл: внешний генератор картинок узнал бы
                    // платёжную ссылку, а она не должна уходить третьей стороне.
                    // A QR is a ready local file: an external image generator would learn the
                    // payment link, and it must not leave for a third party.
                    $qr = trim((string)($way['qr'] ?? ''));
                    // Путь к файлу идёт от корня сайта: относительный не нашёлся бы на
                    // странице модуля, открытой по своему адресу.
                    // The file path comes from the site root: a relative one would not be
                    // found on a module page opened at its own address.
                    $qrSrc = $qr === '' ? '' : (preg_match('~^https?://~i', $qr) === 1 ? $qr : Request::url($qr));
                    ?>
                    <?php if ($qrSrc !== ''): ?>
                        <span class="qr"><img src="<?= h($qrSrc) ?>" alt="<?= h($kind) ?>" loading="lazy"></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($compact && $moreHref !== ''): ?>
            <p class="more"><a href="<?= h($moreHref) ?>"><?= h($moreLabel) ?></a></p>
        <?php endif; ?>
    <?php endif; ?>

    <?php
    // Нужды общины: цели, а не способы оплаты. Выводятся после способов, потому что
    // человек сначала решает «как», потом «на что».
    // Parish needs: goals, not payment ways. They follow the ways, because a person
    // first decides "how" and then "what for".
    $needs = is_array($needs ?? null) ? $needs : [];
    $needItems = [];
    foreach ($needs as $need) {
        if (!is_array($need)) {
            continue;
        }
        $needTitle = trim((string)($need['title'] ?? ''));
        if ($needTitle === '') {
            continue;
        }
        $needUrl = trim((string)($need['url'] ?? ''));
        $needItems[] = [
            'title' => $needTitle,
            'amount' => trim((string)($need['amount'] ?? '')),
            'note' => trim((string)($need['note'] ?? '')),
            'url' => preg_match('~^https?://~i', $needUrl) === 1 ? $needUrl : '',
        ];
    }
    ?>
    <?php if ($needItems !== []): ?>
        <div class="needs">
            <h3 class="needs-title"><?= h(Lang::t('donations.needs')) ?></h3>
            <ul class="needs-list">
                <?php foreach ($needItems as $need): ?>
                    <li class="need">
                        <div class="need-head">
                            <span class="need-title"><?= h($need['title']) ?></span>
                            <?php if ($need['amount'] !== ''): ?>
                                <span class="need-amount"><?= h($need['amount']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($need['note'] !== ''): ?>
                            <p class="need-note"><?= h($need['note']) ?></p>
                        <?php endif; ?>
                        <?php if ($need['url'] !== ''): ?>
                            <a class="need-link" href="<?= h($need['url']) ?>" rel="noopener noreferrer nofollow"><?= h(Lang::t('donations.needMore')) ?></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>
