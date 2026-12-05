<?php
declare(strict_types=1);
/** @var array $user */

// Gleiche Regeln wie bei den Finanzen: eigener Hof, mit „Alle Höfe“ auch die anderen
$farmIds = finance_farm_ids($user);
if (!$farmIds) {
    render('error', ['title' => 'Vermögen', 'message' => 'Dir ist noch kein Hof zugeordnet. Das macht ein Admin unter „Nutzer & Höfe“.']);
    return;
}
$farms = array_intersect_key(active_farms(), array_flip($farmIds));
$farmId = (int) ($_GET['hof'] ?? 0);
if (!in_array($farmId, $farmIds, true)) {
    $own = (int) ($user['farm_id'] ?? 0);
    $farmId = in_array($own, $farmIds, true) ? $own : $farmIds[0];
}

$assets = farm_assets($farmId);

$format = (string) ($_GET['format'] ?? '');
if ($format === 'csv' || $format === 'txt') {
    session_write_close();
    $body = $format === 'csv' ? farm_assets_csv($assets) : farm_assets_txt($assets);
    header('Content-Type: ' . ($format === 'csv' ? 'text/csv' : 'text/plain') . '; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . asset_filename($assets, $format) . '"');
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: private, no-store');
    echo $body;
    exit;
}

render('assets', compact('user', 'farms', 'farmId', 'assets') + ['title' => 'Vermögen', 'nav' => 'vermoegen']);
