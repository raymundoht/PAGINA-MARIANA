<?php

declare(strict_types=1);

$languages = ['es' => 'Español', 'en' => 'English', 'fr' => 'Français'];
$localeTags = ['es' => 'es_MX', 'en' => 'en_US', 'fr' => 'fr_FR'];

function negotiateLanguage(array $languages, mixed $requested, string $header): string
{
    if (is_string($requested) && isset($languages[$requested])) {
        return $requested;
    }

    $preferred = 'es';
    $highestQuality = 0.0;
    foreach (explode(',', $header) as $range) {
        if (!preg_match('/^\s*([a-z]{2})(?:-[a-z0-9]{1,8})*(?:\s*;\s*q=(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/i', $range, $match)) {
            continue;
        }
        $language = strtolower($match[1]);
        $quality = isset($match[2]) ? (float) $match[2] : 1.0;
        if (isset($languages[$language]) && $quality > $highestQuality) {
            $preferred = $language;
            $highestQuality = $quality;
        }
    }
    return $preferred;
}

function escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function localImage(string $path): ?array
{
    $file = __DIR__ . '/' . $path;
    if (!file_exists($file) || !is_file($file)) {
        return null;
    }
    $dimensions = @getimagesize($file);
    if ($dimensions === false || !in_array($dimensions[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_AVIF, IMAGETYPE_GIF], true)) {
        return null;
    }
    return [
        'url' => implode('/', array_map('rawurlencode', explode('/', $path))),
        'width' => $dimensions[0],
        'height' => $dimensions[1],
    ];
}

function imageAttributes(array $image): string
{
    return 'src="' . escape($image['url']) . '" width="' . $image['width'] . '" height="' . $image['height'] . '"';
}

function languageLinks(array $languages, string $current, string $label): void
{
    ?>
    <nav class="languages" aria-label="<?= escape($label) ?>">
        <?php foreach ($languages as $code => $label): ?>
            <a href="?lang=<?= $code ?>" lang="<?= $code ?>" hreflang="<?= $code ?>" aria-label="<?= escape($label) ?>"<?= $current === $code ? ' aria-current="true"' : '' ?>><?= $code ?></a>
        <?php endforeach; ?>
    </nav>
    <?php
}

