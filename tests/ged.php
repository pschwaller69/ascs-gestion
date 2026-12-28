<?php
declare(strict_types=1);

// Contrôle des justificatifs (mini-GED) contre un faux Microsoft Graph (tests/faux_graph.php) :
// lecture des noms, index par delta en deux pages puis changements, montants des PDF, propositions, liens, réattache après import.
//   php tests/ged.php

require __DIR__ . '/../src/autoload.php';

use Ascs\Contacts\Graph;
use Ascs\Ged\Classement;
use Ascs\Ged\Index;
use Ascs\Ged\Nom;
use Ascs\Ged\PdfTexte;
use Ascs\Ged\Rapprochement;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};

echo "Noms de fichiers\n";
$n = Nom::lire('02.11.25 - FREE - Facture Freebox 1421104018.pdf', 'Compte/2025-2026/03 - NOVEMBRE');
$check('date, tiers, genre', $n['date_doc'] === '2025-11-02' && $n['tiers'] === 'FREE' && $n['genre'] === 'facture', json_encode($n));
$n = Nom::lire('Facture de commissions Compte 07348 000211783 01 C_C Eurocompte Asso Tranquillité ASS SPORTIVE ET CULTURELLE DES au 2026-11-10.pdf', '');
$check('facture de commissions : compte 21178301', $n['genre'] === 'commission' && $n['compte'] === '21178301' && $n['date_doc'] === '2026-11-10');
$n = Nom::lire('Extrait de comptes Compte 07371 000203510 01 C_C Eurocompte Asso Tranquillité ASS SPORTIVE ET CULTURELLE DES au 2020-08-31.pdf', '');
$check('extrait de comptes : compte 20351001', $n['genre'] === 'releve' && $n['compte'] === '20351001');
$n = Nom::lire('Remise Chèque 20251115.pdf', 'Compte/2025-2026/03 - NOVEMBRE');
$check('remise de chèques', $n['genre'] === 'remise' && $n['date_doc'] === '2025-11-15');
$n = Nom::lire('10.26 - FRAIS KMS-05112026182356.pdf', 'Compte/2026-2027/03 - NOVEMBRE');
$check('mois seul et suffixe du scanner retiré', $n['date_doc'] === '2026-10-01' && $n['date_approchee'] && $n['tiers'] === 'FRAIS KMS' && $n['genre'] === 'ndf', json_encode($n));
$n = Nom::lire('Facture-F-202609-31.pdf', 'Compte/2026-2027/02 - OCTOBRE');
$check('sans date : mois du dossier', $n['date_doc'] === '2026-10-01' && $n['date_approchee']);
$n = Nom::lire('2026101417345417 - M OU MME COTELLE PATRICK OU - 69140 RILLIEUX LA PAPE - CHEQUE N 0743257.jpg', 'Chèques');
$check('photo de chèque', $n['genre'] === 'cheque' && $n['cheque'] === '0743257' && $n['date_doc'] === '2026-10-14');
$check('numéro de compte masqué sur une photo de chèque, numéro de chèque gardé',
    Nom::masquer('2025110317064305 - MME REBAIA REDJIMI - 10278 07329 00020491301 - chèque n 6111001.jpg') === '2025110317064305 - MME REBAIA REDJIMI - ••• - chèque n 6111001.jpg'
    && Nom::masquer('2025110317065763 - M CHAKIB BEN REDJEB - 01020093365F M3654.jpg') === '2025110317065763 - M CHAKIB BEN REDJEB - •••.jpg'
    && Nom::masquer('02.11.25 - FREE - Facture Freebox 1421104018.pdf') === '02.11.25 - FREE - Facture Freebox 1421104018.pdf');
$n = Nom::lire('24.03.26 - SORBONNE NOUVELLE - Facture FAR-2023-000198 + VIREMENT 1939 EUR.pdf', '');
$check('montant écrit dans le nom', $n['montant_nom'] === 1939.0);

