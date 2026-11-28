<?php
/** @var array $cfg @var string $state @var string $token */
ob_start(); ?>
<main class="ap-wrap ap-narrow">
    <section class="ap-card">
        <?php if ($state === 'confirm'): ?>
            <h1>Bewerbung zurückziehen?</h1>
            <p>Deine Bewerbung wird sofort und vollständig gelöscht. Das lässt sich nicht rückgängig machen.</p>
            <form method="post" action="<?= e(url('bewerben/zurueckziehen')) ?>">
                <input type="hidden" name="t" value="<?= e($token) ?>">
                <button class="ap-btn" type="submit">Ja, Bewerbung löschen</button>
            </form>
        <?php elseif ($state === 'done'): ?>
            <h1>Erledigt</h1>
            <p>Deine Bewerbung ist gelöscht. Es sind keine Daten mehr von dir bei uns gespeichert.</p>
        <?php else: ?>
            <h1>Nicht gefunden</h1>
            <p>Zu diesem Link gibt es keine Bewerbung (mehr). Vielleicht wurde sie schon gelöscht.</p>
        <?php endif; ?>
        <?php if ($cfg['enabled']): ?><p><a href="<?= e(url('bewerben')) ?>">Zur Bewerbungsseite</a></p><?php endif; ?>
    </section>
</main>
<?php
$body = ob_get_clean();
$title = 'Bewerbung zurückziehen';
require __DIR__ . '/apply_layout.php';
