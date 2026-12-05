<?php
/** @var array $user @var ?array $sg @var array $counts @var array $modFiles @var int $modCount @var array $players @var array $backups @var ?array $block @var array $backupInfo @var int $uploadLimit */
$modBytes = array_sum($modFiles);
?>
<header class="page-head">
    <div>
        <h1>Spiel sichern &amp; neu einrichten</h1>
        <p class="muted">Für den Map-Wechsel: erst sichern, dann ein neues Spiel einrichten.
            <?= $sg ? 'Aktuelles Spiel: <strong>' . e($sg['map_title'] ?: $sg['map_id']) . '</strong> / ' . e($sg['savegame_name']) : 'Noch kein Savegame erkannt.' ?></p>
    </div>
</header>

<?php if ($block): ?>
    <div class="alert alert-warning">
        <strong>Warte auf das neue Spiel.</strong> Der Import liest das alte Spiel (<?= e($block['map_id']) ?> / <?= e($block['savegame_name']) ?>) nicht wieder ein.
        Sobald auf dem Server eine andere Map oder ein anderes Savegame läuft, geht es automatisch los.
        <form method="post" action="<?= e(url('admin/spiel')) ?>" class="inline">
            <?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit" name="do" value="unblock">Trotzdem wieder einlesen</button>
        </form>
        <span class="small muted">(z. B. wenn das neue Spiel zufällig dieselbe Map und denselben Savegame-Namen hat)</span>
    </div>
<?php endif; ?>

<div class="grid-2">
    <section class="card">
        <h2>1. Spiel sichern</h2>
        <p>Legt eine ZIP auf dem Webserver an (<code>var/backups/</code>), die du hier herunterladen kannst:</p>
        <ul class="small">
            <li><strong>datenbank.sql</strong>: alle Tabellen (Nutzer, Rollen, Einstellungen, Finanzen, Aufgaben, Fahrzeuge …), einspielbar mit <code>mariadb</code></li>
            <li><strong>modliste.csv / .txt</strong>: <?= (int) $modCount ?> Mods des Gameservers</li>
            <li><strong>vermoegen/</strong>: Vermögensliste je Hof</li>
            <li><strong>dateien/</strong>: Kartenbild, Bilder der Bewerbungsseite, auf Wunsch die Mod-ZIPs</li>
        </ul>
        <form method="post" action="<?= e(url('admin/spiel')) ?>">
            <?= csrf_field() ?>
            <label class="check-label"><input class="check" type="checkbox" name="with_mods" value="1"> Mod-ZIPs mitsichern (<?= count($modFiles) ?> Dateien, <?= e(fmt_bytes($modBytes)) ?>)</label>
            <p class="btn-row">
                <button class="btn btn-primary" type="submit" name="do" value="backup">Jetzt sichern</button>
                <a class="btn btn-ghost" href="<?= e(url('admin/spiel/modliste?format=csv')) ?>">Modliste CSV</a>
                <a class="btn btn-ghost" href="<?= e(url('admin/spiel/modliste?format=txt')) ?>">Modliste Text</a>
            </p>
        </form>
        <p class="small muted">Vertraulich: Die Sicherung enthält Mailadressen und den Gameserver-Zugang. <code>config/config.php</code> ist nicht dabei.</p>
    </section>

    <section class="card">
        <h2>Sicherungen</h2>
        <?php if (!$backups): ?>
            <p class="muted">Noch keine Sicherung.</p>
        <?php else: ?>
            <table class="table compact">
                <thead><tr><th>Datei</th><th class="num">Größe</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($backups as $b): ?>
                    <tr>
                        <?php $bi = $backupInfo[$b['name']] ?? []; ?>
                        <td><a href="<?= e(url('admin/spiel/datei?f=' . rawurlencode($b['name']))) ?>"><?= e($b['name']) ?></a><br>
                            <span class="small muted"><?= e(date('d.m.Y H:i', $b['time'])) ?><?= !empty($bi['game']) ? ' · ' . e($bi['game']) : '' ?><?= !empty($bi['app']) ? ' · App ' . e($bi['app']) : '' ?></span>
                            <?php if (!empty($bi['error'])): ?><br><span class="small bad"><?= e($bi['error']) ?></span><?php endif; ?></td>
                        <td class="num"><?= e(fmt_bytes($b['size'])) ?></td>
                        <td>
                            <form method="post" action="<?= e(url('admin/spiel')) ?>" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="f" value="<?= e($b['name']) ?>">
                                <button class="btn btn-ghost btn-sm" type="submit" name="do" value="delete">Löschen</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <h2>2. Neues Spiel einrichten</h2>
    <p>Löscht alle Daten des laufenden Spiels:
        <?= e(implode(', ', array_map(fn($k, $v) => $v . ' ' . $k, array_keys($counts), $counts))) ?>,
        dazu Geldverlauf, Vorschläge, Monatsabschlüsse, Preise, Farmlands, Savegames und den Spielkalender.
        <strong>Vorher legt die App automatisch eine Sicherung an.</strong></p>
    <p class="small muted">Bleiben immer: Rollen &amp; Rechte, Buchungssätze, Einstellungen (Höfe, Schwellen, Gameserver-Zugang), die Bewerbungsseite und die Hofnamen, die du selbst vergeben hast.
        Lager, Ställe und Fahrzeuge der neuen Map legt der Import beim ersten Save automatisch neu an (die Export-Mod muss dafür auch im neuen Savegame aktiv sein).</p>

    <form method="post" action="<?= e(url('admin/spiel')) ?>">
        <?= csrf_field() ?>
        <fieldset class="game-reset">
            <legend>Mitspieler (<?= count($players) - 1 ?> außer dir)</legend>
            <?php foreach (RESET_PLAYERS as $key => $label): ?>
                <label class="choice"><input type="radio" name="players" value="<?= e($key) ?>"<?= $key === 'keep' ? ' checked' : '' ?>> <?= e($label) ?></label>
            <?php endforeach; ?>
            <label class="check-label"><input class="check" type="checkbox" name="keep_farms" value="1" checked> Hofzuordnung der Mitspieler behalten</label>
            <details class="small">
                <summary>Wer ist dabei?</summary>
                <ul class="plain">
                    <?php foreach ($players as $p): ?>
                        <li><?= e($p['nickname']) ?> · <?= e(role_name($p['role'])) ?><?= $p['farm'] ? ' · ' . e($p['farm']) : '' ?><?= (int) $p['is_active'] !== 1 ? ' <span class="badge">gesperrt</span>' : '' ?><?= (int) $p['id'] === (int) $user['id'] ? ' <span class="badge ok">du</span>' : '' ?></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        </fieldset>
        <fieldset class="game-reset">
            <legend>Was sonst bleibt</legend>
            <label class="check-label"><input class="check" type="checkbox" name="keep_mods" value="1" checked> Downloadverwaltung mit Mod-Dateien behalten (<?= count($modFiles) ?> Dateien). Ohne Haken kommen die ZIPs vorher mit in die Sicherung und werden dann gelöscht.</label>
            <label class="check-label"><input class="check" type="checkbox" name="keep_board" value="1" checked> Nachrichtenboard behalten</label>
            <label class="check-label"><input class="check" type="checkbox" name="wait_new" value="1" checked> Altes Spiel nicht wieder einlesen (der Cron wartet, bis auf dem Server die neue Map läuft)</label>
        </fieldset>
        <p>
            <label for="confirm">Zum Bestätigen <strong>NEUES SPIEL</strong> eintippen</label>
            <input id="confirm" name="confirm" type="text" autocomplete="off" required pattern="NEUES SPIEL">
        </p>
        <p><button class="btn btn-danger" type="submit" name="do" value="reset">Sichern und neues Spiel einrichten</button></p>
    </form>