echo "Montants dans un texte\n";
$m = PdfTexte::montants("Total HT 195,00\nTVA 20 % 5,85\nTotal TTC 1 241,02 €\nle 12.11.26");
$check('1 241,02 et 195,00 trouvés, pas la date', in_array(1241.02, $m, true) && in_array(195.0, $m, true) && !in_array(12.11, $m, true) && !in_array(11.26, $m, true), json_encode($m));

// PDF minimal (texte non compressé) pour le faux téléchargement
$pdf = static function (string $texte): string {
    $flux = 'BT /F1 12 Tf 72 700 Td (' . $texte . ') Tj ET';
    $objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        "<< /Length " . strlen($flux) . " >>\nstream\n$flux\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    $out = "%PDF-1.4\n";
    $pos = [];
    foreach ($objs as $i => $o) {
        $pos[] = strlen($out);
        $out .= ($i + 1) . " 0 obj\n$o\nendobj\n";
    }
    $x = strlen($out);
    $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($pos as $p) {
        $out .= sprintf("%010d 00000 n \n", $p);
    }
    return $out . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n";
};
$tmp = sys_get_temp_dir() . '/ascs_ged_' . bin2hex(random_bytes(4));
mkdir($tmp);
file_put_contents("$tmp/fftda.pdf", $pdf('FFTDA Facture 0000084562 Total 93,19 EUR'));
file_put_contents("$tmp/com.pdf", $pdf('Commissions du mois : 20,81'));
file_put_contents("$tmp/remise.pdf", $pdf('Remise de cheques total 1 520,00'));
// Scans : PDF sans texte, repère pour le faux OCR
$scan = static fn (string $x) => "%PDF-1.4\n% SCAN-$x\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
file_put_contents("$tmp/scanA.pdf", $scan('A'));
file_put_contents("$tmp/scanB.pdf", $scan('B'));
file_put_contents("$tmp/scanC.pdf", $scan('C'));
$check('lecture simple du PDF de test', in_array(93.19, PdfTexte::montants(PdfTexte::lectureSimple((string) file_get_contents("$tmp/fftda.pdf"))), true));

echo "Index (faux Graph)\n";
$el = static fn (string $id, string $nom, ?string $parent, bool $dossier = false, array $plus = []) => ['id' => $id, 'name' => $nom,
    'parentReference' => ['id' => $parent], 'lastModifiedDateTime' => '2026-11-20T10:00:00Z', 'webUrl' => 'https://ascs.sharepoint.com/' . rawurlencode($nom)]
    + ($dossier ? ['folder' => ['childCount' => 1]] : ['file' => ['mimeType' => 'application/pdf'], 'size' => 900]) + $plus;
