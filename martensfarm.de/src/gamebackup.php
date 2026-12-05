<?php
declare(strict_types=1);

/**
 * Map-Wechsel (ab 1.2): Spiel sichern und neues Spiel einrichten.
 *
 * Sicherung = ZIP in var/backups/ mit
 *   - datenbank.sql   kompletter Dump aller Tabellen (DROP/CREATE/INSERT), einspielbar mit  mariadb DB < datenbank.sql
 *   - modliste.csv/.txt  Mods des Gameservers (Stand: letzter Abruf des Stats-Feeds)
 *   - vermoegen/      Vermögensliste je aktivem Hof (CSV und Text)
 *   - dateien/        Kartenbild, Bilder der Bewerbungsseite und auf Wunsch die Mod-ZIPs aus der Downloadverwaltung
 *   - LIESMICH.txt    was drin ist und wie man es zurückspielt
 * config/config.php gehört nicht dazu (DB-Passwort), die liegt ja ohnehin auf dem Webserver.
 *
 * Neues Spiel = Spieldaten löschen (Fahrzeuge, Ställe, Lager, Finanzen, Aufgaben, Lohnaufträge, Savegames …),
 * vorher immer automatisch eine Sicherung. Mitspieler mit Rollen bleiben auf Wunsch.
 */

/** Tabellen, die zum laufenden Spiel gehören und beim neuen Spiel geleert werden (Reihenfolge wegen Fremdschlüsseln) */
const GAME_TABLES = [
    'task_events', 'tasks', 'contracts',
    'booking_deletions', 'finance_month_closes', 'booking_suggestions', 'bookings', 'game_finances', 'farm_money_history', 'farms_archive',
    'vehicle_values', 'farmland_values', 'placeable_values', 'fill_prices',
    'vehicles', 'husbandries', 'storages', 'farmlands', 'prices',
    'snapshot_players', 'server_snapshots', 'savegames',
];

/** Einstellungen, die am Spielstand hängen und beim neuen Spiel gelöscht werden */
const GAME_SETTINGS = [
    'current_savegame_id', 'savegame_name', 'days_per_period', 'current_period', 'current_day_in_period', 'current_day',
    'last_day_time', 'current_game_day', 'mf_written_at', 'mf_imported_at', 'mf_info', 'map_size_m', 'pens_no_health',
    'last_import_at', 'last_import_ok',
];

/** Tabellen, deren Inhalt nicht in die Sicherung gehört (kurzlebig, Anmelde-Token) */
const BACKUP_SKIP_DATA = ['login_tokens', 'login_requests'];

function backups_dir(): string
{
    $dir = APP_ROOT . '/var/backups';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Ablage für Sicherungen (var/backups/) lässt sich nicht anlegen.');
    }
    return $dir;
}

function game_backup_name_ok(string $name): bool
{
    return preg_match('/^martensfarm-sicherung-[A-Za-z0-9_\-]+\.zip$/', $name) === 1;
}

/** Pfad einer vorhandenen Sicherung oder null (nur Dateinamen aus var/backups/, keine Pfade) */
function game_backup_path(string $name): ?string
{
    if (!game_backup_name_ok($name)) {
        return null;
    }
    $file = backups_dir() . '/' . $name;
    return is_file($file) ? $file : null;
}

