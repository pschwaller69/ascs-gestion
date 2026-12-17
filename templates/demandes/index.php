<div class="titre-page">
    <h1>Demandes en ligne</h1>
    <a class="btn" href="<?= e(url('/parametres/en-ligne')) ?>">Réglages</a> <a class="btn" href="<?= e(url('/en-ligne')) ?>">QR codes</a>
</div>
<nav class="sous-onglets" aria-label="Demandes">
    <a href="<?= e(url('/demandes')) ?>"<?= $vue === 'a_traiter' ? ' aria-current="page"' : '' ?>>À traiter (<?= (int) $compteurs['a_traiter'] ?>)</a>
    <a href="<?= e(url('/demandes', ['vue' => 'valide'])) ?>"<?= $vue === 'valide' ? ' aria-current="page"' : '' ?>>Validées (<?= (int) $compteurs['valide'] ?>)</a>
    <a href="<?= e(url('/demandes', ['vue' => 'refuse'])) ?>"<?= $vue === 'refuse' ? ' aria-current="page"' : '' ?>>Refusées (<?= (int) $compteurs['refuse'] ?>)</a>
</nav>
<?php if (!$liste): ?>
    <p class="vide"><?= $vue === 'a_traiter' ? 'Aucune demande à traiter.' : 'Rien ici pour l\'instant.' ?></p>
<?php else: ?>
<div class="table-cadre"><table>
    <thead><tr><th>Reçue le</th><th>Type</th><th>Personne</th><th>Activités</th><th>Référence</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($liste as $d): ?>
        <tr>
            <td><?= e(dfr($d['cree_le'])) ?> <small class="aide"><?= e(substr((string) $d['cree_le'], 11, 5)) ?></small></td>
            <td><?= $d['type'] === 'essai' ? '<span class="pastille pastille-niv-C">essai</span>' : 'inscription' ?></td>
            <td><?= e(trim($d['nom'] . ' ' . $d['prenom'])) ?><br><small class="aide"><?= e(dfr($d['date_naissance'])) ?> (<?= e(age_texte($d['date_naissance'], $d['debut_saison'] ?? null)) ?>)<?= $d['nom_parent'] ? ' — parent : ' . e(trim($d['nom_parent'] . ' ' . $d['prenom_parent'])) : '' ?></small></td>
            <td><?= e($d['titres']) ?><?= !empty($d['annee_derniere']) ? '<br><small class="aide">l\'an dernier : ' . e($d['annee_derniere']) . '</small>' : '' ?><?= $d['date_essai'] ? '<br><small class="aide">le ' . e(dfr($d['date_essai'])) . '</small>' : '' ?></td>
            <td><code><?= e($d['reference']) ?></code><?= (float) ($d['paye_en_ligne'] ?? 0) > 0 ? '<br><span class="pastille pastille-ok" title="Payé en ligne sur HelloAsso">payé ' . e(money($d['paye_en_ligne'])) . '</span>' : '' ?></td>
            <td><a class="btn btn-petit<?= $vue === 'a_traiter' ? ' btn-principal' : '' ?>" href="<?= e(url('/demandes/' . $d['id'])) ?>"><?= $vue === 'a_traiter' ? 'Traiter' : 'Voir' ?></a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>

<?php if ($vue === 'a_traiter'): ?>
<h2 id="alerte">Mail des tâches du bureau</h2>
<form class="fiche" method="post" action="<?= e(url('/demandes/alerte')) ?>">
    <?= csrf_field() ?>
    <p class="aide">Un mail par jour, à l'heure réglée, seulement s'il y a quelque chose à faire : inscriptions, cours d'essai ou adhésions HelloAsso à valider (noms et activités) ; remise de chèques le dernier jour coché avant le 1er ou le 15 (et chèques d'une date passée pas encore remis) ; garanties par carte prélevées dans les 15 jours ; changements de cours des animateurs. Les inscriptions non réglées sont rappelées pour information.<?= $alerte['dernier'] ? ' Dernier envoi : ' . e(dfr($alerte['dernier'])) . ' à ' . e(substr($alerte['dernier'], 11, 5)) . '.' : '' ?></p>
    <?= coche('Envoyer le mail automatiquement', 'actif', $alerte['actif']) ?>
    <div class="grille">
        <?= champ('Adresse(s)', 'adresse', $alerte['adresse'], ['maxlength' => 300, 'hint' => 'Plusieurs adresses : séparées par une virgule.']) ?>
        <?= champ('À partir de (heure)', 'heure', (string) $alerte['heure'], ['type' => 'number', 'min' => '0', 'max' => '23', 'class' => 'montant-court']) ?>
    </div>
    <fieldset><legend>Jours</legend><div class="liste-coches">
        <?php foreach (Ascs\Domain\Referentiel::JOURS as $n => $j): ?><?= coche($j, 'jours[]', in_array($n, $alerte['jours'], true), (string) $n) ?><?php endforeach; ?>
    </div></fieldset>
    <div class="actions">
        <button type="submit" class="btn btn-principal"><?= icon('check') ?> Enregistrer</button>
        <button type="submit" name="action" value="envoyer" class="btn">Enregistrer et envoyer maintenant</button>
    </div>
</form>
<?php endif; ?>
