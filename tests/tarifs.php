<?php
declare(strict_types=1);

// Feuille des tarifs A4 : tarifs Rillieux / extérieurs, normaux et avec réduction.
//   php tests/tarifs.php            (php tests/tarifs.php --html fichier.html : écrit la page pour la regarder)

$tmp = sys_get_temp_dir() . '/ascs-tarifs-' . getmypid();
@mkdir($tmp);
@unlink("$tmp/t.sqlite");
putenv('DB_DRIVER=sqlite');
putenv("DB_SQLITE_PATH=$tmp/t.sqlite");

require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\GrilleTarifs;
use Ascs\Domain\Reductions;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};

$pdo = \Ascs\Db::connect();
\Ascs\Migrator::run($pdo);
$y = (int) date('Y') - ((int) date('n') < 9 ? 1 : 0);
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (25, '$y-" . ($y + 1) . "', '$y-09-01', '" . ($y + 1) . "-08-31')");
$pdo->exec("INSERT INTO famille_section (id, titre) VALUES (1, 'Sport'), (2, 'Culture')");
$pdo->exec("INSERT INTO section_principale (id, titre, famille_section_id) VALUES (1, 'Judo', 1), (2, 'Jogging', 1), (3, 'Peinture', 2), (4, 'Yoga', 1)");
$pdo->exec("INSERT INTO section (id, titre, montant, section_principale_id, essai, presence_token) VALUES
    (1, 'Judo enfants', 300, 1, 0, 't1'), (2, 'Jogging', 60, 2, 0, 't2'), (3, 'Peinture adultes', 250, 3, 0, 't3'),
    (4, 'Yoga 10 séances', 120, 4, 0, 't4'), (5, 'Bénévole', 10, null, 0, 't5'), (6, 'Z ESSAI Judo', 0, 1, 1, 't6'), (7, 'Fermée', 200, 1, 0, 't7')");
foreach ([1, 2, 3, 4, 5, 6] as $id) {
    $pdo->exec("INSERT INTO section_en_ligne (section_id, ouvert) VALUES ($id, 1)");
}
$pdo->exec("INSERT INTO creneau (section_id, jour, ordre, heure_debut) VALUES (1, 2, 1, '17:30:00'), (1, 4, 1, '18:00:00')");

$r = Reductions::pour($pdo);
$r->enregistrer(['libelle' => 'Inscription en cours d\'année', 'du' => ($y + 1) . '-01-01', 'pourcentage' => '35', 'exclues' => $r->exclusionsParDefaut()]);

$g = new GrilleTarifs($pdo);
$saison = $g->saison("$y-10-01");
$red = $g->reductions($saison);
$check('Réduction proposée par défaut', ($red['defaut']['pourcentage'] ?? null) === 35.0);
$groupes = $g->groupes($saison, $red['defaut']);
$lignes = array_merge(...array_map(static fn ($x) => $x['lignes'], $groupes));
$par = array_column($lignes, null, 'titre');
$check('Ni bénévole, ni essai, ni section fermée', !isset($par['Bénévole']) && !isset($par['Z ESSAI Judo']) && !isset($par['Fermée']), implode(', ', array_keys($par)));
$check('Groupé par famille', array_column($groupes, 'famille') === ['Culture', 'Sport']);
$j = $par['Judo enfants'];
$check('Judo : 300 ext., 290 Rillieux', $j['exterieur'] === 300.0 && $j['rillieux'] === 290.0);
$check('Judo réduit : 209 ext., 199 Rillieux', $j['exterieur_reduit'] === 209.0 && $j['rillieux_reduit'] === 199.0, json_encode($j));
$check('Judo : horaires', $j['creneaux'] === 'Mar. 17h30, Jeu. 18h00', $j['creneaux']);
$check('Jogging : même prix, sans réduction', $par['Jogging']['meme_prix'] && $par['Jogging']['sans_reduction']);
$check('Carte de séances : sans réduction', $par['Yoga 10 séances']['sans_reduction'] && $par['Yoga 10 séances']['rillieux'] === 110.0);
$check('Sans réduction choisie : pas de colonnes réduites', $g->groupes($saison, null)[1]['lignes'][0]['exterieur_reduit'] === null);

// Rendu du gabarit
function e(mixed $v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function dfr(?string $iso): string { return $iso && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) ? "$m[3]/$m[2]/$m[1]" : ''; }
$vars = ['saison' => $saison, 'frais' => (new \Ascs\Domain\ResultatSections($pdo))->frais(25), 'reductions' => $red['liste'],
    'reduction' => $red['defaut'], 'choix' => 'ouvertes', 'groupes' => $groupes];
ob_start();
(static function () use ($vars) { extract($vars); require __DIR__ . '/../templates/parametres/tarifs_imprimer.php'; })();
$html = (string) ob_get_clean();
$check('Page : prix réduits affichés', str_contains($html, '209') && str_contains($html, '199') && str_contains($html, '−35 %'));
$check('Page : « pas de réduction » pour le jogging', str_contains($html, 'pas de réduction'));
if (($i = array_search('--html', $argv, true)) !== false) {
    file_put_contents($argv[$i + 1], '<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="' . realpath(__DIR__ . '/../public/assets/app.css') . '"><body class="public"><main>' . $html . '</main>');
}

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
