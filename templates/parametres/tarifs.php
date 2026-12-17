<?php /** @var array $saisons @var array $reductions @var ?array $red @var array $err @var array $sections @var array $exclues @var array $v @var ?array $enCours */ ?>
<div class="titre-page"><h1>Tarifs et réductions</h1>
    <a class="btn btn-principal" href="<?= e(url('/parametres/tarifs/imprimer')) ?>" target="_blank" rel="noopener"><?= icon('file') ?> Feuille des tarifs (A4)</a></div>
<p class="contexte">Le tarif d'une section (Paramétrage &gt; Sections) est le tarif extérieur, adhésion et frais de dossier compris. Habitants de Rillieux : −10 €, sauf les sections cochées ci-dessous. Pendant une période de réduction, le pourcentage s'applique au tarif <strong>hors adhésion et frais de dossier</strong>, arrondi à l'euro inférieur. Seul le montant proposé change (bureau, demandes en ligne, formulaire public) : les inscriptions déjà saisies ne bougent pas.</p>

<h2 id="frais">Adhésion et frais de dossier</h2>
<form method="post" action="<?= e(url('/parametres/tarifs/frais')) ?>" class="fiche">
    <?= csrf_field() ?>
    <div class="table-cadre"><table class="table-reglages">
        <thead><tr><th>Saison</th><th>Adhésion</th><th>Frais de dossier Rillieux</th><th>Frais de dossier extérieurs</th></tr></thead>
        <tbody>
        <?php foreach ($saisons as $s): $f = $s['frais']; $sid = (int) $s['id']; ?>
            <tr><td><?= e($s['titre']) ?><?= $f['regle'] ? '' : ' <span class="aide">(valeurs par défaut)</span>' ?></td>
                <?php foreach (['adhesion' => 'Adhésion', 'rillieux' => 'Frais Rillieux', 'exterieur' => 'Frais extérieurs'] as $k => $lib): ?>
                <td><input type="text" name="frais[<?= $sid ?>][<?= $k ?>]" value="<?= e(number_format((float) $f[$k], 2, ',', '')) ?>" inputmode="decimal" class="montant-court" aria-label="<?= e($lib . ' ' . $s['titre']) ?>"> €</td>
                <?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="aide">Servent aussi au résultat par section (frais reversés au fonctionnement) et à l'export du comptable.</p>
    <div class="actions"><button type="submit" class="btn btn-principal"><?= icon('check') ?> Enregistrer les frais</button></div>
</form>

<h2 id="rillieux">Réduction Rillieux (−10 €)</h2>
<form method="post" action="<?= e(url('/parametres/tarifs/rillieux')) ?>" class="fiche">
    <?= csrf_field() ?>
    <fieldset>
        <legend>Même tarif pour tous (pas de réduction pour les habitants de Rillieux)</legend>
        <p class="aide">Un tarif de 10 € ou moins (séance à l'unité…) n'est jamais réduit.</p>
        <div class="liste-coches">
        <?php foreach ($sections as $s): ?><input type="hidden" name="affichees[]" value="<?= (int) $s['id'] ?>"><?= coche($s['titre'] . ' (' . money($s['montant']) . ')', 'sans_rillieux[]', in_array((int) $s['id'], $sansRillieux, true), (string) $s['id']) ?><?php endforeach; ?>
        </div>
    </fieldset>
    <div class="actions"><button type="submit" class="btn btn-principal"><?= icon('check') ?> Enregistrer</button></div>
</form>

<h2 id="reductions">Réductions par période</h2>
<?php if ($enCours): ?><p class="flash flash-info">En ce moment : <strong><?= e($enCours['libelle']) ?></strong> (−<?= e(Ascs\Domain\Reductions::pct($enCours['pourcentage'])) ?> %).</p><?php endif; ?>
<div class="table-cadre"><table>
    <thead><tr><th>Réduction</th><th>Du</th><th>Au</th><th>%</th><th>Sans réduction</th><th></th></tr></thead>
    <tbody>
    <?php $noms = array_column($sections, 'titre', 'id'); ?>
    <?php foreach ($reductions as $r): ?>
        <tr<?= $enCours && $enCours['id'] === $r['id'] ? ' class="ligne-active"' : '' ?>>
            <td><?= e($r['libelle']) ?></td><td><?= e(dfr($r['du'])) ?></td><td><?= $r['au'] ? e(dfr($r['au'])) : 'fin de saison…' ?></td>
            <td>−<?= e(Ascs\Domain\Reductions::pct($r['pourcentage'])) ?> %</td>
            <?php $ex = array_values(array_filter(array_map(static fn ($id) => $noms[$id] ?? null, $r['exclues']))); ?>
            <td><?php if (!$ex): ?>—<?php else: ?><details><summary><?= count($ex) ?> section<?= count($ex) > 1 ? 's' : '' ?></summary><small><?= e(implode(', ', $ex)) ?></small></details><?php endif; ?></td>
            <td class="actions-ligne">
                <a class="btn btn-petit" href="<?= e(url('/parametres/tarifs/reductions/' . $r['id'])) ?>#form-reduction">Modifier</a>
                <form method="post" action="<?= e(url('/parametres/tarifs/reductions/' . $r['id'] . '/supprimer')) ?>" class="en-ligne"><?= csrf_field() ?><button type="submit" class="btn btn-petit">Supprimer</button></form>
            </td></tr>
    <?php endforeach; ?>
    <?php if (!$reductions): ?><tr><td colspan="6">Aucune réduction.</td></tr><?php endif; ?>
    </tbody>
</table></div>

<form id="form-reduction" method="post" action="<?= e(url($red ? '/parametres/tarifs/reductions/' . $red['id'] : '/parametres/tarifs/reductions')) ?>" class="fiche">
    <?= csrf_field() ?>
    <h3><?= $red ? 'Modifier « ' . e($red['libelle']) . ' »' : 'Nouvelle réduction' ?></h3>
    <div class="grille">
        <?= champ('Nom', 'libelle', $v['libelle'], ['maxlength' => 80, 'hint' => 'Ex. « Inscription en cours d\'année », « Fin de saison ». Affiché sur le formulaire public.']) ?>
        <?= champ('À partir du', 'du', $v['du'], ['type' => 'date', 'required' => true, 'error' => $err['du'] ?? null, 'hint' => 'Date de l\'inscription (ou de la demande en ligne).']) ?>
        <?= champ('Jusqu\'au (inclus)', 'au', $v['au'], ['type' => 'date', 'error' => $err['au'] ?? null, 'hint' => 'Vide : sans fin. Si deux périodes se chevauchent, celle qui commence le plus tard s\'applique.']) ?>
        <?= champ('Réduction (%)', 'pourcentage', $v['pourcentage'], ['required' => true, 'inputmode' => 'decimal', 'error' => $err['pourcentage'] ?? null, 'class' => 'montant-court']) ?>
    </div>
    <fieldset>
        <legend>Sections sans réduction</legend>
        <p class="aide">Cochées par défaut : cartes de séances, jogging, bénévole et conseil d'administration.</p>
        <div class="liste-coches">
        <?php foreach ($sections as $s): ?><?= coche($s['titre'], 'exclues[]', in_array((int) $s['id'], $exclues, true), (string) $s['id']) ?><?php endforeach; ?>
        </div>
    </fieldset>
    <div class="actions">
        <button type="submit" class="btn btn-principal"><?= icon('check') ?> Enregistrer la réduction</button>
        <?php if ($red): ?><a class="btn" href="<?= e(url('/parametres/tarifs')) ?>">Annuler</a><?php endif; ?>
    </div>
</form>
