<?php use Ascs\Domain\Mailing; use Ascs\Mail\Sms;
/** @var array $c @var array $dest @var array $sectionsNoms @var string $apercu @var array $reglages @var bool $smsPret @var array $retours @var array $pieces */
$retraitSms = ['{prenom}' => '', '{nom}' => '', '{prenom_parent}' => '', '{nom_parent}' => '', '{lien_reinscription}' => '', '{documents}' => ''];
$important = Mailing::sansDesinscription((string) $c['cible']);
$sms = $c['canal'] === 'sms';
$brouillon = $c['statut'] === 'brouillon';
$actifs = array_values(array_filter($dest, static fn ($d) => $d['statut'] !== 'retire'));
$aEnvoyer = array_values(array_filter($dest, static fn ($d) => $d['statut'] === 'a_envoyer'));
$etat = ['brouillon' => 'Brouillon : à vérifier puis valider', 'validee' => 'Validé, à envoyer', 'en_cours' => 'Envoi en cours', 'terminee' => 'Envoi terminé'][$c['statut']] ?? $c['statut'];
?>
<div class="titre-page">
    <h1><?= $sms ? 'SMS' : 'Mail' ?> <?= $c['objet'] ? '« ' . e($c['objet']) . ' »' : '' ?></h1>
    <a class="btn" href="<?= e(url('/mailing')) ?>">Mailings et SMS</a>
</div>
<div class="compteur-envoi" role="status">
    <span class="val"><?= count($actifs) ?></span>
    <span class="lib"><?= $sms ? 'numéro' : 'adresse' ?><?= count($actifs) > 1 ? 's' : '' ?> <?= $brouillon ? 'recevront ce ' . ($sms ? 'SMS' : 'mail') : 'pour cet envoi' ?><?= count($dest) - count($actifs) ? ' · ' . (count($dest) - count($actifs)) . ' retiré(s)' : '' ?><?= $c['envoyes'] ? ' · ' . (int) $c['envoyes'] . ' déjà envoyé(s)' : '' ?></span>
</div>
<p class="contexte"><strong><?= e($etat) ?></strong> · <?= $sms ? '' : ($important ? '<span class="pastille pastille-reste">message important, sans désinscription</span> · ' : 'mail d\'information, avec désinscription · ') ?><?= e(Mailing::CIBLES[$c['cible']] ?? $c['cible']) ?><?= $sectionsNoms ? ' : ' . e(implode(', ', $sectionsNoms)) : '' ?> ·
    <?= count($actifs) ?> destinataire(s)<?= $c['envoyes'] ? ' · ' . (int) $c['envoyes'] . ' envoyé(s)' : '' ?><?= $c['echecs'] ? ' · <span class="texte-erreur">' . (int) $c['echecs'] . ' échec(s)</span>' : '' ?>
    <?= $c['valide_par'] ? ' · validé par ' . e($c['valide_par']) . ' le ' . e(dfr($c['valide_le'])) : '' ?></p>

<?php if ($brouillon): ?>
<form class="fiche" method="post" action="<?= e(url('/mailing/' . $c['id'] . '/modifier')) ?>">
    <?= csrf_field() ?>
    <?php if (!$sms): ?><?= champ('Objet', 'objet', $c['objet'], ['required' => true, 'maxlength' => 200]) ?><?php endif; ?>
    <?= champ('Message', 'texte', $c['texte'], ['type' => 'textarea', 'rows' => $sms ? 4 : 10, 'required' => true, 'hint' => Mailing::aideVariables((string) $c['canal']) . ($sms ? '' : ($important ? ' La raison de l\'envoi est rappelée en bas.' : ' Le lien de désinscription est ajouté en bas.'))]) ?>
    <?php if ($sms): ?><p class="aide" id="compteur-sms" aria-live="polite"></p><?php endif; ?>
    <button type="submit" class="btn">Enregistrer le message</button>
</form>
<?php endif; ?>

