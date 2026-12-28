<?php
declare(strict_types=1);

// Contrôle de l'import des relevés bancaires sur le format réel de la Société Générale (constaté le 02/12/2026) :
// Windows-1252, CRLF, « Date;Date de valeur;Débit;Crédit;Libellé;Solde », débits déjà négatifs, numéro de compte
// seulement dans le nom du fichier. Vérifie aussi : mauvais compte choisi, ancien numéro d'un compte, remises, chèque impayé.
//   php tests/banque.php

require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\Banque;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};

$tmp = sys_get_temp_dir() . '/ascs-banque-' . getmypid();
@mkdir($tmp);
@unlink("$tmp/t.sqlite");
$pdo = \Ascs\Db::connect(['driver' => 'sqlite', 'sqlite_path' => "$tmp/t.sqlite", 'host' => '', 'name' => '', 'user' => '', 'pass' => '']);
\Ascs\Migrator::run($pdo);
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (24, '2025-2026', '2025-09-01', '2026-08-31'), (25, '2026-2027', '2026-09-01', '2027-08-31')");

$csv = static fn (array $lignes): string => mb_convert_encoding("Date;Date de valeur;Débit;Crédit;Libellé;Solde\r\n" . implode("\r\n", $lignes) . "\r\n", 'Windows-1252', 'UTF-8');
$b = new Banque($pdo);

echo "Lecture du format de la banque\n";
$principal = $csv([
    '02/10/2026;02/10/2026;-2016,00;;VIR PRESTATAIRE 0926;17565,44',
    '05/10/2026;01/09/2026;;20,81;SOUTIEN ASSO SPORTIVE/CULTURELL;17586,25',
    '04/11/2026;05/11/2026;;150,00;REM CHQ N9992316 REF1009618008;17736,25',
    '04/11/2026;05/11/2026;;150,00;REM CHQ N9992442 REF1009618008;17886,25',
    '26/10/2026;26/10/2026;-114,00;;IMPAYE CHEQUE 9436923 CPTE CLOS 102780734821178301 00111;17772,25',
    '02/12/2026;03/12/2026;;1186,00;REM CHQ N9994791 REF1009618008;18958,25',
]);
$lu = Banque::lire($principal);
$l = $lu['lignes'];
$check('6 opérations, en-têtes reconnus', count($l) === 6 && $lu['format'] === 'CSV avec en-têtes', $lu['format']);
$check('débit négatif gardé négatif', $l[0]['valeur'] === -2016.0);
$check('crédit positif, date d\'opération (pas de valeur)', $l[1]['valeur'] === 20.81 && $l[1]['date'] === '2026-10-05' && $l[1]['date_valeur'] === '2026-09-01');
$check('solde lu', $l[0]['solde'] === 17565.44);
$check('accents du fichier Windows-1252', Banque::lire($csv(['03/09/2026;01/09/2026;;5,00;INTÉRÊTS;5,00']))['lignes'][0]['libelle'] === 'INTÉRÊTS');

echo "Numéro de compte du fichier\n";
$check('00021178301_1.csv → 21178301', Banque::numeroDuFichier('00021178301_1.csv') === '21178301');
$check('nom renommé par le navigateur (espace)', Banque::numeroDuFichier('00021178301 1.csv') === '21178301');
$check('pas de numéro', Banque::numeroDuFichier('releve.csv') === null);
$check('même compte avec zéros de tête', Banque::memeCompte('00021178301', '21178301') && !Banque::memeCompte('21178309', '21178301'));

echo "Import et doublons\n";
$p = $b->preparer('21178301', $l);
$check('deux remises de 150 € le même jour : deux nouvelles', !$p[2]['deja'] && !$p[3]['deja']);
$check('aucune alerte sur le bon compte', $b->alertesCompte('21178301', $p, '00021178301_1.csv') === []);
$r = $b->importer('21178301', $l);
$check('6 ajoutées', $r['ajoutees'] === 6, json_encode($r));
$check('solde final = relevé', (float) $pdo->query("SELECT solde FROM compte WHERE numero_compte = '21178301' ORDER BY date_operation DESC, id DESC LIMIT 1")->fetchColumn() === 18958.25);
$r = $b->importer('21178301', Banque::lire($principal)['lignes']);
$check('ré-import : 0 ajoutée', $r['ajoutees'] === 0 && $r['deja'] === 6, json_encode($r));

