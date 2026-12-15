<?php use Ascs\Domain\Mailing;
/** @var array $d @var array $err @var array $sections @var array $sectionsCourantes @var string $saisonCourante @var array $apercu @var array $reglages @var bool $smsPret */
$important = Mailing::important($d['cible']);
$sms = $d['canal'] === 'sms';
$exclus = ['refus' => $sms ? 'ont refusé les SMS' : 'ont refusé les mails', 'sans' => $sms ? 'sans numéro de portable' : 'sans mail', 'invalide' => 'mail invalide', 'doublon' => $sms ? 'numéro partagé (un seul SMS)' : 'mail partagé (un seul mail)'];
?>
<div class="titre-page"><h1><?= $sms ? 'Nouveau SMS' : 'Nouveau mail' ?></h1><a class="btn" href="<?= e(url('/mailing')) ?>">Mailings et SMS</a></div>
<?php if (!$sms && $reglages['expediteur'] === ''): ?><p class="flash flash-erreur">L'adresse d'envoi des mails n'est pas renseignée : <a href="<?= e(url('/parametres/facture')) ?>">Paramétrage &gt; Facture</a>.</p><?php endif; ?>
<form class="fiche" method="post" action="<?= e(url('/mailing')) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="canal" value="<?= e($d['canal']) ?>">
    <fieldset>
        <legend>Destinataires</legend>
        <?php if (!$sms): ?><p class="aide">Mails d'information (avec lien de désinscription, jamais envoyés aux personnes désinscrites) :</p><?php endif; ?>
        <?php foreach (Mailing::CIBLES as $k => $lib): if (Mailing::sansDesinscription($k)) { continue; } ?>
            <label class="choix-radio"><input type="radio" name="cible" value="<?= e($k) ?>"<?= attr($d['cible'] === $k, 'checked') ?>> <?= e($lib) ?></label>
        <?php endforeach; ?>
        <div class="sections-choix<?= isset($err['sections']) ? ' en-erreur' : '' ?>"<?= $d['cible'] === 'section' ? '' : ' hidden' ?> id="choix-sections">
            <?php if (isset($err['sections'])): ?><p class="msg-erreur"><?= e($err['sections']) ?></p><?php endif; ?>
            <?php foreach ($sections as $s): ?>
                <label class="choix-case"><input type="checkbox" name="sections[]" value="<?= (int) $s['id'] ?>"<?= attr(!$important && in_array((int) $s['id'], $d['sections'], true), 'checked') ?>> <?= e($s['titre']) ?> <small class="aide">(<?= (int) $s['n'] ?>)</small></label>
            <?php endforeach; ?>
        </div>
        <?php if (!$sms): ?><p class="aide">Message de service (cours annulé, changement d'horaire…), sans lien de désinscription, envoyé aussi aux personnes désinscrites des mails d'information :</p><?php endif; ?>
        <?php foreach (Mailing::IMPORTANTES as $k): ?>
            <label class="choix-radio"><input type="radio" name="cible" value="<?= e($k) ?>"<?= attr($d['cible'] === $k, 'checked') ?>> <?= e(Mailing::CIBLES[$k]) ?><?= $saisonCourante !== '' ? ' : ' . e($saisonCourante) : '' ?></label>
        <?php endforeach; ?>
        <div class="sections-choix<?= isset($err['section_unique']) ? ' en-erreur' : '' ?>"<?= $important ? '' : ' hidden' ?> id="choix-section-unique">
            <?php if (isset($err['section_unique'])): ?><p class="msg-erreur"><?= e($err['section_unique']) ?></p><?php endif; ?>
            <?php foreach ($sectionsCourantes as $s): ?>
                <label class="choix-radio"><input type="radio" name="section_unique" value="<?= (int) $s['id'] ?>"<?= attr($important && in_array((int) $s['id'], $d['sections'], true), 'checked') ?>> <?= e($s['titre']) ?> <small class="aide">(<?= (int) $s['n'] ?>)</small></label>
            <?php endforeach; ?>
        </div>
        <?php if (!$sms): ?><p class="aide">Conseil d'administration (convocation, compte rendu…), sans lien de désinscription : membres du CA inscrits à une section de la saison en cours, inscription entièrement réglée :</p><?php endif; ?>
        <label class="choix-radio"><input type="radio" name="cible" value="ca"<?= attr($d['cible'] === 'ca', 'checked') ?>> <?= e(Mailing::CIBLES['ca']) ?><?= $saisonCourante !== '' ? ' : ' . e($saisonCourante) : '' ?></label>
        <div class="compteur-envoi" id="compteur-dest" data-url="<?= e(url('/mailing/compter')) ?>" role="status" aria-live="polite">
            <span class="val"><?= count($apercu['retenus']) ?></span><span class="lib">destinataire<?= count($apercu['retenus']) > 1 ? 's' : '' ?> pour ce choix (<?= Mailing::saisonEnCours($d['cible']) ? 'saison en cours' : 'saison choisie en haut de page' ?>)</span>
        </div>
        <details class="noms-dest"><summary>Voir les noms</summary><p id="noms-dest"><?= e(implode(', ', array_map(static fn ($x) => trim($x['prenom'] . ' ' . $x['nom']), $apercu['retenus']))) ?></p></details>
        <p class="apercu-dest" id="exclus-dest" data-libelles="<?= e(json_encode($exclus, JSON_UNESCAPED_UNICODE)) ?>"><?php
            $ex = array_map(static fn ($k, $n) => $n . ' ' . $exclus[$k], array_keys($apercu['exclus']), $apercu['exclus']);
            echo $ex ? 'Exclus : ' . e(implode(', ', $ex)) . '.' : ''; ?></p>
        <noscript><button type="submit" name="actualiser" value="1" class="btn btn-petit">Recompter</button></noscript>
    </fieldset>
    <?php if (!$sms): ?><?= champ('Objet', 'objet', $d['objet'], ['required' => true, 'maxlength' => 200, 'error' => $err['objet'] ?? null]) ?><?php endif; ?>
    <?= champ('Message', 'texte', $d['texte'], ['type' => 'textarea', 'rows' => $sms ? 4 : 12, 'required' => true, 'error' => $err['texte'] ?? null,
        'hint' => Mailing::aideVariables($d['canal']) . ($sms ? '' : ' En bas de chaque mail sont ajoutés le lien de désinscription (mail d\'information) ou, pour un message important de section, la raison de l\'envoi. Les pièces jointes s\'ajoutent à l\'étape suivante.')]) ?>
    <?php if ($sms): ?><p class="aide" id="compteur-sms" aria-live="polite"></p><?php endif; ?>
    <div class="actions">
        <button type="submit" class="btn btn-principal"><?= icon('check') ?> Préparer l'envoi</button>
        <a class="btn" href="<?= e(url('/mailing')) ?>">Annuler</a>
    </div>
    <p class="aide">Rien ne part à cette étape : vous verrez la liste des destinataires et validerez ensuite.</p>
</form>
