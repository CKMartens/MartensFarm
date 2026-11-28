<?php
/** @var array $apps @var array $counts @var string $filter @var int $confirmDelete @var array $cfg @var bool $canManage */
$total = array_sum(array_map('intval', $counts));
$q = $filter !== '' ? '?status=' . $filter : '';
?>
<header class="page-head">
    <div>
        <h1>Bewerbungen</h1>
        <p class="muted">Was über die Bewerbungsseite reinkommt. Steht hier auch dann, wenn keine Mail ankommt.
            Nach <?= (int) $cfg['retention_days'] ?> Tagen wird jede Bewerbung automatisch gelöscht.</p>
    </div>
    <div class="btn-row">
        <?php if ($cfg['enabled']): ?><a class="btn btn-ghost" href="<?= e(url('bewerben')) ?>" target="_blank" rel="noopener">Seite ansehen</a><?php endif; ?>
        <?php if ($canManage): ?><a class="btn btn-ghost" href="<?= e(url('admin/bewerbungsseite')) ?>">Seite bearbeiten</a><?php endif; ?>
    </div>
</header>

<?php if (!$cfg['enabled']): ?>
    <div class="alert alert-info">Die Bewerbungsseite ist ausgeschaltet<?= $canManage ? ', einschalten unter „Seite bearbeiten“' : '' ?>.</div>
<?php endif; ?>

<nav class="tabs">
    <a class="tab<?= $filter === '' ? ' active' : '' ?>" href="<?= e(url('admin/bewerbungen')) ?>">Alle (<?= $total ?>)</a>
    <?php foreach (APPLY_STATES as $k => [$label]): ?>
        <a class="tab<?= $filter === $k ? ' active' : '' ?>" href="<?= e(url('admin/bewerbungen?status=' . $k)) ?>"><?= e($label) ?> (<?= (int) ($counts[$k] ?? 0) ?>)</a>
    <?php endforeach; ?>
</nav>

<?php if (!$apps): ?>
    <section class="card"><p class="muted">Keine Bewerbungen<?= $filter !== '' ? ' mit diesem Status' : '' ?>.</p></section>
<?php endif; ?>

<?php foreach ($apps as $a): [$stLabel, $stClass] = APPLY_STATES[$a['status']] ?? [$a['status'], '']; $answers = json_decode((string) $a['answers'], true) ?: []; ?>
    <section class="card app-card" id="b<?= (int) $a['id'] ?>">
        <div class="page-head">
            <div>
                <h2><?= e($a['game_name']) ?> <span class="badge <?= e($stClass) ?>"><?= e($stLabel) ?></span></h2>
                <p class="muted small">Eingegangen <?= e(fmt_datetime($a['created_at'])) ?> (<?= e(fmt_ago($a['created_at'])) ?>)
                    <?= $a['handler'] ? ' · zuletzt bearbeitet von ' . e($a['handler']) . ' ' . e(fmt_ago($a['handled_at'])) : '' ?></p>
            </div>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/bewerbungen' . ($q !== '' ? $q . '&' : '?') . 'loeschen=' . (int) $a['id'] . '#b' . (int) $a['id'])) ?>">Löschen</a>
        </div>

        <?php if ($confirmDelete === (int) $a['id']): ?>
            <div class="confirm-box">
                <h3>Bewerbung von <?= e($a['game_name']) ?> endgültig löschen?</h3>
                <p class="muted small">Weg ist weg, es bleibt nichts gespeichert. Richtig so, wenn der Bewerber das möchte oder die Sache erledigt ist.</p>
                <form method="post" action="<?= e(url('admin/bewerbungen')) ?>" class="btn-row">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>">
                    <button class="btn btn-primary" type="submit">Endgültig löschen</button>
                    <a class="btn btn-ghost" href="<?= e(url('admin/bewerbungen' . $q)) ?>">Abbrechen</a>
                </form>
            </div>
        <?php endif; ?>

        <dl class="app-facts">
            <?php if ($a['email'] !== null): ?><div><dt>E-Mail</dt><dd><a href="mailto:<?= e($a['email']) ?>"><?= e($a['email']) ?></a></dd></div><?php endif; ?>
            <?php if ($a['discord'] !== null): ?><div><dt>Discord</dt><dd><code><?= e($a['discord']) ?></code></dd></div><?php endif; ?>
            <div><dt>Alter</dt><dd><?= (int) $a['min_age'] > 0 ? 'bestätigt: mindestens ' . (int) $a['min_age'] : 'nicht abgefragt' ?></dd></div>
            <div><dt>Einwilligung</dt><dd><?= e(fmt_datetime($a['consent_at'])) ?></dd></div>
        </dl>
        <?php foreach ($answers as $ans): ?>
            <div class="app-answer">
                <div class="muted small"><?= e($ans['q'] ?? '') ?></div>
                <div class="pre-line"><?= ($ans['a'] ?? '') !== '' ? e($ans['a']) : '<span class="muted">– keine Antwort –</span>' ?></div>
            </div>
        <?php endforeach; ?>

        <form method="post" action="<?= e(url('admin/bewerbungen')) ?>" class="app-edit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>">
            <label>Status
                <select name="status">
                    <?php foreach (APPLY_STATES as $k => [$label]): ?><option value="<?= e($k) ?>"<?= $a['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label class="grow">Interne Notiz (sieht der Bewerber nicht)
                <textarea name="note" rows="2" maxlength="2000"><?= e($a['note'] ?? '') ?></textarea>
            </label>
            <button class="btn btn-primary" type="submit">Speichern</button>
        </form>
    </section>
<?php endforeach; ?>