$requested = $_GET['lang'] ?? null;
$lang = negotiateLanguage($languages, $requested, $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
$copy = array_replace_recursive(require __DIR__ . '/lang/' . $lang . '.php', require __DIR__ . '/lang/agenda/' . $lang . '.php');
$t = static fn(string $key): string => escape($copy[$key]);
header('Content-Language: ' . $lang);
if (!is_string($requested) || !isset($languages[$requested])) {
    header('Vary: Accept-Language');
}

$portrait = localImage('fotos/retrato.png') ?? localImage('fotos/retrato.webp');
function photosIn(string $folder): array
{
    $found = [];
    if (is_dir(__DIR__ . '/' . $folder)) {
        foreach (new FilesystemIterator(__DIR__ . '/' . $folder, FilesystemIterator::SKIP_DOTS) as $photo) {
            $filename = $photo->getFilename();
            if (preg_match('/^[^.].*\.(?:jpe?g|png|webp|avif|gif)$/i', $filename)) {
                $image = localImage($folder . '/' . $filename);
                if ($image !== null) {
                    $found[$filename] = $image;
                }
            }
        }
        ksort($found, SORT_NATURAL | SORT_FLAG_CASE);
    }
    return array_values($found);
}

$studio = photosIn('fotos/estudio');

$groups = [];
foreach (require __DIR__ . '/contenido/trabajos.php' as $category => $entries) {
    foreach ($entries as $key => $names) {
        $image = localImage("fotos/trabajo/$category/$key.webp");
        if ($image !== null) {
            $groups[$category][] = $image + ['name' => $names[$lang], 'category' => $category];
        }
    }
}
// Vista "Todos": se alternan los apartados para que se vea la variedad.
$work = [];
for ($i = 0; $groups !== [] && $i < max(array_map('count', $groups)); $i++) {
    foreach ($groups as $entries) {
        if (isset($entries[$i])) {
            $work[] = $entries[$i];
        }
    }
}
$designs = [];
foreach (require __DIR__ . '/contenido/disenos.php' as $key => $names) {
    $image = localImage("fotos/disenos/$key.webp");
    if ($image !== null) {
        $designs[$key] = $image + ['name' => $names[$lang]];
    }
}
$visibleWork = 12;
$visibleDesigns = 13; // Con un cuadro doble son 16 espacios: cuatro filas completas.
$instagram = 'https://www.instagram.com/mariana.sketch/';

$host = $_SERVER['HTTP_HOST'] ?? '';
$origin = preg_match('/^(?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::\d+)?$/iD', $host)
    ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $host
    : '';
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$pageUrl = $origin . (str_starts_with($path, '/') && !str_starts_with($path, '//') ? $path : '/');
$imageBase = substr($pageUrl, 0, strrpos($pageUrl, '/') + 1);
$socialImage = $portrait;
// La versión cambia con el archivo: nadie se queda con estilos viejos guardados en su navegador.
$asset = static fn(string $file): string => $file . '?v=' . filemtime(__DIR__ . '/' . $file);
$processTattoo = localImage('fotos/trabajo/animales/t017.webp');
$processDesign = $designs['ave-en-espinas'] ?? null;
$closing = localImage('fotos/retrato-escalones.webp');
?>
<!doctype html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $t('title') ?></title>
    <meta name="description" content="<?= $t('description') ?>">
    <meta name="theme-color" content="#F3F4F5">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Mariana Sketch">
    <meta property="og:title" content="<?= $t('title') ?>">
    <meta property="og:description" content="<?= $t('description') ?>">
    <meta property="og:locale" content="<?= $t('og_locale') ?>">
    <meta property="og:url" content="<?= escape($pageUrl) ?>?lang=<?= $lang ?>">
    <?php if ($socialImage !== null): ?>
        <meta property="og:image" content="<?= escape($imageBase . $socialImage['url']) ?>">
        <meta property="og:image:width" content="<?= $socialImage['width'] ?>">
        <meta property="og:image:height" content="<?= $socialImage['height'] ?>">
        <meta property="og:image:alt" content="<?= $t('portrait') ?>">
    <?php endif; ?>
    <?php foreach ($languages as $code => $label): ?>
        <link rel="alternate" hreflang="<?= $code ?>" href="<?= escape($pageUrl) ?>?lang=<?= $code ?>">
        <?php if ($code !== $lang): ?>
            <meta property="og:locale:alternate" content="<?= $localeTags[$code] ?>">
        <?php endif; ?>
    <?php endforeach; ?>
    <link rel="alternate" hreflang="x-default" href="<?= escape($pageUrl) ?>">
    <link rel="preload" href="assets/fuentes/antonio-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fuentes/reenie-beanie-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/fuentes/fuentes.css">
    <link rel="stylesheet" href="<?= $asset('assets/css/sitio.css') ?>">
    <link rel="stylesheet" href="<?= $asset('assets/css/agenda.css') ?>">
    <script type="importmap"><?= json_encode(['imports' => [
        './assets/js/trabajos.js' => './' . $asset('assets/js/trabajos.js'),
        './assets/js/agenda.js' => './' . $asset('assets/js/agenda.js'),
    ]], JSON_UNESCAPED_SLASHES) ?></script>
    <script type="module" src="<?= $asset('assets/js/sitio.js') ?>"></script>
</head>
<body>
<a class="skip-link" href="#contenido"><?= $t('skip') ?></a>
<div class="cover<?= $portrait === null ? ' cover--without-portrait' : '' ?>">
    <header class="site-header wrap">
        <nav class="site-nav" aria-label="<?= $t('navigation') ?>">
            <a href="#trabajos"><?= $t('work') ?></a>
            <a href="#disenos"><?= $t('designs') ?></a>
            <a href="#donde-estoy"><?= $t('where_nav') ?></a>
            <a href="#como-funciona" class="nav-extra"><?= $t('how_nav') ?></a>
            <a href="#agendar" class="nav-book"><?= $t('book_nav') ?></a>
        </nav>
        <?php languageLinks($languages, $lang, $copy['languages']); ?>
    </header>
    <section class="hero wrap" id="contenido" tabindex="-1" aria-labelledby="marca">
        <h1 id="marca" class="hero-title">
            <span class="visually-hidden">Mariana Sketch</span>
            <span class="hero-name" aria-hidden="true">Mariana</span>
            <span class="hero-hand" aria-hidden="true">sketch</span>
        </h1>
        <?php if ($portrait !== null): ?>
            <img class="hero-portrait" <?= imageAttributes($portrait) ?> alt="<?= $t('portrait') ?>" fetchpriority="high">
        <?php endif; ?>
        <div class="hero-copy">
            <p><?= $t('tagline') ?></p>
            <a class="button button--solid" href="#agendar"><?= $t('book') ?></a>
            <p id="live-location" class="hero-location" aria-live="polite" hidden></p>
        </div>
    </section>
</div>
<main>
    <?php if ($processTattoo && $processDesign && isset($studio[1])): ?>
    <section class="section process wrap" aria-labelledby="process-title">
        <h2 id="process-title"><?= $t('process_title') ?></h2>
        <p><?= $t('process_copy') ?></p>
        <ul class="process-steps" data-gallery>
            <li class="process-drawing">
                <a href="<?= escape($processDesign['url']) ?>" aria-haspopup="dialog" data-design="ave-en-espinas">
                    <span class="stencil"><img <?= imageAttributes($processDesign) ?> alt="<?= escape(strtr($copy['design_alt'], ['{name}' => $processDesign['name']])) ?>" loading="lazy" decoding="async"></span>
                    <img class="ink" <?= imageAttributes($processDesign) ?> alt="" loading="lazy" decoding="async">
                </a>
            </li>
            <li class="process-needle"><img <?= imageAttributes($studio[1]) ?> alt="<?= $t('studio_alt_close') ?>" loading="lazy" decoding="async"></li>
            <li class="process-skin">
                <a href="<?= escape($processTattoo['url']) ?>" aria-haspopup="dialog"><img <?= imageAttributes($processTattoo) ?> alt="<?= escape(strtr($copy['work_alt'], ['{name}' => $processDesign['name']])) ?>" loading="lazy" decoding="async"></a>
            </li>
        </ul>
    </section>
    <?php endif; ?>
    <section id="trabajos" class="section" aria-labelledby="work-title">
        <div class="wrap work-layout">
            <div class="section-head">
                <h2 id="work-title"><?= $t('work') ?></h2>
                <p><?= $t('work_intro') ?></p>
            </div>
            <div class="filters" role="group" aria-label="<?= $t('work_filter') ?>" hidden>
                <button type="button" aria-pressed="true" data-filter=""><?= $t('all') ?></button>
                <?php foreach ($groups as $category => $entries): ?>
                    <button type="button" aria-pressed="false" data-filter="<?= $category ?>"><?= $t('cat_' . $category) ?></button>
                <?php endforeach; ?>
            </div>
            <p id="work-note" class="work-note" aria-live="polite" data-sillas="<?= $t('chairs_copy') ?>"></p>
            <ul class="work-grid" id="work-grid" data-gallery data-visible="<?= $visibleWork ?>">
                <?php foreach ($work as $photo): ?>
                    <li data-category="<?= $photo['category'] ?>">
                        <a href="<?= escape($photo['url']) ?>" aria-haspopup="dialog">
                            <img <?= imageAttributes($photo) ?> alt="<?= escape(strtr($copy['work_alt'], ['{name}' => $photo['name']])) ?>" loading="lazy" decoding="async">
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="more"><button type="button" class="button" id="more-work" hidden><?= escape(strtr($copy['more_work'], ['{count}' => (string) count($work)])) ?></button></div>
        </div>
    </section>
    <section id="disenos" class="section block block--pale" aria-labelledby="designs-title">
        <div class="wrap">
            <div class="section-head">
                <h2 id="designs-title"><?= $t('designs_title') ?></h2>
                <p><?= $t('designs_intro') ?></p>
            </div>
            <ul class="designs" id="designs" data-gallery data-visible="<?= $visibleDesigns ?>">
                <?php foreach ($designs as $key => $design): ?>
                    <li class="design">
                        <a class="design-art" href="<?= escape($design['url']) ?>" aria-haspopup="dialog" data-design="<?= escape($key) ?>">
                            <span class="stencil"><img <?= imageAttributes($design) ?> alt="<?= escape(strtr($copy['design_alt'], ['{name}' => $design['name']])) ?>" loading="lazy" decoding="async"></span>
                            <img class="ink" <?= imageAttributes($design) ?> alt="" loading="lazy" decoding="async">
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="more"><button type="button" class="button" id="more-designs" hidden><?= escape(strtr($copy['more_designs'], ['{count}' => (string) count($designs)])) ?></button></div>
        </div>
    </section>
    <section id="donde-estoy" class="section wrap" aria-labelledby="places-title">
        <div class="section-head">
            <h2 id="places-title"><?= $t('where') ?></h2>
            <p><?= $t('where_intro') ?></p>
        </div>
        <p id="places-status" role="status"></p>
        <p id="places-empty" hidden><?= $t('empty_before') ?><a href="<?= $instagram ?>">Instagram</a><?= $t('empty_after') ?></p>
        <button class="button places-retry" type="button" hidden><?= escape($copy['js']['retry']) ?></button>
        <ul id="itinerary" class="itinerary" aria-label="<?= $t('where') ?>"></ul>
        <template id="stay-template">
            <li class="stay">
                <h3 class="stay-city" tabindex="-1"></h3>
                <div class="stay-details"><p class="stay-country"></p><p class="stay-dates"></p></div>
                <div class="stay-action"><p class="stay-here" hidden></p><a class="button" href="#agendar" hidden></a></div>
            </li>
        </template>
        <noscript><p><?= $t('noscript') ?> <a href="<?= $instagram ?>">Instagram</a></p></noscript>
    </section>
    <section id="como-funciona" class="section block block--blue" aria-labelledby="how-title">
        <div class="wrap split">
            <?php if (isset($studio[0])): ?><img class="split-photo" <?= imageAttributes($studio[0]) ?> alt="<?= $t('studio_alt') ?>" loading="lazy" decoding="async"><?php endif; ?>
            <div>
                <h2 id="how-title"><?= $t('how_title') ?></h2>
                <ol class="steps">
                    <?php foreach ($copy['steps'] as [$step, $detail]): ?>
                        <li><h3><?= escape($step) ?></h3><p><?= escape($detail) ?></p></li>
                    <?php endforeach; ?>
                </ol>
            </div>
        </div>
    </section>
    <?php require __DIR__ . '/parciales/agenda.php'; ?>
    <section id="preguntas" class="section" aria-labelledby="faq-title">
        <div class="wrap split split--reverse">
            <div>
                <h2 id="faq-title"><?= $t('faq_title') ?></h2>
                <div class="faq">
                    <?php foreach ($copy['faq'] as [$question, $answer]): ?>
                        <details><summary><?= escape($question) ?></summary><p><?= escape($answer) ?></p></details>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if ($closing): ?><img class="split-photo split-photo--mono" <?= imageAttributes($closing) ?> alt="<?= $t('closing_alt') ?>" loading="lazy" decoding="async"><?php endif; ?>
        </div>
    </section>
    <dialog id="work-dialog" class="piece" aria-labelledby="piece-title">
        <div class="piece-image"><img alt=""></div>
        <div class="piece-menu">
            <h3 id="piece-title" tabindex="-1"></h3>
            <p id="piece-note"></p>
            <div class="piece-options">
                <button type="button" class="option option--main" data-option="want"><strong><?= $t('want') ?></strong><span><?= $t('want_help') ?></span></button>
                <button type="button" class="option" data-option="similar"><strong><?= $t('similar') ?></strong><span><?= $t('similar_help') ?></span></button>
                <a class="option" href="https://ig.me/m/mariana.sketch" target="_blank" rel="noopener"><strong><?= $t('ask') ?></strong><span><?= $t('ask_help') ?></span></a>
            </div>
            <div class="piece-navigation">
                <button type="button" class="round" data-step="-1" aria-label="<?= $t('previous') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
                <button type="button" class="round" data-step="1" aria-label="<?= $t('next') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
            </div>
        </div>
        <form method="dialog" class="piece-close"><button type="submit" class="round" aria-label="<?= $t('close') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></form>
    </dialog>
    <script type="application/json" id="piece-copy"><?= json_encode($copy['piece'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
</main>
<footer class="site-footer wrap">
    <a href="<?= $instagram ?>" aria-label="Instagram @mariana.sketch">@mariana.sketch</a>
    <?php languageLinks($languages, $lang, $copy['languages']); ?>
    <a class="panel" href="panel/"><?= $t('panel') ?></a>
</footer>
<script id="site-copy" type="application/json"><?= json_encode([
    'locale' => $copy['locale'],
    'loadingPlaces' => $copy['loading_places'],
    'emptyPlaces' => $copy['empty_before'] . 'Instagram' . $copy['empty_after'],
    'strings' => $copy['js'] + ['book' => $copy['book_nav']],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
