<?php
/**
 * Rahmen der öffentlichen Bewerbungsseite. Erwartet $cfg, $preview, $robots, $body (HTML), optional $title, $description, $ogImage.
 * Farbe kommt über /bewerben/stil.css (CSP erlaubt keine Inline-Styles).
 */
$appName = (string) config('app.name', 'MartensFarm');
$pageTitle = $title ?? $cfg['title'];
$styleVer = substr(hash('sha256', $cfg['color'] . '|' . $cfg['theme']), 0, 8);
?><!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="<?= e($robots) ?>">
    <title><?= e($pageTitle) ?></title>
    <?php if (!empty($description)): ?>
        <meta name="description" content="<?= e($description) ?>">
        <meta property="og:description" content="<?= e($description) ?>">
    <?php endif; ?>
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e($appName) ?>">
    <meta property="og:url" content="<?= e(url('bewerben')) ?>">
    <?php if (!empty($ogImage)): ?><meta property="og:image" content="<?= e($ogImage) ?>"><?php endif; ?>
    <meta name="theme-color" content="<?= e($cfg['color']) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/apply.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('bewerben/stil.css?v=' . $styleVer)) ?>">
    <?php require __DIR__ . '/favicon.php'; ?>
</head>
<body class="ap theme-<?= e($cfg['theme']) ?> font-<?= e($cfg['font']) ?>">
<?php if ($preview): ?>
    <div class="ap-preview">Vorschau: Die Seite ist ausgeschaltet und nur für euch sichtbar. <a href="<?= e(url('admin/bewerbungsseite')) ?>">Zur Bearbeitung</a></div>
<?php endif; ?>
<?= $body ?>
<footer class="ap-footer">
    <div class="ap-wrap ap-footer-inner">
        <span><?= e($appName) ?></span>
        <nav>
            <?php if ($cfg['imprint_url'] !== ''): ?><a href="<?= e($cfg['imprint_url']) ?>" rel="noopener">Impressum</a><?php endif; ?>
            <?php if ($cfg['privacy_url'] !== ''): ?><a href="<?= e($cfg['privacy_url']) ?>" rel="noopener">Datenschutz</a><?php endif; ?>
            <a href="<?= e(url('login')) ?>">Mitspieler-Login</a>
        </nav>
    </div>
</footer>
</body>
</html>