$etat = [
    'pages' => [
        [['id' => 'racine', 'name' => 'root', 'root' => [], 'folder' => [], 'size' => 9876543210], $el('d-compte', 'Compte', 'racine', true, ['size' => 5000000000]), $el('d-photos', 'Photos', 'racine', true),
         $el('d-cheques', 'Chèques', 'racine', true), $el('d-2627', '2026-2027', 'd-compte', true), $el('d-nov', '03 - NOVEMBRE', 'd-2627', true)],
        [$el('f-fftda', '26.11.26 - FFTDA - TKD - LICENCE - Facture_0000084562.pdf', 'd-nov'),
         $el('f-com', 'Facture de commissions Compte 07348 000211783 01 C_C Eurocompte Asso Tranquillité ASS SPORTIVE ET CULTURELLE DES au 2026-11-10.pdf', 'd-nov'),
         $el('f-remise', '15.11.26 - REMISE DE CHEQUES.pdf', 'd-nov'),
         $el('f-free', '02.11.26 - FREE - Facture mobile B725-019043061.pdf', 'd-nov'),
         $el('f-extrait', 'Extrait de comptes Compte 07348 000211783 01 C_C Eurocompte Asso Tranquillité ASS SPORTIVE ET CULTURELLE DES au 2026-11-02.pdf', 'd-nov'),
         $el('f-photo', 'Gala.jpg', 'd-photos'),
         $el('f-chq', '2026101417345417 - M OU MME COTELLE PATRICK OU - 69140 RILLIEUX LA PAPE - CHEQUE N 0743257.jpg', 'd-cheques'),
         $el('f-xlsx', 'Export Excel.xlsx', 'd-2627'),
         $el('f-scanA', '21.11.26 - TICKET-23112026143736.pdf', 'd-nov'),
         $el('f-scanB', 'scan_0034.pdf', 'd-nov'),
         $el('d-ac', 'A CLASSER', 'd-compte', true),
         $el('f-ac', 'scan_0099.pdf', 'd-ac', false, ['lastModifiedDateTime' => '2026-12-02T09:00:00Z'])],
    ],
    'changements' => [
        ['id' => 'f-free', 'deleted' => ['state' => 'deleted'], 'parentReference' => ['id' => 'd-nov']],
        $el('f-free2', '03.11.26 - FREE - Facture mobile B725-019043062.pdf', 'd-nov'),
    ],
    'contenus' => ['f-fftda' => "$tmp/fftda.pdf", 'f-com' => "$tmp/com.pdf", 'f-remise' => "$tmp/remise.pdf", 'f-scanA' => "$tmp/scanA.pdf", 'f-scanB' => "$tmp/scanB.pdf", 'f-ac' => "$tmp/scanC.pdf"],
    'noms_pris' => ['20.11.26 - LYON ARCHERIE - Facture F-778.pdf'],
    'ocr' => [
        'A' => ['content' => "SAS PANIFRAIS\nTicket 4521\nTOTAL TTC 48,30 EUR", 'pages' => [['pageNumber' => 1]], 'documents' => [['fields' => [
            'VendorName' => ['type' => 'string', 'valueString' => 'SAS PANIFRAIS', 'content' => 'SAS PANIFRAIS'],
            'InvoiceDate' => ['type' => 'date', 'valueDate' => '2026-11-21'],
            'InvoiceId' => ['type' => 'string', 'valueString' => '4521'],
            'InvoiceTotal' => ['type' => 'currency', 'valueCurrency' => ['amount' => 48.3, 'currencyCode' => 'EUR']],
        ]]]],
        'C' => ['content' => "LYON ARCHERIE\nFacture F-778\nTotal 89,90", 'pages' => [['pageNumber' => 1]], 'documents' => [['fields' => [
            'VendorName' => ['type' => 'string', 'valueString' => 'SARL Lyon Archerie'],
            'InvoiceDate' => ['type' => 'date', 'valueDate' => '2026-11-20'],
            'InvoiceId' => ['type' => 'string', 'valueString' => 'F-778'],
            'InvoiceTotal' => ['type' => 'currency', 'valueCurrency' => ['amount' => 89.9, 'currencyCode' => 'EUR']]]]]],
        'B' => ['content' => 'Facture', 'pages' => [['pageNumber' => 1]], 'documents' => [['fields' => [
            'InvoiceTotal' => ['type' => 'currency', 'valueCurrency' => ['amount' => 12.5, 'currencyCode' => 'EUR']]]]]],
    ],
];
file_put_contents("$tmp/etat.json", json_encode($etat));
$port = 18000 + random_int(0, 999);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/faux_graph.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes,
    null, ['FAUX_GRAPH_ETAT' => "$tmp/etat.json"] + getenv());
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}

$pdo = \Ascs\Db::connect(['driver' => 'sqlite', 'sqlite_path' => "$tmp/t.sqlite", 'host' => '', 'name' => '', 'user' => '', 'pass' => '']);
\Ascs\Migrator::run($pdo);
$cfg = \Ascs\Config::load();
$cfg = ['m365_tenant' => 'tenant', 'm365_client_id' => 'id', 'm365_secret' => 'secret', 'm365_boite' => '', 'm365_login_url' => "http://127.0.0.1:$port",
    'm365_graph_url' => "http://127.0.0.1:$port/v1.0", 'ged_site' => 'https://ascs.sharepoint.com/sites/ASCS', 'ged_bibliotheque' => 'Documents',
    'ged_dossiers' => 'Compte, Cheques', 'ocr_endpoint' => "http://127.0.0.1:$port", 'ocr_cle' => 'cle-test', 'ocr_modele' => 'prebuilt-invoice',
    'ocr_pages_mois' => 4, 'ocr_taille_max' => 4000000, 'ged_a_classer' => 'Compte/A CLASSER'] + $cfg;
