<?php
/**
 * Sign-in screen of the control panel.
 * Экран входа в панель управления.
 *
 * @var bool $configured
 * @var string $csrf
 * @var array{ok: bool, text: string}|null $flash
 * @var int $locked
 */
declare(strict_types=1);
?>
<div class="admin">
    <div class="admin-card admin-card-narrow">
        <h1 class="admin-title"><?= Lang::t('admin.login.title') ?></h1>
        <p class="admin-lead"><?= Lang::t('admin.login.lead') ?></p>

        <?php if (!$configured): ?>
            <div class="admin-note admin-note-warn">
                <strong><?= Lang::t('admin.login.unconfigured') ?></strong>
                <p><?= Lang::t('admin.login.unconfigured_hint') ?></p>
                <pre class="admin-code">return [
    'login' =&gt; 'admin',
    'password_hash' =&gt; password_hash('ваш-пароль', PASSWORD_DEFAULT),
];</pre>
                <p class="admin-muted">modules/admin/config.php</p>
            </div>
        <?php else: ?>
            <?php if ($flash !== null): ?>
                <div class="admin-note <?= $flash['ok'] ? 'admin-note-ok' : 'admin-note-err' ?>"><?= htmlspecialchars($flash['text'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($locked > 0): ?>
                <div class="admin-note admin-note-err">
                    <?= Lang::t('admin.login.locked', ['min' => (string)(int)ceil($locked / 60)]) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= htmlspecialchars(Request::url('?p=admin'), ENT_QUOTES) ?>" class="admin-form">
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
                <div class="field">
                    <label class="field-label" for="login"><?= Lang::t('admin.login.user') ?></label>
                    <input type="text" id="login" name="login" autocomplete="username" required autofocus>
                </div>
                <div class="field">
                    <label class="field-label" for="password"><?= Lang::t('admin.login.password') ?></label>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <button type="submit" class="admin-btn admin-btn-main"><?= Lang::t('admin.login.submit') ?></button>
            </form>
        <?php endif; ?>

        <p class="admin-muted admin-back">
            <a href="<?= htmlspecialchars(Request::url('/'), ENT_QUOTES) ?>">← <?= Lang::t('admin.back') ?></a>
        </p>
    </div>
</div>
