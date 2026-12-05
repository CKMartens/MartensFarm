<?php
declare(strict_types=1);

/**
 * Vermögensliste eines Hofs (ab 1.2).
 *
 * Geld und Kredit kommen aus dem Spielstand. Die Werte (Zeitwert der Fahrzeuge, Tiere, Farmlands, Gebäude,
 * Preise der Waren) liefert die Export-Mod ab 0.4. Fehlt ein Wert, steht er als „unbekannt“ in der Liste
 * und zählt nicht ins Gesamtvermögen; die Liste sagt dann dazu, was fehlt.
 */

/** Abschnitte der Liste in fester Reihenfolge: Schlüssel => Überschrift */
const ASSET_SECTIONS = [
    'vehicles'   => 'Fahrzeuge und Geräte',
    'animals'    => 'Tierbestand',
    'storage'    => 'Lagerbestand',
    'farmlands'  => 'Land (Farmlands)',
    'placeables' => 'Gebäude',
];

/** Waren, die nicht ins Vermögen zählen: Wasser hat im Spiel nur einen Einkaufspreis, verkaufen kann man es nicht */
const ASSET_SKIP_FILLS = ['WATER'];

/**
 * Preis je Liter für eine Ware: bester Preis an einer Verkaufsstelle, sonst Wirtschaftspreis, sonst Grundpreis
 * (alles aus der Export-Mod), zuletzt der Preis aus economy.xml im aktuellen Spielmonat (der ist je 1.000 l).
 * Gibt [Preis je Liter, Quelle] zurück, Preis null = unbekannt.
 */
function asset_price_per_liter(string $type, array $modPrices, ?array $economy): array
{
    $p = $modPrices[$type] ?? null;
    if ($p) {
        foreach (['best_per_liter' => 'bester Verkaufspreis', 'per_liter' => 'Marktpreis', 'base_per_liter' => 'Grundpreis'] as $col => $label) {
            if ($p[$col] !== null && (float) $p[$col] > 0) {
                return [(float) $p[$col], $label];
            }
        }
    }
    if ($economy !== null && isset($economy[$type]) && $economy[$type] > 0) {
        return [$economy[$type] / 1000, 'Preis laut economy.xml'];
    }
    return [null, ''];
}

/**
 * Vermögen eines Hofs im aktuellen (oder angegebenen) Savegame.
 * Rückgabe: farm, savegame, money, loan, sections[key => ['title', 'rows', 'total', 'unknown']], total, missing[], notes[]
 * Jede Zeile: ['name', 'detail', 'qty', 'value' (int|null), 'note']
 */
