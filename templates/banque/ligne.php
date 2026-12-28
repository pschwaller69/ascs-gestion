<?php /** @var array $l @var ?array $proposition @var ?string $err @var ?array $saisie @var array $sections @var array $types @var array $justif @var ?array $boutons @var ?string $bouton */
$boutons ??= [];
$bouton ??= null;
$neg = (float) $l['valeur'] < 0;
$lignes = $saisie ?? array_map(static fn ($d) => ['section_principale_id' => $d['section_principale_id'], 'type_compte_id' => $d['type_compte_id'],
    'montant' => number_format(abs((float) $d['valeur']), 2, ',', ''), 'observation' => $d['observation']], $l['details']);
if (!$lignes && $proposition) {
    foreach (Ascs\Domain\Banque::repartir($proposition, (float) $l['valeur']) as $k => $m) {
        $pl = $proposition['lignes'][$k];
        $lignes[] = ['section_principale_id' => $pl['section_principale_id'], 'type_compte_id' => $pl['type_compte_id'], 'montant' => number_format(abs($m), 2, ',', ''), 'observation' => count($proposition['lignes']) > 1 && !empty($pl['libelle']) ? $pl['libelle'] : $pl['observation']];
    }
}
// Rien de proposé : le montant entier sur la première ligne (le plus souvent une seule section)
if (!$lignes && !$l['virement_interne']) {
    $lignes[] = ['section_principale_id' => '', 'type_compte_id' => '', 'montant' => number_format(abs((float) $l['valeur']), 2, ',', ''), 'observation' => ''];
}
$lignes = array_pad($lignes, max(3, count($lignes) + 1), ['section_principale_id' => '', 'type_compte_id' => '', 'montant' => '', 'observation' => '']);
$lecture = false;
?>
<div class="titre-page"><h1><?= $neg ? 'Dépense' : 'Recette' ?> du <?= e(dfr($l['date_operation'])) ?></h1><a class="btn" href="<?= e(url('/banque', $liste = Ascs\Web\Controllers\BanqueController::liste((string) $l['numero_compte']))) ?>"><?= ($liste['filtre'] ?? '') === 'a_ventiler' ? 'Retour à la liste à ventiler' : 'Retour au compte' ?></a></div>
<p class="contexte"><strong><?= e(money($l['valeur'])) ?></strong> · <?= e($l['libelle']) ?></p>
<?php if (str_starts_with(mb_strtoupper((string) $l['libelle']), 'REM CHQ') && !$l['details']): ?><p class="flash flash-info"><a href="<?= e(url('/remises/retrouver')) ?>">Retrouver les chèques de cette remise</a> : la ventilation par section se fait toute seule.</p><?php endif; ?>
<?php if ($err): ?><p class="flash flash-erreur" role="alert"><?= e($err) ?></p><?php endif; ?>
<?php if ($proposition && !$l['details']): ?><p class="flash flash-info"><?= isset($proposition['regle']) ? 'Ventilation proposée par la règle d\'affectation « ' . e($proposition['observation']) . ' »' : 'Ventilation proposée d\'après les opérations précédentes au même libellé' ?> : vérifiez puis enregistrez.</p><?php endif; ?>
<?php if ($bouton): ?><p class="flash flash-info">Ventilation remplie par le bouton « <?= e($bouton) ?> » : vérifiez puis enregistrez.</p><?php endif; ?>
<?php if ($boutons): $sugg = array_filter($boutons, static fn ($b) => $b['suggeree']); $autres = array_filter($boutons, static fn ($b) => !$b['suggeree']);
    $lien = static fn ($b) => '<a class="btn btn-petit" href="' . e(url('/banque/ligne/' . $l['id'], array_filter(['regle' => $b['id'], 'retour' => ($_GET['retour'] ?? '') === 'dossier' ? 'dossier' : null, 'docs' => array_values(array_filter((array) ($_GET['docs'] ?? []), 'is_string'))]))) . '">' . e($b['libelle']) . '</a>'; ?>
<section class="boutons-ventilation" aria-label="Ventilation rapide">
    <p><strong>Ventilation rapide</strong> <span class="aide">— un clic remplit la ventilation ci-dessous.</span>
        <?= $sugg ? implode(' ', array_map($lien, $sugg)) : '' ?></p>
    <?php if ($autres): ?><details><summary><?= $sugg ? 'Autres boutons' : 'Boutons' ?> (<?= count($autres) ?>)</summary><p><?= implode(' ', array_map($lien, $autres)) ?></p></details><?php endif; ?>
