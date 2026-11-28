<?php
declare(strict_types=1);

/**
 * Öffentliche Bewerbungsseite /bewerben (ohne Login).
 * Erwartet $path und $method aus public/index.php.
 */

$cfg = apply_config();
$viewer = current_user();
$isManager = can($viewer, 'apply.manage');
$preview = !$cfg['enabled'];

/** Nicht gefunden (Seite aus und kein Verwalter) – sieht aus wie jede andere unbekannte Seite */
$notFound = function (): never {
    http_response_code(404);
    render('error', ['title' => 'Nicht gefunden', 'message' => 'Diese Seite gibt es nicht.'], current_user() !== null);
    exit;
};

// ---------- Bewerbung zurückziehen (geht auch, wenn die Seite inzwischen ausgeschaltet ist) ----------
if ($path === 'bewerben/zurueckziehen') {
    header('X-Robots-Tag: noindex, nofollow');
    $base = ['cfg' => $cfg, 'preview' => false, 'robots' => 'noindex, nofollow', 'viewer' => $viewer];
    $token = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
    $valid = preg_match('/^[a-f0-9]{48}$/', $token) === 1;
    if ($method === 'POST') {
        $deleted = $valid ? q('DELETE FROM applications WHERE withdraw_hash = ?', [hash('sha256', $token)])->rowCount() : 0;
        render('apply_withdraw', $base + ['state' => $deleted ? 'done' : 'gone', 'token' => ''], false);
        exit;
    }
    $exists = $valid && q('SELECT 1 FROM applications WHERE withdraw_hash = ?', [hash('sha256', $token)])->fetchColumn();
    render('apply_withdraw', $base + ['state' => $exists ? 'confirm' : 'gone', 'token' => $exists ? $token : ''], false);
    exit;
}

if (!$cfg['enabled'] && !$isManager) {
    $notFound();
}

$robots = $cfg['indexable'] && !$preview ? 'index, follow' : 'noindex, nofollow';
header('X-Robots-Tag: ' . $robots);

$base = ['cfg' => $cfg, 'preview' => $preview, 'robots' => $robots, 'viewer' => $viewer];

// ---------- Bewerbung absenden ----------
$errors = [];
$old = [];
if ($method === 'POST') {
    $old = $_POST;
    if (trim((string) ($_POST['website'] ?? '')) !== '') {
        // Honeypot gefüllt: so tun, als hätte es geklappt, aber nichts speichern
        $_SESSION['apply_done'] = '';
        redirect('bewerben?danke=1#bewerben');
    }
    if ($cfg['status'] !== 'open' || $preview) {
        $errors['form'] = $preview
            ? 'Vorschau: Die Seite ist ausgeschaltet, Bewerbungen werden nicht gespeichert.'
            : 'Gerade nehmen wir keine Bewerbungen an.';
    } elseif (!apply_form_token_ok((string) ($_POST['ts'] ?? ''))) {
        $errors['form'] = 'Das ging zu schnell oder das Formular ist zu alt. Bitte prüfe deine Angaben und schick es noch einmal ab.';
    } else {
        [$errors, $token] = apply_submit($_POST);
        if (!$errors) {
            $_SESSION['apply_done'] = $token;
            redirect('bewerben?danke=1#bewerben');
        }
    }
}

$done = null;
if (isset($_GET['danke']) && array_key_exists('apply_done', $_SESSION)) {
    $done = (string) $_SESSION['apply_done'];
    unset($_SESSION['apply_done']);
}

render('apply_public', $base + [
    'errors' => $errors, 'old' => $old, 'done' => $done, 'formToken' => apply_form_token(), 'isManager' => $isManager,
], false);