/** Vorhandene Sicherungen, neueste zuerst: [['name', 'size', 'time']] */
function game_backups(): array
{
    $out = [];
    foreach (glob(backups_dir() . '/martensfarm-sicherung-*.zip') ?: [] as $f) {
        $out[] = ['name' => basename($f), 'size' => (int) filesize($f), 'time' => (int) filemtime($f)];
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

function game_backup_delete(string $name): bool
{
    $file = game_backup_path($name);
    return $file !== null && @unlink($file);
}

function game_send_file(string $file, string $type): never
{
    @set_time_limit(0);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $type);
    header('Content-Disposition: attachment; filename="' . basename($file) . '"');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, no-store');
    readfile($file);
    exit;
}

function fmt_bytes(int $bytes): string
{
    return match (true) {
        $bytes >= 1073741824 => fmt_num($bytes / 1073741824, 1) . ' GB',
        $bytes >= 1048576    => fmt_num($bytes / 1048576, 1) . ' MB',
        $bytes >= 1024       => fmt_num($bytes / 1024) . ' KB',
        default              => $bytes . ' B',
    };
}

/** Mod-ZIPs der Downloadverwaltung: [Pfad => Größe] */
function game_mod_files(): array
{
    $out = [];
    try {
        foreach (glob(mods_dir() . '/*.zip') ?: [] as $f) {
            $out[$f] = (int) filesize($f);
        }
    } catch (Throwable) {
        // keine Ablage, keine Dateien
    }
    return $out;
}

// ---------------------------------------------------------------------------------------------
// Modliste
// ---------------------------------------------------------------------------------------------

/** Mods, die der Gameserver laut letztem Stats-Feed hat, plus Infos aus der Downloadverwaltung */
function modlist_rows(): array
{
    $rows = q('SELECT * FROM server_mods WHERE on_server = 1 ORDER BY mod_name')->fetchAll();
    foreach ($rows as &$m) {
        $state = mod_file_state($m);
        $m['source'] = $state === 'missing' ? 'ModHub / Server' : ((int) $m['is_private'] === 1 ? 'privat (Datei in der App)' : 'Datei in der App');
    }
    return $rows;
}

function modlist_csv(): string
{
    $fh = fopen('php://temp', 'w+');
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, ['Mod', 'Titel', 'Version', 'Autor', 'Hash', 'Quelle', 'Version Datei', 'SHA-256 Datei', 'zuerst gesehen', 'zuletzt gesehen'], ';', '"', '');
    foreach (modlist_rows() as $m) {
        fputcsv($fh, [$m['mod_name'], $m['title'], $m['version'], $m['author'], $m['hash'], $m['source'], $m['file_version'], $m['file_sha256'],
            $m['first_seen_at'], $m['last_seen_at']], ';', '"', '');
    }
    rewind($fh);
    $csv = (string) stream_get_contents($fh);
    fclose($fh);
    return $csv;
}

function modlist_txt(): string
{
    $rows = modlist_rows();
    $last = q('SELECT fetched_at, server_name, map_name, game_version FROM server_snapshots WHERE ok = 1 ORDER BY fetched_at DESC LIMIT 1')->fetch();
    $out = "Modliste Gameserver\n" . str_repeat('=', 70) . "\n";
    $out .= 'Erstellt: ' . date('d.m.Y H:i') . ($last ? ', Stand Stats-Feed ' . fmt_datetime($last['fetched_at']) : '') . "\n";
    if ($last) {
        $out .= 'Server: ' . $last['server_name'] . ' · Map: ' . $last['map_name'] . ' · LS25 ' . $last['game_version'] . "\n";
    }
    $out .= count($rows) . " Mods\n\n";
    foreach ($rows as $m) {
        $out .= mb_str_pad($m['mod_name'], 40) . ' ' . str_pad((string) $m['version'], 12) . ' ' . ($m['title'] ?: '') . "\n";
        $out .= str_repeat(' ', 41) . 'Autor: ' . ($m['author'] ?: '–') . ' · ' . $m['source'] . "\n";
    }
    return $out;
}

// ---------------------------------------------------------------------------------------------
// Datenbank-Dump
// ---------------------------------------------------------------------------------------------

