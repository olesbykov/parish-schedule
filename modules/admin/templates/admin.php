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
        <a class="admin-tab" href="<?= htmlspecialchars(Request::url('/'), ENT_QUOTES) ?>"><?= Lang::t('admin.tab.site') ?> ↗</a>
    </nav>

    <?php if ($tab === 'overview'): ?>
        <div class="admin-grid">
            <div class="admin-card">
                <h2 class="admin-h2"><?= Lang::t('admin.over.title') ?></h2>
                <dl class="admin-facts">
                    <dt><?= Lang::t('admin.over.feed') ?></dt><dd><?= htmlspecialchars($overview['calendar'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.checked') ?></dt><dd><?= htmlspecialchars($overview['checked'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.journal') ?></dt><dd><?= htmlspecialchars($overview['journal'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.channels') ?></dt><dd><?= htmlspecialchars($overview['channels'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.cache') ?></dt><dd><?= htmlspecialchars($overview['cache'], ENT_QUOTES) ?></dd>
                    <dt><?= Lang::t('admin.over.engine') ?></dt><dd><?= htmlspecialchars($engine, ENT_QUOTES) ?></dd>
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
                </div>
                <p class="admin-muted"><?= Lang::t('admin.act.run_hint') ?></p>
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
            <form method="post" action="<?= htmlspecialchars($base . '&tab=module&id=' . urlencode($id), ENT_QUOTES) ?>" class="admin-form">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="csrf" value="<?= $token ?>">
                <input type="hidden" name="id" value="<?= htmlspecialchars($id, ENT_QUOTES) ?>">
                <?= $schema_html ?? '' ?>
                <div class="admin-actions">
                    <button type="submit" class="admin-btn admin-btn-main"><?= Lang::t('admin.set.save') ?></button>
                    <a class="admin-btn" href="<?= htmlspecialchars($base, ENT_QUOTES) ?>"><?= Lang::t('admin.cancel') ?></a>
                </div>
            </form>
        </div>

    <?php else: ?>
        <div class="admin-card">
            <h2 class="admin-h2"><?= Lang::t('admin.prev.title') ?></h2>
            <form method="get" action="<?= htmlspecialchars(Request::url(''), ENT_QUOTES) ?>" class="admin-form admin-form-row">
                <input type="hidden" name="p" value="admin">
                <input type="hidden" name="tab" value="preview">
                <div class="field">
                    <label class="field-label" for="kind"><?= Lang::t('admin.prev.kind') ?></label>
                    <select id="kind" name="kind">
                        <option value="reminder"<?= $kind === 'reminder' ? ' selected' : '' ?>><?= Lang::t('admin.prev.reminder') ?></option>
                        <option value="digest"<?= $kind === 'digest' ? ' selected' : '' ?>><?= Lang::t('admin.prev.digest') ?></option>
                    </select>
                </div>
                <?php // Поля показываются по выбранному типу: у рассылки нет одного
                      // события и «через сколько часов», у напоминания нет горизонта.
                      // Fields follow the chosen kind: a digest has no single event and
                      // no lead time, a reminder has no horizon. ?>
                <?php if ($kind === 'reminder'): ?>
                    <div class="field">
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
                    <div class="field field-small">
                        <label class="field-label" for="hours"><?= Lang::t('admin.prev.hours') ?></label>
                        <input type="number" id="hours" name="hours" value="<?= (int)$hours ?>" min="1" max="336">
                    </div>
                <?php else: ?>
                    <div class="field field-small">
                        <label class="field-label" for="days"><?= Lang::t('admin.prev.days') ?></label>
                        <input type="number" id="days" name="days" value="<?= (int)$days ?>" min="1" max="31">
                    </div>
                <?php endif; ?>
                <button type="submit" class="admin-btn"><?= Lang::t('admin.prev.build') ?></button>
            </form>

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

                <form method="post" action="<?= htmlspecialchars($base . '&tab=preview', ENT_QUOTES) ?>" class="admin-inline"
                      onsubmit="return confirm('<?= Lang::t('admin.prev.send_confirm') ?>');">
                    <input type="hidden" name="action" value="test-send">
                    <input type="hidden" name="csrf" value="<?= $token ?>">
                    <?php // Без kind канал всегда получал напоминание об одном событии,
                          // даже когда в предпросмотре была выбрана рассылка.
                          // Without kind the channel always received a single-event
                          // reminder, even when a digest was chosen in the preview. ?>
                    <input type="hidden" name="kind" value="<?= htmlspecialchars((string)$kind, ENT_QUOTES) ?>">
                    <input type="hidden" name="event" value="<?= htmlspecialchars((string)$selected, ENT_QUOTES) ?>">
                    <input type="hidden" name="hours" value="<?= (int)$hours ?>">
                    <input type="hidden" name="days" value="<?= (int)$days ?>">
                    <button type="submit" class="admin-btn admin-btn-main"><?= Lang::t('admin.prev.send') ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
