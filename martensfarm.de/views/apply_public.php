<?php
/** @var array $cfg @var bool $preview @var array $errors @var array $old @var ?string $done @var string $formToken @var bool $isManager */
$img = fn(string $file): string => url('bewerben/bild?f=' . rawurlencode($file));
$val = fn(string $k): string => e((string) ($old[$k] ?? ''));
$err = fn(string $k): string => isset($errors[$k]) ? '<span class="ap-error" id="err-' . e($k) . '">' . e($errors[$k]) . '</span>' : '';
$inv = fn(string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . e($k) . '"' : '';
$open = $cfg['status'] === 'open';
$appName = (string) config('app.name', 'MartensFarm');

ob_start(); ?>
<header class="ap-hero<?= $cfg['images']['hero'] ? ' has-img' : '' ?>">
    <?php if ($cfg['images']['hero']): ?>
        <img class="ap-hero-img" src="<?= e($img($cfg['images']['hero'])) ?>" alt="" fetchpriority="high">
    <?php endif; ?>
    <div class="ap-wrap ap-hero-inner">
        <div class="ap-hero-text">
            <span class="ap-status ap-status-<?= e($cfg['status']) ?>"><?= e(APPLY_STATUS[$cfg['status']]) ?></span>
            <h1><?= e($cfg['title']) ?></h1>
            <?php if ($cfg['intro'] !== ''): ?><div class="ap-intro"><?= apply_paragraphs($cfg['intro']) ?></div><?php endif; ?>
            <?php if (!$open && $cfg['status_note'] !== ''): ?><p class="ap-note"><?= e($cfg['status_note']) ?></p><?php endif; ?>
            <div class="ap-cta">
                <?php if ($open): ?><a class="ap-btn" href="#bewerben">Jetzt bewerben</a><?php endif; ?>
                <?php if ($cfg['discord'] !== ''): ?><a class="ap-btn ap-btn-ghost" href="<?= e($cfg['discord']) ?>" rel="noopener" target="_blank">Zum Discord</a><?php endif; ?>
            </div>
        </div>
        <?php if ($cfg['info_label'] !== '' && $cfg['info_value'] !== ''): ?>
            <aside class="ap-infocard">
                <span class="ap-infocard-label"><?= e($cfg['info_label']) ?></span>
                <strong><?= e($cfg['info_value']) ?></strong>
            </aside>
        <?php endif; ?>
    </div>
</header>

<?php if ($cfg['facts']): ?>
    <div class="ap-wrap">
        <dl class="ap-facts">
            <?php foreach ($cfg['facts'] as $f): ?>
                <div><dt><?= e($f['label']) ?></dt><dd><?= e($f['value']) ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </div>
<?php endif; ?>

<main class="ap-wrap ap-main">
    <?php foreach ($cfg['section_order'] as $key):
        if (empty($cfg['section_on'][$key]) || !apply_section_has_content($cfg, $key)) {
            continue;
        } ?>
        <?php if ($key === 'about'): ?>
            <section class="ap-section ap-about<?= $cfg['images']['about'] ? ' has-img' : '' ?>">
                <div>
                    <h2><?= e($cfg['about_title']) ?></h2>
                    <?= apply_paragraphs($cfg['about_text']) ?>
                </div>
                <?php if ($cfg['images']['about']): ?>
                    <img class="ap-about-img" src="<?= e($img($cfg['images']['about'])) ?>" alt="" loading="lazy">
                <?php endif; ?>
            </section>

        <?php elseif ($key === 'roles'): ?>
            <section class="ap-section">
                <h2>Wen wir suchen</h2>
                <div class="ap-roles">
                    <?php foreach ($cfg['roles'] as $r): ?>
                        <article class="ap-role">
                            <h3><?= e($r['task']) ?></h3>
                            <?php if ($r['desc'] !== ''): ?><p><?= e($r['desc']) ?></p><?php endif; ?>
                            <span class="ap-slots<?= $r['total'] !== null && (int) $r['free'] === 0 ? ' full' : '' ?>">
                                <?php if ($r['total'] === null): ?>
                                    offen für alle
                                <?php elseif ((int) $r['free'] === 0): ?>
                                    <?= (int) $r['total'] === 1 ? 'Platz vergeben' : 'alle ' . (int) $r['total'] . ' Plätze vergeben' ?>
                                <?php else: ?>
                                    <?= (int) $r['free'] ?> von <?= (int) $r['total'] ?> <?= (int) $r['total'] === 1 ? 'Platz' : 'Plätzen' ?> frei
                                <?php endif; ?>
                            </span>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

        <?php elseif ($key === 'times'): ?>
            <section class="ap-section">
                <h2>Wann wir spielen</h2>
                <ul class="ap-times">
                    <?php foreach (APPLY_DAYS as $d => $label): $t = apply_time_range($cfg['times'][$d] ?? []); ?>
                        <li class="<?= $t === null ? 'off' : '' ?>"><span><?= e($label) ?></span><strong><?= e($t ?? '–') ?></strong></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($cfg['times_note'] !== ''): ?><p class="ap-muted"><?= e($cfg['times_note']) ?></p><?php endif; ?>
            </section>

        <?php elseif ($key === 'requirements'): ?>
            <section class="ap-section">
                <h2>Was du mitbringen solltest</h2>
                <ul class="ap-checks">
                    <?php foreach ($cfg['requirements'] as $r): ?><li><?= e($r) ?></li><?php endforeach; ?>
                </ul>
            </section>

        <?php elseif ($key === 'faq'): ?>
            <section class="ap-section">
                <h2>Häufige Fragen</h2>
                <div class="ap-faq">
                    <?php foreach ($cfg['faq'] as $f): ?>
                        <details><summary><?= e($f['q']) ?></summary><?= apply_paragraphs($f['a']) ?></details>
                    <?php endforeach; ?>
                </div>
            </section>

        <?php elseif ($key === 'images'): ?>
            <section class="ap-section">
                <h2>Eindrücke vom Hof</h2>
                <div class="ap-gallery">
                    <?php foreach ($cfg['images']['gallery'] as $g): ?>
                        <figure>
                            <a href="<?= e($img($g['file'])) ?>" target="_blank" rel="noopener"><img src="<?= e($img($g['file'])) ?>" alt="<?= e($g['caption'] ?: 'Screenshot vom Hof') ?>" loading="lazy"></a>
                            <?php if ($g['caption'] !== ''): ?><figcaption><?= e($g['caption']) ?></figcaption><?php endif; ?>
                        </figure>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endforeach; ?>

    <section class="ap-section ap-apply" id="bewerben">
        <h2>Bewerben</h2>
        <?php if ($done !== null): ?>
            <div class="ap-card ap-success" role="status">
                <h3>Danke, deine Bewerbung ist angekommen!</h3>
                <p>Wir schauen sie uns in Ruhe an und melden uns über den Kontaktweg, den du angegeben hast.</p>
                <?php if ($done !== ''): ?>
                    <p class="ap-muted">Falls du es dir anders überlegst: Mit diesem Link kannst du deine Bewerbung jederzeit selbst löschen.
                        Speicher ihn dir, er wird nur jetzt angezeigt.</p>
                    <p><a class="ap-link-break" href="<?= e(url('bewerben/zurueckziehen?t=' . $done)) ?>"><?= e(url('bewerben/zurueckziehen?t=' . $done)) ?></a></p>
                <?php endif; ?>
            </div>
        <?php elseif (!$open): ?>
            <div class="ap-card">
                <p><strong><?= e(APPLY_STATUS[$cfg['status']]) ?>.</strong> Gerade nehmen wir keine Bewerbungen an.</p>
                <?php if ($cfg['status_note'] !== ''): ?><p><?= e($cfg['status_note']) ?></p><?php endif; ?>
                <?php if ($cfg['discord'] !== ''): ?><p><a class="ap-btn ap-btn-ghost" href="<?= e($cfg['discord']) ?>" rel="noopener" target="_blank">Schau gern auf unserem Discord vorbei</a></p><?php endif; ?>
            </div>
        <?php else: ?>
            <?php if (isset($errors['form'])): ?><div class="ap-alert" role="alert"><?= e($errors['form']) ?></div>
            <?php elseif ($errors): ?><div class="ap-alert" role="alert">Bitte schau noch einmal über die markierten Felder.</div><?php endif; ?>
            <form method="post" action="<?= e(url('bewerben')) ?>#bewerben" class="ap-card ap-form" novalidate>
                <input type="hidden" name="ts" value="<?= e($formToken) ?>">
                <div class="ap-hp" aria-hidden="true">
                    <label>Bitte leer lassen <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <label>Dein Name im Spiel <span class="ap-req">*</span>
                    <input type="text" name="game_name" maxlength="50" required autocomplete="nickname" value="<?= $val('game_name') ?>"<?= $inv('game_name') ?>>
                    <?= $err('game_name') ?>
                </label>

                <?php if ($cfg['contact_email'] || $cfg['contact_discord']): ?>
                    <fieldset class="ap-fieldset">
                        <legend>Wie erreichen wir dich? <span class="ap-req">*</span>
                            <?php if ($cfg['contact_email'] && $cfg['contact_discord']): ?><span class="ap-muted">(eins von beiden reicht)</span><?php endif; ?></legend>
                        <div class="ap-grid-2">
                            <?php if ($cfg['contact_email']): ?>
                                <label>E-Mail-Adresse
                                    <input type="email" name="email" maxlength="190" autocomplete="email" value="<?= $val('email') ?>"<?= $inv('email') ?>>
                                    <?= $err('email') ?>
                                </label>
                            <?php endif; ?>
                            <?php if ($cfg['contact_discord']): ?>
                                <label>Discord-Name
                                    <input type="text" name="discord" maxlength="40" autocomplete="off" placeholder="z. B. hofname" value="<?= $val('discord') ?>"<?= $inv('discord') ?>>
                                    <?= $err('discord') ?>
                                </label>
                            <?php endif; ?>
                        </div>
                        <?= $err('contact') ?>
                    </fieldset>
                <?php endif; ?>

                <?php foreach ($cfg['questions'] as $i => $qq): $k = 'q' . $i; $v = (string) ($old['q'][$i] ?? ''); ?>
                    <label><?= e($qq['label']) ?><?= $qq['required'] ? ' <span class="ap-req">*</span>' : '' ?>
                        <?php if ($qq['type'] === 'long'): ?>
                            <textarea name="q[<?= $i ?>]" rows="4" maxlength="2000"<?= $qq['required'] ? ' required' : '' ?><?= $inv($k) ?>><?= e($v) ?></textarea>
                        <?php elseif ($qq['type'] === 'select'): ?>
                            <select name="q[<?= $i ?>]"<?= $qq['required'] ? ' required' : '' ?><?= $inv($k) ?>>
                                <option value="">Bitte wählen</option>
                                <?php foreach ($qq['options'] as $o): ?><option<?= $v === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" name="q[<?= $i ?>]" maxlength="200" value="<?= e($v) ?>"<?= $qq['required'] ? ' required' : '' ?><?= $inv($k) ?>>
                        <?php endif; ?>
                        <?= $err($k) ?>
                    </label>
                <?php endforeach; ?>

                <?php if ((int) $cfg['min_age'] > 0): ?>
                    <label class="ap-check"><input type="checkbox" name="age_ok" value="1"<?= !empty($old['age_ok']) ? ' checked' : '' ?><?= $inv('age_ok') ?>>
                        <span>Ich bin mindestens <?= (int) $cfg['min_age'] ?> Jahre alt. <span class="ap-req">*</span></span></label>
                    <?= $err('age_ok') ?>
                <?php endif; ?>

                <label class="ap-check"><input type="checkbox" name="consent" value="1"<?= !empty($old['consent']) ? ' checked' : '' ?><?= $inv('consent') ?>>
                    <span>Ich bin einverstanden, dass <?= e($appName) ?> meine Angaben speichert, um meine Bewerbung zu prüfen und mich zu kontaktieren.
                        Ich kann die Einwilligung jederzeit widerrufen. <span class="ap-req">*</span></span></label>
                <?= $err('consent') ?>

                <details class="ap-privacy">
                    <summary>Was passiert mit meinen Daten?</summary>
                    <p>Wir speichern nur, was du hier einträgst, dazu Datum und Uhrzeit. Deine IP-Adresse speichern wir nicht.
                        Sehen können die Bewerbung nur die Verwalter unserer Runde. Wir nutzen deine Angaben ausschließlich, um uns bei dir zu melden,
                        und geben sie nicht weiter.</p>
                    <p>Spätestens nach <?= (int) $cfg['retention_days'] ?> Tagen wird die Bewerbung automatisch gelöscht, früher, wenn sie erledigt ist.
                        Nach dem Absenden bekommst du einen Link, mit dem du sie jederzeit selbst löschen kannst.
                        Rechtsgrundlage ist deine Einwilligung (Art. 6 Abs. 1 lit. a DSGVO).</p>
                    <?php if ($cfg['privacy_contact'] !== ''): ?><p>Fragen zum Datenschutz: <?= e($cfg['privacy_contact']) ?></p><?php endif; ?>
                    <?php if ($cfg['privacy_url'] !== ''): ?><p><a href="<?= e($cfg['privacy_url']) ?>" rel="noopener">Ausführliche Datenschutzerklärung</a></p><?php endif; ?>
                </details>

                <button class="ap-btn" type="submit">Bewerbung abschicken</button>
            </form>
        <?php endif; ?>
    </section>
</main>
<?php
$body = ob_get_clean();
$description = mb_substr(trim((string) preg_replace('/\s+/', ' ', $cfg['intro'] !== '' ? $cfg['intro'] : $cfg['about_text'])), 0, 160);
$ogImage = $cfg['images']['hero'] ? $img($cfg['images']['hero']) : null;
require __DIR__ . '/apply_layout.php';