/** Kompletten Dump in eine Datei schreiben. Gibt [Tabellen, Zeilen] zurück. */
function game_db_dump(string $file): array
{
    $fh = fopen($file, 'w');
    if (!$fh) {
        throw new RuntimeException('Dump-Datei lässt sich nicht anlegen.');
    }
    $pdo = db();
    fwrite($fh, "-- MartensFarm Sicherung, App " . APP_VERSION . " (Build " . APP_BUILD . "), " . date('Y-m-d H:i:s') . "\n");
    fwrite($fh, "-- Einspielen in eine LEERE oder zu ersetzende Datenbank:  mariadb -u BENUTZER -p DATENBANK < datenbank.sql\n\n");
    fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n\n");
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    $rowsTotal = 0;
    foreach ($tables as [$table]) {
        $t = '`' . str_replace('`', '``', (string) $table) . '`';
        $create = $pdo->query("SHOW CREATE TABLE {$t}")->fetch(PDO::FETCH_NUM)[1];
        fwrite($fh, "DROP TABLE IF EXISTS {$t};\n{$create};\n");
        if (in_array($table, BACKUP_SKIP_DATA, true)) {
            fwrite($fh, "\n");
            continue;
        }
        $stmt = $pdo->query("SELECT * FROM {$t}");
        $batch = [];
        $cols = null;
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cols ??= '(' . implode(', ', array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row))) . ')';
            $batch[] = '(' . implode(', ', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
            $rowsTotal++;
            if (count($batch) >= 200) {
                fwrite($fh, "INSERT INTO {$t} {$cols} VALUES\n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }
        if ($batch) {
            fwrite($fh, "INSERT INTO {$t} {$cols} VALUES\n" . implode(",\n", $batch) . ";\n");
        }
        fwrite($fh, "\n");
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n");
    fclose($fh);
    return [count($tables), $rowsTotal];
}

// ---------------------------------------------------------------------------------------------
// Sicherung
// ---------------------------------------------------------------------------------------------

/** Kurzname des laufenden Spiels für Dateinamen */
function game_slug(): string
{
    $sg = ($id = current_savegame_id()) !== null ? q('SELECT map_title, map_id FROM savegames WHERE id = ?', [$id])->fetch() : null;
    $name = $sg ? ($sg['map_title'] ?: $sg['map_id']) : 'ohne-savegame';
    $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: 'spiel')), '-'));
    return mb_substr($slug !== '' ? $slug : 'spiel', 0, 40);
}

/**
 * Sicherung anlegen. $withMods = Mod-ZIPs aus der Downloadverwaltung mit hinein (kann groß werden).
 * Gibt [Dateiname, Zusammenfassung] zurück.
 */