function farm_assets(int $farmId, ?int $sgId = null): array
{
    $sgId ??= current_savegame_id();
    $farm = q('SELECT farm_id, name, money, loan, updated_at FROM farms WHERE farm_id = ?', [$farmId])->fetch() ?: ['farm_id' => $farmId, 'name' => 'Hof ' . $farmId, 'money' => null, 'loan' => null, 'updated_at' => null];
    $sg = $sgId !== null ? (q('SELECT * FROM savegames WHERE id = ?', [$sgId])->fetch() ?: null) : null;
    $sections = [];
    foreach (ASSET_SECTIONS as $key => $title) {
        $sections[$key] = ['title' => $title, 'rows' => [], 'total' => 0, 'unknown' => 0];
    }
    $missing = [];
    // $qty = Menge als Text für die Anzeige, $amount/$unit = dieselbe Menge als Zahl für die CSV
    $add = function (string $section, string $name, string $detail, ?string $qty, ?int $value, string $note = '', ?float $amount = null, string $unit = '') use (&$sections): void {
        $sections[$section]['rows'][] = compact('name', 'detail', 'qty', 'value', 'note', 'amount', 'unit');
        if ($value === null) {
            $sections[$section]['unknown']++;
        } else {
            $sections[$section]['total'] += $value;
        }
    };

    // Fahrzeuge: Liste aus vehicles.xml, Zeitwert aus der Export-Mod
    $hasVehicleValues = (int) q('SELECT COUNT(*) FROM vehicle_values WHERE savegame_id <=> ?', [$sgId])->fetchColumn() > 0;
    $rows = q('SELECT v.unique_id, v.name, v.category, v.property_state, v.price, v.age_months, v.operating_hours, v.damage,
                      vv.sell_value, vv.property_state AS vv_state
               FROM vehicles v LEFT JOIN vehicle_values vv ON vv.savegame_id = v.savegame_id AND vv.unique_id = v.unique_id
               WHERE v.savegame_id <=> ? AND v.farm_id = ? AND v.removed_at IS NULL
               ORDER BY v.price DESC, v.name', [$sgId, $farmId])->fetchAll();
    foreach ($rows as $v) {
        $state = strtoupper((string) ($v['vv_state'] ?: $v['property_state']));
        if ($state === 'MISSION') {
            continue;   // Leihgerät aus einem Auftrag, gehört nicht dem Hof
        }
        $detail = trim(($v['category'] ? $v['category'] . ' · ' : '') . fmt_num((float) $v['operating_hours'], 1) . ' h · ' . (int) $v['age_months'] . ' Mon.'
            . ($v['damage'] !== null ? ' · Schaden ' . fmt_num((float) $v['damage'] * 100) . ' %' : ''));
        if ($state === 'LEASED') {
            $add('vehicles', $v['name'], $detail, null, 0, 'geleast, gehört nicht zum Vermögen');
            continue;
        }
        $value = $v['sell_value'] !== null ? (int) $v['sell_value'] : null;
        $add('vehicles', $v['name'], $detail, null, $value, $value === null ? 'Neupreis ' . fmt_money((int) $v['price']) . ', Zeitwert unbekannt' : 'Neupreis ' . fmt_money((int) $v['price']));
    }
    if ($rows && !$hasVehicleValues) {
        $missing[] = 'Zeitwert der Fahrzeuge';
    }

    // Tiere je Stall
    $pens = q('SELECT name, animal_type, animals, max_animals, health, animal_value FROM husbandries
               WHERE savegame_id <=> ? AND farm_id = ? AND removed_at IS NULL AND animals > 0 ORDER BY animal_type, name', [$sgId, $farmId])->fetchAll();
    foreach ($pens as $p) {
        $value = $p['animal_value'] !== null ? (int) $p['animal_value'] : null;
        $add('animals', $p['name'], animal_name($p['animal_type']) . ($p['health'] !== null ? ' · Gesundheit ' . fmt_num((float) $p['health']) . ' %' : ''),
            fmt_num((int) $p['animals']) . ' Tiere', $value, '', (float) $p['animals'], 'Tiere');
        if ($value === null && !in_array('Wert der Tiere', $missing, true)) {
            $missing[] = 'Wert der Tiere';
        }
    }

    // Lager: Silos, Lager, Produktionen und die Produkte in den Ställen (Milch, Mist, Gülle, Stroh …), ohne Wasser (ASSET_SKIP_FILLS)
    $totals = [];
    foreach (q("SELECT fills FROM storages WHERE savegame_id <=> ? AND farm_id = ? AND removed_at IS NULL AND kind <> 'husbandry'", [$sgId, $farmId])->fetchAll(PDO::FETCH_COLUMN) as $json) {
        foreach (json_decode((string) $json, true) ?: [] as $type => $f) {
            if (in_array($type, ASSET_SKIP_FILLS, true)) {
                continue;
            }
            $totals[$type] = ($totals[$type] ?? 0) + (float) $f['level'];
        }
    }
    foreach (q('SELECT storage FROM husbandries WHERE savegame_id <=> ? AND farm_id = ? AND removed_at IS NULL', [$sgId, $farmId])->fetchAll(PDO::FETCH_COLUMN) as $json) {
        foreach (json_decode((string) $json, true) ?: [] as $type => $f) {
            if (!in_array($type, ASSET_SKIP_FILLS, true)) {
                $totals[$type] = ($totals[$type] ?? 0) + (float) $f['level'];
            }
        }
    }
    $modPrices = [];
    foreach (q('SELECT * FROM fill_prices WHERE savegame_id <=> ?', [$sgId])->fetchAll() as $p) {
        $modPrices[$p['fill_type']] = $p;
    }
    $period = current_period_key();
    $economy = $period ? q('SELECT fill_type, price FROM prices WHERE period = ?', [$period])->fetchAll(PDO::FETCH_KEY_PAIR) : null;
    arsort($totals);
    $unpriced = false;
    foreach ($totals as $type => $level) {
        if ($level < 1) {
            continue;
        }
        [$perLiter, $source] = asset_price_per_liter($type, $modPrices, $economy);
        $value = $perLiter !== null ? (int) round($level * $perLiter) : null;
        $unpriced = $unpriced || $value === null;
        $add('storage', filltype_name($type), $type, fmt_num($level) . ' l', $value,
            $perLiter !== null ? fmt_num($perLiter * 1000) . ' €/1.000 l (' . $source . ')' : 'kein Preis bekannt', round($level), 'l');
    }
    if ($unpriced && !$modPrices) {
        $missing[] = 'Preise der Waren';
    }

    // Farmlands: Preis aus der Export-Mod; ohne Mod-Werte nur Fläche aus dem Stats-Feed
    $lands = q('SELECT farmland_id, price, area_ha FROM farmland_values WHERE savegame_id <=> ? AND farm_id = ? ORDER BY farmland_id', [$sgId, $farmId])->fetchAll();
    if ($lands) {
        foreach ($lands as $l) {
            $add('farmlands', 'Farmland ' . (int) $l['farmland_id'], $l['area_ha'] !== null ? fmt_num((float) $l['area_ha'], 2) . ' ha' : '', null,
                $l['price'] !== null ? (int) $l['price'] : null);
        }
    } else {
        $owned = q('SELECT farmland_id, name, area_ha FROM farmlands WHERE savegame_id <=> ? AND owner_farm_id = ? ORDER BY farmland_id', [$sgId, $farmId])->fetchAll();
        foreach ($owned as $l) {
            $add('farmlands', 'Farmland ' . ($l['name'] !== null && $l['name'] !== '' ? $l['name'] : (int) $l['farmland_id']),
                $l['area_ha'] !== null ? fmt_num((float) $l['area_ha'], 2) . ' ha' : '', null, null);
        }
        if ($owned) {
            $missing[] = 'Preise der Farmlands';
        }
    }

    // Gebäude
    foreach (q('SELECT name, price, sell_value FROM placeable_values WHERE savegame_id <=> ? AND farm_id = ? ORDER BY sell_value DESC, name', [$sgId, $farmId])->fetchAll() as $p) {
        $add('placeables', $p['name'], '', null, $p['sell_value'] !== null ? (int) $p['sell_value'] : null,
            $p['price'] !== null ? 'Neupreis ' . fmt_money((int) $p['price']) : '');
    }
    if ((int) (mf_info()['schema'] ?? 0) < 4) {
        $missing[] = 'Gebäude';   // kommen erst mit der Export-Mod 0.4
    }

    $money = $farm['money'] !== null ? (int) $farm['money'] : null;
    $loan = $farm['loan'] !== null ? (int) $farm['loan'] : 0;
    $total = ($money ?? 0) - $loan;
    foreach ($sections as $s) {
        $total += $s['total'];
    }

    return [
        'farm'     => $farm,
        'savegame' => $sg,
        'money'    => $money,
        'loan'     => $loan,
        'sections' => $sections,
        'total'    => $total,
        'missing'  => $missing,
        'mf_info'  => mf_info(),
        'day'      => current_game_day(),
        'period'   => current_period_key(),
    ];
}

/** Zusammenfassung (Abschnitt => Betrag) inkl. Geld und Kredit, für Kopf der Liste und Export */
function farm_assets_summary(array $a): array
{
    $out = ['Kontostand' => $a['money'], 'Kredit (Schulden)' => -$a['loan']];
    foreach ($a['sections'] as $s) {
        $out[$s['title']] = $s['total'];
    }
    return $out;
}

function asset_filename(array $a, string $ext): string
{
    $slug = preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $a['farm']['name']) ?: 'hof') ?: 'hof';
    return 'vermoegen-' . trim(strtolower($slug), '-') . '-' . date('Y-m-d') . '.' . $ext;
}

