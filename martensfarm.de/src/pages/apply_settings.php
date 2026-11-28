<?php
declare(strict_types=1);
/** @var array $user */

/** Kürzt auf höchstens $max Zeichen und entfernt Steuerzeichen (außer Zeilenumbrüchen bei $multi) */
function apply_clean(mixed $v, int $max, bool $multi = false): string
{
    $v = str_replace("\r\n", "\n", trim((string) $v));
    $v = (string) preg_replace($multi ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', '', $v);
    return mb_substr($v, 0, $max);
}

/** Zahl 0..$max oder null bei leerem Feld */
function apply_int_or_null(mixed $v, int $min, int $max): ?int
{
    $v = trim((string) $v);
    return $v === '' || !ctype_digit($v) ? null : max($min, min($max, (int) $v));
}

$cfg = apply_config();
$errors = [];
$section = (string) ($_POST['section'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $section === 'image_upload') {
    csrf_check();
    $slot = (string) ($_POST['slot'] ?? '');
    if (!in_array($slot, ['hero', 'about', 'gallery'], true)) {
        flash('error', 'Bitte auswählen, wofür das Bild ist.');
        redirect('admin/bewerbungsseite#bilder');
    }
    if ($slot === 'gallery' && count($cfg['images']['gallery']) >= APPLY_MAX['gallery']) {
        flash('error', 'Es sind schon ' . APPLY_MAX['gallery'] . ' Bilder in der Galerie. Bitte erst eins entfernen.');
        redirect('admin/bewerbungsseite#bilder');
    }
    try {
        [$file, $hint] = apply_image_store((array) ($_FILES['image'] ?? []), $slot);
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
        redirect('admin/bewerbungsseite#bilder');
    }
    if ($slot === 'gallery') {
        $cfg['images']['gallery'][] = ['file' => $file, 'caption' => apply_clean($_POST['caption'] ?? '', 120)];
    } else {
        apply_image_delete($cfg['images'][$slot]);
        $cfg['images'][$slot] = $file;
    }
    apply_save_config($cfg);
    flash('success', 'Bild gespeichert, ohne Standort- und Kameradaten.' . ($hint !== '' ? ' ' . $hint : ''));
    if ($slot === 'gallery' && !$cfg['section_on']['images']) {
        flash('info', 'Der Abschnitt „Bilder“ ist noch ausgeschaltet. Unter „Abschnitte“ einschalten, damit die Galerie zu sehen ist.');
    }
    redirect('admin/bewerbungsseite#bilder');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $section === 'image_delete') {
    csrf_check();
    $file = (string) ($_POST['file'] ?? '');
    foreach (['hero', 'about'] as $slot) {
        if ($cfg['images'][$slot] === $file) {
            $cfg['images'][$slot] = null;
        }
    }
    $cfg['images']['gallery'] = array_values(array_filter($cfg['images']['gallery'], fn($g) => $g['file'] !== $file));
    if (in_array($file, apply_image_files(apply_config()), true)) {
        apply_image_delete($file);
        apply_save_config($cfg);
        flash('success', 'Bild entfernt.');
    }
    redirect('admin/bewerbungsseite#bilder');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $section === 'page') {
    csrf_check();
    $p = $_POST;
    $new = $cfg;

    // Status
    $new['enabled'] = isset($p['enabled']);
    $new['status'] = array_key_exists((string) ($p['status'] ?? ''), APPLY_STATUS) ? (string) $p['status'] : 'open';
    $new['status_note'] = apply_clean($p['status_note'] ?? '', 200);
    $new['indexable'] = isset($p['indexable']);

    // Aussehen
    // Textfeld gewinnt, wenn es geändert wurde; sonst zählt der Farbwähler (ohne JavaScript laufen die beiden nicht synchron)
    $text = apply_color((string) ($p['color_text'] ?? ''));
    $pick = apply_color((string) ($p['color'] ?? ''));
    $color = $text !== null && $text !== $cfg['color'] ? $text : ($pick ?? $text);
    if ($color === null) {
        $errors[] = 'Die Hauptfarbe muss ein Farbcode wie #4E7A2E sein.';
    } else {
        $new['color'] = $color;
    }
    $new['theme'] = ($p['theme'] ?? '') === 'dark' ? 'dark' : 'light';
    $new['font'] = array_key_exists((string) ($p['font'] ?? ''), APPLY_FONTS) ? (string) $p['font'] : 'serif';

    // Oben auf der Seite
    $new['title'] = apply_clean($p['title'] ?? '', 80);
    if (mb_strlen($new['title']) < 3) {
        $errors[] = 'Die Überschrift fehlt.';
    }
    $new['intro'] = apply_clean($p['intro'] ?? '', 1000, true);
    $new['facts'] = [];
    foreach (array_slice((array) ($p['facts'] ?? []), 0, APPLY_MAX['facts']) as $f) {
        $l = apply_clean($f['label'] ?? '', 30);
        $v = apply_clean($f['value'] ?? '', 40);
        if ($l !== '' && $v !== '') {
            $new['facts'][] = ['label' => $l, 'value' => $v];
        }
    }
    $invite = apply_discord_invite((string) ($p['discord'] ?? ''));
    if ($invite === null) {
        $errors[] = 'Die Discord-Einladung muss so aussehen: discord.gg/abc123 (nur Discord-Einladungen).';
    } else {
        $new['discord'] = $invite;
    }
    $new['info_label'] = apply_clean($p['info_label'] ?? '', 30);
    $new['info_value'] = apply_clean($p['info_value'] ?? '', 40);

    // Abschnitte: an/aus und Reihenfolge
    foreach (array_keys(APPLY_SECTIONS) as $k) {
        $new['section_on'][$k] = isset($p['section_on'][$k]);
    }
    $order = array_values(array_intersect((array) ($p['order'] ?? []), array_keys(APPLY_SECTIONS)));
    $order = array_values(array_unique(array_merge($order, array_keys(APPLY_SECTIONS))));
    $move = explode(':', (string) ($p['move'] ?? ''));
    if (count($move) === 2 && ($i = array_search($move[0], $order, true)) !== false) {
        $j = $move[1] === 'up' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < count($order)) {
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
        }
    }
    $new['section_order'] = $order;

    // Wer wir sind
    $new['about_title'] = apply_clean($p['about_title'] ?? '', 60) ?: 'Wer wir sind';
    $new['about_text'] = apply_clean($p['about_text'] ?? '', 3000, true);

    // Wen wir suchen
    $new['roles'] = [];
    foreach (array_slice((array) ($p['roles'] ?? []), 0, APPLY_MAX['roles']) as $r) {
        $task = apply_clean($r['task'] ?? '', 40);
        if ($task === '') {
            continue;
        }
        $total = apply_int_or_null($r['total'] ?? '', 1, 99);
        $free = apply_int_or_null($r['free'] ?? '', 0, 99);
        if ($total !== null && $free !== null && $free > $total) {
            $free = $total;
        }
        $new['roles'][] = ['task' => $task, 'desc' => apply_clean($r['desc'] ?? '', 120), 'free' => $free, 'total' => $total];
    }

    // Spielzeiten
    foreach (array_keys(APPLY_DAYS) as $d) {
        $from = apply_int_or_null($p['times'][$d]['from'] ?? '', 0, 23);
        $to = apply_int_or_null($p['times'][$d]['to'] ?? '', 1, 24);
        $new['times'][$d] = $from !== null && $to !== null ? [$from, $to] : [null, null];
    }
    $new['times_note'] = apply_clean($p['times_note'] ?? '', 200);

    // Voraussetzungen, FAQ
    $new['requirements'] = array_values(array_filter(array_map(fn($r) => apply_clean($r, 120), array_slice((array) ($p['requirements'] ?? []), 0, APPLY_MAX['requirements'])), fn($r) => $r !== ''));
    $new['faq'] = [];
    foreach (array_slice((array) ($p['faq'] ?? []), 0, APPLY_MAX['faq']) as $f) {
        $qq = apply_clean($f['q'] ?? '', 120);
        $a = apply_clean($f['a'] ?? '', 1000, true);
        if ($qq !== '' && $a !== '') {
            $new['faq'][] = ['q' => $qq, 'a' => $a];
        }
    }

    // Formular
    $new['min_age'] = array_key_exists((int) ($p['min_age'] ?? -1), APPLY_AGES) ? (int) $p['min_age'] : 16;
    $new['contact_email'] = isset($p['contact_email']);
    $new['contact_discord'] = isset($p['contact_discord']);
    if (!$new['contact_email'] && !$new['contact_discord']) {
        $errors[] = 'Mindestens ein Kontaktweg (E-Mail oder Discord) muss bleiben, sonst könnt ihr euch nicht melden.';
    }
    $new['questions'] = [];
    foreach (array_slice((array) ($p['questions'] ?? []), 0, APPLY_MAX['questions']) as $qq) {
        $label = apply_clean($qq['label'] ?? '', 150);
        if ($label === '') {
            continue;
        }
        $type = array_key_exists((string) ($qq['type'] ?? ''), APPLY_QTYPES) ? (string) $qq['type'] : 'short';
        $options = [];
        if ($type === 'select') {
            foreach (preg_split('/\R/', (string) ($qq['options'] ?? '')) ?: [] as $o) {
                $o = apply_clean($o, 60);
                if ($o !== '' && !in_array($o, $options, true) && count($options) < 10) {
                    $options[] = $o;
                }
            }
            if (count($options) < 2) {
                $errors[] = 'Die Frage „' . $label . '“ ist eine Auswahl und braucht mindestens zwei Möglichkeiten (eine pro Zeile).';
            }
        }
        $new['questions'][] = ['label' => $label, 'type' => $type, 'options' => $options, 'required' => isset($qq['required'])];
    }

    // Datenschutz
    $new['retention_days'] = max(7, min(730, (int) ($p['retention_days'] ?? 90)));
    $new['notify_mail'] = isset($p['notify_mail']);
    foreach (['imprint_url' => 'Impressum', 'privacy_url' => 'Datenschutzerklärung'] as $k => $label) {
        $u = apply_https_url((string) ($p[$k] ?? ''));
        if ($u === null) {
            $errors[] = 'Der Link zum ' . $label . ' muss mit https:// beginnen.';
        } else {
            $new[$k] = $u;
        }
    }
    $new['privacy_contact'] = apply_clean($p['privacy_contact'] ?? '', 200);
    if ($new['enabled'] && $new['imprint_url'] === '') {
        flash('warning', 'Tipp: Eine öffentliche Seite braucht in Deutschland meist ein Impressum. Link dazu unter „Datenschutz und Rechtliches“ eintragen.');
    }

    if ($errors) {
        $cfg = $new;   // Eingaben behalten, nichts speichern
    } else {
        apply_save_config($new);
        flash('success', $move[0] !== '' && count($move) === 2 ? 'Gespeichert und Reihenfolge geändert.' : 'Bewerbungsseite gespeichert. Änderungen sind sofort auf der Seite.');
        redirect('admin/bewerbungsseite' . (count($move) === 2 ? '#abschnitte' : ''));
    }
}

$publicUrl = url('bewerben');
render('apply_settings', compact('user', 'cfg', 'errors', 'publicUrl') + [
    'title' => 'Bewerbungsseite', 'nav' => 'bewerbungsseite', 'scripts' => ['apply-admin.js'], 'newCount' => apply_new_count(),
]);