</section>

<section class="card">
    <h2>3. Sicherung wiederherstellen</h2>
    <p>Spielt eine Sicherung zurück: <strong>Die komplette Datenbank wird durch die aus der Sicherung ersetzt</strong> (Nutzer, Rollen, Einstellungen, Spieldaten),
        dazu die Bilder der Bewerbungsseite und auf Wunsch die Mod-ZIPs. Ältere Sicherungen werden danach automatisch auf den aktuellen App-Stand gebracht.
        <strong>Vorher legt die App automatisch eine Sicherung des jetzigen Stands an</strong>, damit lässt sich das auch wieder rückgängig machen.</p>
    <p class="small muted">Gibt es dich in der Sicherung nicht als aktiven Nutzer, bist du danach abgemeldet. Läuft auf dem Server inzwischen ein anderes Spiel,
        legt der Import es beim nächsten Abruf als eigenes Savegame an, das zurückgespielte bleibt daneben erhalten.</p>

    <?php $usable = array_filter($backups, fn($b) => empty($backupInfo[$b['name']]['error'])); ?>
    <?php if ($usable): ?>
        <form method="post" action="<?= e(url('admin/spiel')) ?>">
            <?= csrf_field() ?>
            <p>
                <label for="restore-f">Sicherung</label>
                <select id="restore-f" name="f" required>
                    <?php foreach ($usable as $b): $bi = $backupInfo[$b['name']]; ?>
                        <option value="<?= e($b['name']) ?>"><?= e(date('d.m.Y H:i', $b['time'])) ?> · <?= e($bi['game'] ?? '?') ?> · <?= e(fmt_bytes($b['size'])) ?><?= $bi['mods'] ? ' · ' . (int) $bi['mods'] . ' Mods' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <label class="check-label"><input class="check" type="checkbox" name="with_mods" value="1"> Mod-ZIPs aus der Sicherung übernehmen (falls enthalten; ersetzt gleichnamige Dateien in der Downloadverwaltung)</label>
            <p>
                <label for="restore-confirm">Zum Bestätigen <strong>WIEDERHERSTELLEN</strong> eintippen</label>
                <input id="restore-confirm" name="confirm" type="text" autocomplete="off" required pattern="WIEDERHERSTELLEN">
            </p>
            <p><button class="btn btn-danger" type="submit" name="do" value="restore">Sichern und wiederherstellen</button></p>
        </form>
    <?php else: ?>
        <p class="muted">Noch keine Sicherung zum Wiederherstellen da. Lade unten eine hoch oder lege oben eine an.</p>
    <?php endif; ?>

    <h3>Sicherung hochladen</h3>
    <form method="post" action="<?= e(url('admin/spiel')) ?>" enctype="multipart/form-data" class="btn-row">
        <?= csrf_field() ?>
        <input type="file" name="backup" accept=".zip,application/zip" required>
        <button class="btn btn-ghost" type="submit" name="do" value="upload">Hochladen</button>
    </form>
    <p class="small muted">Nur ZIPs, die diese App gebaut hat (bis <?= e(fmt_bytes($uploadLimit)) ?>). Größere Sicherungen per FTP nach <code>var/backups/</code> legen,
        Dateiname beginnt mit <code>martensfarm-sicherung-</code>. Notfall ohne Weboberfläche: <code>keyhelp-php85 bin/restore-backup.php DATEI.zip</code>.</p>
</section>
