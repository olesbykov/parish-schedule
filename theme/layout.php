<?php
/**
 * Page shell: head, header, menu, footer, module zones.
 * Оболочка страницы: head, шапка, меню, подвал, зоны модулей.
 *
 * The engine passes only $title, $description and $body. Everything else the shell asks
 * the core for itself, so a module page and the schedule page are wrapped identically.
 * Движок передаёт только $title, $description и $body. Остальное оболочка спрашивает
 * у ядра сама, поэтому страница модуля и расписание обёрнуты одинаково.
 */
declare(strict_types=1);

$modules = Modules::instance();
$siteName = Config::siteName();
$robots = $robots ?? '';
$year = (int)date('Y');

// Модуль отдаёт только тело страницы: ширину, отступы и запас под фиксированную шапку
// задаёт оболочка. Иначе каждый модуль пришлось бы учить вёрстке сайта.
// A module returns the page body only: the shell supplies the width, the padding and the
// room under the fixed header. Otherwise every module would have to know the site layout.
$wrap = (bool)($wrap ?? false);

// Файлы темы подключаются с меткой времени: правка стилей видна сразу, без сброса кеша браузера.
// Theme files are linked with a timestamp: a style edit shows up at once, with no browser cache reset.
$styleVersion = (int)@filemtime(BASE_PATH . '/theme/style.css');
$scriptVersion = (int)@filemtime(BASE_PATH . '/theme/tooltip.js');

// Логотип или название словами — настройка темы, а не модуль: меняется только внешний вид.
// A logo or a text brand — a theme setting, not a module: it changes the appearance only.
// 'both' показывает и картинку, и название: у прихода бывает узнаваемый знак и полное имя.
// 'both' shows the picture and the name: a parish may have a recognisable mark and a full name.
$brandMode = Config::string('BRAND_MODE', 'text');
$logoPath = trim(Config::string('BRAND_LOGO', ''));
// Полный адрес отдаётся браузеру как есть, путь проверяется по файлу. Ведущий слеш
// означает корень сайта, а не корень файловой системы: раньше он подставлялся как
// есть и файл не находился.
// A full address goes to the browser as is; a path is checked on disk. A leading
// slash means the site root, not the file system root: it used to be taken
// literally and the file was never found.
$logoIsUrl = preg_match('~^https?://~i', $logoPath) === 1;
$logoFile = ($logoPath !== '' && !$logoIsUrl) ? BASE_PATH . '/' . ltrim($logoPath, '/') : '';
$hasLogo = in_array($brandMode, ['logo', 'both'], true)
    && $logoPath !== ''
    && ($logoIsUrl || is_file($logoFile));
// Путь к картинке отдаётся от корня сайта: относительный ломался бы на странице,
// открытой по глубокому адресу.
// The picture path is given from the site root: a relative one would break on a
// page opened at a deep address.
$logoSrc = $hasLogo ? ($logoIsUrl ? $logoPath : Request::url($logoPath)) : '';
// Режим 'logo' без файла оставил бы шапку пустой, поэтому название показываем как запасной вариант.
// 'logo' without a file would leave the header empty, so the name stays as a fallback.
$showName = $brandMode !== 'logo' || !$hasLogo;

// Веб-шрифты подключаются, только если адрес задан: приход может держать свои
// файлы или обойтись системными. Пустая строка просто выключает подключение.
// Web fonts are linked only when the address is set: a parish may keep its own
// files or do without. An empty string turns the link off.
$fontsUrl = Config::string('FONTS_URL', '');
// Заранее открываем соединение только с известным CDN; для своего адреса это
// бессмысленно, а лишний запрос стоит времени.
// The connection is pre-opened for the known CDN only; pointless for a custom
// address, where the extra request costs time.
$fontsCdn = str_contains($fontsUrl, 'fonts.googleapis.com');

$navItems = [
    ['href' => '#month', 'label' => Lang::t('nav.schedule')],
    ['href' => '#filters', 'label' => Lang::t('nav.filters')],
];
// Пункты меню от модулей идут после постоянных: модуль не может занять первое место.
// Menu items from modules follow the fixed ones: a module cannot take the first place.
$navItems = array_merge($navItems, $modules->menu());
$menuInFooter = Config::bool('MENU_IN_FOOTER', true);
// Страница 404 может попросить оболочку без меню и без подвала: на ошибке они
// отвлекают от единственного действия — вернуться на главную. Остальные
// страницы ничего не передают, поэтому для них значения остаются прежними.
// The 404 page may ask for a shell without the menu and the footer: on an error
// page they distract from the single action — going back home. Other pages pass
// nothing, so the defaults keep their usual behaviour.
$showNav = $show_nav ?? true;
$showFooter = $show_footer ?? true;

