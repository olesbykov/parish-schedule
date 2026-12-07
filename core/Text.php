<?php
/**
 * Safe rendering of a text written by a person into HTML.
 * Безопасный вывод текста, написанного человеком, в HTML.
 *
 * The text is not HTML and is never trusted as HTML: a parish volunteer should not
 * need to know what a script tag is, and no panel can check pasted markup. So the
 * format is a tiny subset of markdown, every value is escaped first, and only the tags
 * built here reach the page.
 * Текст — не HTML и никогда не считается HTML: приходской доброволец не должен знать,
 * что такое script, и никакая панель не проверит вставленную разметку. Поэтому формат —
 * крошечное подмножество markdown, каждое значение сначала экранируется, и на страницу
 * попадают только теги, собранные здесь.
 *
 * Lives in the core because more than one module writes long text: pages, news,
 * publications. A copy per module would drift, and the copy that drifts is the one with
 * the hole.
 * Живёт в ядре, потому что длинный текст пишут несколько модулей: страницы, новости,
 * публикации. Копия на модуль разошлась бы, а разошлась бы та, в которой дыра.
 */
declare(strict_types=1);

final class Text
{
    /**
     * Render a stored text to safe HTML.
     * Превращает сохранённый текст в безопасный HTML.
     *
     * Blocks are separated by an empty line: `## heading`, `- list`, `1. list`,
     * `> quote`, anything else is a paragraph. Inside a block: `**bold**`,
     * `*italic*`, `` `code` `` and `[text](https://address)`.
     * Блоки разделяются пустой строкой: `## заголовок`, `- список`, `1. список`,
     * `> цитата`, остальное — абзац. Внутри блока: `**жирный**`, `*курсив*`,
     * `` `код` `` и `[текст](https://адрес)`.
     */
    public static function toHtml(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return '';
        }
        $blocks = preg_split("~\n{2,}~", $text) ?: [];
        $html = '';
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            $lines = explode("\n", $block);
            $first = $lines[0];

            if (preg_match('~^#{1,3}\s+(.+)$~u', $first, $m) === 1) {
                // Первый уровень внутри страницы — это h2: h1 занят заголовком
                // самой страницы, и второй h1 ломает структуру документа.
                // The first level inside a page is h2: h1 belongs to the page title,
                // and a second h1 breaks the document outline.
                $html .= '<h2>' . self::inline($m[1]) . '</h2>';
                $html .= self::paragraph(array_slice($lines, 1));
                continue;
            }
            if (preg_match('~^>\s?~u', $first) === 1) {
                $quote = [];
                foreach ($lines as $line) {
                    $quote[] = (string)preg_replace('~^>\s?~u', '', $line);
                }
                $html .= '<blockquote>' . self::paragraph($quote) . '</blockquote>';
                continue;
            }
            if (preg_match('~^[-*]\s+~u', $first) === 1) {
                $html .= '<ul>';
                foreach ($lines as $line) {
                    if (preg_match('~^[-*]\s+(.+)$~u', $line, $m) === 1) {
                        $html .= '<li>' . self::inline($m[1]) . '</li>';
                    }
                }
                $html .= '</ul>';
                continue;
            }
            if (preg_match('~^\d+\.\s+~u', $first) === 1) {
                $html .= '<ol>';
                foreach ($lines as $line) {
                    if (preg_match('~^\d+\.\s+(.+)$~u', $line, $m) === 1) {
                        $html .= '<li>' . self::inline($m[1]) . '</li>';
                    }
                }
                $html .= '</ol>';
                continue;
            }
            $html .= self::paragraph($lines);
        }
        return $html;
    }

    /**
     * Plain text without markup: for an excerpt, a meta description, a social post.
     * Чистый текст без разметки: для анонса, описания и поста в соцсети.
     */
    public static function plain(string $text, int $limit = 0): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string)preg_replace('~^#{1,6}\s+~mu', '', $text);
        $text = (string)preg_replace('~^[-*]\s+~mu', '', $text);
        $text = (string)preg_replace('~^\d+\.\s+~mu', '', $text);
        $text = (string)preg_replace('~^>\s?~mu', '', $text);
        $text = (string)preg_replace('~\[([^\]]{1,200})\]\((https?://[^\s)]{1,500})\)~u', '$1', $text);
        $text = (string)preg_replace('~\*\*([^*]{1,300})\*\*~u', '$1', $text);
        $text = (string)preg_replace('~`([^`]{1,200})`~u', '$1', $text);
        $text = (string)preg_replace('~\s+~u', ' ', $text);
        $text = trim($text);
        if ($limit > 0 && mb_strlen($text) > $limit) {
            $cut = mb_substr($text, 0, $limit);
            // Обрезка по границе слова: «…прихо» в анонсе выглядит как ошибка.
            // Cut at a word boundary: "…paris" in an excerpt reads as a mistake.
            $space = mb_strrpos($cut, ' ');
            if ($space !== false && $space > $limit * 0.6) {
                $cut = mb_substr($cut, 0, $space);
            }
            $text = rtrim($cut, " \t.,;:—-") . '…';
        }
        return $text;
    }

    /**
     * @param list<string> $lines
     */
    private static function paragraph(array $lines): string
    {
        $lines = array_values(array_filter($lines, static fn(string $line): bool => trim($line) !== ''));
        if ($lines === []) {
            return '';
        }
        return '<p>' . implode('<br>', array_map([self::class, 'inline'], $lines)) . '</p>';
    }

    /**
     * Inline markup. Everything is escaped first, links are limited to http and https.
     * Строчная разметка. Всё сначала экранируется, ссылки — только http и https.
     */
    private static function inline(string $line): string
    {
        $safe = h($line);
        $safe = (string)preg_replace_callback(
            '~\[([^\]]{1,200})\]\((https?://[^\s)]{1,500})\)~u',
            static fn(array $m): string => '<a href="' . $m[2] . '" rel="noopener noreferrer nofollow">'
                . $m[1] . '</a>',
            $safe
        );
        $safe = (string)preg_replace('~\*\*([^*]{1,300})\*\*~u', '<strong>$1</strong>', $safe);
        $safe = (string)preg_replace('~(?<!\*)\*([^*\n]{1,300})\*(?!\*)~u', '<em>$1</em>', $safe);
        return (string)preg_replace('~`([^`]{1,200})`~u', '<code>$1</code>', $safe);
    }
}