$i = new Index($pdo, Graph::depuisConfig($cfg, false), $cfg);
$r = $i->executer(10, 5);
$check('premier passage', $r['ok'], $r['resume']);
$q = static fn (string $sql) => $pdo->query($sql)->fetchColumn();
$check('bibliothèque « Documents » choisie', str_contains((string) \Ascs\Parametres::get($pdo, 'ged_drive'), 'drive-1'));
$check('chemin complet', $q("SELECT chemin FROM ged_element WHERE item_id = 'f-fftda'") === 'Compte/2026-2027/03 - NOVEMBRE/26.11.26 - FFTDA - TKD - LICENCE - Facture_0000084562.pdf');
$check('dossiers suivis (Compte, Chèques sans accent dans le réglage), pas Photos', (int) $q("SELECT suivi FROM ged_element WHERE item_id = 'f-chq'") === 1
    && (int) $q("SELECT suivi FROM ged_element WHERE item_id = 'f-photo'") === 0 && (int) $q("SELECT suivi FROM ged_element WHERE item_id = 'd-compte'") === 0);
$check('montants lus dans les PDF', (float) $q("SELECT montant FROM ged_montant WHERE item_id = 'f-fftda'") === 93.19
    && (float) $q("SELECT montant FROM ged_montant WHERE item_id = 'f-remise'") === 1520.0);
$check('OCR : dossier à classer lu en premier, 3 scans lus', (int) $q("SELECT COUNT(*) FROM ged_ocr WHERE statut = 'ok'") === 3
    && $q("SELECT statut FROM ged_ocr WHERE item_id = 'f-ac'") === 'ok', $r['resume']);
$pdo->exec("DELETE FROM ged_ocr WHERE item_id = 'f-scanB'");
$pdo->exec("DELETE FROM ged_montant WHERE item_id = 'f-scanB'");
$pdo->exec("INSERT INTO ged_ocr (item_id, quand, pages, statut) VALUES ('quota', '" . date('Y-m-d H:i:s') . "', 2, 'ok')");
$r2 = $i->lireOcr($i->drive(), 5);
$check('OCR : arrêt au quota du mois', $r2['lus'] === 0 && str_contains((string) $r2['message'], 'pages OCR gratuites'), json_encode($r2, JSON_UNESCAPED_UNICODE));
$pdo->exec("DELETE FROM ged_ocr WHERE item_id = 'quota'");
$i->lireOcr($i->drive(), 5);
$check('OCR : fournisseur, date et total gardés', $q("SELECT fournisseur FROM ged_ocr WHERE item_id = 'f-scanA'") === 'SAS PANIFRAIS'
    && (float) $q("SELECT montant FROM ged_montant WHERE item_id = 'f-scanA' AND montant = 48.30") === 48.3);
$check('OCR : relevés et chèques jamais envoyés', !$q("SELECT 1 FROM ged_ocr WHERE item_id IN ('f-extrait', 'f-chq')"));
$check('deltaLink gardé', str_contains((string) \Ascs\Parametres::get($pdo, 'ged_delta'), 'token=fin'));
$check('lecture complète notée', \Ascs\Parametres::get($pdo, 'ged_complet') === 'oui');

