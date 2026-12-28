<?php /** @var bool $configure @var array $etat @var array $ocr @var array $derniere @var string $dossiers @var string $q @var string $montant @var string $du @var string $au
 * @var bool $cherche @var array $resultats @var array $operations */ ?>
<div class="titre-page">
    <h1>Justificatifs</h1>
    <div class="actions-titre"><a class="btn" href="<?= e(url('/justificatifs/sans')) ?>"><?= icon('file') ?> Opérations sans justificatif</a></div>
</div>
<p class="contexte">Les factures, notes de frais, remises de chèques et relevés restent dans SharePoint (dossiers <?= e($dossiers) ?>). L'application garde leurs noms, leurs dossiers et les montants lus dans les PDF, pour les retrouver et les relier aux opérations bancaires. Rien n'est jamais modifié dans SharePoint.</p>

<?php if (!$configure): ?>
<section class="fiche">
    <h2>À configurer une fois</h2>
    <p>Il manque <code>GED_SITE</code> ou les lignes <code>M365_</code> dans le fichier <code>.env</code> du serveur, et le droit de lecture de l'application sur le site SharePoint (voir le README, partie « Justificatifs »).</p>
</section>
<?php else: ?>
<section class="fiche">
    <h2>Index</h2>
    <p><?= (int) $etat['fichiers'] ?> document(s) indexé(s) · montants lus dans <?= (int) $etat['lus'] ?> PDF (<?= (int) $etat['montants'] ?> avec au moins un montant)<?= $etat['a_lire'] ? ' · ' . (int) $etat['a_lire'] . ' PDF encore à lire' : '' ?>.<br>
        Dernière mise à jour : <?= $derniere['quand'] ? e(dfr((string) $derniere['quand'])) . ' à ' . e(substr((string) $derniere['quand'], 11, 5)) . ' — ' . ($derniere['ok'] ? '' : '<strong class="texte-erreur">') . e((string) $derniere['resume']) . ($derniere['ok'] ? '' : '</strong>') : 'jamais' ?></p>
    <?php if ($ocr['actif']): ?>
    <p>OCR des scans (Azure AI Document Intelligence) : <?= (int) $ocr['lus'] ?> scan(s) lu(s)<?= $ocr['erreurs'] ? ', ' . (int) $ocr['erreurs'] . ' illisible(s)' : '' ?> · <?= (int) $ocr['a_lire'] ?> à lire · <?= (int) $ocr['pages_mois'] ?> page(s) utilisée(s) ce mois sur <?= (int) $ocr['quota'] ?> gratuites.</p>
    <p class="aide">Une tâche planifiée relit les changements de SharePoint toutes les heures et passe 20 scans à l'OCR, jusqu'à la limite gratuite du mois ; la suite reprend le mois suivant.</p>
    <?php else: ?>
    <p class="aide">Une tâche planifiée relit les changements de SharePoint toutes les heures. Les PDF scannés (images) n'ont pas de texte : on les retrouve par leur nom et leur date, tant que l'OCR n'est pas branché (OCR_ENDPOINT et OCR_CLE, voir le README).</p>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/justificatifs/synchroniser')) ?>"><?= csrf_field() ?>
        <button class="btn btn-principal" type="submit"><?= icon('download') ?> Mettre à jour maintenant</button>
    </form>
</section>
<?php endif; ?>

<form class="filtres" method="get" action="<?= e(url('/justificatifs')) ?>">
    <div class="champ"><label for="q">Mots</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="FREE, NDF AFZALI, 2025-2026…"></div>
    <div class="champ"><label for="montant">Montant</label><input id="montant" name="montant" value="<?= e($montant) ?>" inputmode="decimal" size="9" placeholder="142,50"></div>
    <div class="champ"><label for="du">Du</label><input id="du" name="du" value="<?= e($du) ?>" placeholder="jj/mm/aaaa" size="10"></div>
    <div class="champ"><label for="au">Au</label><input id="au" name="au" value="<?= e($au) ?>" placeholder="jj/mm/aaaa" size="10"></div>
    <button class="btn" type="submit"><?= icon('search') ?> Chercher</button>
</form>
<p class="aide">Les mots sont cherchés dans le nom du fichier, ses dossiers et le fournisseur ou le numéro lus par l'OCR ; le montant, dans le texte des PDF, l'OCR et le nom.</p>

<?php if ($cherche): ?>
    <?php if (!$resultats): ?><p class="vide">Aucun document trouvé.</p><?php else: ?>
    <p class="aide"><?= count($resultats) ?> document(s)<?= count($resultats) >= 100 ? ' (les 100 plus récents : précisez la recherche)' : '' ?>.</p>
    <div class="table-cadre"><table>
        <thead><tr><th>Date</th><th>Document</th><th>Dossier</th><th>Opération(s) reliée(s)</th></tr></thead>
        <tbody>
        <?php foreach ($resultats as $d): ?>
            <tr>
                <td><?= $d['date_doc'] ? e((int) $d['date_approchee'] ? substr(dfr((string) $d['date_doc']), 3) : dfr((string) $d['date_doc'])) : '—' ?></td>
                <td><?php if ($d['web_url']): ?><a href="<?= e((string) $d['web_url']) ?>" target="_blank" rel="noopener"><?= e((string) $d['nom']) ?></a><?php else: ?><?= e((string) $d['nom']) ?><?php endif; ?> <a class="btn btn-petit" href="<?= e(url('/justificatifs/' . $d['item_id'] . '/texte')) ?>">Texte</a>
                    <?php if ($d['ocr_fournisseur'] || $d['ocr_total']): ?><br><small class="aide">OCR : <?= e(implode(' · ', array_filter([(string) $d['ocr_fournisseur'], $d['ocr_date'] ? dfr((string) $d['ocr_date']) : '', $d['ocr_numero'] ? 'n° ' . $d['ocr_numero'] : '', $d['ocr_total'] ? money($d['ocr_total']) : '']))) ?></small><?php endif; ?></td>
                <td><small><?= e(dirname((string) $d['chemin'])) ?></small></td>
                <td><?php foreach ($operations[(string) $d['item_id']] ?? [] as $o): ?>
                    <a href="<?= e(url('/banque/ligne/' . $o['id'])) ?>"><?= e(dfr((string) $o['date_operation'])) ?> · <?= e(money($o['valeur'])) ?></a><br>
                <?php endforeach; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
<?php endif; ?>