echo "Mauvais compte choisi\n";
$livret = $csv(['03/09/2026;01/09/2026;-5000,00;;VIR ASS SPORTIVE ET CULTURELLE;85000,73']);
$b->importer('21178309', Banque::lire($livret)['lignes']);
$p = $b->preparer('21178301', Banque::lire($livret)['lignes']);
$check('ligne reconnue sur 21178309', $p[0]['deja'] && $p[0]['ailleurs'] === '21178309');
$al = $b->alertesCompte('21178301', $p, '00021178309_1.csv');
$check('alerte du nom de fichier', (bool) array_filter($al, static fn ($a) => str_contains($a, 'indique le compte 21178309')), json_encode($al, JSON_UNESCAPED_UNICODE));
$check('alerte « déjà sur un autre compte »', (bool) array_filter($al, static fn ($a) => str_contains($a, 'déjà enregistrées sur le compte 21178309')));
$autre = $csv(['10/10/2026;10/10/2026;-7,00;;FRAIS INCONNUS;100,00', '20/11/2026;20/11/2026;-3,00;;FRAIS INCONNUS;97,00']);
$p = $b->preparer('21178301', Banque::lire($autre)['lignes']);
$al = $b->alertesCompte('21178301', $p, 'export.csv');
$check('fichier renommé : alerte « aucune opération connue sur la période »', (bool) array_filter($al, static fn ($a) => str_contains($a, 'Aucune opération du fichier')), json_encode($al, JSON_UNESCAPED_UNICODE));

echo "Ancien numéro du même compte (20351008 devenu 21178308)\n";
$interets = $csv(['31/12/2025;01/01/2026;;1791,51;INTERETS 2025 LIVRET BLEU;85442,99', '31/12/2025;01/01/2026;;3,05;INTERETS 2025 LIVRET ORANGE;85446,04']);
$b->importer('20351008', Banque::lire($interets)['lignes']);
$p = $b->preparer('21178308', Banque::lire($interets)['lignes']);
$check('lignes WinDev de 20351008 reconnues', $p[0]['ailleurs'] === '20351008' && $p[1]['ailleurs'] === '20351008');
$r = $b->importer('21178308', Banque::lire($interets)['lignes']);
$check('rien d\'importé en double sur 21178308', $r['ajoutees'] === 0, json_encode($r));
$check('même montant sur un autre compte mais solde différent : pas un doublon',
    !$b->preparer('21178308', Banque::lire($csv(['31/12/2025;01/01/2026;;3,05;INTERETS 2025 LIVRET ORANGE;12,00']))['lignes'])[0]['deja']);
$check('aucune alerte pour l\'ancien numéro du même compte', $b->alertesCompte('21178308', $p, '00021178308_2.csv') === []);
$b->importer('20351009', Banque::lire($csv(['01/02/2026;01/02/2026;;10,00;ANCIEN LIVRET;95226,73']))['lignes']);
$cs = array_column($b->comptes(), null, 'numero');
ksort($cs);
$check('trois comptes, anciens numéros regroupés', array_map('strval', array_keys($cs)) === ['21178301', '21178308', '21178309'], implode(', ', array_keys($cs)));
$check('solde du livret = celui du numéro actuel, le plus récent', $cs['21178309']['solde'] === 85000.73 && $cs['21178309']['anciens'] === ['20351009'] && $cs['21178309']['lignes'] === 2);
$check('mêmes lignes par l\'ancien et le nouveau numéro', count($b->lignes('20351009', null)) === 2 && count($b->lignes('21178309', null)) === 2);
$cp = $b->comptable(['du' => '2025-09-01', 'au' => '2026-08-31', 'cle' => 's24', 'libelle' => '']);
$check('export du comptable : comptes actuels seulement', array_column($cp['comptes'], 'numero') === ['21178301', '21178308', '21178309'], json_encode(array_column($cp['comptes'], 'numero')));
$check('contrôle : trou entre ancien et nouveau numéro signalé', (bool) array_filter($b->controles(null)['soldes'], static fn ($x) => $x['numero_compte'] === '21178309'));
$b->importer('55555555', Banque::lire($csv(['01/09/2026;01/09/2026;;100,00;A;100,00', '02/09/2026;02/09/2026;-10,00;;B;90,00', '02/09/2026;02/09/2026;-5,00;;D;65,00', '03/09/2026;03/09/2026;-5,00;;E;60,00']))['lignes']);
$trous = static fn () => count(array_filter($b->controles(null)['soldes'], static fn ($x) => $x['numero_compte'] === '55555555'));
$check('opération manquante dans la journée : signalée', $trous() === 1);
$b->importer('55555555', Banque::lire($csv(['02/09/2026;02/09/2026;-20,00;;C;70,00']))['lignes']);
$check('opération ajoutée après coup : plus rien à signaler', $trous() === 0);
$check('remises : comptes actuels seulement', !array_intersect((new \Ascs\Domain\Remises($pdo))->comptesBancaires(), ['20351008', '20351009']));

