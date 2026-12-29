<?php
// Sección pública de solicitud. Usa las traducciones y utilidades de index.php.
$agendaDesigns = [];
foreach (require __DIR__ . '/../contenido/disenos.php' as $key => $names) {
    $agendaDesigns[$key] = ['name' => $names[$lang], 'image' => 'fotos/disenos/' . rawurlencode($key) . '.webp'];
}
$agendaSteps = ['where_label', 'tattoo_step', 'schedule_step', 'details'];
$agendaTypes = ['propia' => 'type_custom', 'flash' => 'type_flash', 'coverup' => 'type_cover'];
$agendaSizes = ['chico' => 'small', 'mediano' => 'medium', 'grande' => 'large', 'nose' => 'unknown_size'];
$agendaJs = static fn(string $key): string => escape($copy['js'][$key]);
?>
<section id="agendar" class="section agenda" aria-labelledby="agenda-title">
    <h2 id="agenda-title"><?= $t('agenda_title') ?></h2>
    <noscript><p><?= $t('noscript') ?></p></noscript>

    <div class="agenda-card" id="agenda-card" hidden>
        <div id="agenda-layout">
            <header class="agenda-step-header">
                <div class="agenda-progress" aria-hidden="true">
                    <?php foreach ($agendaSteps as $index => $key): ?>
                        <span data-segment="<?= $index + 1 ?>"></span>
                    <?php endforeach; ?>
                </div>
                <h3 id="agenda-step-title" tabindex="-1"><span id="agenda-step-count"></span> <span id="agenda-step-name"></span></h3>
            </header>

            <div data-agenda-step="1">
                <p id="agenda-design-note" class="agenda-note" role="status" hidden></p>
                <p id="agenda-places" role="status"></p>
                <button id="agenda-retry-places" class="button" type="button" hidden><?= $agendaJs('retry') ?></button>
                <fieldset class="field agenda-fieldset" id="sede_id" tabindex="-1" aria-describedby="error-sede_id" hidden>
                    <legend class="visually-hidden"><?= $t('where_label') ?></legend>
                    <div id="agenda-venues" class="agenda-choices"></div>
                    <p id="error-sede_id" class="field-error" hidden></p>
                </fieldset>

                <div id="agenda-wait" class="agenda-wait" hidden>
                    <h4 id="wait-title" tabindex="-1"></h4>
                    <form id="wait-form" action="api/espera.php" method="post" novalidate>
                        <input type="hidden" name="idioma" value="<?= $lang ?>">
                        <div class="field">
                            <label for="wait-nombre"><?= $t('name') ?></label>
                            <input id="wait-nombre" name="nombre" autocomplete="name" maxlength="120" required aria-describedby="wait-error-nombre">
                            <p id="wait-error-nombre" class="field-error" hidden></p>
                        </div>
                        <div class="field">
                            <label for="wait-telefono"><?= $t('phone') ?></label>
                            <input id="wait-telefono" name="telefono" type="tel" autocomplete="tel" required aria-describedby="wait-phone-help wait-error-telefono">
                            <p id="wait-phone-help" class="field-help"><?= $t('phone_help') ?></p>
                            <p id="wait-error-telefono" class="field-error" hidden></p>
                        </div>
                        <div hidden><label for="wait-sitio"><?= $t('honeypot') ?></label><input id="wait-sitio" name="sitio" tabindex="-1" autocomplete="off"></div>
                        <button id="submit-wait" class="button button--solid" type="submit"><?= $t('wait_submit') ?></button>
                    </form>
                    <p id="wait-status" class="booking-status" role="status" tabindex="-1"></p>
                </div>
            </div>

            <form id="booking" action="api/citas.php" method="post" enctype="multipart/form-data" novalidate>
                <input type="hidden" name="idioma" value="<?= $lang ?>">
                <div hidden><label for="sitio"><?= $t('honeypot') ?></label><input id="sitio" name="sitio" tabindex="-1" autocomplete="off"></div>
                <div data-agenda-step="2" hidden>
                    <fieldset class="field agenda-fieldset" aria-describedby="error-tipo">
                        <legend><?= $t('tattoo_type') ?></legend>
                        <div class="agenda-choices agenda-types">
                            <?php foreach ($agendaTypes as $value => $key): ?>
                                <label class="agenda-choice">
                                    <input name="tipo" type="radio" value="<?= $value ?>" aria-describedby="error-tipo" required>
                                    <span><?= $t($key) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p id="error-tipo" class="field-error" hidden></p>
                    </fieldset>
                    <fieldset id="flash-options" class="field agenda-fieldset" aria-describedby="error-diseno" hidden>
                        <legend><?= $t('design') ?></legend>
                        <div class="agenda-choices agenda-designs" id="agenda-design-options">
                            <label class="agenda-choice agenda-design-unknown">
                                <input name="diseno" type="radio" value="" aria-describedby="error-diseno" checked>
                                <span><?= $t('unknown_design') ?></span>
                            </label>
                        </div>
                        <button type="button" class="link-button" id="change-design" hidden><?= $t('change_design') ?></button>
                        <p id="error-diseno" class="field-error" hidden></p>
                    </fieldset>
                    <div class="field">
                        <label for="idea" id="idea-label"><?= $t('idea') ?></label>
                        <textarea id="idea" name="idea" rows="4" maxlength="5000" required aria-describedby="idea-help error-idea"></textarea>
                        <p id="idea-help" class="field-help"><?= $t('idea_help') ?></p>
                        <p id="error-idea" class="field-error" hidden></p>
                    </div>
                    <fieldset class="field agenda-fieldset" aria-describedby="error-tamano">
                        <legend><?= $t('size') ?></legend>
                        <div class="agenda-choices agenda-sizes">
                            <?php foreach ($agendaSizes as $value => $key): ?>
                                <label class="agenda-choice">
                                    <input name="tamano" type="radio" value="<?= $value ?>" aria-describedby="error-tamano" required>
                                    <span class="agenda-scale" data-size="<?= $value ?>" aria-hidden="true"></span>
                                    <span><?= $t($key) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p id="error-tamano" class="field-error" hidden></p>
                    </fieldset>
                    <div class="field">
                        <label for="zona_cuerpo"><?= $t('body') ?></label>
                        <input id="zona_cuerpo" name="zona_cuerpo" maxlength="120" required aria-describedby="body-help error-zona_cuerpo">
                        <p id="body-help" class="field-help"><?= $t('body_help') ?></p>
                        <p id="error-zona_cuerpo" class="field-error" hidden></p>
                    </div>
                    <div class="field">
                        <label for="fotos"><?= $t('photos') ?></label>
                        <p id="photos-help" class="field-help"><?= $t('photos_help') ?></p>
                        <p id="cover-help" class="field-help"><?= $t('cover_help') ?></p>
                        <input id="fotos" type="file" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" multiple aria-describedby="photos-help cover-help error-fotos">
                        <p id="error-fotos" class="field-error" hidden></p>
                        <p id="photos-status" role="status"></p>
                        <ul id="photo-previews" class="photo-previews"></ul>
                    </div>
                </div>

                <div data-agenda-step="3" hidden>
                    <p id="local-time"></p>
                    <p id="booking-status" class="booking-status" role="status"></p>
                    <div id="calendar">
                        <div class="month-navigation">
                            <button id="previous-month" class="button" type="button" aria-label="<?= $t('previous_month') ?>"><?= $t('previous') ?></button>
                            <p id="calendar-month" aria-live="polite"></p>
                            <button id="next-month" class="button" type="button" aria-label="<?= $t('next_month') ?>"><?= $t('next') ?></button>
                        </div>
                        <p id="calendar-help" class="visually-hidden"><?= $agendaJs('calendar_help') ?></p>
                        <p id="calendar-status" role="status"></p>
                        <button id="calendar-retry" class="button" type="button" hidden><?= $agendaJs('retry') ?></button>
                        <div id="date-grid" role="grid" aria-labelledby="calendar-month" aria-describedby="local-time calendar-help error-fecha"></div>
                        <p id="error-fecha" class="field-error" hidden></p>
                    </div>
                    <div id="time-picker" hidden>
                        <h4 id="time-label" tabindex="-1"><?= $t('time_label') ?></h4>
                        <div id="times" role="group" aria-labelledby="time-label" aria-describedby="local-time error-hora"></div>
                        <p id="error-hora" class="field-error" hidden></p>
                    </div>
                </div>

                <div data-agenda-step="4" hidden>
                    <div class="field">
                        <label for="nombre"><?= $t('name') ?></label>
                        <input id="nombre" name="nombre" autocomplete="name" maxlength="120" required aria-describedby="error-nombre">
                        <p id="error-nombre" class="field-error" hidden></p>
                    </div>
                    <div class="field">
                        <label for="telefono"><?= $t('phone') ?></label>
                        <input id="telefono" name="telefono" type="tel" autocomplete="tel" required aria-describedby="phone-help error-telefono">
                        <p id="phone-help" class="field-help"><?= $t('phone_help') ?></p>
                        <p id="error-telefono" class="field-error" hidden></p>
                    </div>
                    <div class="field">
                        <label for="instagram"><?= $t('instagram') ?></label>
                        <input id="instagram" name="instagram" maxlength="31" autocapitalize="none" spellcheck="false" aria-describedby="error-instagram">
                        <p id="error-instagram" class="field-error" hidden></p>
                    </div>
                    <div class="field">
                        <label class="check"><input id="mayor_edad" name="mayor_edad" type="checkbox" value="1" required aria-describedby="error-mayor_edad"> <?= $t('adult') ?></label>
                        <p id="error-mayor_edad" class="field-error" hidden></p>
                    </div>
                    <p class="privacy"><?= $t('privacy') ?></p>
                    <div class="agenda-review">
                        <h4><?= $t('summary') ?></h4>
                        <div id="agenda-review"></div>
                    </div>
                    <p class="field-help"><?= $t('pending_help') ?></p>
                </div>
            </form>

            <div class="agenda-actions">
                <button id="agenda-back" class="button" type="button" hidden><?= $t('back_step') ?></button>
                <button id="agenda-next" class="button button--solid" type="button" hidden><?= $t('next_step') ?></button>
                <button id="submit-booking" class="button button--solid" type="submit" form="booking" hidden><?= $t('submit') ?></button>
            </div>
            <p id="submit-status" class="booking-status" role="status" tabindex="-1"></p>
        </div>

        <div id="booking-success" class="booking-success" hidden>
            <h3 tabindex="-1"><?= $t('success_title') ?></h3>
            <p id="booking-receipt"></p>
            <p id="booking-folio"></p>
            <div class="agenda-review">
                <h4><?= $t('summary') ?></h4>
                <div id="booking-confirmed-summary"></div>
            </div>
            <button id="download-appointment" class="button" type="button"><?= $t('ics') ?></button>
        </div>
    </div>

    <script type="application/json" id="agenda-designs"><?= json_encode((object) $agendaDesigns, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
    <script type="application/json" id="agenda-labels"><?= json_encode([
        'steps' => array_map(static fn($key) => $copy[$key], $agendaSteps),
        'types' => array_map(static fn($key) => $copy[$key], $agendaTypes),
        'sizes' => array_map(static fn($key) => $copy[$key], $agendaSizes),
        'unknownDesign' => $copy['unknown_design'],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
</section>
