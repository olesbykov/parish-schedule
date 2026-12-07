<?php
/**
 * Clergy list: cleaning what the settings hold into what the template shows.
 * Список служителей: превращение настроек в то, что показывает шаблон.
 *
 * The settings come from a file a human edits, so every value is treated as
 * untrusted: an empty name drops the row, a photo must be a real file or an
 * http(s) address, a link must be http(s) or mailto:.
 * Настройки приходят из файла, который правит человек, поэтому каждое значение
 * считается недоверенным: пустое имя выбрасывает строку, фотография должна быть
 * настоящим файлом или адресом http(s), ссылка — http(s) или mailto:.
 */
declare(strict_types=1);

final class Clergy
{
    /**
     * Rows ready for the template, in the configured order.
     * Строки, готовые для шаблона, в заданном порядке.
     *
     * @param array<string, mixed> $settings
     * @return list<array<string, string>>
     */
    public static function people(array $settings): array
    {
        $rows = $settings['members'] ?? [];
        if (!is_array($rows)) {
            return [];
        }
        // Предел показа: 0 — все. Отрицательное число считается нулём.
        // The display limit: 0 means all. A negative number counts as zero.
        $limit = (int)($settings['limit'] ?? 0);
        $showContacts = !empty($settings['show_contacts']);

        $people = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = self::line($row['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $person = [
                'name' => $name,
                'role' => self::line($row['role'] ?? ''),
                'note' => self::line($row['note'] ?? ''),
                'photo' => self::photo((string)($row['photo'] ?? '')),
                'contactLabel' => '',
                'contactHref' => '',
            ];
            if ($showContacts) {
                $href = self::link((string)($row['contact_url'] ?? ''));
                if ($href !== '') {
                    $person['contactHref'] = $href;
                    $label = self::line($row['contact_label'] ?? '');
                    $person['contactLabel'] = $label !== '' ? $label : Lang::t('clergy.contact');
                }
            }
            $people[] = $person;
            if ($limit > 0 && count($people) >= $limit) {
                break;
            }
        }
        return $people;
    }

    /**
     * A configured text, or the fallback when it is empty.
     * Заданный текст или запасное значение, когда поле пустое.
     *
     * @param array<string, mixed> $settings
     */
    public static function text(array $settings, string $key, string $fallback): string
    {
        $value = $settings[$key] ?? '';
        if (is_array($value)) {
            $value = Lang::pick($value);
        }
        $value = trim((string)$value);
        return $value !== '' ? $value : trim($fallback);
    }

    /**
     * One line of plain text: newlines and doubled spaces collapsed.
     * Одна строка текста: переводы строк и двойные пробелы схлопнуты.
     *
     * Used for names and roles, which belong on one line. Notes keep their
     * paragraphs and are printed through nl2br in the template.
     * Для имён и должностей, которым место в одной строке. Примечания сохраняют
     * абзацы и выводятся через nl2br в шаблоне.
     */
    private static function line(mixed $value): string
    {
        if (is_array($value)) {
            $value = Lang::pick($value);
        }
        $text = (string)preg_replace('~\s+~u', ' ', trim((string)$value));
        return $text;
    }

    /**
     * A photo address the browser can load, or an empty string.
     * Адрес фотографии, который загрузит браузер, или пустая строка.
     *
     * A path is checked on disk: a typo in a file name must not leave a broken
     * image in the footer of the site.
     * Путь проверяется на диске: опечатка в имени файла не должна оставлять
     * битую картинку в подвале сайта.
     */
    private static function photo(string $photo): string
    {
        $photo = trim($photo);
        if ($photo === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $photo) === 1) {
            return $photo;
        }
        // Ведущий слеш означает корень сайта, а не корень файловой системы.
        // A leading slash means the site root, not the file system root.
        $relative = ltrim($photo, '/');
        if (str_contains($relative, '..')) {
            return '';
        }
        return is_file(BASE_PATH . '/' . $relative) ? Request::url($relative) : '';
    }

    /**
     * An http(s) or mailto: address, or an empty string.
     * Адрес http(s) или mailto: либо пустая строка.
     */
    private static function link(string $url): string
    {
        $url = trim($url);
        return preg_match('~^(https?://|mailto:)~i', $url) === 1 ? $url : '';
    }
}