echo "Rapprochement\n";
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (1, '2026-2027', '2026-09-01', '2027-08-31')");
$ins = $pdo->prepare('INSERT INTO compte (id, saison_id, date_operation, debit, credit, valeur, numero_compte, libelle, virement_interne) VALUES (?, 1, ?, 0, 0, ?, ?, ?, 0)');
$ins->execute([1, '2026-11-27', -93.19, '21178301', 'PRLV SEPA FFTDA LICENCES ECH/271126']);
$ins->execute([2, '2026-11-12', -20.81, '21178301', 'COMMISSIONS ET FRAIS DIVERS']);
$ins->execute([3, '2026-11-18', 1520.00, '21178301', 'REM CHQ N1234567 REF1009618008']);
$ins->execute([4, '2026-11-05', -19.99, '21178301', 'PRLV SEPA FREE MOBILE']);
$ins->execute([5, '2026-11-20', -55.00, '21178301', 'CARTE X1234 BOULANGERIE']);
$ins->execute([6, '2026-11-23', -48.30, '21178301', 'CARTE X5678 21/11 PANIFRAIS RILLIEUX']);
$rap = new Rapprochement($pdo);
$l1 = $pdo->query('SELECT * FROM compte WHERE id = 1')->fetch();
$p = $rap->propositions($l1);
$check('FFTDA : facture proposée en premier, sûre', ($p[0]['doc']['item_id'] ?? '') === 'f-fftda' && $p[0]['sur'], json_encode(array_map(static fn ($x) => [$x['doc']['item_id'], $x['score'], $x['raisons']], $p), JSON_UNESCAPED_UNICODE));
$p = $rap->propositions($pdo->query('SELECT * FROM compte WHERE id = 2')->fetch());
$check('commissions : facture de commissions', ($p[0]['doc']['item_id'] ?? '') === 'f-com' && $p[0]['sur']);
$p = $rap->propositions($pdo->query('SELECT * FROM compte WHERE id = 3')->fetch());
$check('REM CHQ : remise de chèques', ($p[0]['doc']['item_id'] ?? '') === 'f-remise' && $p[0]['sur']);
$p = $rap->propositions($pdo->query('SELECT * FROM compte WHERE id = 4')->fetch());
$check('FREE : facture proposée (tiers), pas sûre sans montant', ($p[0]['doc']['item_id'] ?? '') === 'f-free' && !$p[0]['sur']);
$check('extrait de comptes jamais proposé', !array_filter($p, static fn ($x) => $x['doc']['item_id'] === 'f-extrait'));
$p = $rap->propositions($pdo->query('SELECT * FROM compte WHERE id = 5')->fetch());
$check('boulangerie : rien de proposé (date seule ne suffit pas)', $p === []);
$p = $rap->propositions($pdo->query('SELECT * FROM compte WHERE id = 6')->fetch());
$check('scan lu par OCR : total et fournisseur, proposition sûre', ($p[0]['doc']['item_id'] ?? '') === 'f-scanA' && $p[0]['sur'],
    json_encode(array_map(static fn ($x) => [$x['doc']['item_id'], $x['score'], $x['raisons']], $p), JSON_UNESCAPED_UNICODE));
$check('PANIFRAIS n\'est pas pris pour des « frais » bancaires', !array_filter($p, static fn ($x) => $x['doc']['item_id'] === 'f-com'));
$per = ['du' => '2026-09-01', 'au' => '2027-08-31'];
$s = $rap->sansJustificatif('21178301', $per);
$check('6 opérations sans justificatif', count($s) === 6, (string) count($s));
$n = $rap->relierSurs('21178301', $per, 'test@ascs.fr');
$check('4 propositions sûres reliées d\'un coup', $n === 4, (string) $n);
$check('2 opérations restent sans justificatif', count($rap->sansJustificatif('21178301', $per)) === 2);
$check('compte des justificatifs par opération', $rap->compter([1, 2, 5]) === [1 => 1, 2 => 1]);

echo "Changements dans SharePoint\n";
$r = $i->executer(10);
$check('second passage', $r['ok'], $r['resume']);
$check('fichier supprimé retiré, nouveau fichier ajouté', !$q("SELECT 1 FROM ged_element WHERE item_id = 'f-free'") && $q("SELECT suivi FROM ged_element WHERE item_id = 'f-free2'") == 1);
$check('lien conservé', (int) $q('SELECT COUNT(*) FROM ged_lien') === 4);

