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
$copy = require __DIR__ . '/lang/' . $lang . '.php';
$t = static fn(string $key): string => escape($copy[$key]);
header('Content-Language: ' . $lang);
if (!is_string($requested) || !isset($languages[$requested])) {
    header('Vary: Accept-Language');
}

$portrait = localImage('fotos/retrato.png') ?? localImage('fotos/retrato.webp');
$flash = localImage('fotos/flash.webp') ?? localImage('fotos/flash.jpg');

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

$flashTall = localImage('fotos/flash-vertical.webp');
$work = photosIn('fotos/trabajo');
$chairs = photosIn('fotos/sillas');
$studio = photosIn('fotos/estudio');
$instagram = 'https://www.instagram.com/mariana.sketch/';

$host = $_SERVER['HTTP_HOST'] ?? '';
$origin = preg_match('/^(?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::\d+)?$/iD', $host)
    ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $host
    : '';
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$pageUrl = $origin . (str_starts_with($path, '/') && !str_starts_with($path, '//') ? $path : '/');
$imageBase = substr($pageUrl, 0, strrpos($pageUrl, '/') + 1);
$socialImage = $portrait ?? $flash;
?>
<!doctype html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $t('title') ?></title>
    <meta name="description" content="<?= $t('description') ?>">
    <meta name="theme-color" content="#F3F3F1">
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
        <meta property="og:image:alt" content="<?= $t($portrait !== null ? 'portrait' : 'flash_alt') ?>">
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
    <link rel="stylesheet" href="assets/css/sitio.css">
    <script type="module" src="assets/js/sitio.js"></script>
