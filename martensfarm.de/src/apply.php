<?php
declare(strict_types=1);

/**
 * Bewerbungsseite (öffentlich, ohne Login) unter /bewerben.
 *
 * - Der Aufbau der Seite steht als JSON in settings.apply_page und wird unter /admin/bewerbungsseite gepflegt.
 * - Bilder werden mit GD neu gespeichert: Dabei fallen EXIF-, GPS- und Kameradaten weg, die Originaldatei
 *   wird nie abgelegt. Ablage außerhalb von public/ in var/bewerbung/, ausgeliefert über /bewerben/bild.
 * - Bewerbungen landen in der Tabelle applications und sind unter /admin/bewerbungen zu sehen,
 *   auch wenn keine Mail ankommt. Nach der eingestellten Frist löscht der Cron sie automatisch.
 * - Spam-Schutz: verstecktes Feld (Honeypot), Mindestzeit fürs Ausfüllen (signierter Zeitstempel)
 *   und Rate-Limit über einen gesalzenen Hash der IP (die IP selbst wird nie gespeichert).
 */

const APPLY_STATUS = ['open' => 'Bewerbungen offen', 'paused' => 'Pausiert', 'full' => 'Alle Plätze vergeben'];
const APPLY_SECTIONS = [
    'about'        => 'Wer wir sind',
    'roles'        => 'Wen wir suchen (Aufgaben)',
    'times'        => 'Spielzeiten',
    'requirements' => 'Was man mitbringen sollte',
    'faq'          => 'Häufige Fragen',
    'images'       => 'Bilder',
];
const APPLY_DAYS = ['mo' => 'Montag', 'di' => 'Dienstag', 'mi' => 'Mittwoch', 'do' => 'Donnerstag', 'fr' => 'Freitag', 'sa' => 'Samstag', 'so' => 'Sonntag'];
const APPLY_FONTS = ['serif' => 'Klassisch (Serif)', 'sans' => 'Schlicht', 'bold' => 'Kräftig'];
const APPLY_AGES = [0 => 'kein Mindestalter', 12 => 'ab 12 Jahren', 14 => 'ab 14 Jahren', 16 => 'ab 16 Jahren', 18 => 'ab 18 Jahren'];
const APPLY_QTYPES = ['short' => 'kurze Antwort', 'long' => 'langer Text', 'select' => 'Auswahl'];
const APPLY_STATES = ['new' => ['Neu', 'warn'], 'review' => ['In Prüfung', ''], 'accepted' => ['Angenommen', 'ok'], 'rejected' => ['Abgelehnt', 'bad']];

// Grenzen
const APPLY_MAX = ['facts' => 4, 'roles' => 8, 'requirements' => 10, 'faq' => 10, 'questions' => 5, 'gallery' => 6];
const APPLY_IMG_MAX_BYTES = 10 * 1024 * 1024;
const APPLY_PER_IP_24H = 3;     // Bewerbungen je Anschluss und Tag
const APPLY_TOTAL_24H = 30;     // Bewerbungen insgesamt pro Tag (Notbremse gegen Spam-Wellen)
const APPLY_MIN_SECONDS = 4;    // so schnell füllt kein Mensch das Formular aus

function apply_defaults(): array
{
    return [
        'enabled' => false, 'status' => 'open', 'status_note' => '', 'indexable' => false,
        'color' => '#4E7A2E', 'theme' => 'light', 'font' => 'serif',
        'title' => 'MartensFarm sucht Verstärkung', 'intro' => '',
        'facts' => [], 'discord' => '', 'info_label' => '', 'info_value' => '',
        'section_order' => array_keys(APPLY_SECTIONS),
        'section_on' => ['about' => true, 'roles' => true, 'times' => true, 'requirements' => true, 'faq' => true, 'images' => false],
        'about_title' => 'Wer wir sind', 'about_text' => '',
        'roles' => [],
        'times' => array_fill_keys(array_keys(APPLY_DAYS), [null, null]), 'times_note' => '',
        'requirements' => [], 'faq' => [],
        'min_age' => 16, 'contact_email' => true, 'contact_discord' => true, 'questions' => [],
        'images' => ['hero' => null, 'about' => null, 'gallery' => []],
        'retention_days' => 90, 'notify_mail' => true,
        'imprint_url' => '', 'privacy_url' => '', 'privacy_contact' => '',
    ];
}

