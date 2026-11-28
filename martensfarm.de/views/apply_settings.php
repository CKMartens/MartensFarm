<?php
/** @var array $cfg @var array $errors @var string $publicUrl @var int $newCount */
$chk = fn(bool $on): string => $on ? ' checked' : '';
$sel = fn(bool $on): string => $on ? ' selected' : '';
$imgUrl = fn(string $file): string => url('bewerben/bild?f=' . rawurlencode($file));
$hours = range(0, 24);
?>
<header class="page-head">
    <div>
        <h1>Bewerbungsseite</h1>
        <p class="muted">Eure öffentliche Seite, auf der sich neue Mitspieler bewerben können. Texte, Farbe, Abschnitte und Fragen bestimmt ihr hier.</p>
    </div>
    <div class="btn-row">
        <a class="btn btn-ghost" href="<?= e(url('bewerben?vorschau=1')) ?>" target="_blank" rel="noopener">Vorschau ansehen</a>
        <a class="btn btn-ghost" href="<?= e(url('admin/bewerbungen')) ?>">Bewerbungen<?= $newCount ? ' <span class="badge warn">' . $newCount . ' neu</span>' : '' ?></a>
    </div>
</header>

<?php if ($errors): ?>
    <div class="alert alert-error"><strong>Nicht gespeichert:</strong><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('admin/bewerbungsseite')) ?>" id="apply-form">
    <?= csrf_field() ?>
    <input type="hidden" name="section" value="page">

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Status</h2>
            <p class="muted small">„Pausiert“ und „Alle Plätze vergeben“ zeigen die Seite weiter an, nehmen aber keine Bewerbungen an. Ausgeschaltet ist sie nur für euch (Vorschau) zu sehen.</p>
        </div>
        <div class="card stack">
            <div class="btn-row">
                <input type="text" readonly value="<?= e($publicUrl) ?>" id="apply-url" class="grow" aria-label="Adresse der Seite">
                <button type="button" class="btn btn-ghost js-copy" data-target="apply-url" hidden>Link kopieren</button>
            </div>
            <label class="check-label switch-row"><input class="check" type="checkbox" name="enabled" value="1"<?= $chk($cfg['enabled']) ?>>
                <span><strong>Seite ist eingeschaltet</strong><br><span class="muted small">sonst kommt für Besucher „Seite nicht gefunden“</span></span></label>
            <div class="choice-grid">
                <?php foreach (APPLY_STATUS as $k => $label): ?>
                    <label class="choice"><input type="radio" name="status" value="<?= e($k) ?>"<?= $chk($cfg['status'] === $k) ?>> <?= e($label) ?></label>
                <?php endforeach; ?>
            </div>
            <label>Hinweis, wenn pausiert oder voll
                <input type="text" name="status_note" maxlength="200" value="<?= e($cfg['status_note']) ?>" placeholder="z. B. Ab Dezember suchen wir wieder.">
            </label>
            <label class="check-label switch-row"><input class="check" type="checkbox" name="indexable" value="1"<?= $chk($cfg['indexable']) ?>>
                <span><strong>In Suchmaschinen finden lassen</strong><br><span class="muted small">sonst nur über den Link erreichbar (noindex)</span></span></label>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Aussehen</h2>
            <p class="muted small">Eure Farbe und der Stil der Überschriften. Die Textfarbe auf der Farbe wird automatisch gewählt, damit alles lesbar bleibt.</p>
        </div>
        <div class="card stack">
            <label>Hauptfarbe
                <span class="btn-row">
                    <input type="color" name="color" value="<?= e(strtolower($cfg['color'])) ?>" class="color-swatch js-color" aria-label="Farbe wählen">
                    <input type="text" name="color_text" value="<?= e($cfg['color']) ?>" maxlength="7" class="color-code js-color-text" spellcheck="false" aria-label="Farbcode">
                </span>
            </label>
            <div>
                <span class="label-like">Hell oder dunkel</span>
                <div class="choice-grid">
                    <label class="choice"><input type="radio" name="theme" value="light"<?= $chk($cfg['theme'] === 'light') ?>> Hell</label>
                    <label class="choice"><input type="radio" name="theme" value="dark"<?= $chk($cfg['theme'] === 'dark') ?>> Dunkel</label>
                </div>
            </div>
            <div>
                <span class="label-like">Schrift der Überschriften</span>
                <div class="choice-grid">
                    <?php foreach (APPLY_FONTS as $k => $label): ?>
                        <label class="choice font-<?= e($k) ?>"><input type="radio" name="font" value="<?= e($k) ?>"<?= $chk($cfg['font'] === $k) ?>> <?= e($label) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Oben auf der Seite</h2>
            <p class="muted small">Das sehen Besucher zuerst. Kein HTML, Links werden nicht anklickbar.</p>
        </div>
        <div class="card stack">
            <label>Überschrift <input type="text" name="title" maxlength="80" required value="<?= e($cfg['title']) ?>"></label>
            <label>Einleitung <textarea name="intro" rows="4" maxlength="1000"><?= e($cfg['intro']) ?></textarea></label>
            <div>
                <span class="label-like">Eckdaten (bis zu <?= APPLY_MAX['facts'] ?>)</span>
                <div class="js-rows">
                    <?php for ($i = 0; $i < APPLY_MAX['facts']; $i++): $f = $cfg['facts'][$i] ?? ['label' => '', 'value' => '']; ?>
                        <div class="row-grid g-2 js-row">
                            <input type="text" name="facts[<?= $i ?>][label]" maxlength="30" value="<?= e($f['label']) ?>" placeholder="z. B. Karte" aria-label="Eckdatum <?= $i + 1 ?>: Bezeichnung">
                            <input type="text" name="facts[<?= $i ?>][value]" maxlength="40" value="<?= e($f['value']) ?>" placeholder="z. B. Schwesing Bahnhof" aria-label="Eckdatum <?= $i + 1 ?>: Wert">
                        </div>
                    <?php endfor; ?>
                    <button type="button" class="link-btn js-add" hidden>+ Eckdatum hinzufügen</button>
                </div>
            </div>
            <label>Discord-Einladung (freiwillig)
                <input type="text" name="discord" maxlength="80" value="<?= e($cfg['discord']) ?>" placeholder="discord.gg/abc123">
                <span class="muted small">Zeigt neben „Jetzt bewerben“ einen Knopf zu eurem Discord, auch wenn die Bewerbungen gerade pausiert sind. Am besten eine Einladung, die nicht abläuft.</span>
            </label>
            <div>
                <span class="label-like">Info-Karte am Titelbild</span>
                <div class="row-grid g-2">
                    <input type="text" name="info_label" maxlength="30" value="<?= e($cfg['info_label']) ?>" placeholder="z. B. Nächste Runde" aria-label="Info-Karte: Bezeichnung">
                    <input type="text" name="info_value" maxlength="40" value="<?= e($cfg['info_value']) ?>" placeholder="z. B. Freitag ab 19 Uhr" aria-label="Info-Karte: Wert">
                </div>
            </div>
        </div>
    </div>

    <div class="form-sec" id="abschnitte">
        <div class="form-sec-info">
            <h2>Abschnitte</h2>
            <p class="muted small">Was auf der Seite steht und in welcher Reihenfolge. Leere Abschnitte werden nicht gezeigt. Die Pfeile speichern sofort mit.</p>
        </div>
        <div class="card">
            <ul class="sec-list">
                <?php foreach ($cfg['section_order'] as $i => $k): ?>
                    <li>
                        <input type="hidden" name="order[]" value="<?= e($k) ?>">
                        <label class="check-label"><input class="check" type="checkbox" name="section_on[<?= e($k) ?>]" value="1"<?= $chk(!empty($cfg['section_on'][$k])) ?>> <?= e(APPLY_SECTIONS[$k]) ?></label>
                        <span class="sec-move">
                            <button type="submit" name="move" value="<?= e($k) ?>:up" class="icon-btn" title="nach oben"<?= $i === 0 ? ' disabled' : '' ?>>↑</button>
                            <button type="submit" name="move" value="<?= e($k) ?>:down" class="icon-btn" title="nach unten"<?= $i === count($cfg['section_order']) - 1 ? ' disabled' : '' ?>>↓</button>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Wer wir sind</h2>
            <p class="muted small">Ein paar ehrliche Sätze über euch. Absätze mit einer Leerzeile trennen.</p>
        </div>
        <div class="card stack">
            <label>Überschrift <input type="text" name="about_title" maxlength="60" value="<?= e($cfg['about_title']) ?>"></label>
            <label>Text <textarea name="about_text" rows="7" maxlength="3000"><?= e($cfg['about_text']) ?></textarea></label>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Wen wir suchen</h2>
            <p class="muted small">Aufgaben mit freien Plätzen. Ohne Gesamtzahl steht „offen für alle“ da.</p>
        </div>
        <div class="card js-rows">
            <div class="row-grid g-roles head muted small"><span>Aufgabe</span><span>Kurz beschrieben</span><span>frei</span><span>gesamt</span></div>
            <?php for ($i = 0; $i < APPLY_MAX['roles']; $i++): $r = $cfg['roles'][$i] ?? ['task' => '', 'desc' => '', 'free' => null, 'total' => null]; ?>
                <div class="row-grid g-roles js-row">
                    <input type="text" name="roles[<?= $i ?>][task]" maxlength="40" value="<?= e($r['task']) ?>" placeholder="z. B. Tierhaltung" aria-label="Aufgabe <?= $i + 1 ?>">
                    <input type="text" name="roles[<?= $i ?>][desc]" maxlength="120" value="<?= e($r['desc']) ?>" aria-label="Beschreibung <?= $i + 1 ?>">
                    <input type="number" name="roles[<?= $i ?>][free]" min="0" max="99" value="<?= e($r['free'] ?? '') ?>" aria-label="freie Plätze <?= $i + 1 ?>">
                    <input type="number" name="roles[<?= $i ?>][total]" min="1" max="99" value="<?= e($r['total'] ?? '') ?>" aria-label="Plätze gesamt <?= $i + 1 ?>">
                </div>
            <?php endfor; ?>
            <button type="button" class="link-btn js-add" hidden>+ Aufgabe hinzufügen</button>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Spielzeiten</h2>
            <p class="muted small">Volle Stunden. Tage ohne Zeit bleiben leer. „bis“ kleiner als „von“ heißt: über Mitternacht.</p>
        </div>
        <div class="card stack">
            <?php foreach (APPLY_DAYS as $d => $label): [$from, $to] = $cfg['times'][$d] + [null, null]; ?>
                <div class="row-grid g-time">
                    <span><?= e($label) ?></span>
                    <select name="times[<?= e($d) ?>][from]" aria-label="<?= e($label) ?> von">
                        <option value="">–</option>
                        <?php foreach (range(0, 23) as $h): ?><option value="<?= $h ?>"<?= $sel($from === $h) ?>><?= sprintf('%02d', $h) ?> Uhr</option><?php endforeach; ?>
                    </select>
                    <select name="times[<?= e($d) ?>][to]" aria-label="<?= e($label) ?> bis">
                        <option value="">–</option>
                        <?php foreach (range(1, 24) as $h): ?><option value="<?= $h ?>"<?= $sel($to === $h) ?>>bis <?= sprintf('%02d', $h) ?> Uhr</option><?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
            <label>Hinweis zu den Zeiten <input type="text" name="times_note" maxlength="200" value="<?= e($cfg['times_note']) ?>" placeholder="z. B. Unter der Woche spontan, feste Runde am Freitag."></label>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Was man mitbringen sollte</h2>
            <p class="muted small">Kurze Punkte, zum Beispiel Headset, Discord oder Teamgeist.</p>
        </div>
        <div class="card stack js-rows">
            <?php for ($i = 0; $i < APPLY_MAX['requirements']; $i++): ?>
                <input type="text" class="js-row" name="requirements[<?= $i ?>]" maxlength="120" value="<?= e($cfg['requirements'][$i] ?? '') ?>" aria-label="Punkt <?= $i + 1 ?>">
            <?php endfor; ?>
            <button type="button" class="link-btn js-add" hidden>+ Punkt hinzufügen</button>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Häufige Fragen</h2>
            <p class="muted small">Was neue Leute meistens wissen wollen.</p>
        </div>
        <div class="card stack js-rows">
            <?php for ($i = 0; $i < APPLY_MAX['faq']; $i++): $f = $cfg['faq'][$i] ?? ['q' => '', 'a' => '']; ?>
                <div class="row-grid g-2 js-row">
                    <input type="text" name="faq[<?= $i ?>][q]" maxlength="120" value="<?= e($f['q']) ?>" placeholder="Frage" aria-label="Frage <?= $i + 1 ?>">
                    <textarea name="faq[<?= $i ?>][a]" rows="2" maxlength="1000" placeholder="Antwort" aria-label="Antwort <?= $i + 1 ?>"><?= e($f['a']) ?></textarea>
                </div>
            <?php endfor; ?>
            <button type="button" class="link-btn js-add" hidden>+ Frage hinzufügen</button>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Bewerbungsformular</h2>
            <p class="muted small">Name im Spiel, Kontakt und Einwilligung fragt die Seite immer. Dazu bis zu <?= APPLY_MAX['questions'] ?> eigene Fragen.</p>
        </div>
        <div class="card stack">
            <label>Mindestalter
                <select name="min_age">
                    <?php foreach (APPLY_AGES as $k => $label): ?><option value="<?= $k ?>"<?= $sel((int) $cfg['min_age'] === $k) ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </label>
            <div>
                <span class="label-like">Wie dürfen sich Bewerber melden?</span>
                <label class="check-label"><input class="check" type="checkbox" name="contact_email" value="1"<?= $chk($cfg['contact_email']) ?>> E-Mail-Adresse</label>
                <label class="check-label"><input class="check" type="checkbox" name="contact_discord" value="1"<?= $chk($cfg['contact_discord']) ?>> Discord-Name</label>
            </div>
            <div class="js-rows">
                <span class="label-like">Eigene Fragen</span>
                <?php for ($i = 0; $i < APPLY_MAX['questions']; $i++): $qq = $cfg['questions'][$i] ?? ['label' => '', 'type' => 'short', 'options' => [], 'required' => false]; ?>
                    <div class="row-grid g-question js-row">
                        <input type="text" name="questions[<?= $i ?>][label]" maxlength="150" value="<?= e($qq['label']) ?>" placeholder="Frage" aria-label="Eigene Frage <?= $i + 1 ?>">
                        <select name="questions[<?= $i ?>][type]" aria-label="Art der Antwort <?= $i + 1 ?>">
                            <?php foreach (APPLY_QTYPES as $k => $label): ?><option value="<?= e($k) ?>"<?= $sel($qq['type'] === $k) ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                        <textarea name="questions[<?= $i ?>][options]" rows="2" placeholder="Bei Auswahl: eine Möglichkeit pro Zeile" aria-label="Möglichkeiten <?= $i + 1 ?>"><?= e(implode("\n", $qq['options'])) ?></textarea>
                        <label class="check-label"><input class="check" type="checkbox" name="questions[<?= $i ?>][required]" value="1"<?= $chk($qq['required']) ?>> Pflicht</label>
                    </div>
                <?php endfor; ?>
                <button type="button" class="link-btn js-add" hidden>+ Frage hinzufügen</button>
            </div>
        </div>
    </div>

    <div class="form-sec">
        <div class="form-sec-info">
            <h2>Datenschutz und Rechtliches</h2>
            <p class="muted small">Bewerbungen sind personenbezogene Daten. Sie werden nach der Frist automatisch gelöscht, Bewerber können sie jederzeit selbst zurückziehen.
                Die IP-Adresse wird nicht gespeichert.</p>
        </div>
        <div class="card stack">
            <label>Bewerbungen automatisch löschen nach (Tagen)
                <input type="number" name="retention_days" min="7" max="730" value="<?= (int) $cfg['retention_days'] ?>">
            </label>
            <label class="check-label"><input class="check" type="checkbox" name="notify_mail" value="1"<?= $chk($cfg['notify_mail']) ?>>
                Bei neuer Bewerbung kurze Mail an alle, die Bewerbungen sehen dürfen (ohne Kontaktdaten, die stehen nur hier in der App)</label>
            <label>Ansprechpartner für Datenschutzfragen (wird auf der Seite genannt)
                <input type="text" name="privacy_contact" maxlength="200" value="<?= e($cfg['privacy_contact']) ?>" placeholder="z. B. Carsten, per Discord oder über das Impressum">
            </label>
            <label>Link zum Impressum <input type="url" name="imprint_url" maxlength="250" value="<?= e($cfg['imprint_url']) ?>" placeholder="https://…"></label>
            <label>Link zur Datenschutzerklärung (optional) <input type="url" name="privacy_url" maxlength="250" value="<?= e($cfg['privacy_url']) ?>" placeholder="https://…"></label>
        </div>
    </div>

    <div class="save-bar">
        <button class="btn btn-primary" type="submit">Speichern</button>
        <span class="muted small">Änderungen sind sofort auf der Seite.</span>
    </div>
