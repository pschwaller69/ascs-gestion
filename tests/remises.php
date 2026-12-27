<?php
declare(strict_types=1);

// Remises déjà passées en banque, retrouvées depuis les règlements.  php tests/remises.php
require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\Remises;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};
$a = Remises::associer([1 => 51800, 2 => 21000, 3 => 54500], ['t' => 51800, 'a' => 21000, 'd' => 24000, 'i' => 30500]);
$check('une section par bordereau, puis deux sections ensemble', $a[1] === ['t'] && $a[2] === ['a'] && $a[3] === ['d', 'i'], json_encode($a));
$check('deux combinaisons possibles : rien', Remises::associer([1 => 30000], ['a' => 10000, 'b' => 20000, 'c' => 5000, 'd' => 25000]) === []);
$check('deux groupes de même montant pour une seule ligne : rien', Remises::associer([1 => 15000], ['a' => 15000, 'b' => 15000]) === []);
$check('même montant, autant de lignes que de groupes', count(Remises::associer([1 => 15000, 2 => 15000], ['a' => 15000, 'b' => 15000])) === 2);
$check('montant introuvable : rien', Remises::associer([1 => 999], ['a' => 15000, 'b' => 100]) === []);
$f = sys_get_temp_dir() . '/ascs-remises-' . getmypid() . '.sqlite';
@unlink($f);
$pdo = \Ascs\Db::connect(['driver' => 'sqlite', 'sqlite_path' => $f, 'host' => '', 'name' => '', 'user' => '', 'pass' => '']);
\Ascs\Migrator::run($pdo);
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (25, '2026-2027', '2026-09-01', '2027-08-31')");
$pdo->exec("INSERT OR IGNORE INTO mode_reglement (id, libelle) VALUES (1, 'Chèque')");
$pdo->exec("INSERT OR IGNORE INTO type_compte (id, libelle) VALUES (8, 'Inscription')");
$pdo->exec("INSERT INTO section_principale (id, titre) VALUES (1, 'Taekwondo'), (2, 'Pilates'), (3, 'Danse')");
$pdo->exec("INSERT INTO section (id, titre, montant, section_principale_id, essai, presence_token) VALUES (1, 'TKD 6-8', 100, 1, 0, 'a'), (2, 'TKD 9-12', 100, 1, 0, 'b'), (3, 'PILATES', 100, 2, 0, 'c'), (4, 'DANSE', 100, 3, 0, 'd')");
$pdo->exec("INSERT INTO adherent (id, nom, prenom, genre) VALUES (1, 'MARTIN', 'Léa', 0)");
$pdo->exec('INSERT INTO inscription (id, adherent_id, section_id, saison_id, montant) VALUES (1, 1, 1, 25, 100), (2, 1, 2, 25, 100), (3, 1, 3, 25, 100), (4, 1, 4, 25, 100)');
$pdo->exec("INSERT INTO reglement (id, inscription_id, mode_reglement_id, montant, date_reglement) VALUES (1, 1, 1, 88, '2026-10-01'), (2, 2, 1, 49, '2026-10-01'), (3, 3, 1, 235, '2026-10-01'), (4, 4, 1, 70, '2026-12-01')");
$b = new \Ascs\Domain\Banque($pdo);
$op = static fn (string $d, float $v, string $l) => ['date' => $d, 'date_valeur' => $d, 'valeur' => $v, 'libelle' => $l, 'solde' => null, 'brut' => $d . $l];
$b->importer('21178301', [$op('2026-10-01', 137.0, 'REM CHQ N9805237 REF1'), $op('2026-10-01', 235.0, 'REM CHQ N9805183 REF1'), $op('2026-10-02', 999.0, 'REM CHQ N9999999 REF1')]);
$r = new Remises($pdo);
$x = $r->retrouver();
$check('2 lignes retrouvées sur 3', count(array_filter($x, static fn ($y) => (bool) $y['cheques'])) === 2 && $x[0]['sections'] === ['Taekwondo' => 137.0]);
$check('rien d\'enregistré avant validation', (int) $pdo->query('SELECT COUNT(*) FROM remise')->fetchColumn() === 0);
$c = $r->creerRetrouvees(array_map(static fn ($y) => (int) $y['ligne']['id'], $x), 'test');
$check('remises créées et ventilées', $c === ['creees' => 2, 'ventilees' => 2], json_encode($c));
$v = $pdo->query('SELECT section_principale_id, valeur FROM detail_compte ORDER BY valeur')->fetchAll(PDO::FETCH_NUM);
$check('ventilation par section', count($v) === 2 && (int) $v[0][0] === 1 && (float) $v[0][1] === 137.0 && (int) $v[1][0] === 2);
$check('deuxième passage : rien à refaire', $r->creerRetrouvees(array_map(static fn ($y) => (int) $y['ligne']['id'], $x), 'test') === ['creees' => 0, 'ventilees' => 0]);
$r->creer('2026-12-01', [4], 'test', '20351001');
$b->importer('21178301', [$op('2026-12-02', 70.0, 'REM CHQ N9994791 REF1')]);
$check('remise sur l\'ancien numéro de compte retrouvée', $r->liste()[0]['etat_banque'] === 'ventilee', (string) $r->liste()[0]['etat_banque']);
unset($pdo);
@unlink($f);
echo $fail ? "\n$fail échec(s).\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
