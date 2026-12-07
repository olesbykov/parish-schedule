<?php
/**
 * Contact data: own settings first, the site config as a fallback.
 * Данные контактов: сначала свои настройки, константы сайта — как запасной вариант.
 *
 * The fallback is what makes the move from "contacts in config.php" to "contacts
 * in a module" invisible: an existing site installs the module, leaves the fields
 * empty and sees exactly the same footer. Filling a field overrides it.
 * Откат делает переезд «контакты в config.php» → «контакты в модуле» незаметным:
 * существующий сайт ставит модуль, оставляет поля пустыми и видит тот же подвал.
 * Заполненное поле перекрывает константу.
 */
declare(strict_types=1);

final class Contacts
{
    /**
     * Everything the template needs, or an empty array when nothing is configured.
     * Всё, что нужно шаблону, или пустой массив, когда ничего не задано.
     *
     * @param array<string, mixed> $settings module settings
     * @return array<string, mixed>
     */
    public static function data(array $settings): array
    {
        $address = self::text($settings, 'address', Config::contactAddress());
        $phone = self::text($settings, 'phone', Config::contactPhone());
        $email = self::text($settings, 'email', Config::contactEmail());
        // Карта: сначала своя ссылка, потом MAP_URL, потом сборка из адреса.
        // The map: own link first, then MAP_URL, then built from the address.
        $map = self::text($settings, 'map', '');
        if ($map === '') {
            $map = Config::mapLink();
        }
        $map = self::safeUrl($map);

        $social = self::social($settings);

        if ($address === '' && $phone === '' && $email === '' && $social === []) {
            return [];
        }

        return [
            'address' => $address,
            'map' => $map,
            'phone' => $phone,
            // href строится из телефона, а не хранится: в конфиге номер пишут
            // как удобно человеку, а в ссылке нужны только цифры и плюс.
            // The href is built from the number rather than stored: a config keeps
            // the number as a human writes it, a link needs digits and a plus.
            'phoneHref' => self::phoneHref($phone),
            'email' => $email,
            'social' => $social,
            'title' => self::text($settings, 'title', Lang::t('contacts.title')),
            'socialTitle' => self::text($settings, 'social_title', Lang::t('contacts.social')),
        ];
    }

    /**
     * A configured text, or the fallback when it is empty.
     * Заданный текст или запасное значение, когда поле пустое.
     *
     * @param array<string, mixed> $settings
     */
    private static function text(array $settings, string $key, string $fallback): string
    {
        $value = $settings[$key] ?? '';
        if (is_array($value)) {
            $value = Lang::pick($value);
        }
        $value = trim((string)$value);
        return $value !== '' ? $value : trim($fallback);
    }

    /**
     * The social list from settings, or SOCIAL_LINKS from the config.
     * Список соцсетей из настроек или SOCIAL_LINKS из конфига.
     *
     * Only http(s) addresses survive: a link is an href, and a javascript: entry
     * would run in the reader's browser.
     * Остаются только адреса http(s): ссылка — это href, и запись javascript:
     * выполнилась бы в браузере читателя.
     *
     * @param array<string, mixed> $settings
     * @return list<array{label: string, url: string}>
     */
    private static function social(array $settings): array
    {
        $rows = $settings['social'] ?? [];
        $links = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $label = $row['label'] ?? '';
                if (is_array($label)) {
                    $label = Lang::pick($label);
                }
                $label = trim((string)$label);
                $url = self::safeUrl((string)($row['url'] ?? ''));
                if ($url === '') {
                    continue;
                }
                $links[] = ['label' => $label !== '' ? $label : $url, 'url' => $url];
            }
        }
        if ($links !== []) {
            return $links;
        }
        // Пустой список — берём то, что уже лежит в конфиге сайта.
        // An empty list falls back to what the site config already holds.
        foreach (Config::socialLinks() as $link) {
            $url = self::safeUrl((string)($link['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $label = trim((string)($link['label'] ?? ''));
            $links[] = ['label' => $label !== '' ? $label : $url, 'url' => $url];
        }
        return $links;
    }

    /**
     * An http(s) address, or an empty string.
     * Адрес http(s) или пустая строка.
     */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);
        return preg_match('~^https?://~i', $url) === 1 ? $url : '';
    }

    /**
     * A tel: link built from a human-written number.
     * Ссылка tel: из номера, записанного по-человечески.
     */
    public static function phoneHref(string $phone): string
    {
        $digits = (string)preg_replace('~[^0-9+]~', '', $phone);
        return $digits !== '' ? 'tel:' . $digits : '';
    }
}
