<?php
declare(strict_types=1);

// Formulaire public : reprise des coordonnées d'un ancien adhérent (nom + prénom + date de naissance), sans affichage.
//   php tests/reprise.php

$tmp = sys_get_temp_dir() . '/ascs-reprise-' . getmypid();
@mkdir($tmp);
@unlink("$tmp/t.sqlite");
putenv('DB_DRIVER=sqlite');
putenv("DB_SQLITE_PATH=$tmp/t.sqlite");

require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\Reprise;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};

$pdo = \Ascs\Db::connect();
\Ascs\Migrator::run($pdo);
$enfant = date('Y-m-d', strtotime('-10 years'));
$pdo->exec("INSERT INTO adherent (id, nom, prenom, date_naissance, mail, telephone1, adresse, code_postal, ville, nom_parent, prenom_parent, genre) VALUES
    (1, 'MARTIN', 'Léa', '$enfant', 'famille.martin@exemple.fr', '0601020304', '3 rue des Lilas', '69140', 'Rillieux-la-Pape', 'MARTIN', 'Sophie', 0),
    (2, 'DURAND', 'Paul', '1980-05-12', 'paul@exemple.fr', '0611111111', '1 place', '69001', 'Lyon', NULL, NULL, 1),
    (3, 'PETIT', 'Tom', '2012-03-03', 'x@exemple.fr', '0622222222', '2 rue', '69140', 'Rillieux', NULL, NULL, 1),
    (4, 'BERNARD', 'Anne', '1975-01-01', 'a@exemple.fr', '0633333333', '4 rue', '69002', 'Lyon', NULL, NULL, 0),
    (5, 'Bernard', 'anne', '1975-01-01', 'b@exemple.fr', '0644444444', '5 rue', '69002', 'Lyon', NULL, NULL, 0)");

$r = new Reprise($pdo);
$check('Trouvée malgré accents et casse', ($r->trouver('martin', 'LEA', $enfant)['id'] ?? 0) === 1);
$check('Mauvaise date : rien', $r->trouver('MARTIN', 'Léa', '2000-01-01') === null);
$check('Mineur sans parent sur la fiche : rien (fiche incomplète)', $r->trouver('PETIT', 'Tom', '2012-03-03') === null);
$check('Deux fiches identiques (doublon) : rien', $r->trouver('BERNARD', 'Anne', '1975-01-01') === null);

$post = ['reprise' => '1', 'nom' => 'Martin', 'prenom' => 'Léa', 'date_naissance' => $enfant, 'mail' => '', 'telephone1' => '', 'adresse' => 'nouvelle adresse'];
[$p, $id] = $r->completer($post, ['id' => 1, 'le' => time()]);
$check('Complété depuis la fiche', $id === 1 && $p['mail'] === 'famille.martin@exemple.fr' && $p['prenom_parent'] === 'Sophie' && $p['genre'] === '0');
$check('Valeur tapée prioritaire', $p['adresse'] === 'nouvelle adresse');
[$p, $id] = $r->completer(['nom' => 'DURAND'] + $post, ['id' => 1, 'le' => time()]);
$check('Nom différent de la fiche en session : rien repris', $id === null && $p['mail'] === '');
[$p, $id] = $r->completer($post, ['id' => 1, 'le' => time() - 13 * 3600]);
$check('Session expirée : rien repris', $id === null);
[$p, $id] = $r->completer(['reprise' => ''] + $post, ['id' => 1, 'le' => time()]);
$check('Sans la case reprise : rien repris', $id === null);

for ($i = 0; $i < Reprise::MAX_PAR_HEURE; $i++) {
    $r->noterRecherche('1.2.3.4');
}
$check('Limite de recherches par connexion', $r->tropDeRecherches('1.2.3.4') && !$r->tropDeRecherches('5.6.7.8'));

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
