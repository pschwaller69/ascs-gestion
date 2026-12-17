<?php /** @var array $lignes @var int $total @var int $echecs */ $types = Ascs\Domain\JournalMails::TYPES; ?>
<div class="titre-page"><h1>Mails envoyés <small><?= (int) $total ?><?= $echecs ? ' · ' . (int) $echecs . ' en échec' : '' ?></small></h1></div>
<p class="contexte">Tous les mails partis de l'application : factures, confirmations des demandes en ligne, devis coupon, liens des animateurs, rappels des chèques de caution, tâches du bureau, mailings (le détail d'un mailing est aussi dans Mail &gt; Envois).</p>
<form class="filtres" method="get" action="<?= e(url('/mails/envoyes')) ?>" role="search">
    <div class="champ"><label for="q">Destinataire, objet ou adhérent</label><input type="search" id="q" name="q" value="<?= e($q) ?>"></div>
    <div class="champ"><label for="type">Type</label>
        <select id="type" name="type"><?php foreach ($types as $k => $lib): ?><option value="<?= e($k) ?>"<?= attr($type === $k, 'selected') ?>><?= e($lib) ?></option><?php endforeach; ?></select></div>
    <div class="champ"><label for="etat">État</label>
        <select id="etat" name="etat"><option value="">Tous</option><option value="ok"<?= attr($etat === 'ok', 'selected') ?>>Envoyés</option><option value="echec"<?= attr($etat === 'echec', 'selected') ?>>En échec</option></select></div>
    <div class="champ"><label for="du">Du</label><input type="date" id="du" name="du" value="<?= e($du) ?>"></div>
    <div class="champ"><label for="au">Au</label><input type="date" id="au" name="au" value="<?= e($au) ?>"></div>
    <button class="btn" type="submit"><?= icon('search') ?> Filtrer</button>
</form>
<?php if (!$lignes): ?><p class="vide">Aucun mail ne correspond.</p><?php else: ?>
<div class="table-cadre"><table>
    <thead><tr><th>Date</th><th>Type</th><th>Destinataire</th><th>Objet</th><th>Adhérent</th><th>État</th><th>Par</th></tr></thead>
    <tbody>
    <?php foreach ($lignes as $l): ?>
        <tr>
            <td><?= e(dfr($l['date_envoi'])) ?> <small class="aide"><?= e(substr((string) $l['date_envoi'], 11, 5)) ?></small></td>
            <td><?= e($types[$l['type']] ?? '') ?></td>
            <td><?= e($l['destinataire']) ?></td>
            <td><?= e($l['objet']) ?></td>
            <td><?= $l['adherent_id'] ? '<a href="' . e(url('/inscriptions/' . $l['inscription_id'])) . '">' . e(trim($l['nom'] . ' ' . $l['prenom'])) . '</a>' : '' ?></td>
            <td><?= $l['ok'] ? '<span class="pastille pastille-ok">envoyé</span>' : '<span class="pastille pastille-reste" title="' . e((string) $l['erreur']) . '">échec</span><br><small class="aide">' . e(mb_strimwidth((string) $l['erreur'], 0, 120, '…')) . '</small>' ?></td>
            <td><small class="aide"><?= e($l['par']) ?></small></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?= pagination('/mails/envoyes', ['q' => $q, 'type' => $type, 'etat' => $etat, 'du' => $du, 'au' => $au], $page, $total, $parPage) ?>
<?php endif; ?>
