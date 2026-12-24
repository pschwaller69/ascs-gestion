<?php
declare(strict_types=1);

namespace Ascs\Domain;

use Ascs\Db;
use Ascs\Parametres;
use Ascs\Schema;
use PDO;

/**
 * Sauvegardes de l'application dans storage/sauvegardes (hors du web) :
 *  - quotidienne-AAAA-MM-JJ.sql.gz : toute la base, chaque nuit (bin/envois.php), GARDER_BASE jours gardés ;
 *  - fichiers-AAAA-MM-JJ.zip : logo, signature et pièces des mailings, GARDER_FICHIERS jours gardés ;
 *  - avant-effacement-….sql.gz : juste avant « Effacer toutes les données », jamais supprimées ici.
 * Les photos des cartes PASS'Région ne sont pas dans le zip : elles sont provisoires (voir CartesPass::purger).
 * Un fichier n'apparaît sous son nom qu'une fois complet (écrit d'abord en .tmp).
 */
final class Sauvegardes
{
    public const HEURE = 3;
    public const GARDER_BASE = 14;
    public const GARDER_FICHIERS = 3;
    private const DOSSIERS = ['documents', 'mailing'];

    public function __construct(private readonly PDO $pdo, private readonly ?string $storage = null)
    {
    }

    private function storage(): string
    {
        return $this->storage ?? dirname(__DIR__, 2) . '/storage';
    }

    private function dossier(): string
    {
        $dir = $this->storage() . '/sauvegardes';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            throw new \RuntimeException('Impossible de créer storage/sauvegardes (droits d\'écriture ?).');
        }
        return $dir;
    }

    /**
     * Toute la base en SQL compressé. Le fichier se suffit : il crée les tables absentes et vide chaque table avant
     * de la remplir, il s'importe donc tel quel (phpMyAdmin > Importer). Renvoie le nom du fichier.
     */
    public function base(string $nom, string $motif): string
    {
        $chemin = $this->dossier() . '/' . $nom;
        $tmp = $chemin . '.tmp';
        $gz = @gzopen($tmp, 'wb6');
        if ($gz === false) {
            throw new \RuntimeException('Impossible d\'écrire la sauvegarde.');
        }
        $ecrire = static function (string $s) use ($gz): void {
            if (gzwrite($gz, $s) !== strlen($s)) {
                throw new \RuntimeException('Sauvegarde incomplète (disque plein ?).');
            }
        };
        // Même état de la base pour toutes les tables, même si quelqu'un saisit pendant la sauvegarde
        $transaction = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
        try {
            $ecrire('-- Sauvegarde ASCS du ' . date('d/m/Y H:i:s') . " ($motif)\n-- Restauration : importer ce fichier dans phpMyAdmin. Il REMPLACE tout le contenu des tables.\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
            foreach (Schema::ddl('mysql') as $sql) {
                $ecrire($sql . ";\n");
            }
            foreach (array_keys(Schema::tables()) as $t) {
                $ecrire("\n-- $t\nDELETE FROM `$t`;\n");
                $st = $this->pdo->query("SELECT * FROM `$t`");
                while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                    $vals = array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $this->pdo->quote((string) $v)), $r);
                    $ecrire("INSERT INTO `$t` (`" . implode('`, `', array_keys($r)) . '`) VALUES (' . implode(', ', $vals) . ");\n");
                }
            }
            $ecrire("\nSET FOREIGN_KEY_CHECKS=1;\n-- Fin de la sauvegarde\n");
            if (!gzclose($gz) || !rename($tmp, $chemin)) {
                throw new \RuntimeException('Impossible d\'enregistrer la sauvegarde.');
            }
        } catch (\Throwable $e) {
            if (is_resource($gz)) {
                gzclose($gz);
            }
            @unlink($tmp);
            throw $e;
        } finally {
            if ($transaction) {
                $this->pdo->rollBack(); // lecture seule
            }
        }
        @chmod($chemin, 0600);
        return $nom;
    }

    /** Logo, signature et pièces des mailings dans un zip ; null s'il n'y a rien à sauvegarder. */
    public function fichiers(string $nom): ?string
    {
        $liste = [];
        foreach (self::DOSSIERS as $d) {
            $racine = $this->storage() . '/' . $d;
            if (!is_dir($racine)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile()) {
                    $liste[$f->getPathname()] = $d . substr($f->getPathname(), strlen($racine));
                }
            }
        }
        if (!$liste) {
            return null;
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Extension zip absente : fichiers non sauvegardés.');
        }
        $chemin = $this->dossier() . '/' . $nom;
        $zip = new \ZipArchive();
        if ($zip->open($chemin . '.tmp', \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Impossible d\'écrire la sauvegarde des fichiers.');
        }
        foreach ($liste as $source => $dans) {
            $zip->addFile($source, $dans);
        }
        if (!$zip->close() || !rename($chemin . '.tmp', $chemin)) {
            @unlink($chemin . '.tmp');
            throw new \RuntimeException('Impossible d\'enregistrer la sauvegarde des fichiers.');
        }
        @chmod($chemin, 0600);
        return $nom;
    }

    /**
     * Tâche planifiée : une fois par jour à partir de HEURE h ; après un échec, nouvel essai au bout d'une heure.
     * @return ?array{base:string,fichiers:?string} null si rien à faire
     */
    public function tache(?int $maintenant = null): ?array
    {
        $t = $maintenant ?? time();
        $jour = date('Y-m-d', $t);
        if ((int) date('G', $t) < self::HEURE || Parametres::get($this->pdo, 'sauvegarde_le') === $jour
            || $t - (int) Parametres::get($this->pdo, 'sauvegarde_essai') < 3600) {
            return null;
        }
        Parametres::set($this->pdo, 'sauvegarde_essai', (string) $t);
        $r = ['base' => $this->base("quotidienne-$jour.sql.gz", 'quotidienne'), 'fichiers' => $this->fichiers("fichiers-$jour.zip")];
        Parametres::set($this->pdo, 'sauvegarde_le', $jour);
        $this->elaguer('quotidienne-*.sql.gz', self::GARDER_BASE);
        $this->elaguer('fichiers-*.zip', self::GARDER_FICHIERS);
        return $r;
    }

    private function elaguer(string $motif, int $garder): void
    {
        $f = glob($this->dossier() . '/' . $motif) ?: [];
        rsort($f); // la date est dans le nom
        foreach (array_slice($f, $garder) as $vieux) {
            @unlink($vieux);
        }
    }
}
