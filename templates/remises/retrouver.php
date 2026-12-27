<?php /** @var list<array<string,mixed>> $lignes */
$ok = array_filter($lignes, static fn ($x) => (bool) $x['cheques']);
$non = array_filter($lignes, static fn ($x) => !$x['cheques']);
?>
<div class="titre-page"><h1>Remises passées en banque</h1><a class="btn" href="<?= e(url('/remises')) ?>">Remises de chèques</a></div>
<p class="contexte">Lignes « REM CHQ » du relevé pas encore ventilées, rapprochées des chèques saisis dans les règlements : même date de pose, regroupés par section, montant exact. Rien n'est enregistré avant votre validation.</p>
<?php if (!$lignes): ?><p class="vide">Toutes les remises de chèques du relevé sont ventilées.</p><?php endif; ?>
<?php if ($ok): ?>
<h2>Retrouvées <small class="aide">(<?= count($ok) ?>)</small></h2>
<p class="aide">Une seule section : cochée d'avance. Plusieurs sections (« à vérifier ») : le montant est juste, mais ouvrez la liste des chèques et cochez si ce sont les bons.</p>
<form method="post" action="<?= e(url('/remises/retrouver')) ?>">
    <?= csrf_field() ?>
    <div class="table-cadre"><table>
        <thead><tr><th><span class="visuellement-cache">Choisir</span></th><th>Banque</th><th>Libellé</th><th class="num">Montant</th><th>Chèques</th><th>Ventilation</th></tr></thead>
        <tbody>
        <?php foreach ($ok as $x): $l = $x['ligne']; ?>
            <tr>
                <td><input type="checkbox" name="lignes[]" value="<?= (int) $l['id'] ?>" <?= attr(count($x['sections']) === 1, 'checked') ?> aria-label="Valider la remise de <?= e(money($l['credit'])) ?> du <?= e(dfr($l['date_operation'])) ?>"></td>
                <td><?= e(dfr($l['date_operation'])) ?></td>
                <td><a href="<?= e(url('/banque/ligne/' . $l['id'])) ?>"><?= e($l['libelle']) ?></a></td>
                <td class="num"><?= e(money($l['credit'])) ?></td>
                <td><details><summary><?= count($x['cheques']) ?>, posés le <?= e(dfr($x['date'])) ?></summary><ul><?php foreach ($x['cheques'] as $c): ?><li><?= e(trim($c['nom'] . ' ' . $c['prenom'])) ?> · <?= e($c['section']) ?> · <?= e(money($c['montant'])) ?></li><?php endforeach; ?></ul></details></td>
                <td><?php foreach ($x['sections'] as $s => $m): ?><?= e($s) ?> : <?= e(money($m)) ?><br><?php endforeach; ?><?= count($x['sections']) > 1 ? '<span class="pastille pastille-reste">à vérifier</span>' : '' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <div class="actions"><button type="submit" class="btn btn-principal"><?= icon('check') ?> Créer ces remises et ventiler</button></div>
</form>
<?php endif; ?>
<?php if ($non): ?>
<h2>Non retrouvées <small class="aide">(<?= count($non) ?>)</small></h2>
<p class="aide">Les chèques saisis ne font pas ce montant, ou plusieurs combinaisons conviennent. Préparez la remise avec les bons chèques et le numéro du bordereau, ou ventilez la ligne à la main.</p>
<div class="table-cadre"><table>
    <thead><tr><th>Banque</th><th>Libellé</th><th class="num">Montant</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($non as $x): $l = $x['ligne']; $j = substr((string) $l['date_operation'], 0, 10); $pose = (int) substr($j, 8, 2) >= 15 ? substr($j, 0, 8) . '15' : substr($j, 0, 8) . '01'; ?>
        <tr><td><?= e(dfr($l['date_operation'])) ?></td><td><?= e($l['libelle']) ?></td><td class="num"><?= e(money($l['credit'])) ?></td>
            <td><a class="btn btn-petit" href="<?= e(url('/remises/nouvelle', ['date' => $pose])) ?>">Chèques du <?= e(dfr($pose)) ?></a> <a class="btn btn-petit" href="<?= e(url('/banque/ligne/' . $l['id'])) ?>">Ventiler à la main</a></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