// Контакты нужны и подвалу, и странице события. Собираем их в одном месте:
// пустые значения просто не выводятся, поэтому приход без телефона или карты
// получает подвал без пустых строк.
// Contacts are needed by the footer and by the event page. They are collected
// once: empty values are simply not printed, so a parish without a phone or a map
// gets a footer with no blank rows.
$contactAddress = Config::contactAddress();
$contactPhone = Config::contactPhone();
$contactEmail = Config::contactEmail();
$contactMap = Config::mapLink();
$socialLinks = Config::socialLinks();
// Буквы и скобки в tel: недопустимы, остаются только цифры; плюс возвращается
// отдельно, чтобы код страны читался как +7, а не 7.
// Letters and brackets are not allowed in tel:, only digits remain; the plus is
// put back separately so a country code reads as +7 rather than 7.
$contactPhoneHref = $contactPhone === ''
    ? ''
    : 'tel:+' . preg_replace('~[^0-9]~', '', $contactPhone);
// Пункт меню с адресом вида "?p=donations" строится от корня сайта: на глубокой
// странице относительный адрес увёл бы на чужой путь. С якорями (#month) то же
// самое: сам якорь существует только на странице расписания, а на странице
// модуля (#month в админке) браузер искал бы блок на ней же и не находил. Поэтому
// вне расписания якорь получает корень сайта и ведёт на главную.
// A menu item with a "?p=donations" address is built from the site root: on a
// deep page a relative address would lead to a foreign path. The same goes for
// anchors (#month): the anchor exists on the schedule page only, and on a module
// page (the #month link inside the panel) the browser would look for that block
// right there and never find it. Outside the schedule an anchor therefore gets
// the site root and leads to the main page.
$onSchedule = Request::page() === null && Request::event() === null;
$menuHref = static function (string $href) use ($onSchedule): string {
    if (str_starts_with($href, '?')) {
        return Request::root() . $href;
    }
    if (!$onSchedule && str_starts_with($href, '#')) {
        return Request::root() . $href;
    }
    return $href;
};
?>
<!doctype html>
<html lang="<?= h(Lang::current()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php
// Цвет адресной строки мобильного браузера следует за фоном сайта: у прихода с тёмной
// или светлой темой полоса сверху не должна оставаться чужого цвета.
// The mobile address bar follows the site background: with a dark or light theme the
// strip on top must not stay a foreign colour.
$themeColor = Config::themeColor();
// Значки выводятся только для существующих файлов: приход кладёт картинки в папку,
// движок сам собирает теги. Пустая папка не даёт ни одного тега.
// Icons are printed only for files that exist: a parish drops images into the folder and
// the engine builds the tags. An empty folder yields no tags at all.
$favicons = Config::favicons();
?>
<meta name="theme-color" content="<?= h($themeColor) ?>">
<?php foreach ($favicons as $favicon): ?>
<link rel="<?= h($favicon['rel']) ?>" href="<?= h(Request::url($favicon['href'])) ?>" sizes="<?= h($favicon['sizes']) ?>" type="<?= h($favicon['type']) ?>">
<?php endforeach; ?>
<title><?= h($title) ?></title>
<meta name="description" content="<?= h($description) ?>">
<?php if ($robots !== ''): ?>
<meta name="robots" content="<?= h($robots) ?>">
<?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= h($siteName) ?>">
<meta property="og:title" content="<?= h($title) ?>">
<meta property="og:description" content="<?= h($description) ?>">
<meta property="og:locale" content="<?= h(Lang::current() === 'ru' ? 'ru_RU' : 'en_US') ?>">
<?php
// Карточка-превью в соцсетях: ВК берёт картинку из og:image, и без тега запись
// выходит текстовой. Страница может передать свою картинку ($ogImage), иначе
// подставляется логотип прихода — он есть почти всегда.
// A preview card in social networks: VK takes the picture from og:image, and without
// the tag a post comes out text-only. A page may pass its own picture ($ogImage);
// otherwise the parish logo is used, and a parish almost always has one.
$ogImage = trim((string)($ogImage ?? ''));
if ($ogImage === '' && $logoPath !== '' && ($logoIsUrl || is_file($logoFile))) {
    $ogImage = $logoPath;
}
// Относительный путь превращается в полный адрес: соцсеть не умеет достраивать его.
// A relative path becomes a full address: a social network cannot complete it.
if ($ogImage !== '' && preg_match('~^https?://~i', $ogImage) !== 1) {
    // Полный адрес и кодирование сегментов пути: у приходов встречаются имена
    // файлов с пробелами и кириллицей, а соцсеть обрывает такой адрес на пробеле.
    // A full address with encoded path segments: parishes have file names with
    // spaces and Cyrillic, and a social network cuts such an address at the space.
    $ogImage = Request::absolute($ogImage);
}
?>
<?php if ($ogImage !== ''): ?>
<meta property="og:image" content="<?= h($ogImage) ?>">
<?php endif; ?>
<?php if ($fontsUrl !== ''): ?>
<?php if ($fontsCdn): ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<?php endif; ?>
<?php // Шрифты идут до стилей темы: тогда первая отрисовка уже с нужными метриками | Fonts precede the theme styles, so the first paint already has the right metrics ?>
<link rel="stylesheet" href="<?= h($fontsUrl) ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= h(Request::url('theme/style.css')) ?>?v=<?= $styleVersion ?>">
<?php
// Цвета из THEME_COLORS идут после темы: те же переменные, но объявлены позже и потому
// важнее. Пустой конфиг не выводит ничего, и оформление остаётся исходным.
// Colours from THEME_COLORS come after the theme: same variables, declared later and
// therefore winning. An empty config prints nothing and the default look stands.
$themeStyle = Config::themeStyle();
?>
<?php if ($themeStyle !== ''): ?>
<style><?= $themeStyle ?></style>
<?php endif; ?>
<?= $modules->zone('head.meta') ?>
<?= $modules->zone('head.assets') ?>
</head>
<body>
<header class="topbar">
    <a class="brand<?= $hasLogo ? ' brand-logo' : '' ?>" href="<?= h(Request::root()) ?>">
        <?php if ($hasLogo): ?>
            <?php // object-fit: contain — логотип любого формата не искажается: пропорции сохраняются | object-fit: contain keeps any logo shape undistorted ?>
            <img src="<?= h($logoSrc) ?>" alt="<?= h($siteName) ?>">
        <?php endif; ?>
        <?php if ($showName): ?>
            <?php // В режиме 'both' название стоит рядом с логотипом; alt у картинки остаётся для незрячих | In 'both' the name sits next to the logo; the image keeps its alt for screen readers ?>
            <span class="brand-text"><?= h($siteName) ?></span>
        <?php endif; ?>
    </a>
    <?= $modules->zone('header.brand') ?>
    <?php if ($showNav): ?>
    <nav class="topnav">
        <?php foreach ($navItems as $item): ?>
            <a href="<?= h($menuHref($item['href'])) ?>"><?= h($item['label']) ?></a>
        <?php endforeach; ?>
        <?= $modules->zone('nav.header') ?>
    </nav>
    <?php endif; ?>
