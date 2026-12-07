<?php
/**
 * The "News" tab of the control panel: a list and an editor.
 * Вкладка «Новости» в панели: список и редактор.
 *
 * The panel knows nothing about this tab: it asks the core for the tabs the
 * installed modules declare. Rename the module folder and the tab disappears
 * without a line of panel code.
 * Панель ничего не знает об этой вкладке: она спрашивает у ядра вкладки, которые
 * объявили установленные модули. Переименуйте папку модуля — вкладка исчезнет без
 * единой строки кода панели.
 */
declare(strict_types=1);

final class NewsAdmin
{
    /**
     * The tab body: a list, or the editor when "edit" or "new" is in the address.
     * Тело вкладки: список или редактор, когда в адресе есть «edit» или «new».
     *
     * @param array<string, mixed> $ctx
     */
    public static function panel(array $ctx): string
    {
        if (!Db::available()) {
            return '<p class="admin-muted">' . h(Lang::t('news.err.no_db')) . '</p>';
        }
        if (!News::boot()) {
            return '<p class="admin-muted">' . h(Lang::t('news.err.db')) . '</p>';
        }
        $csrf = (string)($ctx['csrf'] ?? '');
        $id = isset($_GET['edit']) && is_string($_GET['edit']) ? (int)$_GET['edit'] : 0;
        $new = isset($_GET['new']);

        if ($id > 0) {
            $item = News::byId($id);
            if ($item === null) {
                return '<p class="admin-muted">' . h(Lang::t('news.err.id')) . '</p>';
            }
            return self::editor($item, $csrf);
        }
        if ($new) {
            return self::editor([], $csrf);
        }
        return self::list();
    }

    /**
     * Handle a submitted action: save or delete.
     * Обрабатывает отправленное действие: сохранение или удаление.
     *
     * @param array<string, mixed> $ctx
     */
    public static function action(string $action, array $ctx): void
    {
        if (!Db::available()) {
            self::flash(false, Lang::t('news.err.no_db'));
            return;
        }
        $data = $_POST['news'] ?? [];
        if (!is_array($data)) {
            $data = [];
        }

        if ($action === 'news:delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id < 1) {
                self::flash(false, Lang::t('news.err.id'));
                return;
            }
            News::delete($id);
            self::flash(true, Lang::t('news.ok.deleted'));
            return;
        }

