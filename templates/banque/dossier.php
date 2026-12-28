<?php /** @var array $comptes @var string $numero @var array $periodes @var string $cle @var string $q @var int $total @var int $remises @var int $page @var int $parPage @var array $fiches @var ?array $etat @var array $sections @var array $types */
$detail = static fn (array $d): string => ($d['section'] ?: '?') . ' / ' . ($d['categorie'] ?: '?') . ' : ' . money(abs((float) $d['valeur']));
?>
<div class="titre-page"><h1>Dossier de ventilation</h1><a class="btn" href="<?= e(url('/banque', ['compte' => $numero, 'filtre' => 'a_ventiler', 'p' => $cle])) ?>">Liste à ventiler</a></div>
<p class="contexte">Pour chaque opération à ventiler : la ventilation proposée, les opérations semblables et les documents probables. Rien n'est enregistré depuis cette page.</p>
<form class="filtres" method="get" action="<?= e(url('/banque/dossier')) ?>">
    <div class="champ"><label for="compte">Compte</label><select id="compte" name="compte"><?php foreach ($comptes as $c): ?><option value="<?= e($c['numero']) ?>"<?= attr($c['numero'] === $numero, 'selected') ?>><?= e($c['nom'] ?: $c['numero']) ?></option><?php endforeach; ?></select></div>
    <div class="champ"><label for="p">Période</label><select id="p" name="p"><option value="toutes">Toutes les opérations</option><?php foreach ($periodes as $pp): ?><option value="<?= e($pp['cle']) ?>"<?= attr($cle === $pp['cle'], 'selected') ?>><?= e($pp['libelle']) ?></option><?php endforeach; ?></select></div>
    <div class="champ"><label for="q">Libellé</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Pour traiter un même tiers d'un coup"></div>
    <button class="btn" type="submit"><?= icon('search') ?> Afficher</button>
</form>
<p class="aide"><strong><?= $total ?> opération(s) à ventiler</strong><?php if ($remises): ?> · <?= $remises ?> remise(s) de chèques à part : <a href="<?= e(url('/remises/retrouver')) ?>">les retrouver</a><?php endif; ?></p>
<?php if ($etat && $etat['a_lire']): ?><p class="flash flash-info">Lecture des documents en cours : <?= (int) $etat['a_lire'] ?> PDF encore à lire. Un document absent ici existe peut-être dans SharePoint.</p><?php endif; ?>
<?php if (!$fiches): ?><p class="vide">Rien à ventiler.</p><?php endif; ?>

<?php foreach ($fiches as $f): $l = $f['ligne']; $base = '/banque/ligne/' . $l['id'];
    $surs = array_values(array_map(static fn ($x) => (string) $x['doc']['item_id'], array_filter($f['docs'], static fn ($x) => $x['sur'])));
    $param = ['retour' => 'dossier'] + (count($surs) === 1 ? ['docs' => $surs] : []); ?>