<?php if (!$sms && ($brouillon || $pieces)): $joints = array_sum(array_map(static fn ($x) => $x['mode'] === 'joint' ? (int) $x['taille'] : 0, $pieces)); ?>
<section class="fiche" id="pieces">
    <h2>Pièces jointes <small class="aide"><?= count($pieces) ?></small></h2>
    <?php if ($pieces): ?>
        <ul class="liste-simple">
        <?php foreach ($pieces as $x): ?>
            <li><a href="<?= e(url('/document/' . $x['jeton'])) ?>?bureau=1" target="_blank" rel="noopener"><?= e($x['nom']) ?></a> · <?= e(\Ascs\Domain\PiecesMailing::taille((int) $x['taille'])) ?> ·
                <?= $x['mode'] === 'joint' ? '<span class="pastille pastille-ok">jointe au mail</span>' : '<span class="pastille pastille-reste">lien de téléchargement</span>' ?>
                <?= !$brouillon && $x['mode'] === 'lien' ? ' · <small class="aide">' . (int) $x['telechargements'] . ' téléchargement(s)</small>' : '' ?>
                <?php if ($brouillon): ?>
                    <form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/piece/' . $x['id'] . '/retirer')) ?>" class="en-ligne"><?= csrf_field() ?><button class="btn btn-petit" type="submit">Retirer</button></form>
                <?php endif; ?></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php $seuil = \Ascs\Domain\PiecesMailing::SEUIL_JOINT; $reste = max(0, $seuil - $joints); ?>
    <div class="seuils-pieces">
        <p><strong>Pièce jointe</strong> : fichiers jusqu'à <?= e(\Ascs\Domain\PiecesMailing::taille($seuil)) ?> au total par mail (les plus petits d'abord).
            <strong>Lien de téléchargement</strong> : au-delà, et pour tout fichier de plus de <?= e(\Ascs\Domain\PiecesMailing::taille($seuil)) ?>.</p>
        <p>Déjà joint : <?= e(\Ascs\Domain\PiecesMailing::taille($joints)) ?> · place restante : <strong><?= e(\Ascs\Domain\PiecesMailing::taille($reste)) ?></strong>
            — un fichier plus lourd que la place restante partira en lien.</p>
    </div>
    <?php if ($brouillon && count($pieces) < \Ascs\Domain\PiecesMailing::NOMBRE_MAX): ?>
        <form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/piece')) ?>" enctype="multipart/form-data" class="ligne-test">
            <?= csrf_field() ?>
            <input type="file" name="piece" required accept=".pdf,.jpg,.jpeg,.png,.gif,.docx,.xlsx,.odt,.ods,application/pdf,image/*"
                data-seuil-piece="<?= (int) $seuil ?>" data-max-piece="<?= (int) \Ascs\Domain\PiecesMailing::TAILLE_MAX ?>"
                data-tailles="<?= e(json_encode(array_map(static fn ($x) => ['nom' => (string) $x['nom'], 'taille' => (int) $x['taille']], $pieces), JSON_UNESCAPED_UNICODE)) ?>">
            <button type="submit" class="btn">Ajouter le fichier</button>
        </form>
        <p class="aide" id="seuil-choix" aria-live="polite"></p>
    <?php endif; ?>
    <p class="aide">PDF, image, Word, Excel ou LibreOffice, 10 Mo au plus, <?= \Ascs\Domain\PiecesMailing::NOMBRE_MAX ?> fichiers au plus.
        Les liens sont placés à l'endroit de {documents} dans le message, ou à la fin ; l'aperçu ci-dessous montre le mail tel qu'il partira. Un mail léger arrive plus sûrement (moins de spam) et ménage le serveur d'envoi.</p>
</section>
<?php endif; ?>

<section class="fiche">
    <h2>Aperçu<?= $actifs ? ' pour ' . e(trim($actifs[0]['prenom'] . ' ' . $actifs[0]['nom'])) : '' ?></h2>
    <?php if (!$sms): ?><p><strong>Objet :</strong> <?= e($c['objet']) ?><br><strong>De :</strong> <?= e(($reglages['association'] ?: 'ASCS') . ' <' . (Ascs\Documents\Reglages::compteSmtp('mailing') ?? ($reglages['expediteur'] ?: 'adresse d\'envoi à renseigner')) . '>') ?></p><?php endif; ?>
    <pre class="apercu-message"><?= e($apercu) ?></pre>
    <?php if ($sms): ?><p class="aide"><?= mb_strlen($apercu) ?> caractères, <?= Sms::parties($apercu) ?> SMS par destinataire.</p><?php endif; ?>