        if ($action === 'news:save') {
            $error = News::save($data);
            if ($error === null) {
                self::flash(true, Lang::t('news.ok.saved'));
                return;
            }
            self::flash(false, Lang::t('news.err.' . $error));
        }
    }

    /**
     * The list of every item, drafts included.
     * Список всех новостей, включая черновики.
     */
    private static function list(): string
    {
        $rows = '';
        foreach (News::all() as $item) {
            $date = News::date($item);
            $rows .= '<tr>'
                . '<td><code>' . h((string)$item['slug']) . '</code></td>'
                . '<td>' . h((string)$item['title']) . '</td>'
                . '<td>' . ($date === null ? '—' : h(Lang::dateShort($date))) . '</td>'
                . '<td>' . ((int)$item['published'] === 1 ? '✓' : '—') . '</td>'
                . '<td>' . h((string)$item['updated_at']) . '</td>'
                . '<td><a class="admin-btn admin-btn-small" href="'
                . h(self::url(['edit' => (string)$item['id']])) . '">'
                . h(Lang::t('news.edit')) . '</a></td>'
                . '</tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="6" class="admin-muted">'
                . h(Lang::t('news.empty')) . '</td></tr>';
        }

        return '<div class="admin-pages-head">'
            . '<h2 class="admin-h2">' . h(Lang::t('news.title')) . '</h2>'
            . '<a class="admin-btn admin-btn-main" href="' . h(self::url(['new' => '1']))
            . '">' . h(Lang::t('news.new')) . '</a>'
            . '</div>'
            . '<table class="admin-table"><thead><tr>'
            . '<th>' . h(Lang::t('news.col.slug')) . '</th>'
            . '<th>' . h(Lang::t('news.col.title')) . '</th>'
            . '<th>' . h(Lang::t('news.col.date')) . '</th>'
            . '<th>' . h(Lang::t('news.col.published')) . '</th>'
            . '<th>' . h(Lang::t('news.col.updated')) . '</th>'
            . '<th></th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /**
     * The editor of one item.
     * Редактор одной новости.
     *
     * @param array<string, mixed> $item
     */
    private static function editor(array $item, string $csrf): string
    {
        $id = (int)($item['id'] ?? 0);
        $slug = (string)($item['slug'] ?? '');
        $title = (string)($item['title'] ?? '');
        $excerpt = (string)($item['excerpt'] ?? '');
        $body = (string)($item['body'] ?? '');
        $image = (string)($item['image'] ?? '');
        // A new item is published: a draft is the exception, not the rule.
        // Новая новость публикуется: черновик — исключение, а не правило.
        $published = $id === 0 ? true : (int)($item['published'] ?? 1) === 1;
        // datetime-local wants "Y-m-d\TH:i"; an empty date means "now".
        // datetime-local ждёт «Y-m-d\TH:i»; пустая дата означает «сейчас».
        $date = News::date($item);
        $when = $date === null ? '' : $date->format('Y-m-d\TH:i');

        $html = '<div class="admin-pages-head">'
            . '<h2 class="admin-h2">' . h($id > 0 ? Lang::t('news.editor') : Lang::t('news.new')) . '</h2>'
            . '<a class="admin-btn" href="' . h(self::url()) . '">' . h(Lang::t('news.back')) . '</a>'
            . '</div>'
            . '<form method="post" action="' . h(self::url()) . '" class="admin-form">'
            . '<input type="hidden" name="action" value="news:save">'
            . '<input type="hidden" name="csrf" value="' . h($csrf) . '">'
            . '<input type="hidden" name="news[id]" value="' . $id . '">';

        $html .= self::field('news[title]', Lang::t('news.f.title'), $title, 'text');
        $html .= self::field('news[slug]', Lang::t('news.f.slug'), $slug, 'text', Lang::t('news.f.slug_hint'));
        $html .= self::field('news[published_at]', Lang::t('news.f.date'), $when, 'datetime-local', Lang::t('news.f.date_hint'));
        $html .= self::field('news[excerpt]', Lang::t('news.f.excerpt'), $excerpt, 'text', Lang::t('news.f.excerpt_hint'));
        $html .= self::field('news[image]', Lang::t('news.f.image'), $image, 'text', Lang::t('news.f.image_hint'));

        $html .= '<div class="field">'
            . '<label class="field-label" for="news-body">' . h(Lang::t('news.f.body')) . '</label>'
            . '<textarea id="news-body" name="news[body]" rows="18" class="admin-textarea">'
            . h($body) . '</textarea>'
            . '<span class="field-hint">' . h(Lang::t('news.f.body_hint')) . '</span>'
            . '</div>';

        $html .= '<label class="switch"><input type="checkbox" name="news[published]" value="1"'
            . ($published ? ' checked' : '') . '> ' . h(Lang::t('news.f.published')) . '</label>';

        $html .= '<div class="admin-actions">'
            . '<button type="submit" class="admin-btn admin-btn-main">' . h(Lang::t('news.save')) . '</button>'
            . '</div></form>';

        if ($id > 0) {
            $html .= '<form method="post" action="' . h(self::url()) . '" class="admin-form admin-form-row"'
                . ' onsubmit="return confirm(' . htmlspecialchars(
                    json_encode(Lang::t('news.confirm'), JSON_UNESCAPED_UNICODE),
                    ENT_QUOTES
                ) . ');">'
                . '<input type="hidden" name="action" value="news:delete">'
                . '<input type="hidden" name="csrf" value="' . h($csrf) . '">'
                . '<input type="hidden" name="id" value="' . $id . '">'
                . '<button type="submit" class="admin-btn admin-btn-danger">'
                . h(Lang::t('news.delete')) . '</button>'
                . '</form>';
        }

        return $html;
    }

    private static function field(string $name, string $label, string $value, string $type, string $hint = ''): string
    {
        $html = '<div class="field">'
            . '<label class="field-label" for="' . h($name) . '">' . h($label) . '</label>'
            . '<input type="' . h($type) . '" id="' . h($name) . '" name="' . h($name) . '"'
            . ' value="' . h($value) . '">';
        if ($hint !== '') {
            $html .= '<span class="field-hint">' . h($hint) . '</span>';
        }
        return $html . '</div>';
    }

    /**
     * Address of the tab, with optional extra parameters.
     * Адрес вкладки, при необходимости с дополнительными параметрами.
     *
     * @param array<string, string> $extra
     */
    private static function url(array $extra = []): string
    {
        $query = ['p' => 'admin', 'tab' => 'news'] + $extra;
        return Request::url('?' . http_build_query($query));
    }

    private static function flash(bool $ok, string $text): void
    {
        $_SESSION['admin_flash'] = ['ok' => $ok, 'text' => $text];
    }
}