<article class="fiche dossier-op" id="op<?= (int) $l['id'] ?>">
    <h2>Opération <?= (int) $l['id'] ?> · <?= e(dfr((string) $l['date_operation'])) ?> · <?= e(money($l['valeur'])) ?></h2>
    <p><?= (float) $l['valeur'] < 0 ? 'Dépense' : 'Recette' ?> : <?= e((string) $l['libelle']) ?><?= $l['observation'] ? ' <span class="aide">(' . e((string) $l['observation']) . ')</span>' : '' ?></p>

    <h3>Ventilation proposée</h3>
    <?php if ($pr = $f['proposition']): ?>
        <ul><?php foreach (Ascs\Domain\Banque::repartir($pr, (float) $l['valeur']) as $k => $m): $x = $pr['lignes'][$k]; ?><li><?= e(($sections[$x['section_principale_id']] ?? '?') . ' / ' . ($types[$x['type_compte_id']] ?? '?') . ' : ' . money(abs($m))) ?></li><?php endforeach; ?></ul>
        <p class="aide"><?= isset($pr['regle']) ? 'D\'après la règle « ' . e($pr['observation']) . ' »' : 'D\'après les deux dernières opérations au même libellé' ?>.</p>
    <?php else: ?><p class="aide">Aucune ventilation automatique.</p><?php endif; ?>
    <?php if ($f['boutons']): ?><p>Boutons possibles : <?php foreach ($f['boutons'] as $b): ?><a class="btn btn-petit" href="<?= e(url($base, ['regle' => $b['id']] + $param)) ?>"><?= e($b['libelle']) ?></a> <?php endforeach; ?></p><?php endif; ?>

    <?php if ($f['precedentes']): ?>
    <h3>Opérations semblables déjà ventilées</h3>
    <ul><?php foreach ($f['precedentes'] as $x): ?><li><a href="<?= e(url('/banque/ligne/' . $x['id'])) ?>"><?= e(dfr((string) $x['date_operation'])) ?></a> · <?= e(money($x['valeur'])) ?> · <?= e((string) $x['libelle']) ?> → <strong><?= e(implode(' + ', array_map($detail, $x['details']))) ?></strong><?= $x['meme'] ? '' : ' <span class="aide">(libellé différent, un mot commun)</span>' ?></li><?php endforeach; ?></ul>
    <?php endif; ?>

    <h3>Documents</h3>
    <?php foreach ($f['liens'] as $d): ?><p>Déjà relié : <?= $d['nom'] ? '<a href="' . e(url('/justificatifs/' . $d['item_id'] . '/texte')) . '">' . e((string) $d['nom']) . '</a>' : '<em>document retiré de SharePoint</em>' ?></p><?php endforeach; ?>
    <?php foreach ($f['docs'] as $x): $d = $x['doc']; ?>
    <div class="doc-probable">
        <p><strong><a href="<?= e(url('/justificatifs/' . $d['item_id'] . '/texte')) ?>"><?= e((string) $d['nom']) ?></a></strong> <?= $x['sur'] ? '<span class="pastille pastille-ok">sûr</span>' : '<span class="pastille pastille-reste">à vérifier</span>' ?><br>
        <small class="aide"><?= e(dirname((string) $d['chemin'])) ?> · <?= e(implode(' · ', $x['raisons'])) ?></small></p>
        <?php if ($d['ocr']): ?><p><small>Lu sur la facture : <?= e(implode(' · ', array_filter([(string) $d['ocr']['fournisseur'], $d['ocr']['date_facture'] ? dfr((string) $d['ocr']['date_facture']) : '', $d['ocr']['numero'] ? 'n° ' . $d['ocr']['numero'] : '', $d['ocr']['total'] !== null ? 'total ' . money($d['ocr']['total']) : '']))) ?></small></p><?php endif; ?>
        <?php if ((string) $x['texte'] !== ''): ?><pre class="texte-doc"><?= e(mb_strimwidth((string) $x['texte'], 0, 900, '…')) ?></pre><?php else: ?><p class="aide"><?= $x['texte'] === null ? 'Texte pas encore lu : ouvrir le document.' : 'Scan sans texte : ouvrir le document pour le lire par OCR.' ?></p><?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php if (!$f['docs'] && !$f['liens']): ?><p class="aide">Aucun document probable. <?php if ($f['mots']): ?><a href="<?= e(url('/justificatifs', ['q' => $f['mots'][0]])) ?>">Chercher « <?= e($f['mots'][0]) ?> »</a> · <?php endif; ?><a href="<?= e(url('/justificatifs', ['montant' => number_format(abs((float) $l['valeur']), 2, ',', '')])) ?>">Chercher le montant</a></p><?php endif; ?>
    <p><a class="btn btn-principal" href="<?= e(url($base, $param)) ?>">Ventiler l'opération <?= (int) $l['id'] ?></a></p>
</article>
<?php endforeach; ?>
<?= pagination('/banque/dossier', array_filter(['compte' => $numero, 'p' => $cle, 'q' => $q]), $page, $total, $parPage) ?>