echo "Remises de chèques dans l'aperçu\n";
$pdo->exec("INSERT INTO remise (id, date_pose, date_depot, numero, numero_compte, cree_le, cree_par, etat_banque) VALUES
    (1, '2026-12-01', '2026-12-02', '9994791', '21178399', '2026-12-01 10:00:00', 'test', 'attente'),
    (2, '2026-12-15', '2026-12-15', NULL, NULL, '2026-12-15 10:00:00', 'test', 'attente')");
$pdo->exec("INSERT INTO remise_cheque (remise_id, reglement_id, section, montant) VALUES (2, 900, 'Yoga', 300.00), (2, 901, 'Yoga', 45.50)");
$nouvelles = Banque::lire($csv([
    '02/12/2026;03/12/2026;;1186,00;REM CHQ N9994791 REF1009618008;1186,00',
    '16/12/2026;17/12/2026;;345,50;REM CHQ N9999999 REF1009618008;1531,50',
    '16/12/2026;17/12/2026;;77,00;REM CHQ N9999998 REF1009618008;1608,50',
]))['lignes'];
$p = $b->preparer('21178399', $nouvelles);
$check('bordereau connu : rapprochée par le numéro', ($p[0]['remise']['par'] ?? '') === 'bordereau' && $p[0]['remise']['id'] === 1);
$check('remise sans numéro : rapprochée par le montant', ($p[1]['remise']['par'] ?? '') === 'montant' && $p[1]['remise']['id'] === 2, json_encode($p[1]['remise']));
$check('aucune remise : pas annoncée comme rapprochée', $p[2]['remise'] === null);

echo "Chèque impayé\n";
$pdo->exec("INSERT INTO famille_section (id, titre) VALUES (1, 'Sport')");
$pdo->exec("INSERT INTO section_principale (id, titre, famille_section_id) VALUES (1, 'Yoga', 1)");
$pdo->exec("INSERT INTO section (id, titre, montant, section_principale_id, essai, presence_token) VALUES (1, 'Yoga', 150, 1, 0, 'jeton')");
$pdo->exec("INSERT INTO adherent (id, nom, prenom, genre, attestation_ce, membre_ca, adresse_mail_invalide, refus_mail, refus_sms, refus_whatsapp) VALUES (1, 'DUPONT', 'Léa', 0, 0, 0, 0, 0, 0, 0)");
$pdo->exec("INSERT INTO inscription (id, adherent_id, section_id, saison_id, montant) VALUES (1, 1, 1, 25, 114)");
$pdo->exec("INSERT INTO reglement (id, inscription_id, mode_reglement_id, montant, identifiant, date_reglement) VALUES (1, 1, 1, 114, '0009436923', '2026-10-15'), (2, 1, 1, 10, '19436923', '2026-10-15')");
$p = $b->preparer('21178377', Banque::lire($csv(['26/10/2026;26/10/2026;-114,00;;IMPAYE CHEQUE 9436923 CPTE CLOS 102780734821178301 00111;0,00']))['lignes']);
$ip = $p[0]['impaye'];
$check('numéro du chèque lu', ($ip['numero'] ?? '') === '9436923');
$check('règlement retrouvé (zéros de tête), pas un autre numéro qui finit pareil', count($ip['reglements']) === 1 && $ip['reglements'][0]['nom'] === 'DUPONT', json_encode($ip, JSON_UNESCAPED_UNICODE));

echo "Boutons de ventilation rapide\n";
\Ascs\Parametres::set($pdo, 'regles_banque_init', date('Y-m-d')); // pas de règles WinDev d'office
$pdo->exec("INSERT INTO type_compte (id, libelle) VALUES (90, 'Intervenant')");
$tc = 90;
$rb = new \Ascs\Domain\RegleBanque($pdo);
$check('règle « commence par » enregistrée', $rb->enregistrer(null, 'VIR BESSON FACTURE', 'debut', null, 'Facture Sophrologie', [['sp' => 1, 'tc' => $tc, 'part' => '100']], true) === null);
$check('règle « bouton seulement » sans texte acceptée', $rb->enregistrer(null, '', 'bouton', null, 'Frais kilométriques', [['sp' => 1, 'tc' => $tc, 'part' => '60'], ['sp' => 1, 'tc' => $tc, 'part' => '40']], true) === null);
$check('règle « commence par » sans texte refusée', $rb->enregistrer(null, '', 'debut', null, 'X', [['sp' => 1, 'tc' => $tc, 'part' => '100']], true) !== null);
$check('mots distinctifs', \Ascs\Domain\RegleBanque::motsDistinctifs("VIR ASSIST'CLIC FACTURE 0926") === ['ASSISTCLIC', 'ASSIST', 'CLIC']);
$check('mots collés par un tiret', in_array('FFTDA', \Ascs\Domain\RegleBanque::motsDistinctifs('VIR FFTDA-LICENCE EL ARNABI TKD'), true));
$check('libellé différent de la règle : pas de ventilation automatique', $rb->proposition('VIR BESSON SOPHRO SEPT 26', -96.0) === null);
$bt = $rb->boutons('VIR BESSON SOPHRO SEPT 26');
$check('deux boutons, Sophrologie proposé en premier', count($bt) === 2 && $bt[0]['libelle'] === 'Facture Sophrologie' && $bt[0]['suggeree'] && !$bt[1]['suggeree'], json_encode($bt, JSON_UNESCAPED_UNICODE));
$check('« bouton seulement » jamais automatique', $rb->proposition('FRAIS KMS LOUISIR', -120.0) === null);
$v = \Ascs\Domain\RegleBanque::ventilation($rb->trouverParId($bt[1]['id']));
$check('bouton partagé 60 / 40 réparti au centime', Banque::repartir($v, -50.88) === [-30.53, -20.35], json_encode(Banque::repartir($v, -50.88)));

echo "Opérations semblables\n";
$pdo->exec("INSERT INTO compte (id, saison_id, date_operation, debit, credit, valeur, numero_compte, libelle, virement_interne) VALUES
    (9001, 25, '2026-09-10', 0, 0, -90, '21178301', 'VIR BESSON SOPHRO AOUT 26', 0), (9002, 25, '2026-10-10', 0, 0, -96, '21178301', 'VIR BESSON SOPHRO SEPT 26', 0),
    (9003, 25, '2026-10-12', 0, 0, -50, '21178301', 'VIR INST BESSON REGUL', 0), (9004, 25, '2026-10-13', 0, 0, 96, '21178301', 'VIR BESSON SOPHRO REMB', 0)");
$pdo->exec("INSERT INTO compte (id, saison_id, date_operation, debit, credit, valeur, numero_compte, libelle, virement_interne) VALUES (9005, 25, '2026-11-10', 0, 0, -96, '21178301', 'VIR BESSON SOPHRO SEPT 26', 0)");
foreach ([9001 => -90, 9002 => -96, 9003 => -50, 9004 => 96] as $cid => $m) {
    $b->insererDetail($cid, 1, $tc, (float) $m, '', '', false);
}
$pr = (new Banque($pdo))->precedentes($b->ligne(9005));
$check('même libellé d\'abord, puis même prestataire, jamais l\'autre sens', array_map(static fn ($x) => (int) $x['id'], $pr) === [9002, 9003, 9001] && $pr[0]['meme'] && !$pr[1]['meme'], json_encode(array_column($pr, 'id')));

@unlink("$tmp/t.sqlite");
@rmdir($tmp);
echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
