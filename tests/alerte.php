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
[$objet, $texte] = $a->message($a->enAttente());
$check('Objet', $objet === 'À valider : 1 inscription en ligne et 1 cours d\'essai', $objet);
$check('Texte : noms, activités, lien', str_contains($texte, 'MARTIN Léa — Judo, Danse') && str_contains($texte, 'DURAND Paul (essai)') && !str_contains($texte, 'PETIT') && str_contains($texte, 'https://gestion.exemple.fr/demandes'), $texte);
$check('Lundi suivant : renvoyé', ($a->tache(strtotime('2026-12-21 14:00:00'))['envoye'] ?? false) && $envois() === 2);
$check('Adresse invalide refusée', $a->enregistrer(true, 'pas-une-adresse', [1], 14) !== null);
$a->enregistrer(false, 'contact@ascs.fr, tresorier@ascs.fr', [2, 4], 10);
$check('Désactivé : rien', $a->tache(strtotime('2026-12-22 15:00:00')) === null && $a->reglages()['jours'] === [2, 4]);

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