/** Aktuelle Konfiguration der Seite (fehlende Schlüssel kommen aus den Vorgaben) */
function apply_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $saved = json_decode((string) setting_get('apply_page', ''), true);
        $cfg = array_replace(apply_defaults(), is_array($saved) ? $saved : []);
        $cfg['images'] = array_replace(apply_defaults()['images'], (array) $cfg['images']);
        // Neue Abschnitte (aus späteren Versionen) hinten anhängen, unbekannte entfernen
        $order = array_values(array_intersect((array) $cfg['section_order'], array_keys(APPLY_SECTIONS)));
        $cfg['section_order'] = array_values(array_unique(array_merge($order, array_keys(APPLY_SECTIONS))));
    }
    return $cfg;
}

function apply_save_config(array $cfg): void
{
    setting_set('apply_page', json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Zufälliges Geheimnis für Formular-Zeitstempel und IP-Hash, einmal erzeugt und in settings abgelegt */
function apply_secret(): string
{
    $s = (string) setting_get('apply_secret', '');
    if (strlen($s) < 32) {
        $s = bin2hex(random_bytes(32));
        setting_set('apply_secret', $s);
    }
    return $s;
}

/** Hash der IP fürs Rate-Limit: nicht umkehrbar ohne das Geheimnis, wird nach 2 Tagen geleert */
function apply_ip_hash(): string
{
    return hash_hmac('sha256', client_ip(), apply_secret());
}

function apply_form_token(): string
{
    $t = (string) time();
    return $t . '.' . substr(hash_hmac('sha256', 'apply|' . $t, apply_secret()), 0, 32);
}

/** Prüft den Zeitstempel aus dem Formular: echt, nicht zu schnell, nicht uralt */
function apply_form_token_ok(string $token): bool
{
    [$t, $sig] = array_pad(explode('.', $token, 2), 2, '');
    if (!ctype_digit($t) || !hash_equals(substr(hash_hmac('sha256', 'apply|' . $t, apply_secret()), 0, 32), $sig)) {
        return false;
    }
    $age = time() - (int) $t;
    return $age >= APPLY_MIN_SECONDS && $age <= 2 * 86400;
}

/** Farbe als #RRGGBB oder null */
function apply_color(string $c): ?string
{
    $c = trim($c);
    if (preg_match('/^#?([0-9a-fA-F]{3})$/', $c, $m)) {
        $c = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
    }
    if (preg_match('/^#?([0-9a-fA-F]{6})$/', $c, $m)) {
        return '#' . strtoupper($m[1]);
    }
    return null;
}

/** Lesbare Textfarbe auf der Hauptfarbe (WCAG-Kontrast: Schwarz oder Weiß, was besser passt) */
function apply_on_color(string $hex): string
{
    $lin = function (int $v): float {
        $c = $v / 255;
        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    };
    $r = $lin((int) hexdec(substr($hex, 1, 2)));
    $g = $lin((int) hexdec(substr($hex, 3, 2)));
    $b = $lin((int) hexdec(substr($hex, 5, 2)));
    $l = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    return ($l + 0.05) / 0.05 > 1.05 / ($l + 0.05) ? '#111111' : '#FFFFFF';
}

/** Discord-Einladung normalisieren: nur discord.gg/… oder discord.com/invite/… */
function apply_discord_invite(string $s): ?string
{
    $s = trim($s);
    if ($s === '') {
        return '';
    }
    if (preg_match('~^(?:https?://)?(?:www\.)?(?:discord\.gg|discord(?:app)?\.com/invite)/([A-Za-z0-9-]{2,32})/?$~', $s, $m)) {
        return 'https://discord.gg/' . $m[1];
    }
    return null;
}

/** Optionaler Link (Impressum/Datenschutz): nur https */
function apply_https_url(string $s): ?string
{
    $s = trim($s);
    if ($s === '') {
        return '';
    }
    return preg_match('~^https://[^\s<>"]{3,250}$~', $s) && filter_var($s, FILTER_VALIDATE_URL) ? $s : null;
}

/** Text in Absätze (Leerzeile trennt), escaped */
function apply_paragraphs(string $text): string
{
    $out = '';
    foreach (preg_split('/\R{2,}/', trim($text)) ?: [] as $p) {
        if (trim($p) !== '') {
            $out .= '<p>' . nl2br(e(trim($p)), false) . '</p>';
        }
    }
    return $out;
}

/** Spielzeit-Anzeige „19–23 Uhr“ */
function apply_time_range(array $t): ?string
{
    [$from, $to] = $t + [null, null];
    if ($from === null || $to === null) {
        return null;
    }
    return sprintf('%02d–%02d Uhr', $from, $to);
}

/** Abschnitt hat Inhalt? (leere werden nicht gezeigt) */
function apply_section_has_content(array $cfg, string $key): bool
{
    return match ($key) {
        'about'        => trim($cfg['about_text']) !== '' || $cfg['images']['about'] !== null,
        'roles'        => $cfg['roles'] !== [],
        'times'        => array_filter($cfg['times'], fn($t) => apply_time_range($t) !== null) !== [] || trim($cfg['times_note']) !== '',
        'requirements' => $cfg['requirements'] !== [],
        'faq'          => $cfg['faq'] !== [],
        'images'       => $cfg['images']['gallery'] !== [],
        default        => false,
    };
}

// ---------- Bilder ----------

function apply_image_dir(): string
{
    $dir = APP_ROOT . '/var/bewerbung';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Ablage für Bilder (var/bewerbung/) lässt sich nicht anlegen.');
    }
    return $dir;
}

function apply_image_name_ok(string $name): bool
{
    return preg_match('/^(hero|about|gallery)-[a-f0-9]{16}\.jpg$/', $name) === 1;
}

/** Alle Bilddateien, auf die die Seite gerade verweist */
function apply_image_files(array $cfg): array
{
    $files = array_filter([$cfg['images']['hero'], $cfg['images']['about']]);
    foreach ($cfg['images']['gallery'] as $g) {
        $files[] = $g['file'];
    }
    return array_values($files);
}

function apply_image_delete(?string $name): void
{
    if ($name !== null && apply_image_name_ok($name)) {
        @unlink(apply_image_dir() . '/' . $name);
    }
}

/**
 * Hochgeladenes Bild prüfen, drehen (laut EXIF), verkleinern und als neues JPEG speichern.
 * Die neue Datei enthält keine Metadaten mehr (GD schreibt keine). Gibt den Dateinamen zurück.
 * Zweites Ergebnis: Hinweis (z. B. Bild schmaler als empfohlen) oder ''.
 * @return array{0:string,1:string}
 */
function apply_image_store(array $upload, string $slot): array
{
    if (!function_exists('imagecreatetruecolor')) {
        throw new RuntimeException('Auf dem Server fehlt die PHP-Erweiterung GD.');
    }
    $err = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Das Bild ist zu groß (höchstens 10 MB).');
    }
    $tmp = (string) ($upload['tmp_name'] ?? '');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Es kam keine Datei an.');
    }
    if (filesize($tmp) > APPLY_IMG_MAX_BYTES) {
        throw new RuntimeException('Das Bild ist zu groß (höchstens 10 MB).');
    }
    $info = @getimagesize($tmp);
    if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        throw new RuntimeException('Bitte ein JPG, PNG oder WebP hochladen.');
    }
    [$w, $h] = $info;
    if ($w < 200 || $h < 150 || $w * $h > 40_000_000) {
        throw new RuntimeException('Das Bild ist zu klein oder hat zu viele Pixel (höchstens 40 Megapixel).');
    }
    $src = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
        IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
    };
    if (!$src) {
        throw new RuntimeException('Das Bild ließ sich nicht lesen.');
    }

    // Handyfotos liegen oft quer und sagen nur per EXIF, wie herum sie gehören
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180, 6 => 270, 8 => 90, default => 0,
        };
        if ($angle !== 0 && ($rot = imagerotate($src, $angle, 0)) !== false) {
            imagedestroy($src);
            $src = $rot;
        }
    }
    $w = imagesx($src);
    $h = imagesy($src);

    $maxW = $slot === 'hero' ? 2400 : 1600;
    $nw = min($w, $maxW);
    $nh = (int) round($h * $nw / $w);
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   // Transparenz auf Weiß
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);

    $name = $slot . '-' . bin2hex(random_bytes(8)) . '.jpg';
    $ok = imagejpeg($dst, apply_image_dir() . '/' . $name, 82);
    imagedestroy($dst);
    if (!$ok) {
        throw new RuntimeException('Das Bild ließ sich nicht speichern (Rechte auf var/bewerbung/ prüfen).');
    }
    $hint = $slot === 'hero' && $w < 1600 ? 'Hinweis: Das Titelbild ist nur ' . $w . ' Pixel breit, auf großen Bildschirmen wirkt es unscharf (empfohlen ab 1600).' : '';
    return [$name, $hint];
}

