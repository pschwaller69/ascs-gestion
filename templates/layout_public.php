<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title !== '' ? $title . ' – ASCS Les Semailles' : 'ASCS Les Semailles') ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>?v=<?= e($version) ?>">
<?php if (!empty($pwa)): ?>
<link rel="manifest" href="<?= e(url($pwa['base'] . '/manifeste')) ?>">
<meta name="theme-color" content="#064c48">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('/assets/icones/favicon-32.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(url('/assets/icones/apple-touch-icon.png')) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e($pwa['nom']) ?>">
<script src="<?= e(url('/assets/app.js')) ?>?v=<?= e($version) ?>" defer data-sw="<?= e(url('/sw.js')) ?>?v=<?= e($version) ?>"></script>
<?php else: ?>
<script src="<?= e(url('/assets/app.js')) ?>?v=<?= e($version) ?>" defer></script>
<?php endif; ?>
</head>
<body class="public">
<header class="entete-public">
    <p class="marque">ASCS <span>Association Sportive et Culturelle des Semailles</span></p>
</header>
<?php if (!empty($pwa)): ?>
<aside class="installer" id="installer" data-depart="<?= e(url($pwa['base'])) ?>" hidden>
    <p class="installer-texte"><strong>Installer sur votre téléphone</strong><br><small>La liste s'ouvrira d'un geste, comme une application.</small></p>
    <p class="installer-actions">
        <button type="button" class="btn btn-principal" id="installer-bouton">Installer</button>
        <button type="button" class="btn" id="installer-plus-tard">Plus tard</button>
    </p>
    <div class="installer-aide" id="installer-ios" hidden>
        <p>Sur iPhone ou iPad, dans Safari :</p>
        <ol>
            <li>touchez le bouton <strong>Partager</strong> (le carré avec une flèche vers le haut, en bas ou en haut de l'écran) ;</li>
            <li>choisissez <strong>« Sur l'écran d'accueil »</strong> (faites défiler la liste si besoin) ;</li>
            <li>touchez <strong>Ajouter</strong>.</li>
        </ol>
    </div>
    <div class="installer-aide" id="installer-android" hidden>
        <p>Ouvrez le menu du navigateur (<strong>⋮</strong> ou <strong>☰</strong>) puis choisissez <strong>« Installer l'application »</strong> ou <strong>« Ajouter à l'écran d'accueil »</strong>.</p>
    </div>
</aside>
<?php endif; ?>
<main id="contenu">
    <?= $content ?>
</main>
<footer class="pied">ASCS – Rillieux-la-Pape · v<?= e($version) ?></footer>
</body>
</html>
