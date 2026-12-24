<?php
declare(strict_types=1);

// Sauvegardes, cartes PASS'Région et mots de passe (0.41.0).
//   php tests/controle.php

$tmp = sys_get_temp_dir() . '/ascs-controle-' . getmypid();
@mkdir($tmp . '/storage/documents', 0700, true);
putenv('DB_DRIVER=sqlite');
putenv("DB_SQLITE_PATH=$tmp/t.sqlite");

require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\CartesPass;
use Ascs\Domain\Sauvegardes;
use Ascs\Web\Auth;

$fail = 0;
$check = static function (string $label, bool $ok) use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . "\n";
    $fail += $ok ? 0 : 1;
};
$pdo = \Ascs\Db::connect();
\Ascs\Migrator::run($pdo);
$pdo->exec("INSERT INTO adherent (id, nom, prenom, genre) VALUES (1, 'O''TEST', 'Léa 😀', 0)");

// Sauvegardes
file_put_contents("$tmp/storage/documents/logo.png", 'x');
$s = new Sauvegardes($pdo, "$tmp/storage");
$j = strtotime('2026-12-01 02:00:00');
$check('Rien avant 3 h', $s->tache($j) === null);
for ($i = 0; $i < 16; $i++) {
    $r = $s->tache($j + $i * 86400 + 7200);
}
$check('Une par jour, avec les fichiers', $r === ['base' => 'quotidienne-2026-12-16.sql.gz', 'fichiers' => 'fichiers-2026-12-16.zip']);
$check('Pas deux fois le même jour', $s->tache($j + 15 * 86400 + 20000) === null);
$check('14 bases et 3 zips gardés', count(glob("$tmp/storage/sauvegardes/*.sql.gz")) === 14 && count(glob("$tmp/storage/sauvegardes/*.zip")) === 3);
$check('Aucun fichier provisoire', !glob("$tmp/storage/sauvegardes/*.tmp"));
$sql = (string) gzdecode((string) file_get_contents("$tmp/storage/sauvegardes/quotidienne-2026-12-16.sql.gz"));
$check('Contenu complet', str_contains($sql, "'O''TEST'") && str_contains($sql, 'Léa 😀') && str_contains($sql, '-- Fin de la sauvegarde'));

// Position GPS : bloc EXIF fabriqué, dans les deux ordres d'octets
foreach (['II' => ['v', 'V', "II*\0"], 'MM' => ['n', 'N', "MM\0*"]] as $nom => [$c, $l, $tete]) {
    $e = static fn (int $tag, int $type, int $n, string $v) => pack($c, $tag) . pack($c, $type) . pack($l, $n) . $v;
    $lat = pack($l, 45) . pack($l, 1) . pack($l, 49) . pack($l, 1) . pack($l, 12) . pack($l, 1);
    $tiff = $tete . pack($l, 8)
        . pack($c, 2) . $e(0x0112, 3, 1, pack($c, 6) . "\0\0") . $e(0x8825, 4, 1, pack($l, 38)) . pack($l, 0)
        . pack($c, 2) . $e(1, 2, 2, "N\0\0\0") . $e(2, 5, 3, pack($l, 68)) . pack($l, 0) . $lat;
    $photo = "debut" . "Exif\0\0" . $tiff . 'IMAGE exif:GPSLatitude="45,49.2N" fin';
    $net = CartesPass::sansGps($photo);
    $check("GPS retiré ($nom), longueur et orientation gardées", strlen($net) === strlen($photo) && !str_contains($net, $lat) && !str_contains($net, '45,49')
        && str_contains($net, $e(0x0112, 3, 1, pack($c, 6) . "\0\0")) && str_contains($net, 'IMAGE') && str_ends_with($net, 'fin'));
}
$check('Fichier abîmé : pas d\'erreur', strlen(CartesPass::sansGps("Exif\0\0II*\0\xff\xff\xff\x7f")) === 14);

// Cartes : effacement 90 jours après le traitement
$ins = $pdo->prepare("INSERT INTO demande (id, reference, type, cree_le, ip, statut, saison_id, sections, nom, prenom, genre, date_naissance, mail, telephone, traite_le)
    VALUES (?, ?, 'inscription', '2026-09-01 10:00:00', '', ?, 25, '[]', 'A', 'B', 0, '2010-01-01', 'a@exemple.fr', '0600000000', ?)");
foreach ([[1, 'valide', '2026-09-02 10:00:00'], [2, 'valide', '2026-12-01 10:00:00'], [3, 'a_traiter', null]] as [$id, $st, $le]) {
    $ins->execute([$id, "R$id", $st, $le]);
    (new CartesPass($pdo))->enregistrer($id, ['fichier' => null, 'mime' => null, 'code' => '1234']);
}
$check('Une carte effacée', (new CartesPass($pdo))->purger(strtotime('2026-12-24 10:00:00')) === 1);
$check('Récente et à traiter gardées', $pdo->query('SELECT GROUP_CONCAT(demande_id) FROM demande_carte')->fetchColumn() === '2,3');

// Mots de passe
$pdo->prepare("INSERT INTO utilisateur (id, email, nom, mot_de_passe, actif, cree_le) VALUES (1, 'a@exemple.fr', 'A', ?, 1, '2026-01-01')")->execute([password_hash('ancien-mot-de-passe', PASSWORD_DEFAULT)]);
$hash = static fn () => (string) $pdo->query('SELECT mot_de_passe FROM utilisateur WHERE id = 1')->fetchColumn();
$auth = new Auth($pdo);
$avant = Auth::empreinte($hash());
$check('Mot de passe actuel vérifié', $auth->confirmer(1, 'ancien-mot-de-passe') && !$auth->confirmer(1, 'faux'));
$auth->changerMotDePasse(1, 'nouveau-mot-de-passe');
$check('Empreinte de session changée', Auth::empreinte($hash()) !== $avant && $auth->confirmer(1, 'nouveau-mot-de-passe'));

echo $fail ? "\n$fail ÉCHEC(S)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
