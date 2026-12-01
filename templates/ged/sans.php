<?php /** @var array $comptes @var string $numero @var array $periodes @var ?array $periode @var string $sens @var array $liste @var int $total @var bool $configure */
$nbSurs = count(array_filter($liste, static fn ($x) => $x['proposition'] && $x['proposition']['sur']));
$cache = ['compte' => $numero, 'p' => $periode['cle'] ?? '', 'sens' => $sens];
?>
<div class="titre-page">
    <h1>Opérations sans justificatif</h1>
    <div class="actions-titre"><a class="btn" href="<?= e(url('/justificatifs')) ?>"><?= icon('search') ?> Rechercher un document</a></div>
</div>
<p class="contexte">Opérations du compte qui n'ont encore aucun justificatif relié (virements internes exclus), avec le document le plus probable trouvé dans SharePoint. Les liens restent après un import WinDev.</p>
<?php if (!$configure): ?><p class="flash flash-info">Les justificatifs de SharePoint ne sont pas encore branchés : aucune proposition (voir le README, partie « Justificatifs »).</p><?php endif; ?>

<form class="filtres" method="get" action="<?= e(url('/justificatifs/sans')) ?>">
    <div class="champ"><label for="compte">Compte</label><select id="compte" name="compte">
        <?php foreach ($comptes as $c): ?><option value="<?= e($c['numero']) ?>"<?= attr($c['numero'] === $numero, 'selected') ?>><?= e($c['nom'] ?: 'Compte ' . $c['numero']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="champ"><label for="p">Période</label><select id="p" name="p">
        <?php foreach ($periodes as $pp): ?><option value="<?= e($pp['cle']) ?>"<?= attr($periode && $periode['cle'] === $pp['cle'], 'selected') ?>><?= e($pp['libelle']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="champ"><label for="sens">Afficher</label><select id="sens" name="sens">
        <?php foreach (['' => 'Recettes et dépenses', 'debit' => 'Dépenses', 'credit' => 'Recettes'] as $k => $lib): ?><option value="<?= e($k) ?>"<?= attr($sens === $k, 'selected') ?>><?= e($lib) ?></option><?php endforeach; ?>
    </select></div>
    <button class="btn" type="submit"><?= icon('search') ?> Afficher</button>
</form>

<p class="aide"><?= count($liste) ?> opération(s) sans justificatif<?= $total ? ' sur ' . (int) $total . ' (hors virements internes)' : '' ?><?= $periode ? ' · ' . e(mb_strtolower($periode['libelle'])) : '' ?>.</p>
<?php if ($nbSurs): ?>
<form method="post" action="<?= e(url('/justificatifs/sans')) ?>" class="ligne-reglage"><?= csrf_field() ?>
    <?php foreach ($cache as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
    <span><strong><?= $nbSurs ?></strong> proposition(s) sûre(s) : montant trouvé dans le document, et tiers, remise ou libellé déjà connu.</span>
    <button class="btn btn-principal" type="submit"><?= icon('check') ?> Relier les <?= $nbSurs ?> propositions sûres</button>
</form>
<?php endif; ?>

<?php if (!$liste): ?><p class="vide">Toutes les opérations de la période ont un justificatif.</p><?php else: ?>
<div class="table-cadre"><table>
    <thead><tr><th>Date</th><th>Libellé</th><th class="num">Montant</th><th>Document proposé</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($liste as $x): $l = $x['ligne']; $pr = $x['proposition']; ?>
        <tr>
            <td><?= e(dfr((string) $l['date_operation'])) ?></td>
            <td><a href="<?= e(url('/banque/ligne/' . $l['id'])) ?>#justificatifs"><?= e(mb_strimwidth((string) $l['libelle'], 0, 60, '…')) ?></a></td>
            <td class="num<?= (float) $l['valeur'] < 0 ? '' : ' texte-ok' ?>"><?= e(money($l['valeur'])) ?></td>
            <td><?php if ($pr): $d = $pr['doc']; ?>
                <?= $pr['sur'] ? '<span class="pastille pastille-ok">sûr</span> ' : '' ?><?php if ($d['web_url']): ?><a href="<?= e((string) $d['web_url']) ?>" target="_blank" rel="noopener"><?= e((string) $d['nom']) ?></a><?php else: ?><?= e((string) $d['nom']) ?><?php endif; ?>
                <br><small class="aide"><?= e(implode(' · ', $pr['raisons'])) ?></small>
            <?php else: ?><span class="aide">—</span><?php endif; ?></td>
            <td><?php if ($pr): ?>
                <form method="post" action="<?= e(url('/banque/ligne/' . $l['id'] . '/justificatif')) ?>" class="en-ligne"><?= csrf_field() ?>
                    <input type="hidden" name="item" value="<?= e((string) $pr['doc']['item_id']) ?>"><input type="hidden" name="retour" value="sans">
                    <?php foreach ($cache as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
                    <button class="btn btn-petit" type="submit"><?= icon('check') ?> Relier</button></form>
            <?php else: ?><a class="btn btn-petit" href="<?= e(url('/banque/ligne/' . $l['id'])) ?>#justificatifs">Chercher</a><?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
