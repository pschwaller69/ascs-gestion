<?php
declare(strict_types=1);

// Réductions par période (−35 % à partir du 1er janvier, hors adhésion et frais de dossier, arrondi à l'euro inférieur).
//   php tests/reductions.php

$tmp = sys_get_temp_dir() . '/ascs-reductions-' . getmypid();
@mkdir($tmp);
@unlink("$tmp/t.sqlite");
putenv('DB_DRIVER=sqlite');
putenv("DB_SQLITE_PATH=$tmp/t.sqlite");

require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\Reductions;
use Ascs\Domain\Tarifs;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};

$pdo = \Ascs\Db::connect();
\Ascs\Migrator::run($pdo);
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (25, '2026-2027', '2026-09-01', '2027-08-31')");
$pdo->exec("INSERT INTO section (id, titre, montant, essai, presence_token) VALUES
    (1, 'Judo', 300, 0, 'j1'), (2, 'Jogging', 60, 0, 'j2'), (3, 'Yoga 10 séances', 120, 0, 'j3'), (4, 'Bénévole', 10, 0, 'j4'), (5, 'Danse', 215.01, 0, 'j5'),
    (6, 'J''ADORE CHANTER AU COURS', 5, 0, 'j6'), (7, 'J''ADORE CHANTER ANNÉE', 150, 0, 'j7')");

$r = Reductions::pour($pdo);
$check('Défaut : jogging, carte, bénévole exclus', array_values(array_intersect([2, 3, 4], $r->exclusionsParDefaut())) === [2, 3, 4] && !in_array(1, $r->exclusionsParDefaut(), true));
$err = $r->enregistrer(['libelle' => 'Inscription en cours d\'année', 'du' => '2027-01-01', 'au' => '', 'pourcentage' => '35', 'exclues' => $r->exclusionsParDefaut()]);
$check('Enregistrée', $err === [], json_encode($err));
$check('Erreur si fin avant début', isset($r->enregistrer(['du' => '2027-05-01', 'au' => '2027-04-01', 'pourcentage' => '20'])['au']));

$s = static fn (int $id) => $pdo->query("SELECT id, titre, montant FROM section WHERE id = $id")->fetch();
$check('Avant le 1er janvier : tarif normal', Tarifs::propose($pdo, $s(1), false, '2026-12-31') === 300.0);
$check('Extérieur : 300 → 209', Tarifs::propose($pdo, $s(1), false, '2027-01-01') === 209.0, (string) Tarifs::propose($pdo, $s(1), false, '2027-01-01'));
$check('Rillieux : 290 → 199', Tarifs::propose($pdo, $s(1), true, '2027-01-15') === 199.0, (string) Tarifs::propose($pdo, $s(1), true, '2027-01-15'));
$check('Arrondi euro inférieur : 215,01 → 153 (175,01 × 0,65 = 113,76 → 113)', Tarifs::propose($pdo, $s(5), false, '2027-02-01') === 153.0, (string) Tarifs::propose($pdo, $s(5), false, '2027-02-01'));
$check('Jogging exclu', Tarifs::propose($pdo, $s(2), false, '2027-02-01') === 60.0);
$check('Carte exclue', Tarifs::propose($pdo, $s(3), false, '2027-02-01') === 120.0);
$check('Bénévole inchangé', Tarifs::propose($pdo, $s(4), false, '2027-02-01') === 10.0);

$r->enregistrer(['libelle' => 'Fin de saison', 'du' => '2027-04-15', 'au' => '2027-08-31', 'pourcentage' => '50', 'exclues' => [2]]);
$check('Fin de saison : la plus récente gagne (50 %)', Tarifs::propose($pdo, $s(1), false, '2027-05-01') === 170.0, (string) Tarifs::propose($pdo, $s(1), false, '2027-05-01'));
$check('Fin de saison : carte réduite si non exclue', Tarifs::propose($pdo, $s(3), false, '2027-05-01') === 80.0, (string) Tarifs::propose($pdo, $s(3), false, '2027-05-01'));

(new \Ascs\Domain\ResultatSections($pdo))->reglerFrais(25, 10, 25, 35);
$r->supprimer($r->active('2027-05-01')['id']);
$check('Frais réglés pris en compte : 300 − 45 = 255 → 165 → 210', (new Reductions($pdo))->montant(300, 1, false, '2027-02-01') === 210.0);

echo "Réduction Rillieux\n";
$check('J\'adore chanter au cours (5 €) : pas de −10 €', Tarifs::montant(5, 'J\'ADORE CHANTER AU COURS', true, 6) === 5.0);
$check('J\'adore chanter à l\'année : pas de −10 € par défaut', Tarifs::montant(150, 'J\'ADORE CHANTER ANNÉE', true, 7) === 150.0);
$check('Judo : −10 €', Tarifs::montant(300, 'Judo', true, 1) === 290.0);
Tarifs::enregistrerSansRillieux($pdo, [1]);
$check('Réglage : Judo sans réduction, chanter à l\'année avec', Tarifs::montant(300, 'Judo', true, 1) === 300.0 && Tarifs::montant(150, 'x', true, 7) === 140.0);
$check('Séance à 5 € jamais réduite même décochée', Tarifs::montant(5, 'x', true, 6) === 5.0);

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