</section>

<section class="fiche" id="test">
    <h2>Envoyer un test</h2>
    <form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/test')) ?>" class="ligne-test">
        <?= csrf_field() ?>
        <?= champ($sms ? 'Numéros de test' : 'Adresses de test', 'test', $test, ['maxlength' => 400, 'hint' => ($sms ? 'Portables' : 'Mails') . ' séparés par des virgules (5 au plus), gardés pour les prochains tests. Le message part tel quel, préfixé [TEST], personnalisé avec le premier destinataire ; les destinataires de l\'envoi ne reçoivent rien.']) ?>
        <button type="submit" class="btn">Envoyer le test</button>
    </form>
    <?php foreach ($liensTest as $lt): ?><p><a class="btn btn-principal" href="<?= e($lt) ?>">Ouvrir Messages pour le SMS de test (<?= e(substr($lt, 4, strpos($lt, '?') - 4)) ?>)</a></p><?php endforeach; ?>
</section>

<?php if ($brouillon): ?>
<div class="actions">
    <form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/valider')) ?>" data-confirmer="<?= $sms ? 'Valider ce SMS pour ' . count($actifs) . ' destinataire(s) ?' : 'Envoyer ce mail à ' . count($actifs) . ' destinataire(s) ?' ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-principal"<?= $actifs ? '' : ' disabled' ?>><?= icon('check') ?> <?= $sms ? 'Valider le SMS pour ' . count($actifs) . ' numéro(s)' : 'Valider et envoyer à ' . count($actifs) . ' adresse(s)' ?></button>
    </form>
    <form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/supprimer')) ?>" data-confirmer="Supprimer ce brouillon ?">
        <?= csrf_field() ?><button type="submit" class="btn btn-danger">Supprimer le brouillon</button>
    </form>
</div>
<?php elseif ($aEnvoyer && (!$sms || $smsPret)): ?>
<form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/lot')) ?>" class="actions">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-principal">Envoyer le lot suivant (<?= min(count($aEnvoyer), $sms ? Mailing::LOT_SMS : Mailing::LOT_MAIL) ?> sur <?= count($aEnvoyer) ?> restants)</button>
    <span class="aide">Les envois partent par lots pour respecter les limites du serveur ; la tâche automatique s'en charge aussi toutes les 5 minutes.</span>
</form>
<?php elseif ($aEnvoyer && $sms): ?>
<section class="fiche" id="a-envoyer">
    <h2>Envoyer depuis le téléphone de l'association</h2>
    <p>Ouvrez cette page sur le téléphone. Chaque bouton ouvre l'application Messages avec les numéros et le texte ; appuyez sur Envoyer, revenez ici et cochez « envoyé ».
        <strong>Désactivez les messages de groupe (MMS / RCS) dans les réglages de Messages</strong> : sinon les destinataires d'un paquet verraient les numéros des autres. Dans le doute, envoyez un par un.</p>
    <?php require __DIR__ . '/../_sms_groupe.php'; ?>
    <?php foreach (array_chunk($aEnvoyer, 10) as $k => $paquet): $nums = array_map(static fn ($d) => $d['adresse'], $paquet); ?>
        <form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/marquer')) ?>" class="paquet-sms">
            <?= csrf_field() ?>
            <?php foreach ($paquet as $d): ?><input type="hidden" name="ids[]" value="<?= (int) $d['id'] ?>"><?php endforeach; ?>
            <a class="btn btn-principal" data-sms-numeros="<?= e(implode(',', $nums)) ?>" data-sms-texte="<?= e((string) $c['texte']) ?>" href="sms:<?= e(implode(',', $nums)) ?>?body=<?= e(rawurlencode(str_replace(" ,", ",", strtr((string) $c['texte'], $retraitSms)))) ?>">Ouvrir Messages (<?= $k * 10 + 1 ?> à <?= $k * 10 + count($paquet) ?>)</a>
            <button type="submit" class="btn">Paquet envoyé</button>
            <small class="aide"><?= e(implode(', ', array_map(static fn ($d) => trim($d['prenom'] . ' ' . $d['nom']), $paquet))) ?></small>
        </form>
    <?php endforeach; ?>
    <?php if (strtr((string) $c['texte'], $retraitSms) !== (string) $c['texte']): ?>
        <p class="aide">Envoi par paquet : un même texte pour tous, les variables ({prenom}, {nom}, {prenom_parent}…) sont retirées. Pour un texte personnalisé, utilisez l'envoi un par un ci-dessous.</p>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if (!$sms && ($retours || !$brouillon)): ?>
