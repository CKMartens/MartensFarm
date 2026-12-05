<?php
/** @var array $farms @var int $farmId @var array $assets */
$a = $assets;
$sg = $a['savegame'];
?>
<header class="page-head">
    <div>
        <h1>Vermögen</h1>
        <p class="muted"><?= e($a['farm']['name']) ?><?= $a['mf_info'] ? ' · Stand: letzter Save, ' . e(fmt_datetime($a['mf_info']['written_at'])) : '' ?><?= $sg ? ' · ' . e($sg['map_title'] ?: $sg['map_id']) : '' ?></p>
    </div>
    <div class="btn-row">
        <?php if (count($farms) > 1): ?>
            <form method="get" action="<?= e(url('vermoegen')) ?>" class="inline">
                <select name="hof" aria-label="Hof">
                    <?php foreach ($farms as $id => $name): ?>
                        <option value="<?= (int) $id ?>"<?= (int) $id === $farmId ? ' selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-ghost" type="submit">Anzeigen</button>
            </form>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('vermoegen?hof=' . $farmId . '&format=csv')) ?>">CSV</a>
        <a class="btn btn-ghost" href="<?= e(url('vermoegen?hof=' . $farmId . '&format=txt')) ?>">Text</a>
    </div>
</header>

<?php if ($a['missing']): ?>
    <div class="alert alert-info">
        Noch ohne Wert: <?= e(implode(', ', $a['missing'])) ?>. Diese Werte liefert die Export-Mod ab Version 0.4 beim nächsten Save.
        Bis dahin zählen sie nicht ins Gesamtvermögen.
    </div>
<?php endif; ?>

<section class="tiles">
    <div class="tile">
        <div class="tile-label">Gesamtvermögen</div>
        <div class="tile-value money"><?= e(fmt_money($a['total'])) ?></div>
        <div class="tile-sub">Geld + Werte − Kredit</div>
    </div>
    <div class="tile">
        <div class="tile-label">Kontostand</div>
        <div class="tile-value"><?= e(fmt_money($a['money'])) ?></div>
        <div class="tile-sub"><?= $a['loan'] > 0 ? 'Kredit: ' . e(fmt_money($a['loan'])) : 'Kein Kredit' ?></div>
    </div>
    <div class="tile">
        <div class="tile-label">Sachwerte</div>
        <div class="tile-value"><?= e(fmt_money(array_sum(array_column($a['sections'], 'total')))) ?></div>
        <div class="tile-sub">Fahrzeuge, Tiere, Lager, Land, Gebäude</div>
    </div>
</section>

<section class="card">
    <h2>Übersicht</h2>
    <table class="table compact">
        <tbody>
        <?php foreach (farm_assets_summary($a) as $label => $v): ?>
            <tr><td><?= e($label) ?></td><td class="num<?= $v !== null && $v < 0 ? ' bad' : '' ?>"><?= e(fmt_money($v)) ?></td></tr>
        <?php endforeach; ?>
        <tr><th>Gesamtvermögen</th><th class="num"><?= e(fmt_money($a['total'])) ?></th></tr>
        </tbody>
    </table>
</section>

<?php foreach ($a['sections'] as $key => $s): ?>
    <section class="card">
        <h2><?= e($s['title']) ?> <span class="muted small">(<?= count($s['rows']) ?>)</span></h2>
        <?php if (!$s['rows']): ?>
            <p class="muted">Nichts vorhanden.</p>
        <?php else: ?>
            <div class="table-wrap">
            <table class="table compact">
                <thead><tr><th>Position</th><th>Details</th><?php if ($key === 'animals' || $key === 'storage'): ?><th class="num">Menge</th><?php endif; ?><th class="num">Wert</th><th>Hinweis</th></tr></thead>
                <tbody>
                <?php foreach ($s['rows'] as $r): ?>
                    <tr>
                        <td><?= e($r['name']) ?></td>
                        <td class="small muted"><?= e($key === 'storage' ? '' : $r['detail']) ?></td>
                        <?php if ($key === 'animals' || $key === 'storage'): ?><td class="num"><?= e((string) $r['qty']) ?></td><?php endif; ?>
                        <td class="num"><?= $r['value'] === null ? '<span class="muted">unbekannt</span>' : e(fmt_money($r['value'])) ?></td>
                        <td class="small muted"><?= e($r['note']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><th colspan="<?= $key === 'animals' || $key === 'storage' ? 3 : 2 ?>">Summe<?= $s['unknown'] ? ' <span class="small muted">(' . (int) $s['unknown'] . ' ohne Wert)</span>' : '' ?></th><th class="num"><?= e(fmt_money($s['total'])) ?></th><th></th></tr></tfoot>
            </table>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<p class="small muted">Fahrzeuge zum Zeitwert (Verkaufspreis beim Händler), Gebäude zum Verkaufswert, Land zum Kaufpreis, Waren zum besten Preis an einer Verkaufsstelle.
    Geleaste Fahrzeuge und Leihgeräte aus Aufträgen zählen nicht. Paletten und Ballen, die frei herumliegen, sind nicht enthalten.</p>