echo "Import WinDev qui renumérote une opération\n";
$pdo->exec('UPDATE compte SET id = 101 WHERE id = 1');
$check('lien orphelin rattaché à l\'opération de même clé', $rap->reattacher() === 1 && (int) $q("SELECT compte_id FROM ged_lien WHERE item_id = 'f-fftda'") === 101);
$rap->relier(4, 'f-free2', 'test');
$p = $rap->propositions($pdo->query("SELECT * FROM compte WHERE id = 4")->fetch());
$check('apprentissage : libellé déjà relié à FREE', (bool) array_filter($p, static fn ($x) => in_array('déjà relié pour ce libellé', $x['raisons'], true)));

echo "Recherche\n";
$check('par mot', count($rap->rechercher('FFTDA')) === 1);
$check('par fournisseur lu par OCR', ($rap->rechercher('PANIFRAIS')[0]['item_id'] ?? '') === 'f-scanA');
$check('par montant lu dans le PDF', ($rap->rechercher('', 1520.0)[0]['item_id'] ?? '') === 'f-remise');
$check('par dates', count($rap->rechercher('', null, '2026-11-10', '2026-11-15')) === 2);

echo "Texte des documents\n";
$tx = new \Ascs\Ged\Texte($pdo, Graph::depuisConfig($cfg, false), $cfg);
$check('texte gardé à la lecture du PDF', str_contains((string) $q("SELECT texte FROM ged_texte WHERE item_id = 'f-fftda'"), 'FFTDA Facture 0000084562'));
$check('texte de l\'OCR gardé', str_contains((string) $q("SELECT texte FROM ged_texte WHERE item_id = 'f-scanA'"), 'PANIFRAIS'));
$check('recherche dans le texte', ($rap->rechercher('Commissions mois')[0]['item_id'] ?? '') === 'f-com');
$pdo->exec("DELETE FROM ged_texte WHERE item_id = 'f-com'");
$doc = $tx->document('f-com');
$check('document lu avant la 0.44.0 : texte demandé à l\'ouverture', $tx->lire($doc) === null && str_contains((string) $tx->lire($doc, true), '20,81') && $tx->lire($doc) !== null);
$pdo->exec("DELETE FROM ged_texte WHERE item_id = 'f-com'");
$i->executer(10);
$check('ou repris par la tâche planifiée', str_contains((string) $tx->lire($doc), '20,81'));
$check('hors des dossiers suivis : refusé', $tx->document('f-photo') === null && $tx->document('d-nov') === null);
$t = \Ascs\Ged\Texte::propre("Facture 2026-114 du 12/11/2026\nIBAN FR76 1027 8073 0700 0203 5100 145 BIC CMCIFR2A\nRIB 10278 07307 00020351001 45\nTVA FR12345678901 Total 1 241,02 €");
$check('numéros de compte masqués, reste gardé', !str_contains($t, '1027') && !str_contains($t, '00020351001') && str_contains($t, 'BIC CMCIFR2A') && str_contains($t, '1 241,02 €') && str_contains($t, 'FR12345678901'), $t);
$check('texte illisible (polices codées) traité comme un scan', \Ascs\Ged\Texte::propre(str_repeat('#$%!&*"() ', 20)) === '');
$cfgOcr = ['ocr_pages_mois' => 450] + $cfg;
$avant = (int) $q('SELECT SUM(pages) FROM ged_ocr');
(new Index($pdo, Graph::depuisConfig($cfg, false), $cfgOcr))->ocrUn($tx->document('f-scanA'));
$check('OCR à la demande : relu, pages comptées', (int) $q('SELECT SUM(pages) FROM ged_ocr') === $avant + 1 && (float) $q("SELECT total FROM ged_ocr WHERE item_id = 'f-scanA'") === 48.3);
$err = '';
try {
    (new Index($pdo, Graph::depuisConfig($cfg, false), ['ocr_pages_mois' => 1] + $cfg))->ocrUn($tx->document('f-scanA'));
} catch (\RuntimeException $e) {
    $err = $e->getMessage();
}
$check('OCR à la demande : quota du mois respecté', str_contains($err, 'Pages OCR gratuites'));

