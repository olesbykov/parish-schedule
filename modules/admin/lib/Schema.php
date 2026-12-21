<?php
/**
 * Settings form built from the manifest schema, and values collected back.
 * Форма настроек, собранная по схеме манифеста, и значения, собранные обратно.
 *
 * The schema already exists: every module declares its settings to the installer. The panel
 * reads the same declaration, so a new module gets a working form without a line of panel
 * code — and cannot drift from what the installer asks.
 * Схема уже существует: каждый модуль объявляет свои настройки установщику. Панель читает
 * то же объявление, поэтому новый модуль получает рабочую форму без единой строки кода
 * панели — и не может разойтись с тем, что спрашивает установщик.
 */
declare(strict_types=1);

final class Schema
{
    /**
     * HTML of every field in the schema.
     * HTML всех полей схемы.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $values
     */
    public static function render(array $schema, array $values): string
    {
        $html = '';
        foreach ($schema as $key => $field) {
            if (!is_string($key) || !is_array($field)) {
                continue;
            }
            $html .= self::renderField((string)$key, $field, $values[$key] ?? null, 'settings[' . $key . ']');
        }
        return $html;
    }

    /**
     * Collect submitted values according to the schema.
     * Собирает присланные значения по схеме.
     *
     * Only declared keys are read: a field the panel does not render must not arrive from
     * a hand-made request and rewrite a setting nobody saw.
     * Читаются только объявленные ключи: поле, которого панель не рисует, не должно
     * прийти из ручного запроса и переписать настройку, которую никто не видел.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $post
     * @param array<string, mixed> $current
     * @return array<string, mixed>
     */
    public static function collect(array $schema, array $post, array $current): array
    {
        $out = [];
        foreach ($schema as $key => $field) {
            if (!is_string($key) || !is_array($field)) {
                continue;
            }
            $type = (string)($field['type'] ?? 'text');
            $submitted = $post[$key] ?? null;

            if ($type === 'list') {
                $out[$key] = self::collectList((array)($field['item'] ?? []), $submitted);
                continue;
            }
            if ($type === 'bool') {
                $out[$key] = !empty($submitted);
                continue;
            }
            if ($type === 'secret') {
                $value = is_scalar($submitted) ? trim((string)$submitted) : '';
                // Пустое секретное поле означает «не менять»: панель никогда не показывает
                // сохранённый токен, поэтому пустая строка — это «оставить как было».
                // An empty secret field means "leave it": the panel never shows a stored
                // token, so an empty string is "keep the old value".
                $out[$key] = $value !== '' ? $value : (string)($current[$key] ?? '');
                continue;
            }
            if ($type === 'number') {
                $value = is_scalar($submitted) ? trim((string)$submitted) : '';
                $out[$key] = $value === '' ? (int)($field['default'] ?? 0) : (int)$value;
                continue;
            }
            if ($type === 'select') {
                $options = array_keys((array)($field['options'] ?? []));
                $value = is_scalar($submitted) ? (string)$submitted : '';
                if (in_array($value, array_map('strval', $options), true)) {
                    $out[$key] = $value;
                } else {
                    $out[$key] = (string)($current[$key] ?? ($options[0] ?? ''));
                }
                continue;
            }
            if ($type === 'password') {
                // Пустой пароль не затирает сохранённый: иначе владелец, поправивший
                // название канала, случайно остался бы без входа.
                // An empty password does not erase the stored one: otherwise an owner who
                // fixed a channel name would accidentally lock themselves out.
                $value = is_scalar($submitted) ? (string)$submitted : '';
                if ($value !== '') {
                    $out[$key] = $value;
                }
                continue;
            }
            $out[$key] = is_scalar($submitted) ? trim((string)$submitted) : '';
        }
        return $out;
    }

    /**
     * Field label with its CSS variable in brackets when the schema names one.
     * Подпись поля с названием CSS-переменной в скобках, если схема его указала.
     *
     * The variable is written in the schema as "css_var": "--text". A parish
     * administrator looks for the colour in theme code by that name, so the form
     * tells it next to the human label instead of hiding it in the docs.
     * Переменная задаётся в схеме ключом "css_var": "--text". Приходской
     * администратор ищет цвет в коде темы именно по этому имени, поэтому форма
     * показывает его рядом с человеческой подписью, а не прячет в документации.
     *
     * @param array<string, mixed> $field
     */
    private static function renderLabel(string $name, array $field): string
    {
        $label = self::label($field['label'] ?? $name);
        $cssVar = $field['css_var'] ?? null;
        if (!is_string($cssVar)) {
            return $label;
        }
        $cssVar = trim($cssVar);
        if ($cssVar === '') {
            return $label;
        }
        return $label . ' <span class="field-var">(' . htmlspecialchars($cssVar, ENT_QUOTES, 'UTF-8') . ')</span>';
    }