// ---------- Bewerbungen ----------

/** Wer bekommt Bewerbungen zu sehen und ggf. eine Mail? */
function apply_reviewers(): array
{
    $roles = [ADMIN_ROLE];
    foreach (roles_all() as $key => $r) {
        if (in_array('apply.review', role_permissions((string) $key), true)) {
            $roles[] = (string) $key;
        }
    }
    $roles = array_values(array_unique($roles));
    $in = implode(',', array_fill(0, count($roles), '?'));
    return q("SELECT id, nickname, email FROM users WHERE is_active = 1 AND email IS NOT NULL AND role IN ({$in})", $roles)->fetchAll();
}

function apply_new_count(): int
{
    static $n = null;
    return $n ??= (int) q("SELECT COUNT(*) FROM applications WHERE status = 'new'")->fetchColumn();
}

/** Zu alte Bewerbungen löschen, IP-Hashes nach 2 Tagen leeren. Gibt die Zahl gelöschter Bewerbungen zurück. */
function apply_purge(): int
{
    $days = max(7, min(730, (int) apply_config()['retention_days']));
    $n = q('DELETE FROM applications WHERE created_at < (NOW() - INTERVAL ' . $days . ' DAY)')->rowCount();
    q('UPDATE applications SET ip_hash = NULL WHERE ip_hash IS NOT NULL AND created_at < (NOW() - INTERVAL 2 DAY)');
    return $n;
}

