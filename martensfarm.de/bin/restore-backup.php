<?php
declare(strict_types=1);

/**
 * Sicherung zurückspielen, Notfall-Weg ohne Weboberfläche (nur Kommandozeile):
 *   keyhelp-php85 bin/restore-backup.php var/backups/martensfarm-sicherung-….zip [--mods] [--ohne-sicherung] [--ja]
 *
 *   --mods            Mod-ZIPs aus der Sicherung nach var/mods/ übernehmen
 *   --ohne-sicherung  den jetzigen Stand vorher NICHT sichern (z. B. wenn die Datenbank kaputt ist)
 *   --ja              nicht nachfragen
 *
 * Ersetzt die komplette Datenbank durch die aus der Sicherung und bringt sie danach auf den aktuellen App-Stand.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require dirname(__DIR__) . '/src/bootstrap.php';

$args = array_slice($argv, 1);
$flags = array_filter($args, fn($a) => str_starts_with($a, '--'));
$files = array_values(array_diff($args, $flags));
if (count($files) !== 1) {
    fwrite(STDERR, "Aufruf: keyhelp-php85 bin/restore-backup.php SICHERUNG.zip [--mods] [--ohne-sicherung] [--ja]\n\nVorhandene Sicherungen:\n");
    foreach (game_backups() as $b) {
        fwrite(STDERR, '  var/backups/' . $b['name'] . '  (' . fmt_bytes($b['size']) . ")\n");
    }
    exit(1);
}
$file = $files[0];
if (!is_file($file) && is_file(APP_ROOT . '/var/backups/' . basename($file))) {
    $file = APP_ROOT . '/var/backups/' . basename($file);
}
if (!is_file($file)) {
    fwrite(STDERR, "Datei nicht gefunden: {$file}\n");
    exit(1);
}

try {
    $info = game_backup_inspect($file);
} catch (Throwable $e) {
    fwrite(STDERR, 'Keine gültige Sicherung: ' . $e->getMessage() . "\n");
    exit(1);
}
echo 'Sicherung: ' . basename($file) . "\n";
echo '  erstellt: ' . ($info['created'] ?? '?') . ', App ' . ($info['app'] ?? '?') . "\n";
echo '  Spiel:    ' . ($info['game'] ?? '?') . "\n";
echo '  Inhalt:   Datenbank ' . fmt_bytes($info['sql_bytes']) . ", {$info['images']} Bilder, {$info['mods']} Mod-ZIPs\n\n";

$withMods = in_array('--mods', $flags, true);
$backup = !in_array('--ohne-sicherung', $flags, true);
if (!in_array('--ja', $flags, true)) {
    echo "Die KOMPLETTE Datenbank wird ersetzt" . ($backup ? ' (der jetzige Stand wird vorher gesichert)' : ' (OHNE Sicherung vorher)') . ".\n";
    echo 'Zum Bestätigen WIEDERHERSTELLEN eintippen: ';
    if (trim((string) fgets(STDIN)) !== 'WIEDERHERSTELLEN') {
        echo "Abgebrochen, nichts geändert.\n";
        exit(1);
    }
}

try {
    foreach (game_backup_restore($file, null, ['with_mods' => $withMods, 'backup_before' => $backup]) as $line) {
        echo $line . "\n";
    }
    echo "\nFertig.\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Fehler: ' . $e->getMessage() . "\n");
    exit(1);
}
