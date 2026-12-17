<?php
declare(strict_types=1);

// Mail au bureau : inscriptions à valider, du lundi au jeudi à partir de 14 h, une fois par jour.
//   php tests/alerte.php

$tmp = sys_get_temp_dir() . '/ascs-alerte-' . getmypid();
@mkdir($tmp);
@unlink("$tmp/t.sqlite");
putenv('DB_DRIVER=sqlite');
putenv("DB_SQLITE_PATH=$tmp/t.sqlite");
putenv('MAIL_TRANSPORT=fichier');
putenv('SMTP_HOST=');
putenv('APP_URL=https://gestion.exemple.fr');
putenv('PUBLIC_URL=');

require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\AlerteBureau;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};

$pdo = \Ascs\Db::connect();
\Ascs\Migrator::run($pdo);
\Ascs\Parametres::set($pdo, 'doc_expediteur', 'contact@exemple.fr');
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (25, '2026-2027', '2026-09-01', '2027-08-31')");
$pdo->exec("INSERT INTO section (id, titre, montant, essai, presence_token) VALUES (1, 'Judo', 200, 0, 't1'), (2, 'Danse', 150, 0, 't2')");
$a = new AlerteBureau($pdo);
$envois = static fn () => (int) $pdo->query("SELECT COUNT(*) FROM envoi_mail WHERE par LIKE 'alerte bureau%'")->fetchColumn();

$jeudi14 = strtotime('2026-12-17 14:05:00');
$check('Réglages par défaut : contact@ascs.fr, lundi-jeudi, 14 h', $a->reglages()['adresse'] === 'contact@ascs.fr' && $a->reglages()['jours'] === [1, 2, 3, 4] && $a->reglages()['heure'] === 14);
$r = $a->tache($jeudi14);
$check('Rien à valider : pas de mail', $r !== null && $r['rien'] && $envois() === 0);

