<?php
declare(strict_types=1);

// Mailings : variables du parent et pièces jointes en mode mixte (petits fichiers joints, gros fichiers en lien).
//   php tests/mailing.php

$tmp = sys_get_temp_dir() . '/ascs-mailing-' . getmypid();
@mkdir($tmp);
@unlink("$tmp/t.sqlite");
putenv('DB_DRIVER=sqlite');
putenv("DB_SQLITE_PATH=$tmp/t.sqlite");
putenv('MAIL_TRANSPORT=fichier');
putenv('SMTP_HOST=');
putenv('APP_URL=https://gestion.exemple.fr');
putenv('PUBLIC_URL=');

require __DIR__ . '/../src/autoload.php';

use Ascs\Domain\Mailing;
use Ascs\Domain\PiecesMailing;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};

$pdo = \Ascs\Db::connect();
\Ascs\Migrator::run($pdo);
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (25, '2026-2027', '2026-09-01', '2027-08-31')");
$pdo->exec("INSERT INTO section (id, titre, montant, presence_token) VALUES (1, 'Judo', 100, 'jeton-judo')");
$pdo->exec("INSERT INTO adherent (id, nom, prenom, nom_parent, prenom_parent, mail, genre) VALUES
    (1, 'MARTIN', 'Léa', 'MARTIN', 'Sophie', 'famille.martin@exemple.fr', 0),
    (2, 'DURAND', 'Paul', NULL, NULL, 'paul.durand@exemple.fr', 1),
    (3, 'PETIT', 'Tom', 'BERNARD', 'Julie', 'julie.bernard@exemple.fr', 1)");
$pdo->exec("INSERT INTO inscription (id, adherent_id, section_id, saison_id, montant) VALUES (1, 1, 1, 25, 100), (2, 2, 1, 25, 100), (3, 3, 1, 25, 100)");
\Ascs\Parametres::set($pdo, 'doc_expediteur', 'contact@exemple.fr');

$m = new Mailing($pdo);
$p = new PiecesMailing($pdo);

echo "Variables\n";
$v = Mailing::valeursNoms(['prenom' => 'Léa', 'nom' => 'MARTIN', 'prenom_parent' => 'Sophie', 'nom_parent' => 'MARTIN']);
$check('{prenom_parent} = parent', $v['{prenom_parent}'] === 'Sophie');
$v = Mailing::valeursNoms(['prenom' => 'Paul', 'nom' => 'DURAND', 'prenom_parent' => '', 'nom_parent' => null]);
$check('adulte sans parent : {prenom_parent} = prénom de l\'adhérent', $v['{prenom_parent}'] === 'Paul' && $v['{nom_parent}'] === 'DURAND');
$t = Mailing::personnaliser('Bonjour {prenom_parent} {nom_parent}, {prenom} {nom}', ['prenom' => 'Tom', 'nom' => 'PETIT', 'prenom_parent' => 'Julie', 'nom_parent' => 'BERNARD', 'adherent_id' => 3], 'sms');
$check('{prenom} ne mange pas {prenom_parent}', $t === 'Bonjour Julie BERNARD, Tom PETIT', $t);

echo "Pièces jointes\n";
$id = $m->creer('mail', 'saison', 25, [], 'Gala', "Bonjour {prenom_parent},\n\nProgramme du gala.\n{documents}\nÀ bientôt", 'test');
$petit = "$tmp/affiche.pdf";
file_put_contents($petit, "%PDF-1.4\n" . str_repeat('a', 100 * 1024));
$gros = "$tmp/dossier.pdf";
file_put_contents($gros, "%PDF-1.4\n" . str_repeat('b', 900 * 1024));
$exe = "$tmp/virus.pdf";
file_put_contents($exe, "MZ\x90\x00" . str_repeat("\x00", 2000));
$check('petit PDF ajouté', $p->enregistrer($id, 'Affiche fête été.pdf', $petit) === null);
$check('gros PDF ajouté', $p->enregistrer($id, 'Dossier complet.pdf', $gros) === null);
$check('faux PDF refusé', $p->enregistrer($id, 'virus.pdf', $exe) !== null);
$l = $p->liste($id);
$check('petit joint, gros en lien', count($l) === 2 && $l[0]['mode'] === 'joint' && $l[1]['mode'] === 'lien', implode(',', array_column($l, 'mode')));
$check('nom gardé avec ses accents', $l[0]['nom'] === 'Affiche fête été.pdf', $l[0]['nom']);

$m->valider($id, 'test');
@array_map('unlink', glob(dirname(__DIR__) . '/storage/mails/*.eml') ?: []);
$r = $m->envoyerLot($id);
$check('3 mails envoyés', $r['envoyes'] === 3 && $r['echecs'] === 0, json_encode($r));
$emls = glob(dirname(__DIR__) . '/storage/mails/*.eml') ?: [];
$tout = '';
foreach ($emls as $f) {
    $tout .= file_get_contents($f) . "\n====\n";
}
preg_match_all('/Content-Type: text\/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+\/=\r\n]+)/', $tout, $mm);
$textes = array_map(static fn ($b) => base64_decode(str_replace(["\r", "\n"], '', $b)), $mm[1]);
$joined = implode("\n----\n", $textes);
$check('pièce jointe présente dans chaque mail', substr_count($tout, 'Content-Disposition: attachment; filename="Affiche-fete-ete.pdf"') === 3);
$check('nom exact en UTF-8 (RFC 2231)', str_contains($tout, "filename*=UTF-8''Affiche%20f%C3%AAte%20%C3%A9t%C3%A9.pdf"));
$check('gros fichier non joint', !str_contains($tout, 'Dossier'));
$check('lien de téléchargement à la place de {documents}', substr_count($joined, 'Document à télécharger :') === 3 && str_contains($joined, '/document/') && !str_contains($joined, '{documents}'));
$check('parent nommé (Sophie, Julie) et adulte par son prénom (Paul)', str_contains($joined, 'Bonjour Sophie,') && str_contains($joined, 'Bonjour Julie,') && str_contains($joined, 'Bonjour Paul,'));
$check('lien de désinscription toujours en bas', substr_count($joined, '/desinscription/') === 3);

echo "Téléchargement\n";
$jeton = $l[1]['jeton'];
$d = $p->parJeton($jeton);
$check('jeton reconnu', $d !== null && $d[0]['nom'] === 'Dossier complet.pdf');
$check('téléchargement compté', (int) $pdo->query("SELECT telechargements FROM campagne_piece WHERE jeton = '$jeton'")->fetchColumn() === 1);
$check('jeton inconnu refusé', $p->parJeton(str_repeat('0', 32)) === null && $p->parJeton('../../.env') === null);
$check('campagne envoyée : pièces figées', $p->enregistrer($id, 'autre.pdf', $petit) !== null && !$p->retirer($id, (int) $l[0]['id']));

echo "Membres du CA\n";
$pdo->exec("UPDATE adherent SET membre_ca = 1 WHERE id IN (1, 2)");
$pdo->exec("INSERT INTO adherent (id, nom, prenom, mail, genre, membre_ca, refus_mail) VALUES (4, 'LEROY', 'Anne', 'anne@exemple.fr', 0, 1, 1), (5, 'ROUX', 'Marc', 'marc@exemple.fr', 1, 1, 0)");
$pdo->exec("INSERT INTO inscription (id, adherent_id, section_id, saison_id, montant) VALUES (4, 4, 1, 25, 10), (5, 5, 1, 25, 10)");
$cols = array_keys(\Ascs\Schema::tables()['reglement']['cols']);
$pdo->exec("INSERT INTO reglement (id, inscription_id, mode_reglement_id, montant, date_reglement) VALUES (1, 1, 1, 100, '2026-09-10'), (2, 4, 1, 10, '2026-09-10'), (3, 5, 1, 5, '2026-09-10')");
$ca = $m->destinataires('mail', 'ca', 25);
$noms = array_column($ca['retenus'], 'prenom');
sort($noms);
$check('CA à jour : Léa (réglée) et Anne (désinscrite des informations) ; pas Paul (non réglé), ni Marc (en partie), ni Tom (pas au CA)', $noms === ['Anne', 'Léa'], implode(',', $noms));
$idCa = $m->creer('mail', 'ca', 25, [], 'Convocation', 'Bonjour {prenom_parent}', 'test');
$cCa = $m->campagne($idCa);
$check('sans lien de désinscription', !str_contains(Mailing::personnaliser('x', ['prenom' => 'A', 'nom' => 'B', 'adherent_id' => 1], 'mail', $m->pied($cCa)), 'desinscription')
    && str_contains((string) $m->pied($cCa), 'conseil d\'administration') && count(Mailing::entetes($cCa, ['id' => 1, 'adherent_id' => 1])) === 1);

echo "Brouillon supprimé\n";
$id2 = $m->creer('mail', 'saison', 25, [], 'Essai', 'Bonjour', 'test');
$p->enregistrer($id2, 'a.pdf', $petit);
$dir = PiecesMailing::dossier($id2);
$m->supprimer($id2);
$check('fichiers et lignes effacés', !is_dir($dir) && (int) $pdo->query("SELECT COUNT(*) FROM campagne_piece WHERE campagne_id = $id2")->fetchColumn() === 0);

// ménage
foreach ([$id, $id2] as $c) {
    @array_map('unlink', glob(PiecesMailing::dossier($c) . '/*') ?: []);
    @rmdir(PiecesMailing::dossier($c));
}
@array_map('unlink', $emls);
@unlink("$tmp/t.sqlite");

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