</section>
<?php endif; ?>
<?php if ($app->transition()): ?><p class="flash flash-info">Mode essai : vous pouvez modifier la ventilation pour tester. WinDev reste la référence : le prochain import WinDev remettra sa ventilation à la place.</p><?php endif; ?>
<form class="fiche" method="post" action="<?= e(url('/banque/ligne/' . $l['id'])) ?>" id="form-ventilation" data-total="<?= e(number_format(abs((float) $l['valeur']), 2, '.', '')) ?>">
    <?= csrf_field() ?>
    <table class="table-ventilation">
        <thead><tr><th>Section principale</th><th>Catégorie</th><th class="num">Montant</th><th>Observation</th></tr></thead>
        <tbody>
        <?php foreach ($lignes as $k => $v): ?>
            <tr>
                <td><label class="etiquette-mobile" for="v<?= $k ?>s">Section<span class="visuellement-cache">, ligne <?= $k + 1 ?></span></label><select id="v<?= $k ?>s" name="v[<?= $k ?>][section_principale_id]"<?= $lecture ? ' disabled' : '' ?>><option value="">—</option><?php foreach ($sections as $id => $t): ?><option value="<?= (int) $id ?>"<?= attr((string) $id === (string) $v['section_principale_id'], 'selected') ?>><?= e($t) ?></option><?php endforeach; ?></select></td>
                <td><label class="etiquette-mobile" for="v<?= $k ?>t">Catégorie<span class="visuellement-cache">, ligne <?= $k + 1 ?></span></label><select id="v<?= $k ?>t" name="v[<?= $k ?>][type_compte_id]"<?= $lecture ? ' disabled' : '' ?>><option value="">—</option><?php foreach ($types as $id => $t): ?><option value="<?= (int) $id ?>"<?= attr((string) $id === (string) $v['type_compte_id'], 'selected') ?>><?= e($t) ?></option><?php endforeach; ?></select></td>
                <td class="num"><label class="etiquette-mobile" for="v<?= $k ?>m">Montant<span class="visuellement-cache">, ligne <?= $k + 1 ?></span></label><input id="v<?= $k ?>m" name="v[<?= $k ?>][montant]" value="<?= e((string) $v['montant']) ?>" inputmode="decimal" size="9" data-montant-ventilation<?= $lecture ? ' disabled' : '' ?>></td>
                <td><label class="etiquette-mobile" for="v<?= $k ?>o">Observation<span class="visuellement-cache">, ligne <?= $k + 1 ?></span></label><input id="v<?= $k ?>o" name="v[<?= $k ?>][observation]" value="<?= e((string) $v['observation']) ?>" maxlength="255"<?= $lecture ? ' disabled' : '' ?>></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="aide" id="reste-ventilation" aria-live="polite">Montants sans signe : <?= $neg ? 'une dépense' : 'une recette' ?> de <?= e(money(abs((float) $l['valeur']))) ?> à répartir.</p>
    <?= champ('Observation de l\'opération', 'observation', (string) $l['observation'], ['maxlength' => 255, 'readonly' => $lecture]) ?>
    <?php if ($lecture): ?><p><?= $l['virement_interne'] ? 'Virement interne (ni recette ni dépense).' : '' ?></p><?php else: ?><?= coche('Virement interne (entre deux comptes de l\'association : ni recette ni dépense)', 'virement_interne', (bool) $l['virement_interne']) ?><?php endif; ?>
    <?php $docsCoches = array_filter((array) ($_POST['docs'] ?? $_GET['docs'] ?? []), 'is_string');
    if ($justif['propositions'] && !Ascs\Web\ModeTest::actif()): ?>
    <fieldset class="docs-ventilation"><legend>Relier aussi un justificatif</legend>
        <?php foreach ($justif['propositions'] as $pr): ?>
        <label><input type="checkbox" name="docs[]" value="<?= e((string) $pr['doc']['item_id']) ?>"<?= attr(in_array((string) $pr['doc']['item_id'], $docsCoches, true), 'checked') ?>> <?= e((string) $pr['doc']['nom']) ?> <small class="aide"><?= $pr['sur'] ? 'sûr · ' : '' ?><?= e(implode(' · ', $pr['raisons'])) ?></small></label>
        <?php endforeach; ?>
    </fieldset>
    <?php endif; ?>
    <?php if (($_POST['retour'] ?? $_GET['retour'] ?? '') === 'dossier'): ?><input type="hidden" name="retour" value="dossier"><?php endif; ?>
    <?php if (!$lecture): ?><div class="actions"><button type="submit" class="btn btn-principal"><?= icon('check') ?> Enregistrer la ventilation</button> <button type="submit" class="btn" name="suite" value="1">Enregistrer et ouvrir la suivante</button></div><?php endif; ?>
</form>
<?php if ($l['details'] && !$l['virement_interne']): ?><p><a class="btn btn-petit" href="<?= e(url('/banque/regles', ['depuis' => $l['id']])) ?>#formulaire"><?= icon('plus') ?> Faire un bouton de cette ventilation</a> <span class="aide">pour la retrouver en un clic sur les prochaines opérations.</span></p><?php endif; ?>
<?php if ($l['ligne_import']): ?><p class="aide">Ligne du relevé : <code><?= e($l['ligne_import']) ?></code></p><?php endif; ?>
<?php require __DIR__ . '/_justificatifs.php'; ?>
