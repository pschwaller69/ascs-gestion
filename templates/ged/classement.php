<?php /** @var bool $configure @var string $vue @var string $saison @var array $saisons @var array $liste @var array $journal @var string $aClasser */
$vues = ['a_classer' => 'À classer', 'hors_regle' => 'Noms hors règle', 'dates' => 'Dates à vérifier'];
$avecNom = count(array_filter($liste, static fn ($x) => $x['nom'] !== null));
?>
<div class="titre-page">
    <h1>Classement des justificatifs</h1>
    <div class="actions-titre"><a class="btn" href="<?= e(url('/justificatifs')) ?>"><?= icon('search') ?> Rechercher</a></div>
</div>
<p class="contexte">Déposez les scans dans le dossier SharePoint <strong><?= e($aClasser) ?></strong> : une fois lus (OCR), l'application propose pour chacun un nom « JJ.MM.AA - FOURNISSEUR - Facture n° » et le dossier du mois de la facture. Rien ne bouge sans votre validation ; chaque opération peut être annulée ci-dessous.</p>
<?php if (!$configure): ?><p class="flash flash-info">Les justificatifs de SharePoint ne sont pas encore branchés (voir le README, partie « Justificatifs »).</p><?php endif; ?>

<form class="filtres" method="get" action="<?= e(url('/justificatifs/classement')) ?>">
    <div class="champ"><label for="vue">Afficher</label><select id="vue" name="vue">
        <?php foreach ($vues as $k => $lib): ?><option value="<?= e($k) ?>"<?= attr($vue === $k, 'selected') ?>><?= e($lib) ?></option><?php endforeach; ?>
    </select></div>
    <div class="champ"><label for="saison">Saison (dossier Compte)</label><select id="saison" name="saison">
        <?php foreach ($saisons as $s): ?><option value="<?= e($s) ?>"<?= attr($saison === $s, 'selected') ?>><?= e($s) ?></option><?php endforeach; ?>
    </select></div>
    <button class="btn" type="submit"><?= icon('search') ?> Afficher</button>
</form>
<p class="aide"><?= match ($vue) {
    'a_classer' => 'Fichiers du dossier « ' . e($aClasser) . ' » (la saison ne compte pas ici). Les scans de ce dossier passent en premier à l\'OCR.',
    'hors_regle' => 'Fichiers de Compte/' . e($saison) . ' dont le nom ne commence pas par « JJ.MM.AA - ». Ils restent dans leur dossier, sauf si vous en changez.',
    default => 'Fichiers de Compte/' . e($saison) . ' dont la date du nom diffère de plus de 45 jours de celle lue sur la facture.',
} ?></p>

<?php if (!$liste): ?><p class="vide">Rien à proposer ici.</p><?php else: ?>
<form method="post" action="<?= e(url('/justificatifs/classement')) ?>"><?= csrf_field() ?>
    <input type="hidden" name="vue" value="<?= e($vue) ?>"><input type="hidden" name="saison" value="<?= e($saison) ?>">
    <div class="table-cadre"><table>
        <thead><tr><th>Valider</th><th>Fichier actuel</th><th>Nouveau nom</th><th>Dossier</th></tr></thead>
        <tbody>
        <?php foreach ($liste as $x): $d = $x['doc']; $id = (string) $d['item_id']; ?>
            <tr>
                <td><input type="checkbox" name="f[<?= e($id) ?>][ok]" value="1" aria-label="Valider <?= e((string) $d['nom']) ?>"<?= $x['nom'] !== null ? ' checked' : '' ?>></td>
                <td><?php if ($d['web_url']): ?><a href="<?= e((string) $d['web_url']) ?>" target="_blank" rel="noopener"><?= e((string) $d['nom']) ?></a><?php else: ?><?= e((string) $d['nom']) ?><?php endif; ?>
                    <br><small class="aide"><?= e($x['raison']) ?><?= $d['ocr_fournisseur'] ? ' · OCR : ' . e((string) $d['ocr_fournisseur']) . ($d['ocr_date'] ? ', ' . e(dfr((string) $d['ocr_date'])) : '') : '' ?></small></td>
                <td><input class="champ-large" name="f[<?= e($id) ?>][nom]" value="<?= e($x['nom'] ?? (string) $d['nom']) ?>" aria-label="Nouveau nom"></td>
                <td><input class="champ-large" name="f[<?= e($id) ?>][dossier]" value="<?= e($x['dossier'] ?? dirname((string) $d['chemin'])) ?>" aria-label="Dossier"></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="aide"><?= $avecNom ?> proposition(s) cochée(s). L'extension ne change jamais ; un dossier manquant est créé ; si le nom existe déjà dans le dossier, « (2) » est ajouté.</p>
    <button class="btn btn-principal" type="submit"><?= icon('check') ?> Renommer et ranger les fichiers cochés</button>
</form>
<?php endif; ?>

<?php if ($journal): ?>
<section class="fiche">
    <h2>Dernières opérations</h2>
    <div class="table-cadre"><table>
        <thead><tr><th>Quand</th><th>Avant</th><th>Après</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($journal as $j): ?>
            <tr>
                <td><?= e(dfr((string) $j['quand'])) ?> <?= e(substr((string) $j['quand'], 11, 5)) ?><?= $j['par'] ? '<br><small class="aide">' . e((string) $j['par']) . '</small>' : '' ?></td>
                <td><small><?= e((string) $j['ancien_chemin']) ?></small></td>
                <td><small><?= e((string) $j['nouveau_chemin']) ?></small></td>
                <td><?php if ($j['annule_le']): ?><span class="aide">annulé le <?= e(dfr((string) $j['annule_le'])) ?></span><?php else: ?>
                    <form method="post" action="<?= e(url('/justificatifs/classement/' . $j['id'] . '/annuler')) ?>" class="en-ligne"><?= csrf_field() ?>
                        <input type="hidden" name="vue" value="<?= e($vue) ?>"><input type="hidden" name="saison" value="<?= e($saison) ?>">
                        <button class="btn btn-petit" type="submit"><?= icon('x') ?> Annuler</button></form>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<?php endif; ?>
