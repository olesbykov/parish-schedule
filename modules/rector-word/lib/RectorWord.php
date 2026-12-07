<?php
/**
 * The rector's word: text in, ready values out.
 * Слово настоятеля: текст на входе, готовые значения на выходе.
 *
 * Lives in a class rather than in helper functions of the manifest: the loader
 * includes a manifest with require, so a second include of a file that declares
 * functions would stop the page with "cannot redeclare".
 * Живёт в классе, а не в функциях манифеста: загрузчик подключает манифест через
 * require, и повторное подключение файла с функциями остановило бы страницу
 * ошибкой «cannot redeclare».
 */
declare(strict_types=1);

final class RectorWord
{
    /**
     * Values for the template, or an empty array when there is nothing to say.
     * Значения для шаблона или пустой массив, когда сказать нечего.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function data(array $settings): array
    {
        $text = trim((string)($settings['text'] ?? ''));
        if ($text === '') {
            return [];
        }
        $title = trim((string)($settings['title'] ?? ''));
        $linkUrl = self::link((string)($settings['link_url'] ?? ''));
        $linkLabel = trim((string)($settings['link_label'] ?? ''));

        return [
            'title' => $title !== '' ? $title : Lang::t('rector.title'),
            'paragraphs' => self::paragraphs($text),
            'signature' => trim((string)($settings['signature'] ?? '')),
            'photo' => self::photo((string)($settings['photo'] ?? '')),
            // Ссылка без адреса не рисуется: подпись без href — просто текст.
            // A link without an address is not drawn: a label without href is just text.
            'linkLabel' => $linkUrl !== '' ? ($linkLabel !== '' ? $linkLabel : $linkUrl) : '',
            'linkUrl' => $linkUrl,
        ];
    }

    /**
     * Split a textarea into paragraphs: a blank line starts a new one.
     * Делит текст на абзацы: пустая строка начинает новый.
     *
     * @return list<string>
     */
    public static function paragraphs(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $parts = preg_split("~\n[ \t]*\n~", trim($text)) ?: [];
        $paragraphs = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $paragraphs[] = $part;
            }
        }
        return $paragraphs;
    }

    /**
     * A photo the browser can load: an http(s) address or a real file.
     * Фотография, которую загрузит браузер: адрес http(s) или настоящий файл.
     */
    public static function photo(string $photo): string
    {
        $photo = trim($photo);
        if ($photo === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $photo) === 1) {
            return $photo;
        }
        $relative = ltrim($photo, '/');
        if (str_contains($relative, '..')) {
            return '';
        }
        return is_file(BASE_PATH . '/' . $relative) ? Request::url($relative) : '';
    }

    /**
     * An http(s) address, or an empty string.
     * Адрес http(s) или пустая строка.
     */
    public static function link(string $url): string
    {
        $url = trim($url);
        return preg_match('~^https?://~i', $url) === 1 ? $url : '';
    }
}
