<?php /** @var array $l @var array $justif  Bloc « Justificatifs » de la page d'une opération bancaire (documents SharePoint). */
$lienDoc = static function (array $d): string {
    $nom = (string) ($d['nom'] ?? '');
    if ($nom === '') {
        return '<em>document retiré de SharePoint</em>';
    }
    $titre = e(dirname((string) $d['chemin']));
    $lire = ' <a class="btn btn-petit" href="' . e(url('/justificatifs/' . $d['item_id'] . '/texte')) . '">Texte</a>';
    return ($d['web_url']
        ? '<a href="' . e((string) $d['web_url']) . '" target="_blank" rel="noopener" title="' . $titre . '">' . e($nom) . '</a>'
        : '<span title="' . $titre . '">' . e($nom) . '</span>') . $lire;
};
$formRelier = static function (string $item, string $libelle) use ($l): string {
    return '<form method="post" action="' . e(url('/banque/ligne/' . $l['id'] . '/justificatif')) . '" class="en-ligne">' . csrf_field()
        . '<input type="hidden" name="item" value="' . e($item) . '"><button class="btn btn-petit" type="submit">' . icon('check') . ' ' . e($libelle) . '</button></form>';
};
?>
<section class="fiche" id="justificatifs">
    <h2>Justificatifs</h2>
    <?php if (!$justif['configure'] && !$justif['liens']): ?>
        <p class="aide">Les justificatifs de SharePoint ne sont pas encore branchés (voir le README, partie « Justificatifs »).</p>
    <?php else: ?>
        <?php if ($justif['liens']): ?>
            <ul class="liste-justif">
            <?php foreach ($justif['liens'] as $d): ?>
                <li><?= icon('file') ?> <?= $lienDoc($d) ?>
                    <?php if ($d['date_doc']): ?><small class="aide"> · <?= e(dfr((string) $d['date_doc'])) ?></small><?php endif; ?>
                    <small class="aide"> · relié le <?= e(dfr((string) $d['cree_le'])) ?><?= $d['cree_par'] ? ' par ' . e((string) $d['cree_par']) : '' ?></small>
                    <form method="post" action="<?= e(url('/banque/ligne/' . $l['id'] . '/justificatif/retirer')) ?>" class="en-ligne"><?= csrf_field() ?>
                        <input type="hidden" name="item" value="<?= e((string) $d['item_id']) ?>"><button class="btn btn-petit" type="submit"><?= icon('x') ?> Retirer</button></form>
                </li>
            <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="aide">Aucun justificatif relié à cette opération.</p>
        <?php endif; ?>

        <?php if ($justif['propositions']): ?>
            <h3>Proposés</h3>
            <div class="table-cadre"><table>
                <thead><tr><th>Document</th><th>Date</th><th>Pourquoi</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($justif['propositions'] as $pr): $d = $pr['doc']; ?>
                    <tr>
                        <td><?= $lienDoc($d) ?><br><small class="aide"><?= e(dirname((string) $d['chemin'])) ?></small></td>
                        <td><?= $d['date_doc'] ? e(($d['date_approchee'] ? 'mois de ' . substr(dfr((string) $d['date_doc']), 3) : dfr((string) $d['date_doc']))) : '—' ?></td>
                        <td><?= $pr['sur'] ? '<span class="pastille pastille-ok">sûr</span> ' : '' ?><small><?= e(implode(' · ', $pr['raisons'])) ?></small></td>
                        <td><?= $formRelier((string) $d['item_id'], 'Relier') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php elseif ($justif['configure']): ?>
            <p class="aide">Aucun document proposé (ni montant trouvé, ni tiers du libellé dans un nom de fichier, autour de cette date).</p>
        <?php endif; ?>

        <form class="filtres" method="get" action="<?= e(url('/banque/ligne/' . $l['id'])) ?>#justificatifs">
            <div class="champ"><label for="jq">Chercher un document</label><input type="search" id="jq" name="jq" value="<?= e($justif['jq']) ?>" placeholder="Mot du nom, du dossier ou du texte"></div>
            <div class="champ"><label for="jm">Montant</label><input id="jm" name="jm" value="<?= e($justif['jm']) ?>" inputmode="decimal" size="9" placeholder="<?= e(number_format(abs((float) $l['valeur']), 2, ',', '')) ?>"></div>
            <button class="btn" type="submit"><?= icon('search') ?> Chercher</button>
        </form>
        <?php if ($justif['trouves'] !== null): ?>
            <?php if (!$justif['trouves']): ?><p class="vide">Aucun document trouvé.</p><?php else: ?>
            <ul class="liste-justif">
                <?php foreach ($justif['trouves'] as $d): ?>
                    <li><?= $lienDoc($d) ?> <small class="aide"><?= e(dirname((string) $d['chemin'])) ?><?= (int) $d['nb_liens'] ? ' · déjà relié' : '' ?></small> <?= $formRelier((string) $d['item_id'], 'Relier') ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
