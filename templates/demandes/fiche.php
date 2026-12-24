<?php $debutSaison = ($st = Ascs\Db::partagee()->prepare('SELECT date_debut FROM saison WHERE id = ?')) && $st->execute([(int) $d['saison_id']]) ? (string) $st->fetchColumn() : null; ?>
<?php
$essai = $d['type'] === 'essai';
$creer = $post ? array_map('strval', (array) ($post['creer'] ?? [])) : array_map(static fn ($s) => (string) $s['id'], $d['liste_sections']);
$montants = (array) ($post['montant'] ?? []);
$rillieuxDemande = Ascs\Domain\Tarifs::habitantRillieux($d['ville'] ?? null, $d['code_postal'] ?? null);
?>
<div class="titre-page">
    <h1><?= $essai ? 'Demande de cours d\'essai' : 'Demande d\'inscription' ?> <small>réf. <?= e($d['reference']) ?></small></h1>
    <a class="btn" href="<?= e(url('/demandes')) ?>">Retour à la liste</a>
</div>
<div class="deux-colonnes">
<section class="fiche">
    <h2>Saisi par la personne</h2>
    <table class="infos">
        <tr><th>Reçue le</th><td><?= e(dfr($d['cree_le'])) ?> à <?= e(substr((string) $d['cree_le'], 11, 5)) ?></td></tr>
        <tr><th>Nom</th><td><strong><?= e(trim($d['nom'] . ' ' . $d['prenom'])) ?></strong> (<?= (int) $d['genre'] === 0 ? 'femme' : 'homme' ?>)</td></tr>
        <tr><th>Date de naissance</th><td><?= e(dfr($d['date_naissance'])) ?> — <strong><?= e(age_texte($d['date_naissance'], $debutSaison)) ?></strong></td></tr>
        <?php if ($d['nom_parent']): ?><tr><th>Parent</th><td><?= e(trim($d['nom_parent'] . ' ' . $d['prenom_parent'])) ?></td></tr><?php endif; ?>
        <tr><th>Mail / téléphone</th><td><?= e($d['mail']) ?><br><?= e($d['telephone']) ?></td></tr>
        <tr><th>Adresse</th><td><?= e(trim($d['adresse'] . ' ' . $d['code_postal'] . ' ' . $d['ville'])) ?></td></tr>
        <tr><th><?= $essai ? 'Activité' : 'Activités' ?></th><td><?= e(implode(', ', array_column($d['liste_sections'], 'titre'))) ?></td></tr>
        <?php if ($d['date_essai']): ?><tr><th>Date souhaitée</th><td><?= e(dfr($d['date_essai'])) ?></td></tr><?php endif; ?>
        <tr><th>Saison</th><td><?= e($d['saison']) ?></td></tr>
        <?php if ($d['droit_image'] !== null): ?><tr><th>Droit à l'image</th><td><?= (int) $d['droit_image'] === 1 ? 'oui' : '<strong>non</strong>' ?></td></tr><?php endif; ?>
        <?php if ($d['canal']): ?><tr><th>A connu l'ASCS par</th><td><?= e($d['canal']) ?></td></tr><?php endif; ?>
        <?php if ($d['remarques']): ?><tr><th>Remarque</th><td><?= nl2br(e($d['remarques'])) ?></td></tr><?php endif; ?>
        <?php if ($c = $d['complement'] ?? null): ?>
            <?php if ($c['telephone2']): ?><tr><th>Tél. domicile</th><td><?= e($c['telephone2']) ?></td></tr><?php endif; ?>
            <tr><th>Attestation CE</th><td><?= $c['attestation_ce'] ? '<strong>oui</strong>' : 'non' ?></td></tr>
            <?php if ($c['canal_autre']): ?><tr><th>Connu aussi par</th><td><?= e($c['canal_autre']) ?></td></tr><?php endif; ?>
            <tr><th>Assurance</th><td><?= $c['assurance'] === 'oui' ? '<strong>souscrit</strong>' . ($c['assurance_option'] ? ', option ' . e($c['assurance_option']) : '') : 'ne souscrit pas' ?></td></tr>
            <?php if (!empty($carte) || \Ascs\Domain\CartesPass::concernee((array) ($c['aides'] ?? []))): ?>
            <tr><th>Carte PASS'Région</th><td>
                <?php if (!empty($carte['fichier'])): ?><a href="<?= e(url('/demandes/' . $d['id'] . '/carte')) ?>" target="_blank" rel="noopener"><?php if (str_starts_with((string) $carte['mime'], 'image/') && !in_array($carte['mime'], ['image/heic', 'image/heif'], true)): ?><img src="<?= e(url('/demandes/' . $d['id'] . '/carte')) ?>" alt="Carte PASS'Région envoyée" class="vignette-carte"><?php else: ?>Voir la carte envoyée<?php endif; ?></a><br><?php else: ?>Pas de photo : carte à montrer au bureau.<br><?php endif; ?>
                Code : <?= !empty($carte['code']) ? '<strong class="code-carte">' . e($carte['code']) . '</strong>' : 'non indiqué' ?>
                <?php if (!empty($carte['fichier']) || !empty($carte['code'])): $eff = \Ascs\Domain\CartesPass::effaceeLe($d); ?>
                <p class="aide"><?= $eff !== null ? 'Photo et code effacés automatiquement le ' . e(dfr($eff)) . '.' : 'Photo et code effacés ' . \Ascs\Domain\CartesPass::JOURS_GARDES . ' jours après le traitement de la demande.' ?></p>
                <?php if ($eff !== null): ?><form method="post" action="<?= e(url('/demandes/' . $d['id'] . '/carte/effacer')) ?>"><?= csrf_field() ?><label class="coche"><input type="checkbox" name="confirme" value="1" required> <span>L'aide est demandée, la carte ne sert plus</span></label> <button type="submit" class="btn btn-petit btn-danger">Effacer maintenant</button></form><?php endif; ?>
                <?php endif; ?>
            </td></tr>
            <?php endif; ?>
            <tr><th>Règlement prévu</th><td><?= e(preg_replace('/^Règlement prévu : | ; assurance.*$/u', '', Ascs\Domain\Bulletin::resumeReglement($c))) ?>
                <?php $r = $c['recap']; ?><br><small>Total <?= e(money($r['total'])) ?><?= $r['aides'] ? ', aides ' . e(money(array_sum(array_column($r['aides'], 'montant')))) : '' ?><?= $r['frais'] ? ', frais ANCV ' . e(money($r['frais'])) : '' ?> : reste annoncé <strong><?= e(money($r['reste'])) ?></strong></small></td></tr>
            <?php if (!empty($lienPaiement)): ?>
            <tr><th>Lien de paiement</th><td>
                <a href="<?= e($lienPaiement) ?>" target="_blank" rel="noopener"><?= e($lienPaiement) ?></a>
                <button type="button" class="btn btn-petit" data-copier="<?= e($lienPaiement) ?>">Copier le lien</button>
                <br><small class="aide">À renvoyer à la famille si elle n'a pas payé (session HelloAsso expirée, mail perdu) : chaque ouverture crée un nouveau paiement.</small>
            </td></tr>
            <?php endif; ?>
            <?php if (!empty($paiements)): ?>
            <tr><th>Paiement en ligne</th><td>
                <?php $aPaye = in_array('paye', array_column($paiements, 'statut'), true); $dernier = array_key_last($paiements);
                // Payé : seulement le paiement ; sinon les tentatives en cours et le dernier échec
                foreach ($paiements as $k => $pl): if (($aPaye && $pl['statut'] !== 'paye') || (!$aPaye && $pl['statut'] === 'echec' && $k !== $dernier)) { continue; } ?>
                    <?php if ($pl['statut'] === 'paye'): ?>
                        <span class="pastille pastille-ok">payé</span> <?= e(money($pl['montant'])) ?><?= (int) $pl['fois'] > 1 ? ' en ' . (int) $pl['fois'] . ' fois' : '' ?> le <?= e(dfr(substr((string) $pl['paye_le'], 0, 10))) ?> — commande HelloAsso <?= e((string) $pl['commande_id']) ?>
                        <?php foreach ($pl['echeances'] as $ec): ?><br><small><?= e(dfr(substr((string) $ec['date_paiement'], 0, 10))) ?> : <?= e(money($ec['montant'])) ?> — <?= e(in_array($ec['etat'], Ascs\HelloAsso\Sync::PAYE, true) ? 'encaissé' : (in_array($ec['etat'], Ascs\HelloAsso\Sync::A_VENIR, true) ? 'prélèvement prévu' : 'refusé ou annulé')) ?></small><?php endforeach; ?>
                        <?php foreach ((new Ascs\HelloAsso\PaiementEnLigne($app_pdo ?? Ascs\Db::partagee()))->listeGaranties((int) $d['id'], true) as $ga): ?>
                            <br><small>Garantie <?= e($ga['libelle']) ?> : <?= e(money($ga['montant'])) ?> le <?= e(dfr((string) $ga['date_prevue'])) ?> — <?= e(['prevue' => 'prévue', 'a_annuler' => 'annulation programmée', 'annulee' => 'annulée', 'prelevee' => 'prélevée', 'remboursee' => 'remboursée'][$ga['statut']] ?? $ga['statut']) ?> (<a href="<?= e(url('/garanties')) ?>">suivi des garanties</a>)</small>
                        <?php endforeach; ?>
                        <?php if ($d['statut'] === 'a_traiter'): ?><br><small class="aide">Les règlements HelloAsso seront créés à la validation, partagés entre les activités retenues au prorata de leur montant.</small><?php endif; ?>
                    <?php elseif ($pl['statut'] === 'rembourse'): ?>
                        <span class="pastille">remboursé</span> <?= e(money($pl['montant'])) ?> — <?= e((string) $pl['erreur']) ?><br>
                    <?php elseif ($pl['statut'] === 'cree'): ?>
                        <span class="pastille pastille-reste">commencé</span> paiement ouvert le <?= e(dfr(substr((string) $pl['cree_le'], 0, 10))) ?>, pas encore confirmé par HelloAsso<br>
                    <?php else: ?>
                        <span class="pastille">non abouti</span> <?= e((string) $pl['erreur']) ?><br>
                    <?php endif; ?>
                <?php endforeach; ?>
            </td></tr>
            <?php endif; ?>
            <tr><th>Signature</th><td>« Je soussigné(e) <?= e($c['soussigne']) ?> reconnais avoir pris connaissance du règlement intérieur » — fait à <?= e($c['fait_a'] ?: '?') ?> le <?= e(dfr($c['signe_le'])) ?></td></tr>
        <?php endif; ?>
    </table>