function game_backup_create(array $user, bool $withMods, string $reason = ''): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('PHP-Erweiterung zip fehlt auf dem Webserver.');
    }
    @set_time_limit(0);
    $dir = backups_dir();
    $name = 'martensfarm-sicherung-' . date('Y-m-d_His') . '-' . game_slug() . '.zip';
    $file = $dir . '/' . $name;
    $tmpSql = $dir . '/.dump-' . bin2hex(random_bytes(6)) . '.sql';

    try {
        [$tables, $rows] = game_db_dump($tmpSql);
        $zip = new ZipArchive();
        if ($zip->open($file . '.part', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP lässt sich nicht anlegen.');
        }
        $zip->addFile($tmpSql, 'datenbank.sql');
        $zip->addFromString('modliste.csv', modlist_csv());
        $zip->addFromString('modliste.txt', modlist_txt());

        $farms = 0;
        foreach (array_keys(active_farms()) as $farmId) {
            $a = farm_assets((int) $farmId);
            $base = 'vermoegen/hof-' . (int) $farmId;
            $zip->addFromString($base . '.csv', farm_assets_csv($a));
            $zip->addFromString($base . '.txt', farm_assets_txt($a));
            $farms++;
        }

        $files = [];
        try {
            if (($map = gs_map_file()) !== null) {
                $zip->addFile($map, 'dateien/karte.jpg');
                $files[] = 'dateien/karte.jpg';
            }
        } catch (Throwable) {
            // ohne Karte weiter
        }
        foreach (glob(APP_ROOT . '/var/bewerbung/*') ?: [] as $img) {
            if (is_file($img)) {
                $zip->addFile($img, 'dateien/bewerbung/' . basename($img));
                $files[] = 'dateien/bewerbung/' . basename($img);
            }
        }
        $modBytes = 0;
        $modCount = 0;
        if ($withMods) {
            foreach (game_mod_files() as $path => $size) {
                $entry = 'dateien/mods/' . basename($path);
                $zip->addFile($path, $entry);
                $zip->setCompressionName($entry, ZipArchive::CM_STORE);   // ZIPs sind schon gepackt
                $modBytes += $size;
                $modCount++;
            }
        }

        $sg = ($id = current_savegame_id()) !== null ? q('SELECT * FROM savegames WHERE id = ?', [$id])->fetch() : null;
        $info = "MartensFarm – Sicherung des Spiels\n" . str_repeat('=', 70) . "\n"
            . 'Erstellt:  ' . date('d.m.Y H:i:s') . ' von ' . $user['nickname'] . ($reason !== '' ? ' (' . $reason . ')' : '') . "\n"
            . 'App:       ' . APP_VERSION . ' (Build ' . APP_BUILD . ")\n"
            . ($sg ? 'Spiel:     ' . ($sg['map_title'] ?: $sg['map_id']) . ' / ' . $sg['savegame_name'] . ' (Map-ID ' . $sg['map_id'] . ")\n" : "Spiel:     (noch kein Savegame erkannt)\n")
            . (current_game_day() !== null ? 'Spieltag:  ' . current_game_day() . "\n" : '')
            . "\nInhalt\n" . str_repeat('-', 70) . "\n"
            . "datenbank.sql        kompletter Datenbank-Dump ({$tables} Tabellen, {$rows} Zeilen; ohne Anmelde-Token)\n"
            . "modliste.csv/.txt    Mods auf dem Gameserver (Stand letzter Abruf)\n"
            . "vermoegen/           Vermögensliste je Hof ({$farms} Höfe), CSV und Text\n"
            . 'dateien/             Kartenbild, Bilder der Bewerbungsseite' . ($withMods ? ", {$modCount} Mod-ZIPs (" . fmt_bytes($modBytes) . ')' : ' (ohne Mod-ZIPs)') . "\n"
            . "\nVERTRAULICH: Der Dump enthält Mailadressen der Mitspieler und unter settings die Gameserver-Adresse\n"
            . "und den Feed-Code. Nicht weitergeben und nicht ins Repo legen.\n"
            . "\nZurückspielen\n" . str_repeat('-', 70) . "\n"
            . "1. Gleichen App-Stand hochladen (oder neuer, dann danach bin/update-db.php).\n"
            . "2. mariadb -u BENUTZER -p DATENBANK < datenbank.sql   (ersetzt ALLE Tabellen)\n"
            . "3. Mod-ZIPs nach var/mods/, Bilder nach var/bewerbung/ kopieren. Das Kartenbild lädt die App selbst neu.\n"
            . "4. config/config.php ist nicht in der Sicherung, die bleibt auf dem Webserver.\n";
        $zip->addFromString('LIESMICH.txt', $info);
        if (!$zip->close()) {
            throw new RuntimeException('ZIP ließ sich nicht schreiben (Platz auf dem Webserver?).');
        }
        if (!rename($file . '.part', $file)) {
            throw new RuntimeException('ZIP ließ sich nicht umbenennen.');
        }
    } finally {
        @unlink($tmpSql);
        if (is_file($file . '.part')) {
            @unlink($file . '.part');
        }
    }
    $summary = "{$tables} Tabellen, {$rows} Zeilen, " . count($files) . ' Dateien' . ($withMods ? ", {$modCount} Mod-ZIPs" : '') . ', ' . fmt_bytes((int) filesize($file));
    return [$name, $summary];
}

// ---------------------------------------------------------------------------------------------
// Neues Spiel
// ---------------------------------------------------------------------------------------------

/** Wie es mit den Mitspielern weitergeht */
const RESET_PLAYERS = [
    'keep'       => 'Mitspieler mit ihren Rollen übernehmen',
    'reset_role' => 'Mitspieler übernehmen, Rollen auf „Spieler“ zurücksetzen',
    'none'       => 'Mitspieler nicht übernehmen (nur du bleibst)',
];

/** Altes Spiel, das der Import nach dem Zurücksetzen nicht wieder einlesen soll: ['map_id', 'savegame_name'] oder null */
function game_reset_block(): ?array
{
    $raw = setting_get('game_reset_block');
    $b = $raw ? json_decode($raw, true) : null;
    return is_array($b) && isset($b['map_id'], $b['savegame_name']) ? $b : null;
}

