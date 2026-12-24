<?php
declare(strict_types=1);

/**
 * Tâche planifiée (cron toutes les 5 minutes) : envoie le lot suivant des mailings et SMS validés par le bureau.
 *   php bin/envois.php
 * Un lot à la fois (40 mails ou 20 SMS) pour respecter la limite horaire du serveur mail.
 * Envoie aussi, une fois par jour à partir de 9 h, les rappels des chèques de caution (Ascs\Domain\Cautions),
 * et le mail au bureau des inscriptions à valider (Ascs\Domain\AlerteBureau).
 * Relève ensuite la boîte des mailings (avis de non-remise, désinscriptions par mail) : voir Ascs\Mail\Retours.
 */
require dirname(__DIR__) . '/src/autoload.php';

$pdo = Ascs\Db::partagee();
try {
    $pdo->query('SELECT 1 FROM campagne LIMIT 1');
} catch (PDOException) {
    exit(0); // tables pas encore créées (la mise à jour se fait à la première page ouverte)
}
$lock = fopen(dirname(__DIR__) . '/storage/envois.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}
$r = (new Ascs\Domain\Mailing($pdo))->envoyerLot();
if ($r['envoyes'] || $r['echecs']) {
    echo date('Y-m-d H:i:s'), sprintf(" envoyés %d, échecs %d, restants %d\n", $r['envoyes'], $r['echecs'], $r['restants']);
}

// Rappels des chèques de caution : une passe par jour à partir de 9 h (voir Ascs\Domain\Cautions)
try {
    $pdo->query('SELECT 1 FROM rappel_caution LIMIT 1');
    $rc = (new Ascs\Domain\Cautions($pdo))->tache();
    if ($rc && ($rc['envoyes'] || $rc['echecs'])) {
        echo date('Y-m-d H:i:s'), sprintf(" rappels de caution : envoyés %d, échecs %d\n", $rc['envoyes'], $rc['echecs']);
        foreach ($rc['erreurs'] as $err) {
            echo '  ', $err, "\n";
        }
    }
} catch (PDOException) {
    // table pas encore créée
}

// Mail au bureau : inscriptions à valider (par défaut du lundi au jeudi à partir de 14 h, voir Ascs\Domain\AlerteBureau)
try {
    $ab = (new Ascs\Domain\AlerteBureau($pdo))->tache();
    if ($ab && !$ab['rien']) {
        echo date('Y-m-d H:i:s'), ' mail au bureau : ', $ab['envoye'] ? 'envoyé' : 'échec ' . $ab['erreur'], "\n";
    }
} catch (PDOException) {
    // tables pas encore créées
}

// Retours des mailings (boîte contact@m.ascs.fr) : une relève toutes les 15 minutes au plus
try {
    $pdo->query('SELECT 1 FROM mail_retour LIMIT 1');
    $der = strtotime((string) Ascs\Parametres::get($pdo, 'retours_releve_le')) ?: 0;
    if (Ascs\Mail\Retours::config() !== null && time() - $der >= 14 * 60) {
        $rr = (new Ascs\Mail\Retours($pdo))->relever();
        if ($rr['lus'] || $rr['erreur']) {
            echo date('Y-m-d H:i:s'), ' ', $rr['erreur'] ?? Ascs\Mail\Retours::bilan($rr), "\n";
        }
    }
} catch (PDOException) {
    // table pas encore créée
}

// Sauvegarde quotidienne de la base et des fichiers, à partir de 3 h (voir Ascs\Domain\Sauvegardes)
try {
    if ($sv = (new Ascs\Domain\Sauvegardes($pdo))->tache()) {
        echo date('Y-m-d H:i:s'), ' sauvegarde : ', $sv['base'], $sv['fichiers'] ? ', ' . $sv['fichiers'] : '', "\n";
    }
} catch (Throwable $e) {
    Ascs\Web\Erreurs::consigner($e);
    echo date('Y-m-d H:i:s'), ' sauvegarde en échec : ', $e->getMessage(), "\n";
}

// Cartes PASS'Région : photo et code effacés après le délai (voir Ascs\Domain\CartesPass::purger)
try {
    if ($nc = (new Ascs\Domain\CartesPass($pdo))->purger()) {
        echo date('Y-m-d H:i:s'), " cartes PASS'Région effacées : $nc\n";
    }
} catch (Throwable $e) {
    Ascs\Web\Erreurs::consigner($e);
}
