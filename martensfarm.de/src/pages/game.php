<?php
declare(strict_types=1);
/** @var array $user */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string) ($_POST['do'] ?? '');
    try {
        switch ($do) {
            case 'backup':
                [$name, $summary] = game_backup_create($user, !empty($_POST['with_mods']));
                flash('success', "Sicherung {$name} angelegt ({$summary}). Unten herunterladen.");
                break;

            case 'delete':
                if (game_backup_delete((string) ($_POST['f'] ?? ''))) {
                    flash('success', 'Sicherung gelöscht.');
                } else {
                    flash('error', 'Die Sicherung gibt es nicht (mehr).');
                }
                break;

            case 'upload':
                $name = game_backup_store_upload($_FILES['backup'] ?? []);
                flash('success', "Sicherung {$name} hochgeladen. Wiederherstellen unten unter „3. Sicherung wiederherstellen“.");
                break;

            case 'restore':
                $file = game_backup_path((string) ($_POST['f'] ?? ''));
                if ($file === null) {
                    flash('error', 'Bitte eine vorhandene Sicherung auswählen.');
                    break;
                }
                if (trim((string) ($_POST['confirm'] ?? '')) !== 'WIEDERHERSTELLEN') {
                    flash('error', 'Zum Bestätigen bitte genau WIEDERHERSTELLEN eintippen. Es wurde nichts geändert.');
                    break;
                }
                $log = game_backup_restore($file, $user, ['with_mods' => !empty($_POST['with_mods']), 'backup_before' => true]);
                // Die Nutzertabelle ist jetzt die aus der Sicherung: gibt es uns dort nicht (mehr), ist die Anmeldung weg
                flash('success', 'Sicherung ' . basename($file) . ' wiederhergestellt. ' . implode(' ', $log));
                break;

            case 'unblock':
                setting_set('game_reset_block', null);
                flash('success', 'Der Import liest ab dem nächsten Abruf wieder alles ein, was der Server liefert.');
                break;

            case 'reset':
                if (trim((string) ($_POST['confirm'] ?? '')) !== 'NEUES SPIEL') {
                    flash('error', 'Zum Bestätigen bitte genau NEUES SPIEL eintippen. Es wurde nichts geändert.');
                    break;
                }
                // Immer zuerst sichern (ohne Mod-ZIPs, die bleiben auf Wunsch ohnehin liegen)
                $withMods = empty($_POST['keep_mods']);
                [$name, $summary] = game_backup_create($user, $withMods, 'automatisch vor „Neues Spiel“');
                $log = game_reset($user, [
                    'players'    => (string) ($_POST['players'] ?? 'keep'),
                    'keep_farms' => !empty($_POST['keep_farms']),
                    'keep_mods'  => !empty($_POST['keep_mods']),
                    'keep_board' => !empty($_POST['keep_board']),
                    'wait_new'   => !empty($_POST['wait_new']),
                ]);
                flash('success', "Neues Spiel eingerichtet. Sicherung vorher: {$name} ({$summary}). " . implode(' ', $log));
                break;
        }
    } catch (Throwable $e) {
        error_log('MartensFarm Spiel: ' . $e);
        flash('error', 'Das hat nicht geklappt: ' . $e->getMessage());
    }
    redirect('admin/spiel');
}

$sgId = current_savegame_id();
$sg = $sgId !== null ? (q('SELECT * FROM savegames WHERE id = ?', [$sgId])->fetch() ?: null) : null;
$counts = [];
foreach (['vehicles' => 'Fahrzeuge', 'husbandries' => 'Ställe', 'storages' => 'Lager', 'bookings' => 'Buchungen', 'tasks' => 'Aufgaben', 'contracts' => 'Lohnaufträge'] as $t => $label) {
    $counts[$label] = (int) q("SELECT COUNT(*) FROM {$t}")->fetchColumn();
}
$modFiles = game_mod_files();
$modCount = (int) q('SELECT COUNT(*) FROM server_mods WHERE on_server = 1')->fetchColumn();
$players = q('SELECT u.id, u.nickname, u.role, u.is_active, f.name AS farm FROM users u LEFT JOIN farms f ON f.farm_id = u.farm_id ORDER BY u.is_active DESC, u.nickname')->fetchAll();

$backupInfo = [];
foreach (game_backups() as $b) {
    try {
        $backupInfo[$b['name']] = game_backup_inspect(backups_dir() . '/' . $b['name']);
    } catch (Throwable $e) {
        $backupInfo[$b['name']] = ['error' => $e->getMessage()];
    }
}
$uploadLimit = mods_upload_limit();

render('game', compact('user', 'sg', 'counts', 'modFiles', 'modCount', 'players', 'backupInfo', 'uploadLimit') + [
    'backups' => game_backups(),
    'block'   => game_reset_block(),
    'title'   => 'Spiel sichern & neu',
    'nav'     => 'spiel',
]);
