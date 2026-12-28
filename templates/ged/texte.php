<?php /** @var array $doc @var ?string $texte @var array $operations @var array $ocr */
$ext = Ascs\Ged\Texte::extension($doc);
$affichable = isset(Ascs\Ged\Texte::TYPES[$ext]);
$fichier = url('/justificatifs/' . $doc['item_id'] . '/fichier');
?>
<div class="titre-page"><h1><?= e((string) $doc['nom']) ?></h1>
    <div class="actions-titre"><?php if ($affichable): ?><a class="btn" href="<?= e($fichier) ?>" target="_blank" rel="noopener"><?= icon('file') ?> Voir le fichier</a><?php endif; ?>
    <?php if ($doc['web_url']): ?><a class="btn" href="<?= e((string) $doc['web_url']) ?>" target="_blank" rel="noopener">Ouvrir dans SharePoint</a><?php endif; ?></div></div>
<p class="contexte"><?= e(dirname((string) $doc['chemin'])) ?><?= $doc['date_doc'] ? ' · ' . ((int) $doc['date_approchee'] ? 'mois de ' . e(substr(dfr((string) $doc['date_doc']), 3)) : e(dfr((string) $doc['date_doc']))) : '' ?></p>
<?php if ($doc['ocr_statut'] === 'ok'): ?><p>Lu sur la facture : <?= e(implode(' · ', array_filter([(string) $doc['ocr_fournisseur'], $doc['ocr_date'] ? dfr((string) $doc['ocr_date']) : '', $doc['ocr_numero'] ? 'n° ' . $doc['ocr_numero'] : '', $doc['ocr_total'] !== null ? 'total ' . money($doc['ocr_total']) : ''])) ?: 'rien de reconnu') ?></p><?php endif; ?>
<?php foreach ($operations as $o): ?><p>Relié à l'opération du <a href="<?= e(url('/banque/ligne/' . $o['id'])) ?>"><?= e(dfr((string) $o['date_operation'])) ?></a> : <?= e(money($o['valeur'])) ?>, <?= e((string) $o['libelle']) ?></p><?php endforeach; ?>
<h2>Texte du document</h2>
<?php if ((string) $texte !== ''): ?>
    <pre class="texte-doc"><?= e((string) $texte) ?></pre>
    <p class="aide">Texte lu automatiquement : en cas de doute, voir le fichier. Les numéros de compte bancaire sont masqués.</p>
<?php else: ?>
    <p class="vide"><?= $texte === null ? 'Texte pas encore lu.' : 'Document sans texte lisible (scan).' ?></p>
<?php endif; ?>
<?php if ($ocr['actif'] && Ascs\Ged\Ocr::type((string) $doc['nom']) && (string) $texte === ''): ?>
    <form method="post" action="<?= e(url('/justificatifs/' . $doc['item_id'] . '/ocr')) ?>"><?= csrf_field() ?><button class="btn" type="submit"><?= icon('search') ?> Lire ce document par OCR</button> <span class="aide">2 pages au plus ; <?= (int) $ocr['pages_mois'] ?> sur <?= (int) $ocr['quota'] ?> utilisées ce mois-ci.</span></form>
<?php endif; ?>
<?php if (in_array($ext, ['jpg', 'jpeg', 'png'], true)): ?><p><img class="image-doc" src="<?= e($fichier) ?>" alt="<?= e((string) $doc['nom']) ?>"></p><?php endif; ?>
