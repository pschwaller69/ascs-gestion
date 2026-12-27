<?php
declare(strict_types=1);

// Alerte des relevés à télécharger avant qu'ils deviennent payants.  php tests/releves.php
require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\Banque;
use Ascs\Domain\RelevesBanque;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};
$f = sys_get_temp_dir() . '/ascs-releves-' . getmypid() . '.sqlite';
@unlink($f);
$pdo = \Ascs\Db::connect(['driver' => 'sqlite', 'sqlite_path' => $f, 'host' => '', 'name' => '', 'user' => '', 'pass' => '']);
\Ascs\Migrator::run($pdo);
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (25, '2026-2027', '2026-09-01', '2027-08-31')");
$op = static fn (string $d) => [['date' => $d, 'date_valeur' => $d, 'valeur' => -4.0, 'libelle' => 'PRLV', 'solde' => 100.0, 'brut' => $d]];
$b = new Banque($pdo);
$b->importer('21178301', $op('2026-12-23'));
$r = new RelevesBanque($pdo);
$niv = static fn (string $j) => $r->etat($j)[0]['niveau'];
$check('limite = dernière opération + 60 jours', $r->etat('2026-12-27')[0]['limite'] === '2027-02-21');
$check('pas d\'alerte au début', $r->alertes('2026-12-27') === [] && $niv('2027-01-21') === 'ok');
$check('orange à la moitié', $niv('2027-01-22') === 'bientot');
$check('rouge aux trois quarts', $niv('2027-02-06') === 'urgent' && $niv('2027-02-21') === 'urgent');
$check('dépassé après la limite', $niv('2027-02-22') === 'depasse');
$check('vieux fichier : ne compte pas', !$r->releveLu('21178301', $op('2026-12-23'), '2027-02-10') && $niv('2027-02-10') === 'urgent');
$check('fichier récent : alerte levée', $r->releveLu('21178301', $op('2027-02-08'), '2027-02-10') && $r->alertes('2027-02-10') === []);
$check('« Rien de nouveau » par l\'ancien numéro', $r->marquer('20351001', '2027-03-20') && $r->etat('2027-03-20')[0]['a_jour'] === '2027-03-20');
$check('compte inconnu refusé', !$r->marquer('99999999'));
$r->reglerDelai(90);
$check('délai réglable', $r->etat('2027-03-20')[0]['limite'] === '2027-06-18');
unset($pdo);
@unlink($f);
echo $fail ? "\n$fail échec(s).\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
