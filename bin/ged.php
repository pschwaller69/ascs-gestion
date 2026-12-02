<?php
declare(strict_types=1);

// Index des justificatifs (SharePoint), à lancer par une tâche cron toutes les heures.
// Ne fait rien tant que GED_SITE et les lignes M365_ du .env ne sont pas remplies. N'affiche rien quand tout va bien.
//   php bin/ged.php            un passage (changements de la bibliothèque, montants de 100 PDF et OCR de 20 scans au plus)
//   php bin/ged.php --tout     relit toute la bibliothèque depuis le début

require __DIR__ . '/../src/autoload.php';

use Ascs\Config;
use Ascs\Db;
use Ascs\Ged\Index;

date_default_timezone_set('Europe/Paris');
if (!Index::configure()) {
    exit(0);
}
$pdo = Db::connect(Config::load());
if (\Ascs\Migrator::tablesPresentes($pdo) < count(\Ascs\Schema::tables())) {
    \Ascs\Migrator::run($pdo); // tables nouvelles d'une mise à jour, si aucune page n'a encore été ouverte
}
$i = new Index($pdo);
if (in_array('--tout', $argv, true)) {
    $i->reinitialiser();
}
@set_time_limit(600);
$r = $i->executer(100, 20);
if (!$r['ok']) {
    fwrite(STDERR, date('d/m/Y H:i') . ' — justificatifs : ' . $r['resume'] . "\n");
    exit(1);
}