function game_reset_block_matches(string $mapId, string $savegameName): bool
{
    $b = game_reset_block();
    return $b !== null && $b['map_id'] === $mapId && $b['savegame_name'] === $savegameName;
}

/**
 * Spieldaten löschen. $opts: players (keep|reset_role|none), keep_farms (Hofzuordnung), keep_mods, keep_board, wait_new.
 * Vorher legt die Seite immer eine Sicherung an. Gibt eine Liste von Meldungen zurück.
 */
function game_reset(array $user, array $opts): array
{
    $log = [];
    $me = (int) $user['id'];
    $players = array_key_exists($opts['players'] ?? '', RESET_PLAYERS) ? $opts['players'] : 'keep';
    $sgId = current_savegame_id();
    $old = $sgId !== null ? (q('SELECT map_id, savegame_name FROM savegames WHERE id = ?', [$sgId])->fetch() ?: null) : null;

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $n = 0;
        foreach (GAME_TABLES as $t) {
            $n += q("DELETE FROM {$t}")->rowCount();
        }
        $log[] = "Spieldaten gelöscht ({$n} Zeilen).";

        // Höfe bleiben als Zeilen (Nutzer hängen dran), aber ohne Geld. Vom Admin vergebene Namen bleiben.
        q("UPDATE farms SET money = NULL, loan = NULL, updated_at = NULL, color = NULL, name = IF(name_locked = 1, name, CONCAT('Hof ', farm_id))");

        if ($players === 'none') {
            $n = q('DELETE FROM users WHERE id <> ?', [$me])->rowCount();
            q('DELETE FROM board_reads WHERE user_id <> ?', [$me]);
            q('DELETE FROM board_dismissals WHERE user_id <> ?', [$me]);
            $log[] = "{$n} Mitspieler entfernt.";
        } elseif ($players === 'reset_role') {
            $n = q("UPDATE users SET role = 'mitarbeiter' WHERE id <> ? AND role <> 'mitarbeiter'", [$me])->rowCount();
            $log[] = "Mitspieler übernommen, {$n} Rollen auf „Spieler“ gesetzt.";
        } else {
            $log[] = 'Mitspieler mit Rollen übernommen.';
        }
        if (empty($opts['keep_farms'])) {
            q('UPDATE users SET farm_id = NULL WHERE id <> ?', [$me]);
            $log[] = 'Hofzuordnung der Mitspieler aufgehoben.';
        }

        if (empty($opts['keep_board'])) {
            $n = q('DELETE FROM board_posts')->rowCount();
            q('DELETE FROM board_reads');
            $log[] = "Nachrichtenboard geleert ({$n} Beiträge).";
        }
        if (empty($opts['keep_mods'])) {
            q('DELETE FROM mod_downloads');
            $n = q('DELETE FROM server_mods')->rowCount();
            $log[] = "Downloadverwaltung geleert ({$n} Mods).";
        }

        foreach (GAME_SETTINGS as $s) {
            q('DELETE FROM settings WHERE name = ?', [$s]);
        }
        if (!empty($opts['wait_new']) && $old) {
            setting_set('game_reset_block', json_encode(['map_id' => $old['map_id'], 'savegame_name' => $old['savegame_name'], 'since' => now()]));
            $log[] = 'Das alte Spiel (' . $old['map_id'] . ' / ' . $old['savegame_name'] . ') wird nicht wieder eingelesen.';
        } else {
            q("DELETE FROM settings WHERE name = 'game_reset_block'");
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    // Dateien erst nach dem Commit anfassen
    foreach (glob(APP_ROOT . '/var/cache/map-*.jpg') ?: [] as $f) {
        @unlink($f);
    }
    if (empty($opts['keep_mods'])) {
        $n = 0;
        foreach (array_keys(game_mod_files()) as $f) {
            $n += @unlink($f) ? 1 : 0;
        }
        $log[] = "{$n} Mod-Dateien gelöscht.";
    }
    return $log;
}