    /**
     * One field, by type.
     * Одно поле, по типу.
     *
     * @param array<string, mixed> $field
     */
    private static function renderField(string $name, array $field, mixed $value, string $inputName): string
    {
        $type = (string)($field['type'] ?? 'text');
        $label = self::renderLabel($name, $field);
        $hint = self::label($field['hint'] ?? '');
        $id = 'f_' . preg_replace('~[^a-z0-9_]~i', '_', $inputName);
        // Значение может прийти массивом: карта языков от установщика, остаток
        // прошлой схемы, вложенный список. Печатать «Array» в поле нельзя —
        // берём текст, который человек и ожидает увидеть.
        // The value may arrive as an array: a language map from the installer, a
        // leftover of an older schema, a nested list. Printing "Array" into an input
        // is never right: take the text a person expects to see.
        if (is_array($value) && $type !== 'list') {
            $value = self::scalar($value);
        }
        $html = '<div class="field field-' . htmlspecialchars($type, ENT_QUOTES) . '">';

        if ($type === 'list') {
            $html .= '<div class="field-head"><span class="field-label">' . $label . '</span>';
            if ($hint !== '') {
                $html .= '<span class="field-hint">' . $hint . '</span>';
            }
            $html .= '</div>' . self::renderList((array)($field['item'] ?? []), (array)($field['item_labels'] ?? []), is_array($value) ? $value : [], $inputName);
            return $html . '</div>';
        }

        if ($type === 'bool') {
            $checked = !empty($value) ? ' checked' : '';
            $html .= '<label class="switch" for="' . $id . '">'
                . '<input type="checkbox" id="' . $id . '" name="' . $inputName . '" value="1"' . $checked . '>'
                . '<span class="switch-text">' . $label . '</span></label>';
            if ($hint !== '') {
                $html .= '<span class="field-hint">' . $hint . '</span>';
            }
            return $html . '</div>';
        }

        $html .= '<label class="field-label" for="' . $id . '">' . $label . '</label>';

        if ($type === 'textarea') {
            $html .= '<textarea id="' . $id . '" name="' . $inputName . '" rows="6" spellcheck="false">'
                . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '</textarea>';
        } elseif ($type === 'select') {
            $html .= '<select id="' . $id . '" name="' . $inputName . '">';
            foreach ((array)($field['options'] ?? []) as $optionValue => $optionLabel) {
                $selected = (string)$optionValue === (string)$value ? ' selected' : '';
                $html .= '<option value="' . htmlspecialchars((string)$optionValue, ENT_QUOTES) . '"' . $selected . '>'
                    . self::label($optionLabel) . '</option>';
            }
            $html .= '</select>';
        } elseif ($type === 'secret') {
            // Значение никогда не выводится: в разметке остаётся только намёк на хвост.
            // The value is never printed: the markup keeps only a hint of its tail.
            $stored = (string)$value;
            $tail = $stored !== '' ? mb_substr($stored, -4) : '';
            $placeholder = $stored !== '' ? 'задано, …' . htmlspecialchars($tail, ENT_QUOTES) : '';
            $html .= '<input type="password" id="' . $id . '" name="' . $inputName . '" value=""'
                . ' placeholder="' . $placeholder . '" autocomplete="new-password">';
        } elseif ($type === 'password') {
            $html .= '<input type="password" id="' . $id . '" name="' . $inputName . '" value=""'
                . ' autocomplete="new-password">';
        } elseif ($type === 'number') {
            $html .= '<input type="number" id="' . $id . '" name="' . $inputName . '" value="'
                . htmlspecialchars((string)$value, ENT_QUOTES) . '">';
        } else {
            $html .= '<input type="text" id="' . $id . '" name="' . $inputName . '" value="'
                . htmlspecialchars((string)$value, ENT_QUOTES) . '">';
        }

        if ($hint !== '') {
            $html .= '<span class="field-hint">' . $hint . '</span>';
        }
        return $html . '</div>';
    }

