<?php
/**
 * Address segment from any text: "О нас" → "o-nas".
 * Сегмент адреса из любого текста: «О нас» → «o-nas».
 *
 * It lives in the core because pages, news and publications all make addresses, and
 * three transliteration tables would give three different addresses for the same word.
 * Живёт в ядре, потому что адреса делают страницы, новости и публикации, а три таблицы
 * транслитерации дали бы три разных адреса для одного слова.
 */
declare(strict_types=1);

final class Slug
{
    private const MAP = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e',
        'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k',
        'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
        'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'ts',
        'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '',
        'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        'і' => 'i', 'ї' => 'i', 'є' => 'e', 'ґ' => 'g',
    ];

    /**
     * A safe address segment, possibly empty when nothing usable is left.
     * Безопасный сегмент адреса; пустой, если ничего пригодного не осталось.
     */
    public static function make(string $value, int $limit = 64): string
    {
        $value = strtr(mb_strtolower(trim($value)), self::MAP);
        $value = (string)preg_replace('~[^a-z0-9]+~', '-', $value);
        $value = trim($value, '-');
        if (mb_strlen($value) > $limit) {
            $value = rtrim(mb_substr($value, 0, $limit), '-');
        }
        return $value;
    }
}
