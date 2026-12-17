<?php
declare(strict_types=1);

// Mail > Mails envoyés : types et filtres du journal envoi_mail.
//   php tests/journal_mails.php

$tmp = sys_get_temp_dir() . '/ascs-journal-' . getmypid();
@mkdir($tmp);
@unlink("$tmp/t.sqlite");
putenv('DB_DRIVER=sqlite');
putenv("DB_SQLITE_PATH=$tmp/t.sqlite");

require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/../src/Web/helpers.php';

use Ascs\Domain\JournalMails;

$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? '  OK   ' : '  ÉCHEC ') . $label . ($detail !== '' ? " — $detail" : '') . "\n";
    $fail += $ok ? 0 : 1;
};

$pdo = \Ascs\Db::connect();
\Ascs\Migrator::run($pdo);
$pdo->exec("INSERT INTO saison (id, titre, date_debut, date_fin) VALUES (25, '2026-2027', '2026-09-01', '2027-08-31')");
$pdo->exec("INSERT INTO section (id, titre, montant, presence_token) VALUES (1, 'Judo', 100, 't')");
$pdo->exec("INSERT INTO adherent (id, nom, prenom, genre) VALUES (1, 'MARTIN', 'Léa', 0)");
$pdo->exec("INSERT INTO inscription (id, adherent_id, section_id, saison_id, montant) VALUES (1, 1, 1, 25, 100)");
$pdo->exec("INSERT INTO envoi_mail (date_envoi, destinataire, objet, inscription_id, ok, erreur, par) VALUES
    ('2026-12-01 10:00:00', 'a@x.fr', 'Facture ASCS – Léa MARTIN – Judo', 1, 1, NULL, 'patrick@ascs.fr'),
    ('2026-12-02 10:00:00', 'b@x.fr', 'Demande d''inscription – ASCS', NULL, 1, NULL, 'demande en ligne ABC'),
    ('2026-12-03 10:00:00', 'c@x.fr', 'Infos de rentrée', NULL, 1, NULL, 'mailing 12'),
    ('2026-12-04 10:00:00', 'd@x.fr', 'Votre chèque de caution', 1, 0, 'Boîte pleine', 'rappel caution (tâche automatique)'),
    ('2026-12-05 10:00:00', 'contact@ascs.fr', 'ASCS — à faire : 1 inscription', NULL, 1, NULL, 'alerte bureau (tâche automatique)'),
    ('2026-12-06 10:00:00', 'e@x.fr', 'Liste de présence – Judo', NULL, 1, NULL, 'patrick@ascs.fr'),
    ('2026-12-07 10:00:00', 'a@x.fr', 'Devis coupon sport', 1, 1, NULL, 'patrick@ascs.fr'),
    ('2026-12-08 10:00:00', 'f@x.fr', 'Mail d''essai – ASCS', NULL, 1, NULL, 'patrick@ascs.fr')");
$j = new JournalMails($pdo);
$n = static fn (string $type, string $q = '', string $etat = '', string $du = '', string $au = '') => $j->liste($type, $q, $etat, $du, $au, 1, 100)['total'];
$check('Par défaut : tout sauf les mailings', $n('hors_mailing') === 7);
$check('Tous', $n('tous') === 8);
foreach (['facture' => 1, 'demande' => 1, 'mailing' => 1, 'caution' => 1, 'bureau' => 1, 'animateurs' => 1, 'devis' => 1, 'autre' => 1] as $t => $att) {
    $check("Type $t", $n($t) === $att, (string) $n($t));
}
$check('Recherche par nom d\'adhérent', $n('tous', 'martin') === 3);
$check('En échec', $n('tous', '', 'echec') === 1 && $j->liste('tous', '', '', '', '', 1, 100)['echecs'] === 1);
$check('Période', $n('tous', '', '', '2026-12-02', '2026-12-04') === 3);
$l = $j->liste('tous', '', '', '', '', 1, 100);
$check('Type calculé = filtre', count(array_filter($l['lignes'], static fn ($x) => $x['type'] === 'devis')) === 1 && $l['lignes'][0]['type'] === 'autre');

// Affichage
$_SESSION = [];
$r = $l + ['type' => 'tous', 'etat' => '', 'du' => '', 'au' => '', 'q' => '', 'page' => 1, 'parPage' => 100];
extract($r);
ob_start();
include __DIR__ . '/../templates/mails/journal.php';
$h = ob_get_clean();
$check('Page : lignes et lien vers l\'inscription', substr_count($h, '<tr>') === 9 && str_contains($h, '/inscriptions/1') && str_contains($h, 'Boîte pleine'));

echo $fail ? "\n$fail échec(s)\n" : "\nTout est bon.\n";
exit($fail ? 1 : 0);