</form>

<div class="form-sec" id="bilder">
    <div class="form-sec-info">
        <h2>Bilder</h2>
        <p class="muted small">Screenshots von eurem Hof. Gespeichert wird eine neue Kopie ohne Standort- und Kameradaten, die hochgeladene Datei selbst nicht.
            JPG, PNG oder WebP, höchstens 10 MB. Nur eigene Bilder verwenden.</p>
    </div>
    <div class="card stack">
        <div class="img-grid">
            <?php foreach (['hero' => 'Titelbild', 'about' => 'Bild bei „' . $cfg['about_title'] . '“'] as $slot => $label): $f = $cfg['images'][$slot]; ?>
                <figure class="img-slot">
                    <figcaption class="muted small"><?= e($label) ?></figcaption>
                    <?php if ($f): ?>
                        <img src="<?= e($imgUrl($f)) ?>" alt="<?= e($label) ?>" loading="lazy">
                        <form method="post" action="<?= e(url('admin/bewerbungsseite')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="section" value="image_delete"><input type="hidden" name="file" value="<?= e($f) ?>">
                            <button class="btn btn-ghost btn-sm" type="submit">Entfernen</button>
                        </form>
                    <?php else: ?>
                        <div class="img-empty muted">noch kein Bild</div>
                    <?php endif; ?>
                </figure>
            <?php endforeach; ?>
            <?php foreach ($cfg['images']['gallery'] as $g): ?>
                <figure class="img-slot">
                    <figcaption class="muted small">Galerie<?= $g['caption'] !== '' ? ': ' . e($g['caption']) : '' ?></figcaption>
                    <img src="<?= e($imgUrl($g['file'])) ?>" alt="<?= e($g['caption'] ?: 'Galeriebild') ?>" loading="lazy">
                    <form method="post" action="<?= e(url('admin/bewerbungsseite')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="section" value="image_delete"><input type="hidden" name="file" value="<?= e($g['file']) ?>">
                        <button class="btn btn-ghost btn-sm" type="submit">Entfernen</button>
                    </form>
                </figure>
            <?php endforeach; ?>
        </div>
        <form method="post" action="<?= e(url('admin/bewerbungsseite')) ?>" enctype="multipart/form-data" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="image_upload">
            <label>Wofür ist das Bild?
                <select name="slot">
                    <option value="hero">Titelbild (empfohlen ab 1600 Pixel Breite)</option>
                    <option value="about">Bild bei „<?= e($cfg['about_title']) ?>“</option>
                    <option value="gallery"<?= count($cfg['images']['gallery']) >= APPLY_MAX['gallery'] ? ' disabled' : '' ?>>Galerie (<?= count($cfg['images']['gallery']) ?> von <?= APPLY_MAX['gallery'] ?>)</option>
                </select>
            </label>
            <label>Bildunterschrift (nur Galerie, optional) <input type="text" name="caption" maxlength="120"></label>
            <div class="btn-row upload-form">
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required aria-label="Bilddatei">
                <button class="btn btn-primary" type="submit">Hochladen</button>
            </div>
        </form>
    </div>
</div>