</section>

<section class="fiche">
<?php if ($d['statut'] === 'refuse'): ?>
    <h2>Demande refusée</h2>
    <p>Refusée le <?= e(dfr($d['traite_le'])) ?> par <?= e($d['traite_par']) ?>.</p>
    <form method="post" action="<?= e(url('/demandes/' . $d['id'] . '/retablir')) ?>"><?= csrf_field() ?><button class="btn" type="submit">Remettre à traiter</button></form>
<?php elseif ($d['statut'] === 'valide'): ?>
    <h2>Demande validée</h2>
    <p>Validée le <?= e(dfr($d['traite_le'])) ?> par <?= e($d['traite_par']) ?>.</p>
    <p><a class="btn btn-principal" href="<?= e(url('/adherents/' . $d['adherent_id'], ['onglet' => 'inscriptions'])) ?>">Voir la fiche</a></p>
    <ul><?php foreach ($inscriptions as $i): ?><li><a href="<?= e(url('/inscriptions/' . $i['id'])) ?>"><?= e($i['titre']) ?></a></li><?php endforeach; ?></ul>
<?php else: ?>
    <h2>Validation</h2>
    <?php if ($err): ?><p class="flash flash-erreur" role="alert">Corrigez les points signalés.<?= isset($err['creer']) ? ' ' . e($err['creer']) : '' ?></p><?php endif; ?>
    <form method="post" action="<?= e(url('/demandes/' . $d['id'])) ?>">
        <?= csrf_field() ?>
        <fieldset>
            <legend>Adhérent</legend>
            <?php if (isset($err['adherent'])): ?><p class="msg-erreur"><?= e($err['adherent']) ?></p><?php endif; ?>
            <?php foreach ($candidats as $c): $f = $c['fiche']; ?>
                <label class="choix">
                    <input type="radio" name="adherent" value="<?= (int) $c['id'] ?>"<?= attr($choix === (string) $c['id'], 'checked') ?> data-choix-adherent>
                    <span><a href="<?= e(url('/adherents/' . $c['id'])) ?>" target="_blank" rel="noopener"><?= e(trim($f['nom'] . ' ' . $f['prenom'])) ?></a>
                        <?= $f['date_naissance'] ? '— ' . e(dfr($f['date_naissance'])) . ' (' . e(age_texte($f['date_naissance'], $debutSaison)) . ')' : '' ?>
                        <span class="pastille pastille-niv-<?= e($c['niveau']) ?>"><?= e($niveaux[$c['niveau']]) ?></span>
                        <small class="aide"><?= e(implode(', ', $c['raisons'])) ?></small>
                        <?php $ad = Ascs\Domain\Demandes::texteAnneeDerniere($anneesDernieres[(int) $c['id']] ?? null); ?>
                        <br><small class="annee-derniere"><?= $ad ? 'Saison ' . e($ad) : 'Pas inscrit(e) les saisons précédentes' ?></small></span>
                </label>
            <?php endforeach; ?>
            <label class="choix"><input type="radio" name="adherent" value="nouveau"<?= attr($choix === 'nouveau', 'checked') ?> data-choix-adherent> <span><strong>Nouvelle fiche</strong> (personne absente de la base)</span></label>
            <?php if ($candidats): ?><?= coche('Compléter la fiche choisie avec ces informations (seulement les champs vides)', 'completer', true) ?><?php endif; ?>
            <?php if (!empty($lien) && $changements): $libs = ['mail' => 'Mail', 'telephone1' => 'Téléphone', 'telephone2' => 'Tél. domicile', 'adresse' => 'Adresse', 'code_postal' => 'Code postal', 'ville' => 'Ville', 'nom_parent' => 'Nom du parent', 'prenom_parent' => 'Prénom du parent']; ?>
                <div class="changements-fiche">
                    <p><strong>Coordonnées modifiées par la personne</strong> (fiche de <?= e(trim($lien['prenom'] . ' ' . $lien['nom'])) ?>) :</p>
                    <ul><?php foreach ($changements as $k => [$avant, $apres]): ?><li><?= e($libs[$k] ?? $k) ?> : <s><?= e($avant !== '' ? $avant : '(vide)') ?></s> → <strong><?= e($apres) ?></strong></li><?php endforeach; ?></ul>
                    <?= coche('Mettre à jour la fiche avec ces nouvelles coordonnées', 'maj_fiche', true) ?>
                </div>
            <?php endif; ?>
        </fieldset>
        <fieldset id="nouvelle-fiche"<?= $choix === 'nouveau' ? '' : ' hidden' ?>>
            <legend>Nouvelle fiche</legend>
            <?php foreach ($fiche as $k => $v): if (in_array($k, ['membre_ca', 'attestation_ce', 'refus_mail', 'refus_sms', 'refus_whatsapp', 'adresse_mail_invalide', 'remarques'], true)) { continue; } ?>
                <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
            <?php endforeach; ?>
            <p>La fiche sera créée avec les informations saisies par la personne.</p>
            <?php foreach (['nom', 'prenom', 'genre', 'date_naissance', 'mail', 'telephone1', 'code_postal'] as $k): ?>
                <?php if (isset($err[$k])): ?><p class="msg-erreur"><?= e($err[$k]) ?> (vous pourrez corriger la fiche après validation)</p><?php endif; ?>
            <?php endforeach; ?>
        </fieldset>
        <fieldset>
            <legend><?= $essai ? 'Cours d\'essai' : 'Inscriptions à créer' ?></legend>
            <div class="champ">
                <label for="f_saison_id">Saison</label>
                <select id="f_saison_id" name="saison_id">
                    <?php foreach ($saisons as $s): ?><option value="<?= (int) $s['id'] ?>"<?= attr((string) ($post['saison_id'] ?? $d['saison_id']) === (string) $s['id'], 'selected') ?>><?= e($s['titre']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <?php foreach ($d['liste_sections'] as $s): $sid = (int) $s['id']; $m = $montants[$sid] ?? number_format($essai ? 0 : Ascs\Domain\Tarifs::propose(Ascs\Db::partagee(), $s, $rillieuxDemande, substr((string) ($d['cree_le'] ?? ''), 0, 10) ?: null, (int) ($post['saison_id'] ?? $d['saison_id']) ?: null), 2, ',', ''); ?>
                <div class="ligne-insc<?= isset($err['montant_' . $sid]) ? ' en-erreur' : '' ?>">
                    <label class="coche" for="cr-<?= $sid ?>"><input type="checkbox" id="cr-<?= $sid ?>" name="creer[]" value="<?= $sid ?>"<?= attr(in_array((string) $sid, $creer, true), 'checked') ?>> <span><?= e($s['titre']) ?></span></label>
                    <?php if ($essai): ?><input type="hidden" name="montant[<?= $sid ?>]" value="0"><?= $d['date_essai'] ? '<span class="aide">essai souhaité le ' . e(dfr($d['date_essai'])) . '</span>' : '' ?><?php else: ?>
                    <label class="visuellement-cache" for="m-<?= $sid ?>">Montant pour <?= e($s['titre']) ?></label>
                    <input type="text" id="m-<?= $sid ?>" name="montant[<?= $sid ?>]" value="<?= e($m) ?>" inputmode="decimal" class="montant-court"> €<?php endif; ?>
                    <?php if (!$essai && isset($places[$sid])): $pe = $places[$sid]; ?><span class="aide<?= $pe['inscrits'] >= $pe['places'] ? ' places-depassees' : '' ?>"><?= (int) $pe['inscrits'] ?> inscrits / <?= (int) $pe['places'] ?> places<?= $pe['inscrits'] >= $pe['places'] ? ' : complet, l\'inscription dépassera la capacité de la salle' : '' ?></span><?php endif; ?>
                    <?php if (isset($err['montant_' . $sid])): ?><p class="msg-erreur"><?= e($err['montant_' . $sid]) ?></p><?php endif; ?>
                </div>
            <?php endforeach; ?>
            <p class="aide"><?= $essai ? 'Le cours d\'essai est noté sur l\'activité (liste de présence de l\'animateur, fiche de l\'adhérent), sans inscription.' : 'Montant = tarif complet de la section' . ($rillieuxDemande ? ', avec la réduction Rillieux de 10 € (sauf jogging, marche, bénévole et conseil d\'administration)' : ', tarif extérieur (adresse hors Rillieux)') . '. Les règlements se saisissent ensuite sur chaque inscription (ou arrivent par HelloAsso).' ?></p>
        </fieldset>
        <?php $couponDemande = array_intersect(['coupon_sport', 'coupon_culture'], (array) ($d['complement']['aides'] ?? [])); ?>
        <?php if (!$essai && $couponDemande): ?>
            <?= coche('Envoyer à ' . ($d['mail'] ?: '(pas de mail)') . ' le devis coupon mairie pré-rempli et la procédure de la ville', 'envoyer_devis', $post ? !empty($post['envoyer_devis']) : (bool) $d['mail']) ?>
        <?php endif; ?>
        <div class="actions">
            <button type="submit" class="btn btn-principal" name="suite" value="suivante"><?= icon('check') ?> Valider et passer à la suivante</button>
            <button type="submit" class="btn">Valider et voir la fiche</button>
        </div>
    </form>
    <?php if (!empty($encaisse)): ?><p class="flash flash-info">Cette demande a été payée en ligne (<?= e(money($encaisse)) ?>). La refuser ne rembourse pas : remboursez ensuite avec le bouton « Rembourser sur HelloAsso ».</p><?php endif; ?>
    <form method="post" action="<?= e(url('/demandes/' . $d['id'] . '/refuser')) ?>" class="zone-danger">
        <?= csrf_field() ?><button type="submit" class="btn btn-danger">Refuser cette demande</button>
        <span class="aide">Demande fantaisiste, en double ou déjà traitée autrement.</span>
    </form>
<?php endif; ?>
<?php if (!empty($encaisse) && $d['statut'] !== 'valide'): ?>
    <form method="post" action="<?= e(url('/demandes/' . $d['id'] . '/rembourser')) ?>" class="zone-danger remboursement">
        <?= csrf_field() ?>
        <h2>Rembourser sur HelloAsso</h2>
        <p>Rembourse à la personne les <strong><?= e(money($encaisse)) ?></strong> payés en ligne (sur sa carte, sous quelques jours) et annule les échéances à venir. HelloAsso lui envoie un mail. <strong>Irréversible.</strong></p>
        <label class="coche" for="confirme-remb"><input type="checkbox" id="confirme-remb" name="confirme" value="<?= e(number_format($encaisse, 2, '.', '')) ?>" required> <span>Je confirme le remboursement de <?= e(money($encaisse)) ?> à <?= e(trim($d['prenom'] . ' ' . $d['nom'])) ?></span></label>
        <button type="submit" class="btn btn-danger">Rembourser <?= e(money($encaisse)) ?></button>
        <p class="aide">Si l'argent a déjà été versé sur le compte de l'association, HelloAsso peut refuser (solde insuffisant) : le remboursement se fait alors depuis l'espace HelloAsso.</p>
    </form>
<?php endif; ?>
</section>
</div>