</head>
<body>
<a class="skip-link" href="#contenido"><?= $t('skip') ?></a>
<div class="cover<?= $portrait === null ? ' cover--without-portrait' : '' ?>">
    <header class="site-header wrap">
        <nav class="site-nav" aria-label="<?= $t('navigation') ?>">
            <a href="#flash"><?= $t('flash_nav') ?></a>
            <?php if ($chairs !== []): ?><a href="#sillas"><?= $t('chairs_nav') ?></a><?php endif; ?>
            <?php if ($work !== []): ?><a href="#trabajo"><?= $t('work') ?></a><?php endif; ?>
            <a href="#donde-estoy"><?= $t('where') ?></a>
            <a href="#agendar"><?= $t('book_nav') ?></a>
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
    <section id="flash" class="section flash<?= $flash === null ? ' flash--without-image' : '' ?>" aria-labelledby="flash-title">
        <div class="wrap flash-layout">
            <div class="flash-copy">
                <h2 id="flash-title"><?= $t('flash_title') ?></h2>
                <div>
                    <p><?= $t('flash_intro') ?></p>
                    <?php if ($flash !== null): ?><p id="lens-help"><?= $t('lens_help') ?></p><?php endif; ?>
                </div>
            </div>
            <?php if ($flash !== null): ?>
                <div class="flash-sheet" id="flash-sheet">
                    <picture>
                        <?php if ($flashTall !== null): ?><source media="(max-width: 39rem)" srcset="<?= escape($flashTall['url']) ?>" width="<?= $flashTall['width'] ?>" height="<?= $flashTall['height'] ?>"><?php endif; ?>
                        <img <?= imageAttributes($flash) ?> alt="<?= $t('flash_alt') ?>" loading="lazy" decoding="async" draggable="false">
                    </picture>
                    <div class="lens" role="img" tabindex="0" aria-label="<?= $t('lens_label') ?>" aria-describedby="lens-help" hidden>
                        <div class="lens-glass" aria-hidden="true"></div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <?php if ($chairs !== []): ?>
        <section id="sillas" class="section chairs" aria-labelledby="chairs-title">
            <div class="wrap chairs-copy">
                <h2 id="chairs-title"><?= $t('chairs_title') ?></h2>
                <p><?= $t('chairs_copy') ?></p>
            </div>
            <div class="chairs-row" data-gallery role="group" tabindex="0" aria-label="<?= $t('chairs_row') ?>">
                <?php foreach ($chairs as $index => $photo): ?>
                    <a href="<?= escape($photo['url']) ?>" draggable="false">
                        <img <?= imageAttributes($photo) ?> alt="<?= escape(strtr($copy['chairs_alt'], ['{number}' => (string) ($index + 1)])) ?>" loading="lazy" decoding="async" draggable="false">
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <?php if ($work !== []): ?>
        <section id="trabajo" class="section wrap" aria-labelledby="work-title">
            <h2 id="work-title"><?= $t('work') ?></h2>
            <div class="work-grid" data-gallery>
                <?php foreach ($work as $index => $photo): ?>
                    <a href="<?= escape($photo['url']) ?>">
                        <img <?= imageAttributes($photo) ?> alt="<?= escape(strtr($copy['work_alt'], ['{number}' => (string) ($index + 1)])) ?>" loading="lazy" decoding="async">
                    </a>
                <?php endforeach; ?>
            </div>
            <p><a href="<?= $instagram ?>"><?= $t('work_instagram') ?></a></p>
        </section>
    <?php endif; ?>
    <?php if ($studio !== []): ?>
        <section class="studio" aria-label="<?= $t('studio_label') ?>">
            <?php foreach ($studio as $index => $photo): ?>
                <img <?= imageAttributes($photo) ?> alt="<?= $t($index === 0 ? 'studio_alt' : 'studio_alt_close') ?>" loading="lazy" decoding="async">
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <section id="donde-estoy" class="section wrap" aria-labelledby="places-title">
        <h2 id="places-title"><?= $t('where') ?></h2>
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
    <section id="agendar" class="section wrap agenda" aria-labelledby="agenda-title">
        <h2 id="agenda-title"><?= $t('agenda_title') ?></h2>
        <p id="agenda-places" role="status"></p>
        <button id="agenda-retry-places" class="button" type="button" hidden><?= escape($copy['js']['retry']) ?></button>
        <div class="agenda-layout" id="agenda-layout" hidden>
            <div class="agenda-summary" aria-live="polite" aria-atomic="true">
                <strong><?= $t('summary') ?></strong>
                <p id="appointment-summary"></p>
            </div>
            <div class="agenda-main">
                <div id="picker">
                    <div class="field">
                        <label for="sede_id"><?= $t('where_label') ?></label>
                        <select id="sede_id" name="sede_id" aria-describedby="error-sede_id"></select>
                        <p id="error-sede_id" class="field-error" hidden></p>
                    </div>
                    <div id="calendar" hidden>
                        <h3><?= $t('day_label') ?></h3>
                        <div class="month-navigation">
                            <button id="previous-month" class="button" type="button"><?= $t('previous') ?></button>
                            <p id="calendar-month" aria-live="polite"></p>
                            <button id="next-month" class="button" type="button"><?= $t('next') ?></button>
                        </div>
                        <p id="calendar-help" class="visually-hidden"><?= escape($copy['js']['calendar_help']) ?></p>
                        <p id="calendar-status" role="status"></p>
                        <button id="calendar-retry" class="button" type="button" hidden><?= escape($copy['js']['retry']) ?></button>
                        <div id="date-grid" role="grid" aria-labelledby="calendar-month" aria-describedby="calendar-help error-fecha"></div>
                        <p id="error-fecha" class="field-error" hidden></p>
                    </div>
                    <div id="time-picker" hidden>
                        <h3 id="time-label" tabindex="-1"><?= $t('time_label') ?></h3>
                        <p id="local-time"></p>
                        <div id="times" role="group" aria-labelledby="time-label" aria-describedby="local-time error-hora"></div>
                        <p id="error-hora" class="field-error" hidden></p>
                    </div>
                </div>
                <p id="booking-status" class="booking-status" role="status" tabindex="-1"></p>
                <form id="booking" action="api/citas.php" method="post" enctype="multipart/form-data" novalidate hidden>
                    <input type="hidden" name="idioma" value="<?= $lang ?>">
                    <fieldset id="booking-fields" class="booking-fields">
                        <legend><?= $t('details') ?></legend>
                        <div class="field-pair">
                            <div class="field">
                                <label for="nombre"><?= $t('name') ?></label>
                                <input id="nombre" name="nombre" autocomplete="name" required aria-describedby="error-nombre">
                                <p id="error-nombre" class="field-error" hidden></p>
                            </div>
                            <div class="field">
                                <label for="telefono"><?= $t('phone') ?></label>
                                <input id="telefono" name="telefono" type="tel" inputmode="tel" autocomplete="tel" required aria-describedby="phone-help error-telefono">
                                <p class="field-help" id="phone-help"><?= $t('phone_help') ?></p>
                                <p id="error-telefono" class="field-error" hidden></p>
                            </div>
                        </div>
                        <div class="field">
                            <label for="instagram"><?= $t('instagram') ?></label>
                            <input id="instagram" name="instagram" autocapitalize="none" spellcheck="false" aria-describedby="error-instagram">
                            <p id="error-instagram" class="field-error" hidden></p>
                        </div>
                        <div class="field">
                            <label for="idea"><?= $t('idea') ?></label>
                            <textarea id="idea" name="idea" rows="4" required aria-describedby="error-idea"></textarea>
                            <p id="error-idea" class="field-error" hidden></p>
                        </div>
                        <div class="field">
                            <label for="zona_cuerpo"><?= $t('body') ?></label>
                            <input id="zona_cuerpo" name="zona_cuerpo" aria-describedby="error-zona_cuerpo">
                            <p id="error-zona_cuerpo" class="field-error" hidden></p>
                        </div>
                        <fieldset class="field size-options" aria-describedby="error-tamano">
                            <legend><?= $t('size') ?></legend>
                            <label><input type="radio" name="tamano" value="chico" aria-describedby="error-tamano"> <?= $t('small') ?></label>
                            <label><input type="radio" name="tamano" value="mediano" aria-describedby="error-tamano"> <?= $t('medium') ?></label>
                            <label><input type="radio" name="tamano" value="grande" aria-describedby="error-tamano"> <?= $t('large') ?></label>
                            <p id="error-tamano" class="field-error" hidden></p>
                        </fieldset>
                        <div class="field">
                            <label for="fotos"><?= $t('photos') ?></label>
                            <input id="fotos" type="file" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" multiple aria-describedby="photos-help error-fotos">
                            <p class="field-help" id="photos-help"><?= $t('photos_help') ?></p>
                            <p id="error-fotos" class="field-error" hidden></p>
                            <p id="photos-status" role="status"></p>
                            <ul id="photo-previews" class="photo-previews"></ul>
                        </div>
                        <div class="field">
                            <label class="check"><input id="mayor_edad" name="mayor_edad" type="checkbox" value="1" required aria-describedby="error-mayor_edad"> <?= $t('adult') ?></label>
                            <p id="error-mayor_edad" class="field-error" hidden></p>
                        </div>
                        <div hidden><label for="sitio"><?= $t('honeypot') ?></label><input id="sitio" name="sitio" tabindex="-1" autocomplete="off"></div>
                        <p class="privacy"><?= $t('privacy') ?></p>
                    </fieldset>
                    <button class="button button--solid" id="submit-booking" type="submit"><?= $t('submit') ?></button>
                    <p id="submit-status" class="booking-status" role="status" tabindex="-1"></p>
                </form>
            </div>
        </div>
        <div id="booking-success" class="booking-success" hidden>
            <h3 tabindex="-1"><?= $t('success_title') ?></h3>
            <p><?= $t('success_copy') ?></p>
            <p id="booking-folio"></p>
            <p id="booking-confirmed-summary"></p>
            <button id="download-appointment" class="button" type="button"><?= $t('ics') ?></button>
        </div>
    </section>
    <dialog id="work-dialog" aria-labelledby="work-dialog-title">
        <h3 id="work-dialog-title" class="visually-hidden"><?= $t('work') ?></h3>
        <form method="dialog" class="dialog-close"><button type="submit" class="button"><?= $t('close') ?></button></form>
        <img class="work-enlarged" alt="">
        <div class="dialog-navigation">
            <button class="button" type="button" data-step="-1"><?= $t('previous') ?></button>
            <button class="button" type="button" data-step="1"><?= $t('next') ?></button>
        </div>
        <span class="visually-hidden" id="work-current" aria-live="polite"></span>
    </dialog>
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
    'strings' => $copy['js'],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