    /**
     * A list of repeated rows plus one empty row to fill in.
     * Список повторяющихся строк плюс одна пустая строка для заполнения.
     *
     * The empty row is how a new entry is added without JavaScript: fill it, save, and the
     * next empty one appears. A panel that works without scripts also works from a phone
     * with a broken browser, which is exactly where a parish administrator is.
     * Пустая строка — это способ добавить запись без JavaScript: заполнить, сохранить,
     * появится следующая. Панель, работающая без скриптов, работает и с телефона со
     * сломанным браузером — а приходской администратор именно там.
     *
     * @param array<string, mixed> $item
     * @param array<int, mixed> $rows
     */
    private static function renderList(array $item, array $itemLabels, array $rows, string $inputName): string
    {
        // data-rows — точка, за которую цепляется скрипт панели: он добавляет и
        // удаляет строки и переиндексирует имена, чтобы индексы не повторялись.
        // data-rows is the hook for the panel script: it adds and removes rows and
        // renumbers the names so indexes never repeat.
        $html = '<div class="rows" data-rows>';
        $index = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $html .= self::renderRow($item, $row, $inputName . '[' . $index . ']', $index);
            $index++;
        }
        $html .= self::renderRow($item, [], $inputName . '[' . $index . ']', $index, true);
        // Кнопка видна всегда: «добавить» — это либо заполнить пустую строку, либо
        // получить новую. Без скрипта она скрыта, и остаётся прежний путь.
        // The button is always in the markup: adding means either filling the empty
        // row or getting a fresh one. Without the script it is hidden and the old
        // path stays.
        $html .= '<button type="button" class="row-add" data-row-add hidden>+ '
            . htmlspecialchars(Lang::t('admin.row.add'), ENT_QUOTES) . '</button>';
        return $html . '</div>';
    }

    /**
     * One row of a list.
     * Одна строка списка.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $row
     */
    private static function renderRow(array $item, array $row, string $inputName, int $index, bool $empty = false): string
    {
        // data-row-path — полный путь строки, например settings[ways][0][fields][1].
        // Скрипт переиндексации меняет именно его последний сегмент: угадывать,
        // какой из индексов в имени «свой», по строке нельзя.
        // data-row-path is the full row path, for example settings[ways][0][fields][1].
        // The renumbering script replaces exactly its last segment: guessing which of
        // the indexes in a name belongs to the row is impossible from the string alone.
        $html = '<div class="row' . ($empty ? ' row-empty' : '') . '" data-row data-row-path="'
            . htmlspecialchars($inputName, ENT_QUOTES) . '">';
        foreach ($item as $key => $field) {
            if (!is_string($key) || !is_array($field)) {
                continue;
            }
            $html .= self::renderField($key, $field, $row[$key] ?? null, $inputName . '[' . $key . ']');
        }
        if (!$empty) {
            // Удаление очищает поля и убирает строку: пустая строка при сохранении
            // и так отбрасывается, поэтому запись исчезает без отдельного действия.
            // Deleting clears the fields and hides the row: an empty row is dropped
            // on save anyway, so the entry disappears without a separate action.
            $html .= '<button type="button" class="row-del" data-row-del hidden title="'
                . htmlspecialchars(Lang::t('admin.row.del'), ENT_QUOTES) . '">×</button>';
        }
        return $html . '</div>';
    }

    /**
     * Collect one list: rows that turned out empty are dropped.
     * Собирает список: полностью пустые строки отбрасываются.
     *
     * @param array<string, mixed> $item
     * @param mixed $submitted
     * @return list<array<string, mixed>>
     */
    private static function collectList(array $item, mixed $submitted): array
    {
        if (!is_array($submitted)) {
            return [];
        }
        $rows = [];
        foreach ($submitted as $row) {
            if (!is_array($row)) {
                continue;
            }
            $collected = self::collect($item, $row, []);
            if (self::isEmptyRow($collected)) {
                continue;
            }
            $rows[] = $collected;
        }
        return $rows;
    }

    /**
     * Is every value of a row empty? Numbers count as empty when they are zero.
     * Все значения строки пусты? Числа считаются пустыми, когда равны нулю.
     *
     * @param array<string, mixed> $row
     */
    private static function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if (is_array($value)) {
                if (!self::isEmptyRow($value)) {
                    return false;
                }
                continue;
            }
            if (is_bool($value)) {
                if ($value) {
                    return false;
                }
                continue;
            }
            if ((string)$value !== '' && (string)$value !== '0') {
                return false;
            }
        }
        return true;
    }

    /**
     * Bilingual label as escaped HTML; an empty label stays empty.
     * Двуязычная подпись как экранированный HTML; пустая подпись остаётся пустой.
     */
    public static function label(mixed $label): string
    {
        if (is_array($label)) {
            $text = Lang::pick($label);
        } elseif (is_scalar($label)) {
            $text = (string)$label;
        } else {
            $text = '';
        }
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Plain text out of a value that may be a scalar or a language map.
     * Текст из значения, которое может быть скаляром или картой языков.
     *
     * Used where an input holds a string: a language map turns into the current
     * language, a nested array into its first scalar. Anything else becomes an
     * empty string rather than the word "Array".
     * Применяется там, где поле хранит строку: карта языков превращается в текущий
     * язык, вложенный массив — в первое скалярное значение. Всё прочее становится
     * пустой строкой, а не словом «Array».
     *
     * @param array<mixed> $value
     */
    private static function scalar(array $value): string
    {
        // Карта языков узнаётся по строковым ключам и скалярным значениям.
        // A language map is recognised by string keys and scalar values.
        $isMap = $value !== [] && array_keys($value) !== range(0, count($value) - 1);
        if ($isMap) {
            $picked = Lang::pick($value);
            if ($picked !== '') {
                return $picked;
            }
        }
        foreach ($value as $item) {
            if (is_scalar($item)) {
                return (string)$item;
            }
            if (is_array($item)) {
                $inner = self::scalar($item);
                if ($inner !== '') {
                    return $inner;
                }
            }
        }
        return '';
    }
}