</header>
<?php if ($wrap): ?>
<main class="wrap page">
<?= $body ?>
</main>
<?php else: ?>
<?= $body ?>
<?php endif; ?>
<?php if ($showFooter): ?>
<footer class="footer wrap">
    <?= $modules->zone('footer.top') ?>
    <?php if ($menuInFooter && $navItems !== []): ?>
        <nav class="footnav">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= h($menuHref($item['href'])) ?>"><?= h($item['label']) ?></a>
            <?php endforeach; ?>
            <?= $modules->zone('nav.footer') ?>
        </nav>
    <?php endif; ?>
    <?php if ($contactAddress !== '' || $contactPhone !== '' || $contactEmail !== '' || $socialLinks !== []): ?>
    <div class="footcontacts">
        <?php if ($contactAddress !== '' || $contactPhone !== '' || $contactEmail !== ''): ?>
        <div class="footcontacts-block">
            <span class="footcontacts-title"><?= h(Lang::t('footer.contacts')) ?></span>
            <?php if ($contactAddress !== ''): ?>
                <?php // Адрес — ссылка на карту, если карта настроена: читателю проще нажать, чем копировать ?>
                <?php // The address links to the map when a map is set: a reader would rather tap than copy ?>
                <?php if ($contactMap !== ''): ?>
                    <a href="<?= h($contactMap) ?>" target="_blank" rel="noopener noreferrer"><?= h($contactAddress) ?></a>
                <?php else: ?>
                    <span><?= h($contactAddress) ?></span>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($contactPhone !== ''): ?>
                <a href="<?= h($contactPhoneHref) ?>"><?= h($contactPhone) ?></a>
            <?php endif; ?>
            <?php if ($contactEmail !== ''): ?>
                <a href="mailto:<?= h($contactEmail) ?>"><?= h($contactEmail) ?></a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($socialLinks !== []): ?>
        <div class="footcontacts-block">
            <span class="footcontacts-title"><?= h(Lang::t('footer.social')) ?></span>
            <div class="footsocial">
                <?php foreach ($socialLinks as $link): ?>
                    <a href="<?= h($link['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($link['label']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="footnote">© <?= $year ?> · <?= h($siteName) ?></div>
</footer>
<?php endif; ?>
<script src="<?= h(Request::url('theme/tooltip.js')) ?>?v=<?= $scriptVersion ?>" defer></script>
<?= $modules->zone('body.end') ?>
</body>
</html>