/** Euro-Betrag für Text/CSV ohne Währungszeichen (ganze Euro, Tausenderpunkt) */
function asset_amount(?int $v): string
{
    return $v === null ? 'unbekannt' : number_format($v, 0, ',', '.');
}

/** CSV für Excel (deutsch): Semikolon, UTF-8 mit BOM, Beträge als ganze Zahlen ohne Tausenderpunkt */
function farm_assets_csv(array $a): string
{
    $fh = fopen('php://temp', 'w+');
    fwrite($fh, "\xEF\xBB\xBF");
    $put = fn(array $row) => fputcsv($fh, $row, ';', '"', '');
    $put(['Abschnitt', 'Position', 'Details', 'Menge', 'Einheit', 'Wert (EUR)', 'Hinweis']);
    $put(['Geld', 'Kontostand', '', '', '', $a['money'] ?? '', '']);
    $put(['Schulden', 'Kredit', '', '', '', -$a['loan'], '']);
    foreach ($a['sections'] as $s) {
        foreach ($s['rows'] as $r) {
            $put([$s['title'], $r['name'], $r['detail'], $r['amount'] !== null ? (int) $r['amount'] : '', $r['unit'], $r['value'] ?? '', $r['note']]);
        }
    }
    $put([]);
    foreach (farm_assets_summary($a) as $label => $v) {
        $put(['Summe', $label, '', '', '', $v ?? '', '']);
    }
    $put(['Summe', 'Gesamtvermögen', '', '', '', $a['total'], $a['missing'] ? 'ohne: ' . implode(', ', $a['missing']) : '']);
    rewind($fh);
    $csv = (string) stream_get_contents($fh);
    fclose($fh);
    return $csv;
}