<section class="fiche" id="retours">
    <h2>Retours <small class="aide"><?= count($retours) ?></small></h2>
    <?php if (!$retours): ?>
        <p class="aide">Aucun avis de non-remise ni désinscription reçus pour cet envoi dans la boîte des mailings (relevée toutes les 15 minutes). <a href="<?= e(url('/mailing/retours')) ?>">Tous les retours</a></p>
    <?php else: ?>
        <ul class="liste-simple">
        <?php foreach ($retours as $r): ?>
            <li><strong><?= e(\Ascs\Mail\Retours::TYPES[$r['type']] ?? $r['type']) ?></strong> · <?= e($r['adresse'] ?: $r['de']) ?><?= $r['statut_smtp'] ? ' (' . e($r['statut_smtp']) . ')' : '' ?>
                <?= $r['diagnostic'] ? '<br><small class="aide">' . e(mb_strimwidth((string) $r['diagnostic'], 0, 200, '…')) . '</small>' : '' ?><?= $r['action'] ? '<br><small>' . e($r['action']) . '</small>' : '' ?></li>
        <?php endforeach; ?>
        </ul>
        <p><a href="<?= e(url('/mailing/retours')) ?>">Tous les retours</a></p>
    <?php endif; ?>
</section>
<?php endif; ?>

<h2>Destinataires <small class="aide"><?= count($actifs) ?> sur <?= count($dest) ?></small></h2>
<div class="table-cadre"><table class="table-dest">
    <thead><tr><th class="num">N°</th><th>Nom</th><th><?= $sms ? 'Portable' : 'Mail' ?></th><th>État</th><th><span class="visuellement-cache">Action</span></th></tr></thead>
    <tbody>
    <?php $rang = 0; foreach ($dest as $d): $txt = Mailing::personnaliser((string) $c['texte'], $d, 'sms'); ?>
        <tr id="d<?= (int) $d['id'] ?>"<?= $d['statut'] === 'retire' ? ' class="retire"' : '' ?>>
            <td class="num"><small><?= $d['statut'] === 'retire' ? '—' : ++$rang ?></small></td>
            <td><?= $d['adherent_id'] ? '<a href="' . e(url('/adherents/' . $d['adherent_id'])) . '">' . e(trim($d['nom'] . ' ' . $d['prenom'])) . '</a>' : e(trim($d['nom'] . ' ' . $d['prenom'])) ?></td>
            <td><?= e($d['adresse']) ?></td>
            <td><?= match ($d['statut']) {
                'envoye' => '<span class="pastille pastille-ok">envoyé</span>',
                'echec' => '<span class="pastille pastille-reste">échec</span> <small class="texte-erreur">' . e((string) $d['erreur']) . '</small>',
                'retire' => '<span class="aide">retiré</span>',
                'en_envoi' => '<span class="pastille pastille-reste">envoi interrompu</span> <small class="aide">parti ou non : à vérifier avant de renvoyer</small>',
                default => '<span class="aide">à envoyer</span>',
            } ?></td>
            <td>
                <?php if ($brouillon): ?>
                    <form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/destinataire/' . $d['id'])) ?>"><?= csrf_field() ?><button class="btn btn-petit" type="submit"><?= $d['statut'] === 'retire' ? 'Remettre' : 'Retirer' ?></button></form>
                <?php elseif ($sms && !$smsPret && $d['statut'] === 'a_envoyer'): ?>
                    <form method="post" action="<?= e(url('/mailing/' . $c['id'] . '/marquer')) ?>" class="envoi-un">
                        <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= (int) $d['id'] ?>">
                        <a class="btn btn-petit" href="sms:<?= e($d['adresse']) ?>?&amp;body=<?= e(rawurlencode($txt)) ?>">Ouvrir Messages</a>
                        <button class="btn btn-petit" type="submit">Envoyé</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