$pdo->exec("DELETE FROM parametre WHERE cle = 'alerte_bureau_le'");
$pdo->exec("INSERT INTO demande (id, reference, type, cree_le, ip, statut, saison_id, sections, nom, prenom, genre, date_naissance, mail, telephone) VALUES
    (1, 'A1', 'inscription', '2026-12-16 10:00:00', '1.1.1.1', 'a_traiter', 25, '[1,2]', 'MARTIN', 'Léa', 0, '2015-01-01', 'a@exemple.fr', '0600000000'),
    (2, 'A2', 'essai', '2026-12-17 09:00:00', '1.1.1.1', 'a_traiter', 25, '[2]', 'DURAND', 'Paul', 1, '1980-01-01', 'b@exemple.fr', '0600000001'),
    (3, 'A3', 'inscription', '2026-12-10 09:00:00', '1.1.1.1', 'valide', 25, '[2]', 'PETIT', 'Tom', 1, '1980-01-01', 'c@exemple.fr', '0600000002')");
$check('Avant 14 h : rien', $a->tache(strtotime('2026-12-17 13:55:00')) === null);
$check('Vendredi : rien', $a->tache(strtotime('2026-12-18 15:00:00')) === null);
$r = $a->tache($jeudi14);
$check('Jeudi 14 h 05 : envoyé', $r !== null && $r['envoye'] && $envois() === 1, json_encode($r));
$check('Une seule fois par jour', $a->tache(strtotime('2026-12-17 16:00:00')) === null && $envois() === 1);
[$objet, $texte] = $a->message($a->enAttente('2026-12-17'));
$check('Objet', $objet === 'ASCS — à faire : 1 inscription en ligne et 1 cours d\'essai à valider', $objet);
$check('Texte : noms, activités, lien', str_contains($texte, 'MARTIN Léa — Judo, Danse') && str_contains($texte, 'DURAND Paul (essai)') && !str_contains($texte, 'PETIT') && str_contains($texte, 'https://gestion.exemple.fr/demandes'), $texte);
$check('Lundi suivant : renvoyé', ($a->tache(strtotime('2026-12-21 14:00:00'))['envoye'] ?? false) && $envois() === 2);
$check('Adresse invalide refusée', $a->enregistrer(true, 'pas-une-adresse', [1], 14) !== null);
$a->enregistrer(false, 'contact@ascs.fr, tresorier@ascs.fr', [2, 4], 10);
$check('Désactivé : rien', $a->tache(strtotime('2026-12-22 15:00:00')) === null && $a->reglages()['jours'] === [2, 4]);

echo "Remise de chèques\n";
$a->enregistrer(true, 'contact@ascs.fr', [1, 2, 3, 4], 14);
\Ascs\Parametres::set($pdo, 'remises_depuis', '2026-11-01');
$pdo->exec("DELETE FROM demande");
$pdo->exec("INSERT INTO adherent (id, nom, prenom, genre) VALUES (1, 'MARTIN', 'Léa', 0)");
$pdo->exec("INSERT INTO inscription (id, adherent_id, section_id, saison_id, montant) VALUES (1, 1, 1, 25, 200), (2, 1, 2, 25, 150)");
$pdo->exec("INSERT INTO reglement (id, inscription_id, mode_reglement_id, montant, date_reglement, remarques) VALUES
    (1, 1, 1, 70, '2027-01-01', NULL), (2, 1, 1, 65, '2027-01-01', 'caution'), (3, 1, 1, 65, '2027-01-15', NULL)");
$check('Prochaine pose', AlerteBureau::prochainePose('2026-12-17') === '2027-01-01' && AlerteBureau::prochainePose('2027-01-15') === '2027-01-15' && AlerteBureau::prochainePose('2027-01-02') === '2027-01-15');
$check('Jeudi 17/12 : pas encore (d\'autres jours d\'envoi avant le 01/01)', $a->remisesAFaire('2026-12-17') === []);
$check('Mercredi 30/12 : pas encore (jeudi 31 arrive)', $a->remisesAFaire('2026-12-30') === []);
$r = $a->remisesAFaire('2026-12-31');
$check('Jeudi 31/12 : remise du 01/01 annoncée', count($r) === 1 && $r[0]['n'] === 2 && $r[0]['cautions'] === 1 && !$r[0]['retard'], json_encode($r));
$check('Jeudi 14/01 : remise du 15/01 (vendredi)', count($a->remisesAFaire('2027-01-14')) === 2 && $a->remisesAFaire('2027-01-14')[0]['retard']);
[$objet, $texte] = $a->message($a->enAttente('2026-12-31'));
$check('Mail : objet et détail de la remise', str_contains($objet, 'remise de chèques du 01/01') && str_contains($texte, '2 chèques, 135,00 €') && str_contains($texte, '1 chèque de caution'), $objet . "\n" . $texte);
$check('Pour information : non réglées (sans déclencher seul)', str_contains($texte, 'pas encore entièrement réglée') && $a->message($a->enAttente('2026-12-17')) === null);

echo "Venus sans inscription\n";
$pdo->exec("DELETE FROM reglement");
$pdo->exec("INSERT INTO adherent (id, nom, prenom, genre) VALUES (2, 'ESSAI', 'Eva', 0), (3, 'FRAUDE', 'Fred', 1), (4, 'INSCRIT', 'Ines', 0), (5, 'LONG', 'Lou', 0)");
$pdo->exec("UPDATE inscription SET montant = 0");
$pdo->exec("INSERT INTO inscription (id, adherent_id, section_id, saison_id, montant) VALUES (3, 4, 1, 25, 0)");
$pdo->exec("INSERT INTO cours_essai (adherent_id, section_id, saison_id, date_essai, cree_le) VALUES (2, 1, 25, '2027-01-05', '2027-01-01 10:00:00'), (5, 1, 25, '2026-12-10', '2026-12-01 10:00:00')");
$pdo->exec("INSERT INTO presence (section_id, saison_id, date_seance, adherent_id, present, saisi_le) VALUES
    (1, 25, '2027-01-05', 2, 1, '2027-01-05 18:00:00'),
    (1, 25, '2026-12-22', 3, 1, '2026-12-22 18:00:00'), (1, 25, '2027-01-05', 3, 1, '2027-01-05 18:00:00'), (1, 25, '2027-01-12', 3, 1, '2027-01-12 18:00:00'),
    (1, 25, '2027-01-12', 4, 1, '2027-01-12 18:00:00'),
    (1, 25, '2026-12-20', 5, 1, '2026-12-20 18:00:00'), (1, 25, '2027-01-07', 5, 1, '2027-01-07 18:00:00'),
    (1, 25, '2026-11-01', 3, 1, '2026-11-01 18:00:00')");
$pdo->exec("INSERT INTO participant (id, section_id, saison_id, nom, prenom, ajoute_le, statut) VALUES (1, 1, 25, 'INCONNU', 'Ian', '2027-01-05 18:00:00', 'a_relancer')");
$pdo->exec("INSERT INTO presence_participant (participant_id, date_seance, present, saisi_le) VALUES (1, '2027-01-05', 1, '2027-01-05 18:00:00'), (1, '2027-01-12', 1, '2027-01-12 18:00:00')");
$v = $a->venusSansInscription(25, '2027-01-14');
$noms = array_column($v, 'nom');
$check('Inscrite exclue, fraudeur en tête (3 venues sur 4 semaines)', !in_array('INSCRIT Ines', $noms, true) && $v[0]['nom'] === 'FRAUDE Fred' && $v[0]['venues'] === 3 && !$v[0]['essai'], json_encode($v, JSON_UNESCAPED_UNICODE));
$e = array_values(array_filter($v, static fn ($x) => $x['nom'] === 'ESSAI Eva'))[0] ?? null;
$check('Essai une fois : pas à vérifier', $e && $e['essai'] && !$e['a_verifier']);
$l = array_values(array_filter($v, static fn ($x) => $x['nom'] === 'LONG Lou'))[0] ?? null;
$check('Essai mais venu 2 fois : à vérifier', $l && $l['essai'] && $l['a_verifier'] && $l['venues'] === 2);
$i = array_values(array_filter($v, static fn ($x) => $x['nom'] === 'INCONNU Ian'))[0] ?? null;
$check('Ajouté par l\'animateur, 2 venues', $i && $i['ajoute'] && $i['a_verifier']);
[$objet, $texte] = $a->message($a->enAttente('2027-01-14'));
$check('Mail : déclenché et détaillé', str_contains($objet, '3 personnes venues plusieurs fois sans inscription') && str_contains($texte, '⚠ FRAUDE Fred — Judo : 3 venues') && str_contains($texte, 'ESSAI Eva — Judo : 1 venue, dernière le 05/01 — cours d\'essai'), $objet . "\n" . $texte);

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