echo "Classement\n";
$cl = new Classement($pdo, Graph::depuisConfig($cfg, false), $cfg);
$pr = $cl->propositions('a_classer', '2026-2027');
$check('scan à classer : nom et dossier proposés', count($pr) === 1 && $pr[0]['nom'] === '20.11.26 - LYON ARCHERIE - Facture F-778.pdf'
    && $pr[0]['dossier'] === 'Compte/2026-2027/03 - NOVEMBRE', json_encode($pr[0] ?? null, JSON_UNESCAPED_UNICODE));
$chemin = $cl->appliquer('f-ac', $pr[0]['nom'], $pr[0]['dossier'], 'test');
$check('rangé, « (2) » ajouté car le nom existe déjà', $chemin === 'Compte/2026-2027/03 - NOVEMBRE/20.11.26 - LYON ARCHERIE - Facture F-778 (2).pdf', $chemin);
$check('index à jour (chemin, plus dans le dossier à classer)', $q("SELECT chemin FROM ged_element WHERE item_id = 'f-ac'") === $chemin && $cl->propositions('a_classer', '2026-2027') === []);
$chemin = $cl->appliquer('f-scanA', '21.11.26 - PANIFRAIS - Ticket', 'Compte/2026-2027/04 - DECEMBRE', 'test');
$check('dossier manquant créé, extension gardée', $chemin === 'Compte/2026-2027/04 - DECEMBRE/21.11.26 - PANIFRAIS - Ticket.pdf'
    && (int) $q("SELECT COUNT(*) FROM ged_element WHERE nom = '04 - DECEMBRE' AND dossier = 1") === 1, $chemin);
$j = $cl->journal();
$cl->annuler((int) $j[0]['id'], 'test');
$check('annulation : ancien nom et ancien dossier', $q("SELECT chemin FROM ged_element WHERE item_id = 'f-scanA'") === 'Compte/2026-2027/03 - NOVEMBRE/21.11.26 - TICKET-23112026143736.pdf'
    && $q('SELECT annule_le FROM ged_classement WHERE id = ' . (int) $j[0]['id']) !== null);
$err = '';
try {
    $cl->appliquer('f-extrait', 'x', 'Compte/2026-2027', 'test');
} catch (\RuntimeException $e) {
    $err = $e->getMessage();
}
$check('relevés jamais renommés', $err !== '');
$err = '';
try {
    $cl->appliquer('f-scanB', 'x', 'Photos', 'test');
} catch (\RuntimeException $e) {
    $err = $e->getMessage();
}
$check('destination hors dossiers suivis refusée', str_contains($err, 'dossiers suivis'));
$h = $cl->propositions('hors_regle', '2026-2027');
$noms = array_map(static fn ($x) => (string) $x['doc']['nom'], $h);
$check('noms hors règle : scan_0034 listé, noms conformes absents', in_array('scan_0034.pdf', $noms, true) && !in_array('26.11.26 - FFTDA - TKD - LICENCE - Facture_0000084562.pdf', $noms, true), json_encode($noms));
$check('proposition de nom : JJ.MM.AA - TIERS', Classement::tiers('SAS Panifrais & Cie.') === 'PANIFRAIS & CIE' && Classement::saison('2026-08-31') === '2025-2026'
    && Classement::rangMois(9) === 1 && Classement::rangMois(8) === 12);

proc_terminate($srv);
array_map('unlink', glob("$tmp/*"));
rmdir($tmp);
echo $fail === 0 ? "\nTOUS LES CONTRÔLES PASSENT\n" : "\n$fail CONTRÔLE(S) EN ÉCHEC\n";
exit($fail === 0 ? 0 : 1);