/** Textfassung zum Lesen oder Weiterschicken (feste Spaltenbreiten) */
function farm_assets_txt(array $a): string
{
    $w = 44;
    $line = fn(string $label, ?int $v, string $extra = ''): string => mb_str_pad(mb_strimwidth($label, 0, $w, '…'), $w) . ' ' . str_pad(asset_amount($v) . ($v === null ? '  ' : ' €'), 16, ' ', STR_PAD_LEFT) . ($extra !== '' ? '  ' . $extra : '') . "\n";
    $sg = $a['savegame'];
    $out = 'Vermögensliste ' . $a['farm']['name'] . "\n";
    $out .= str_repeat('=', 70) . "\n";
    $out .= 'Stand: ' . date('d.m.Y H:i') . ($a['mf_info'] ? ', letzter Save ' . fmt_datetime($a['mf_info']['written_at']) : '') . "\n";
    if ($sg) {
        $out .= 'Spiel: ' . ($sg['map_title'] ?: $sg['map_id']) . ' / ' . $sg['savegame_name'] . ($a['day'] ? ', Spieltag ' . $a['day'] : '') . "\n";
    }
    $out .= "\nÜbersicht\n" . str_repeat('-', 70) . "\n";
    foreach (farm_assets_summary($a) as $label => $v) {
        $out .= $line($label, $v);
    }
    $out .= str_repeat('-', 70) . "\n" . $line('Gesamtvermögen', $a['total']);
    if ($a['missing']) {
        $out .= 'Ohne Wert (fehlt noch): ' . implode(', ', $a['missing']) . "\n";
    }
    foreach ($a['sections'] as $s) {
        if (!$s['rows']) {
            continue;
        }
        $out .= "\n" . $s['title'] . "\n" . str_repeat('-', 70) . "\n";
        foreach ($s['rows'] as $r) {
            $label = $r['name'] . ($r['qty'] ? ' (' . $r['qty'] . ')' : '');
            $out .= $line($label, $r['value'], $r['note']);
        }
        $out .= $line('Summe ' . $s['title'], $s['total'], $s['unknown'] ? $s['unknown'] . ' ohne Wert' : '');
    }
    return $out;
}