/**
 * Bewerbung prüfen und speichern.
 * @return array{0:array<string,string>,1:?string}  [Fehler je Feld, Rückzieh-Token bei Erfolg]
 */
function apply_submit(array $in): array
{
    $cfg = apply_config();
    $errors = [];

    $name = trim((string) ($in['game_name'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 50 || preg_match('/[\x00-\x1F\x7F<>]/u', $name)) {
        $errors['game_name'] = 'Bitte deinen Namen im Spiel angeben (2 bis 50 Zeichen).';
    }

    $email = $cfg['contact_email'] ? trim((string) ($in['email'] ?? '')) : '';
    if ($email !== '' && (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        $errors['email'] = 'Die E-Mail-Adresse sieht nicht richtig aus.';
    }
    $discord = $cfg['contact_discord'] ? trim((string) ($in['discord'] ?? '')) : '';
    $discord = ltrim($discord, '@');
    if ($discord !== '' && !preg_match('/^[\p{L}\p{N}._-]{2,32}(#\d{4})?$/u', $discord)) {
        $errors['discord'] = 'Der Discord-Name sieht nicht richtig aus (z. B. hofname oder hof.name).';
    }
    if ($email === '' && $discord === '' && !isset($errors['email'], $errors['discord'])) {
        $errors['contact'] = match (true) {
            $cfg['contact_email'] && $cfg['contact_discord'] => 'Bitte gib eine E-Mail-Adresse oder deinen Discord-Namen an, damit wir uns melden können.',
            $cfg['contact_discord'] => 'Bitte gib deinen Discord-Namen an, damit wir uns melden können.',
            default => 'Bitte gib deine E-Mail-Adresse an, damit wir uns melden können.',
        };
    }

    if ((int) $cfg['min_age'] > 0 && empty($in['age_ok'])) {
        $errors['age_ok'] = 'Bitte bestätige das Mindestalter.';
    }
    if (empty($in['consent'])) {
        $errors['consent'] = 'Ohne deine Einwilligung können wir die Bewerbung nicht speichern.';
    }

    $answers = [];
    foreach ($cfg['questions'] as $i => $qq) {
        $a = trim(str_replace("\r\n", "\n", (string) ($in['q'][$i] ?? '')));
        $max = $qq['type'] === 'long' ? 2000 : 200;
        if ($qq['type'] === 'select' && $a !== '' && !in_array($a, $qq['options'], true)) {
            $a = '';
        }
        if ($a === '' && $qq['required']) {
            $errors['q' . $i] = 'Bitte beantworten.';
        } elseif (mb_strlen($a) > $max) {
            $errors['q' . $i] = 'Bitte kürzer fassen (höchstens ' . $max . ' Zeichen).';
        }
        $answers[] = ['q' => $qq['label'], 'a' => $a];
    }

    if ($errors) {
        return [$errors, null];
    }

    $ip = apply_ip_hash();
    $perIp = (int) q('SELECT COUNT(*) FROM applications WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 DAY)', [$ip])->fetchColumn();
    $total = (int) q('SELECT COUNT(*) FROM applications WHERE created_at > (NOW() - INTERVAL 1 DAY)')->fetchColumn();
    if ($perIp >= APPLY_PER_IP_24H || $total >= APPLY_TOTAL_24H) {
        return [['form' => 'Gerade kommen zu viele Bewerbungen an. Bitte versuch es morgen noch einmal.'], null];
    }

    $token = bin2hex(random_bytes(24));
    q('INSERT INTO applications (created_at, game_name, email, discord, age_confirmed, min_age, answers, consent_at, ip_hash, withdraw_hash, status)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        now(), $name, $email !== '' ? $email : null, $discord !== '' ? $discord : null,
        (int) $cfg['min_age'] > 0 ? 1 : 0, (int) $cfg['min_age'],
        json_encode($answers, JSON_UNESCAPED_UNICODE), now(), $ip, hash('sha256', $token), 'new',
    ]);

    if ($cfg['notify_mail']) {
        try {
            apply_notify($name);   // Mail ist nur Zugabe: Die Bewerbung ist gespeichert, egal ob sie rausgeht
        } catch (Throwable $e) {
            error_log('MartensFarm: Bewerbungs-Mail: ' . $e->getMessage());
        }
    }
    return [[], $token];
}

/** Kurze Mail an alle, die Bewerbungen sehen dürfen. Ohne Kontaktdaten des Bewerbers – die stehen nur in der App. */
function apply_notify(string $gameName): void
{
    $appName = (string) config('app.name', 'MartensFarm');
    $link = url('admin/bewerbungen');
    foreach (apply_reviewers() as $r) {
        $text = "Moin {$r['nickname']},\n\nauf der Bewerbungsseite von {$appName} ist eine neue Bewerbung eingegangen"
            . " (Name im Spiel: {$gameName}).\n\nAnsehen: {$link}\n\nViele Grüße vom Hof";
        send_mail((string) $r['email'], 'Neue Bewerbung für ' . $appName, $text);
    }
}
