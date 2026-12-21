<?php
/**
 * Control panel layout: overview, module settings, message preview.
 * Разметка панели управления: обзор, настройки модуля, предпросмотр сообщения.
 *
 * @var string $csrf
 * @var array{ok: bool, text: string}|null $flash
 * @var string $tab
 * @var list<array{id: string, name: string, version: string, configured: bool, settings: int}> $modules
 * @var array<string, string> $overview
 * @var string $engine
 * @var string $site
 * @var string $id
 * @var array<string, mixed>|null $manifest
 * @var string|null $name
 * @var string|null $version
 * @var string|null $schema_html
 * @var string|null $settings_path
 * @var bool|null $has_file
 * @var list<array<string, mixed>>|null $events
 * @var string|null $selected
 * @var int|null $hours
 * @var string|null $kind
 * @var array<string, mixed>|null $message
 * @var bool|null $rich
 * @var string|null $error
 * @var string|null $buttons
 * @var string|null $post_url
 * @var string|null $post_url_label
 * @var array<string, string>|null $channels
 * @var string|null $channel
 * @var string|null $target
 */
declare(strict_types=1);

$base = Request::url('?p=admin');
$token = htmlspecialchars($csrf, ENT_QUOTES);
?>
<div class="admin">
    <div class="admin-bar">
        <div>
            <div class="admin-kicker"><?= htmlspecialchars($site, ENT_QUOTES) ?></div>
            <h1 class="admin-title"><?= Lang::t('admin.title') ?></h1>
        </div>
        <form method="post" action="<?= htmlspecialchars($base, ENT_QUOTES) ?>" class="admin-inline">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf" value="<?= $token ?>">
            <button type="submit" class="admin-btn"><?= Lang::t('admin.logout') ?></button>
        </form>
    </div>

    <?php if ($flash !== null): ?>
        <div class="admin-note <?= $flash['ok'] ? 'admin-note-ok' : 'admin-note-err' ?>">
            <?= htmlspecialchars($flash['text'], ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="admin-note admin-note-err"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <nav class="admin-tabs">
        <a class="admin-tab<?= $tab === 'overview' ? ' is-on' : '' ?>"
           href="<?= htmlspecialchars($base, ENT_QUOTES) ?>"><?= Lang::t('admin.tab.overview') ?></a>
        <a class="admin-tab<?= $tab === 'preview' ? ' is-on' : '' ?>"
           href="<?= htmlspecialchars($base . '&tab=preview', ENT_QUOTES) ?>"><?= Lang::t('admin.tab.preview') ?></a>
        <a class="admin-tab<?= $tab === 'site' ? ' is-on' : '' ?>"
           href="<?= htmlspecialchars($base . '&tab=site', ENT_QUOTES) ?>"><?= Lang::t('admin.tab.settings') ?></a>
        <?php
        // Вкладки модулей: список приходит от ядра, панель не знает их имён.
        // Module tabs: the list comes from the core, the panel knows no names.
        foreach (($admin_tabs ?? []) as $tabId => $tabTitle): ?>
            <a class="admin-tab<?= $tab === $tabId ? ' is-on' : '' ?>"
               href="<?= htmlspecialchars($base . '&tab=' . urlencode((string)$tabId), ENT_QUOTES) ?>"><?= htmlspecialchars((string)$tabTitle, ENT_QUOTES) ?></a>
        <?php endforeach; ?>
        <a class="admin-tab" href="<?= htmlspecialchars(Request::url('/'), ENT_QUOTES) ?>"><?= Lang::t('admin.tab.site') ?> ↗</a>
    </nav>

    <?php if ($tab === 'overview'): ?>
        <div class="admin-grid">
            <div class="admin-card">
                <h2 class="admin-h2"><?= Lang::t('admin.over.title') ?></h2>
                <dl class="admin-facts">
                    <dt><?= Lang::t('admin.over.feed') ?></dt><dd><?= htmlspecialchars($overview['calendar'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.checked') ?></dt><dd><?= htmlspecialchars($overview['checked'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.channels') ?></dt><dd><?= htmlspecialchars($overview['channels'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.cache') ?></dt><dd><?= htmlspecialchars($overview['cache'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.engine') ?></dt><dd><?= htmlspecialchars($engine, ENT_QUOTES) ?></dd>
                    <?php
                    // Строки от модулей: каждый знает, где лежат его данные, поэтому
                    // панель не угадывает пути. Без постинга строки с журналом нет.
                    // Rows from modules: each knows where its data lives, so the panel
                    // guesses no paths. Without posting there is no journal row.
                    foreach ((array)($overview['stats'] ?? []) as $stat): ?>
                        <dt><?= htmlspecialchars((string)$stat['label'], ENT_QUOTES) ?></dt><dd><?= htmlspecialchars((string)$stat['value'], ENT_QUOTES) ?></dd>
                    <?php endforeach; ?>
                </dl>
            </div>

            <div class="admin-card">
                <h2 class="admin-h2"><?= Lang::t('admin.over.actions') ?></h2>
                <div class="admin-actions">
                    <form method="post" action="<?= htmlspecialchars($base, ENT_QUOTES) ?>" class="admin-inline">
                        <input type="hidden" name="action" value="check-telegram">
                        <input type="hidden" name="csrf" value="<?= $token ?>">
                        <button type="submit" class="admin-btn"><?= Lang::t('admin.act.check') ?></button>
                    </form>
                    <form method="post" action="<?= htmlspecialchars($base, ENT_QUOTES) ?>" class="admin-inline"
                          onsubmit="return confirm('<?= Lang::t('admin.act.run_confirm') ?>');">
                        <input type="hidden" name="action" value="run-posting">
                        <input type="hidden" name="csrf" value="<?= $token ?>">
                        <button type="submit" class="admin-btn admin-btn-main"><?= Lang::t('admin.act.run') ?></button>
                    </form>
                    <form method="post" action="<?= htmlspecialchars($base, ENT_QUOTES) ?>" class="admin-inline"
                          onsubmit="return confirm('<?= Lang::t('admin.act.cache_confirm') ?>');">
                        <input type="hidden" name="action" value="clear-cache">
                        <input type="hidden" name="csrf" value="<?= $token ?>">
                        <button type="submit" class="admin-btn"><?= Lang::t('admin.act.cache_clear') ?></button>
                    </form>
                    <form method="post" action="<?= htmlspecialchars($base, ENT_QUOTES) ?>" class="admin-inline">
                        <input type="hidden" name="action" value="clear-cache">
                        <input type="hidden" name="warm" value="1">
                        <input type="hidden" name="csrf" value="<?= $token ?>">
                        <button type="submit" class="admin-btn"><?= Lang::t('admin.act.cache_warm') ?></button>
                    </form>
                </div>
                <p class="admin-muted"><?= Lang::t('admin.act.run_hint') ?></p>
                <p class="admin-muted"><?= Lang::t('admin.act.cache_hint') ?></p>
            </div>
        </div>

        <div class="admin-card">
            <h2 class="admin-h2"><?= Lang::t('admin.over.modules') ?></h2>
            <table class="admin-table">
                <thead>
                <tr>
                    <th><?= Lang::t('admin.col.module') ?></th>
                    <th><?= Lang::t('admin.col.version') ?></th>
                    <th><?= Lang::t('admin.col.settings') ?></th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($modules as $module): ?>
                    <tr>
                        <td>
                            <strong><?= $module['name'] ?></strong>
                            <div class="admin-muted"><?= htmlspecialchars($module['id'], ENT_QUOTES) ?></div>
                        </td>
                        <td><?= htmlspecialchars($module['version'], ENT_QUOTES) ?></td>
                        <td>
                            <?php if ($module['settings'] === 0): ?>
                                <span class="admin-muted">—</span>
                            <?php elseif ($module['configured']): ?>
                                <span class="admin-badge admin-badge-ok"><?= Lang::t('admin.set.configured') ?></span>
                            <?php else: ?>
                                <span class="admin-badge"><?= Lang::t('admin.set.defaults') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="admin-right">
                            <?php if ($module['settings'] > 0): ?>
                                <a class="admin-btn admin-btn-small"
                                   href="<?= htmlspecialchars($base . '&tab=module&id=' . urlencode($module['id']), ENT_QUOTES) ?>">
                                    <?= Lang::t('admin.set.open') ?>
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php elseif ($tab === 'module'): ?>
        <div class="admin-card">
            <h2 class="admin-h2"><?= $name ?? '' ?> <span class="admin-muted">v<?= htmlspecialchars((string)$version, ENT_QUOTES) ?></span></h2>
            <p class="admin-muted">
                <?= htmlspecialchars((string)$settings_path, ENT_QUOTES) ?>
                <?php if (empty($has_file)): ?>
                    · <?= Lang::t('admin.set.willcreate') ?>
                <?php endif; ?>
            </p>
            <form method="post" action="<?= htmlspecialchars($base . '&tab=module&id=' . urlencode($id), ENT_QUOTES) ?>" class="admin-form" data-ajax-save>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="csrf" value="<?= $token ?>">
                <input type="hidden" name="id" value="<?= htmlspecialchars($id, ENT_QUOTES) ?>">
                <?= $schema_html ?? '' ?>
                <?php // Сообщение о сохранении без перезагрузки: скрипт панели пишет сюда
                      // итог, а без скрипта страница возвращается обычным POST с тем же
                      // сообщением наверху.
                      // The save result without a reload: the panel script writes here, while
                      // without it the page returns through a plain POST with the same note. ?>
                <div class="admin-note" data-save-note hidden></div>
                <div class="admin-actions">
                    <button type="submit" class="admin-btn admin-btn-main"><?= Lang::t('admin.set.save') ?></button>
                    <a class="admin-btn" href="<?= htmlspecialchars($base, ENT_QUOTES) ?>"><?= Lang::t('admin.cancel') ?></a>
                </div>
            </form>
        </div>

    <?php elseif ($tab === 'preview'): ?>
        <div class="admin-card">
            <h2 class="admin-h2"><?= Lang::t('admin.prev.title') ?></h2>
            <form method="get" action="<?= htmlspecialchars(Request::url(''), ENT_QUOTES) ?>" class="admin-form admin-form-row" data-preview-form>
                <input type="hidden" name="p" value="admin">
                <input type="hidden" name="tab" value="preview">
                <div class="field">
                    <label class="field-label" for="kind"><?= Lang::t('admin.prev.kind') ?></label>
                    <select id="kind" name="kind" data-kind>
                        <?php // Список приходит из постинга: два встроенных вида плюс те,
                              // что объявляют другие модули. Шаблон не знает ни одного
                              // имени модуля, поэтому новый вид появляется сам.
                              // The list comes from posting: two built-in kinds plus the
                              // ones other modules declare. The template knows no module
                              // name, so a new kind appears by itself. ?>
                        <?php foreach ((array)($kinds ?? []) as $kindId => $kindLabel): ?>
                            <option value="<?= htmlspecialchars((string)$kindId, ENT_QUOTES) ?>"<?= (string)$kind === (string)$kindId ? ' selected' : '' ?>><?= htmlspecialchars((string)$kindLabel, ENT_QUOTES) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php // Обе группы полей всегда в разметке, видимость переключает
                      // скрипт: раньше группу выбирал сервер, и вернуться к другому
                      // типу без «Показать» было нельзя — страница перерисовывалась
                      // уже с чужой группой.
                      // Both field groups are always in the markup and a script
                      // switches their visibility: the server used to choose the
                      // group, so switching back needed "Show" — the page came back
                      // already showing the other group. ?>
                <div class="field" data-kind-group="reminder"<?= $kind === 'reminder' ? '' : ' hidden' ?>>
                    <label class="field-label" for="event"><?= Lang::t('admin.prev.event') ?></label>
                    <select id="event" name="event">
                        <?php foreach ((array)$events as $item): ?>
                            <option value="<?= htmlspecialchars((string)$item['uid'], ENT_QUOTES) ?>"
                                <?= (string)$item['uid'] === (string)$selected ? ' selected' : '' ?>>
                                <?= htmlspecialchars(Lang::dateShort($item['start']) . ' · ' . (string)$item['summary'], ENT_QUOTES) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field field-small" data-kind-group="reminder"<?= $kind === 'reminder' ? '' : ' hidden' ?>>
                    <label class="field-label" for="hours"><?= Lang::t('admin.prev.hours') ?></label>
                    <input type="number" id="hours" name="hours" value="<?= (int)$hours ?>" min="1" max="336">
                </div>
                <div class="field field-small" data-kind-group="digest"<?= $kind === 'digest' ? '' : ' hidden' ?>>
                    <label class="field-label" for="days"><?= Lang::t('admin.prev.days') ?></label>
                    <input type="number" id="days" name="days" value="<?= (int)$days ?>" min="1" max="31">
                </div>
                <?php // Кнопки и основную ссылку можно поправить для одного поста:
                      // настройки модуля при этом не меняются. Строки — «Подпись | адрес»,
                      // принимаются только адреса http(s), как и при обычной отправке.
                      // Buttons and the main link are editable for a single post without
                      // touching the module settings. Lines are "Label | address", and
                      // only http(s) addresses are taken, exactly as in a normal send. ?>
                <div class="field field-grow">
                    <label class="field-label" for="buttons"><?= Lang::t('admin.prev.buttons_edit') ?></label>
                    <textarea id="buttons" name="buttons" rows="3" placeholder="Подробнее | https://example.org/page"><?= htmlspecialchars((string)($buttons ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                <div class="field">
                    <label class="field-label" for="post_url_label"><?= Lang::t('admin.prev.url_label') ?></label>
                    <input type="text" id="post_url_label" name="post_url_label" value="<?= htmlspecialchars((string)($post_url_label ?? ''), ENT_QUOTES) ?>">
                </div>
                <div class="field">
                    <label class="field-label" for="post_url"><?= Lang::t('admin.prev.url') ?></label>
                    <input type="url" id="post_url" name="post_url" value="<?= htmlspecialchars((string)($post_url ?? ''), ENT_QUOTES) ?>">
                </div>
                <?php // Картинки поста — список, а не одно поле: у прихода одна афиша
                      // на неделю, другая на выезд и третья на сбор. Порядок задаёт
                      // владелец: первая картинка несёт подпись и кнопки, остальные
                      // идут за ней. Список едет строкой на строку, поэтому он
                      // переживает загрузку, перемещение и удаление.
                      // The post pictures are a list rather than one field: a parish has
                      // one poster for the week, another for a trip and a third for an
                      // appeal. The owner sets the order: the first picture carries the
                      // caption and the buttons, the rest follow. The list travels one
                      // path per line, so it survives an upload, a move and a deletion. ?>
                <input type="hidden" name="post_images" value="<?= htmlspecialchars((string)($post_images ?? ''), ENT_QUOTES) ?>">
                <div class="field">
                    <label class="field-label" for="post_image_alt"><?= Lang::t('admin.prev.image_alt') ?></label>
                    <input type="text" id="post_image_alt" name="post_image_alt" value="<?= htmlspecialchars((string)($post_image_alt ?? ''), ENT_QUOTES) ?>">
                </div>
                <button type="submit" class="admin-btn"><?= Lang::t('admin.prev.build') ?></button>
            </form>

            <?php
            // Параметры поста, которые повторяет каждая мини-форма: загрузка,
            // добавление по адресу, перемещение и удаление. Без них действие
            // вернуло бы пустой предпросмотр и потеряло выбранное событие.
            // The post parameters every small form repeats: upload, add by address,
            // move and delete. Without them an action would return an empty preview
            // and lose the chosen event.
            $pictures = array_values((array)($images ?? []));
            $carry = [
                'kind' => (string)$kind,
                'event' => (string)$selected,
                'hours' => (string)(int)$hours,
                'days' => (string)(int)$days,
                'buttons' => (string)($buttons ?? ''),
                'post_url' => (string)($post_url ?? ''),
                'post_url_label' => (string)($post_url_label ?? ''),
                'post_image_alt' => (string)($post_image_alt ?? ''),
                'post_images' => (string)($post_images ?? ''),
            ];
            ?>
            <div class="admin-card admin-gallery">
                <h3 class="admin-h3">
                    <?= Lang::t('admin.img.title') ?>
                    <span class="admin-muted"><?= count($pictures) ?> / <?= (int)($max_images ?? 10) ?></span>
                </h3>
                <?php if ($pictures === []): ?>
                    <p class="admin-muted"><?= Lang::t('admin.img.none') ?></p>
                <?php else: ?>
                    <ul class="admin-thumbs">
                        <?php foreach ($pictures as $index => $picture): ?>
                            <?php
                            $src = preg_match('~^https?://~i', (string)$picture) === 1
                                ? (string)$picture
                                : Request::url(ltrim((string)$picture, '/'));
                            ?>
                            <li class="admin-thumb<?= $index === 0 ? ' admin-thumb-main' : '' ?>">
                                <img src="<?= htmlspecialchars($src, ENT_QUOTES) ?>" alt="">
                                <div class="admin-thumb-bar">
                                    <?php foreach (['up' => '↑', 'down' => '↓'] as $dir => $arrow): ?>
                                        <form method="post" action="<?= htmlspecialchars($base . '&tab=preview', ENT_QUOTES) ?>">
                                            <input type="hidden" name="action" value="move-image">
                                            <input type="hidden" name="csrf" value="<?= $token ?>">
                                            <input type="hidden" name="dir" value="<?= $dir ?>">
                                            <input type="hidden" name="image" value="<?= htmlspecialchars((string)$picture, ENT_QUOTES) ?>">
                                            <?php foreach ($carry as $field => $value): ?>
                                                <input type="hidden" name="<?= $field ?>" value="<?= htmlspecialchars($value, ENT_QUOTES) ?>">
                                            <?php endforeach; ?>
                                            <button type="submit" class="admin-thumb-btn" aria-label="<?= Lang::t('admin.img.move') ?>"><?= $arrow ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                    <form method="post" action="<?= htmlspecialchars($base . '&tab=preview', ENT_QUOTES) ?>">
                                        <input type="hidden" name="action" value="drop-image">
                                        <input type="hidden" name="csrf" value="<?= $token ?>">
                                        <input type="hidden" name="image" value="<?= htmlspecialchars((string)$picture, ENT_QUOTES) ?>">
                                        <?php foreach ($carry as $field => $value): ?>
                                            <input type="hidden" name="<?= $field ?>" value="<?= htmlspecialchars($value, ENT_QUOTES) ?>">
                                        <?php endforeach; ?>
                                        <button type="submit" class="admin-thumb-btn admin-thumb-drop" aria-label="<?= Lang::t('admin.img.drop') ?>">×</button>
                                    </form>
                                </div>
                                <?php if ($index === 0): ?>
                                    <span class="admin-thumb-tag"><?= Lang::t('admin.img.main') ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php // Загрузка идёт сразу при выборе файла: на телефоне лишний шаг
                      // «выбрать, потом нажать» только мешает, а кружок показывает,
                      // что запрос действительно пошёл.
                      // An upload starts as soon as a file is chosen: on a phone the
                      // extra "choose, then press" step only gets in the way, and the
                      // spinner shows the request really went out. ?>
                <form method="post" enctype="multipart/form-data"
                      action="<?= htmlspecialchars($base . '&tab=preview', ENT_QUOTES) ?>"
                      class="admin-form admin-form-row admin-upload" data-upload-form>
                    <input type="hidden" name="action" value="upload-image">
                    <input type="hidden" name="csrf" value="<?= $token ?>">
                    <?php foreach ($carry as $field => $value): ?>
                        <input type="hidden" name="<?= $field ?>" value="<?= htmlspecialchars($value, ENT_QUOTES) ?>">
                    <?php endforeach; ?>
                    <div class="field field-grow">
                        <label class="field-label" for="image_file"><?= Lang::t('admin.img.label') ?></label>
                        <input type="file" id="image_file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" data-upload-input>
                        <span class="field-hint"><?= Lang::t('admin.img.hint') ?></span>
                    </div>
                    <button type="submit" class="admin-btn">
                        <span class="admin-spin" data-upload-spin hidden></span>
                        <?= Lang::t('admin.img.upload') ?>
                    </button>
                </form>

                <form method="post" action="<?= htmlspecialchars($base . '&tab=preview', ENT_QUOTES) ?>"
                      class="admin-form admin-form-row">
                    <input type="hidden" name="action" value="add-image">
                    <input type="hidden" name="csrf" value="<?= $token ?>">
                    <?php foreach ($carry as $field => $value): ?>
                        <input type="hidden" name="<?= $field ?>" value="<?= htmlspecialchars($value, ENT_QUOTES) ?>">
                    <?php endforeach; ?>
                    <div class="field field-grow">
                        <label class="field-label" for="image_path"><?= Lang::t('admin.img.bypath') ?></label>
                        <input type="text" id="image_path" name="image_path" placeholder="data/img-posts/poster.jpg">
                        <span class="field-hint"><?= Lang::t('admin.img.bypath_hint') ?></span>
                    </div>
                    <button type="submit" class="admin-btn admin-btn-quiet"><?= Lang::t('admin.img.add') ?></button>
                </form>
            </div>

            <?php if ($message === null): ?>
                <p class="admin-muted"><?= Lang::t('admin.prev.noevent') ?></p>
            <?php else: ?>
                <div class="admin-preview">
                    <div class="admin-preview-body">
                        <div class="admin-preview-label"><?= Lang::t('admin.prev.plain') ?></div>
                        <pre class="admin-msg"><?= htmlspecialchars((string)($message['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></pre>
                    </div>
                    <div class="admin-preview-body">
                        <div class="admin-preview-label"><?= Lang::t('admin.prev.html') ?><?= !empty($rich) ? ' · rich' : '' ?></div>
                        <pre class="admin-msg"><?= htmlspecialchars((string)($message['html'] ?? ''), ENT_QUOTES, 'UTF-8') ?></pre>
                    </div>
                </div>

                <?php if (!empty($message['buttons'])): ?>
                    <div class="admin-muted">
                        <?= Lang::t('admin.prev.buttons') ?>:
                        <?php foreach ((array)$message['buttons'] as $button): ?>
                            <span class="admin-badge"><?= htmlspecialchars((string)$button['text'], ENT_QUOTES) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ((string)($message['url'] ?? '') !== ''): ?>
                    <p class="admin-muted"><?= Lang::t('admin.prev.link') ?>:
                        <a href="<?= htmlspecialchars((string)$message['url'], ENT_QUOTES) ?>" target="_blank" rel="noopener"><?= htmlspecialchars((string)$message['url'], ENT_QUOTES) ?></a>
                    </p>
                <?php endif; ?>
                <?php // Картинка, которая уйдёт с постом: путь виден, чтобы опечатку в имени
                      // файла замечали до отправки, а не после.
                      // The picture that goes with the post: the path is shown so a typo in
                      // a file name is noticed before sending, not after. ?>
                <?php
                // Все картинки, которые уйдут с постом, а не только первая: раньше
                // здесь стоял один путь, и при двух картинках владелец видел одну
                // строку и не понимал, уйдёт вторая или нет.
                // Every picture that goes with the post, not just the first: the
                // block used to show a single path, so with two pictures the owner
                // saw one line and could not tell whether the second went out.
                $sentPictures = array_values((array)($message['images'] ?? []));
                ?>
                <?php if ($sentPictures !== []): ?>
                    <p class="admin-muted"><?= Lang::t('admin.prev.image') ?>:</p>
                    <ul class="admin-muted">
                        <?php foreach ($sentPictures as $sentPicture): ?>
                            <li><code><?= htmlspecialchars((string)$sentPicture, ENT_QUOTES) ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <form method="post" action="<?= htmlspecialchars($base . '&tab=preview', ENT_QUOTES) ?>" class="admin-form admin-form-row" data-send-form
                      onsubmit="return confirm('<?= Lang::t('admin.prev.send_confirm') ?>');">
                    <input type="hidden" name="action" value="test-send">
                    <input type="hidden" name="csrf" value="<?= $token ?>">
                    <?php // Скрытые копии параметров предпросмотра. Скрипт обновляет их
                          // при каждой правке, а без скрипта здесь лежит то, что показал
                          // предпросмотр, — то есть отправка не расходится с ним.
                          // Hidden copies of the preview parameters. The script refreshes
                          // them on every edit; without the script they hold what the
                          // preview showed, so the send does not contradict it. ?>
                    <input type="hidden" name="kind" value="<?= htmlspecialchars((string)$kind, ENT_QUOTES) ?>">
                    <input type="hidden" name="event" value="<?= htmlspecialchars((string)$selected, ENT_QUOTES) ?>">
                    <input type="hidden" name="hours" value="<?= (int)$hours ?>">
                    <input type="hidden" name="days" value="<?= (int)$days ?>">
                    <input type="hidden" name="buttons" value="<?= htmlspecialchars((string)($buttons ?? ''), ENT_QUOTES) ?>">
                    <input type="hidden" name="post_url" value="<?= htmlspecialchars((string)($post_url ?? ''), ENT_QUOTES) ?>">
                    <input type="hidden" name="post_url_label" value="<?= htmlspecialchars((string)($post_url_label ?? ''), ENT_QUOTES) ?>">
                    <?php // Список картинок, а не одна: отправка обязана унести ровно
                          // то, что показал предпросмотр. Поле post_images, потому что
                          // именно его читает imageList(); прежнее post_image осталось от
                          // одиночной картинки и всегда приходило пустым.
                          // The picture list rather than one: a send must carry exactly
                          // what the preview showed. The field is post_images because
                          // that is what imageList() reads; the old post_image came from
                          // the single-picture version and was always empty. ?>
                    <input type="hidden" name="post_images" value="<?= htmlspecialchars((string)($post_images ?? ''), ENT_QUOTES) ?>">
                    <input type="hidden" name="post_image_alt" value="<?= htmlspecialchars((string)($post_image_alt ?? ''), ENT_QUOTES) ?>">
                    <?php // Куда отправлять: раньше кнопка всегда отправляла в Telegram,
                          // хотя стояла на странице всего постинга, и в ВК не уходило
                          // ничего. Теперь канал и цель выбираются явно.
                          // Where to send: the button used to always publish to Telegram
                          // although it sits on the page of the whole posting module, and
                          // VK received nothing. The channel and the target are explicit now. ?>
                    <div class="field">
                        <label class="field-label" for="channel"><?= Lang::t('admin.send.channel') ?></label>
                        <select id="channel" name="channel">
                            <option value=""><?= Lang::t('admin.send.all') ?></option>
                            <?php foreach ((array)($channels ?? []) as $channelId => $channelLabel): ?>
                                <option value="<?= htmlspecialchars((string)$channelId, ENT_QUOTES) ?>"<?= (string)$channel === (string)$channelId ? ' selected' : '' ?>><?= htmlspecialchars((string)$channelLabel, ENT_QUOTES) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="field-label" for="target"><?= Lang::t('admin.send.target') ?></label>
                        <select id="target" name="target">
                            <option value="channel"<?= $target === 'channel' ? ' selected' : '' ?>><?= Lang::t('admin.send.to_channel') ?></option>
                            <option value="chat"<?= $target === 'chat' ? ' selected' : '' ?>><?= Lang::t('admin.send.to_chat') ?></option>
                            <option value="both"<?= $target === 'both' ? ' selected' : '' ?>><?= Lang::t('admin.send.to_both') ?></option>
                        </select>
                    </div>
                    <button type="submit" class="admin-btn admin-btn-main"><?= Lang::t('admin.prev.send') ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php elseif ($tab === 'site'): ?>
        <?php
        // Настройки сайта: группы приходят из ядра, панель только рисует карточки
        // и подписи. Ни одного имени константы здесь нет — иначе добавление
        // настройки в движок требовало бы правки шаблона.
        // Site settings: the groups come from the core, the panel only draws the cards
        // and labels. Not a single constant name here — otherwise adding an engine
        // setting would demand a template edit.
        ?>
        <form method="post" action="<?= htmlspecialchars($base . '&tab=site', ENT_QUOTES) ?>" class="admin-form">
            <input type="hidden" name="action" value="save-site">
            <input type="hidden" name="csrf" value="<?= $token ?>">
            <?php foreach ((array)($site_groups ?? []) as $group): ?>
                <div class="admin-card">
                    <h2 class="admin-h2"><?= htmlspecialchars((string)$group['label'], ENT_QUOTES) ?></h2>
                    <?php if ((string)$group['hint'] !== ''): ?>
                        <p class="admin-muted"><?= htmlspecialchars((string)$group['hint'], ENT_QUOTES) ?></p>
                    <?php endif; ?>
                    <?= $group['html'] ?>
                </div>
            <?php endforeach; ?>
            <div class="admin-card">
                <div class="admin-actions">
                    <button type="submit" class="admin-btn admin-btn-main"><?= Lang::t('admin.set.save') ?></button>
                    <a class="admin-btn" href="<?= htmlspecialchars($base, ENT_QUOTES) ?>"><?= Lang::t('admin.cancel') ?></a>
                </div>
                <p class="admin-muted">
                    <?= Lang::t('admin.site.path') ?>: <code><?= htmlspecialchars((string)($site_config_path ?? ''), ENT_QUOTES) ?></code>
                </p>
            </div>
        </form>

        <div class="admin-card">
            <h2 class="admin-h2"><?= Lang::t('admin.cal.upload_title') ?></h2>
            <p class="admin-muted"><?= Lang::t('admin.cal.upload_hint') ?></p>
            <form method="post" enctype="multipart/form-data"
                  action="<?= htmlspecialchars($base . '&tab=site', ENT_QUOTES) ?>" class="admin-form">
                <input type="hidden" name="action" value="upload-calendar">
                <input type="hidden" name="csrf" value="<?= $token ?>">
                <div class="field">
                    <label class="field-label" for="ics"><?= Lang::t('admin.cal.file') ?></label>
                    <input type="file" id="ics" name="ics" accept=".ics,text/calendar">
                    <span class="field-hint"><?= Lang::t('admin.cal.file_hint') ?></span>
                </div>
                <div class="admin-actions">
                    <button type="submit" class="admin-btn"><?= Lang::t('admin.cal.upload') ?></button>
                </div>
            </form>
        </div>
    <?php elseif (isset($module_body)):
        // Вкладка модуля: тело готовит сам модуль, панель только оборачивает его
        // в карточку. Здесь не должно быть ни одного имени модуля.
        // A module tab: the module produces the body, the panel only wraps it in a
        // card. No module name belongs here.
        ?>
        <div class="admin-card admin-module-tab">
            <?= $module_body ?>
        </div>
    <?php endif; ?>
</div>
