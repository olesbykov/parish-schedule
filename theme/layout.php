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
$brandMode = Config::string('BRAND_MODE', 'text');
$logoPath = Config::string('BRAND_LOGO', '');
$logoFile = $logoPath !== '' ? (str_starts_with($logoPath, '/') ? $logoPath : BASE_PATH . '/' . $logoPath) : '';
$hasLogo = $brandMode === 'logo' && $logoFile !== '' && is_file($logoFile);

$navItems = [
    ['href' => '#month', 'label' => Lang::t('nav.schedule')],
    ['href' => '#filters', 'label' => Lang::t('nav.filters')],
];
// Пункты меню от модулей идут после постоянных: модуль не может занять первое место.
// Menu items from modules follow the fixed ones: a module cannot take the first place.
$navItems = array_merge($navItems, $modules->menu());
$menuInFooter = Config::bool('MENU_IN_FOOTER', true);
?>
<!doctype html>
<html lang="<?= h(Lang::current()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#171717">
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
<link rel="stylesheet" href="theme/style.css?v=<?= $styleVersion ?>">
<?= $modules->zone('head.meta') ?>
<?= $modules->zone('head.assets') ?>
</head>
<body>
<header class="topbar">
    <a class="brand<?= $hasLogo ? ' brand-logo' : '' ?>" href="index.php">
        <?php if ($hasLogo): ?>
            <?php // object-fit: contain — логотип любого формата не искажается: пропорции сохраняются | object-fit: contain keeps any logo shape undistorted ?>
            <img src="<?= h($logoPath) ?>" alt="<?= h($siteName) ?>">
        <?php else: ?>
            <?= h($siteName) ?>
        <?php endif; ?>
    </a>
    <?= $modules->zone('header.brand') ?>
    <nav class="topnav">
        <?php foreach ($navItems as $item): ?>
            <a href="<?= h($item['href']) ?>"><?= h($item['label']) ?></a>
        <?php endforeach; ?>
        <?= $modules->zone('nav.header') ?>
    </nav>
</header>
<?php if ($wrap): ?>
<main class="wrap page">
<?= $body ?>
</main>
<?php else: ?>
<?= $body ?>
<?php endif; ?>
<footer class="footer wrap">
    <?= $modules->zone('footer.top') ?>
    <?php if ($menuInFooter && $navItems !== []): ?>
        <nav class="footnav">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= h($item['href']) ?>"><?= h($item['label']) ?></a>
            <?php endforeach; ?>
            <?= $modules->zone('nav.footer') ?>
        </nav>
    <?php endif; ?>
    <div class="footnote">© <?= $year ?> · <?= h($siteName) ?></div>
</footer>
<script src="theme/tooltip.js?v=<?= $scriptVersion ?>" defer></script>
<?= $modules->zone('body.end') ?>
</body>
</html>
