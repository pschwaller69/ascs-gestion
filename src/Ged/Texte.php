<?php
declare(strict_types=1);

namespace Ascs\Ged;

use Ascs\Config;
use Ascs\Contacts\Graph;
use PDO;

/**
 * Texte des justificatifs (PDF ou OCR), gardé en base pour les lire et y chercher sans ouvrir SharePoint.
 * Les numéros de compte et de carte bancaires sont masqués avant l'enregistrement.
 */
final class Texte
{
    public const MAX = 15000;
    /** Types affichables tels quels par le navigateur. */
    public const TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    private ?Graph $graph;

    public function __construct(private readonly PDO $pdo, ?Graph $graph = null, private ?array $cfg = null)
    {
        $this->cfg ??= Config::load();
        $this->graph = $graph ?? Graph::depuisConfig($this->cfg, false);
    }

    /** Texte lisible et compact ; vide si le PDF ne donne que des signes sans suite (polices codées). */
    public static function propre(string $t): string
    {
        $t = mb_check_encoding($t, 'UTF-8') ? $t : mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
        $t = preg_replace('/[^\P{C}\n\t]+/u', '', $t) ?? '';
        $t = preg_replace(['/[ \t\x{00A0}\x{202F}]+/u', '/ ?\n[ \n]*/u'], [' ', "\n"], $t) ?? '';
        $t = trim($t);
        $signes = preg_match_all('/\S/u', $t);
        if ($signes < 15 || preg_match_all('/[\p{Latin}\d]/u', $t) < 0.6 * $signes) {
            return '';
        }
        $t = preg_replace([
            '/\bFR\d{2} ?(?:\d{4} ?){2}(?:[0-9A-Z]{4} ?){3}[0-9A-Z]{3}\b/u',
            '/\b(?:BE|CH|DE|ES|GB|IE|IT|LT|LU|NL|PT)\d{2}(?: ?[0-9A-Z]{4}){3,6}(?: ?[0-9A-Z]{1,3})?\b/u',
            '/\b\d{5} \d{5} [0-9A-Z]{11} \d{2}\b/u',
            '/\b(?:\d{4} ?){3}\d{4}\b/u',
        ], '•••', $t) ?? '';
        return mb_substr($t, 0, self::MAX);
    }

    public static function garder(PDO $pdo, string $id, string $texte, string $source): void
    {
        $pdo->prepare('DELETE FROM ged_texte WHERE item_id = ?')->execute([$id]);
        $pdo->prepare('INSERT INTO ged_texte (item_id, source, texte, lu_le) VALUES (?, ?, ?, ?)')
            ->execute([$id, $source, self::propre($texte), date('Y-m-d H:i:s')]);
    }

    /** Document suivi (fichier d'un dossier indexé), avec ce que l'OCR a lu. @return ?array<string,mixed> */
    public function document(string $id): ?array
    {
        $st = $this->pdo->prepare("SELECT e.*, o.statut AS ocr_statut, o.fournisseur AS ocr_fournisseur, o.date_facture AS ocr_date, o.numero AS ocr_numero, o.total AS ocr_total
            FROM ged_element e LEFT JOIN ged_ocr o ON o.item_id = e.item_id WHERE e.item_id = ? AND e.suivi = 1 AND e.dossier = 0");
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function extension(array $doc): string
    {
        return strtolower(pathinfo((string) $doc['nom'], PATHINFO_EXTENSION));
    }

    /** Contenu du fichier, lu dans SharePoint. */
    public function contenu(array $doc, int $max = 10_000_000): ?string
    {
        if (!$this->graph || (int) $doc['taille'] > $max) {
            return null;
        }
        $drive = (new Index($this->pdo, $this->graph, $this->cfg))->drive();
        return $this->graph->telecharger('/drives/' . rawurlencode($drive) . '/items/' . rawurlencode((string) $doc['item_id']) . '/content', $max);
    }

    /**
     * Texte gardé ; $charger : lu dans SharePoint s'il ne l'a jamais été (PDF seulement).
     * @return ?string null = pas encore lu, '' = document sans texte (scan)
     */
    public function lire(array $doc, bool $charger = false): ?string
    {
        $st = $this->pdo->prepare('SELECT texte FROM ged_texte WHERE item_id = ?');
        $st->execute([$doc['item_id']]);
        $t = $st->fetchColumn();
        if ($t !== false) {
            return (string) $t;
        }
        if (!$charger || self::extension($doc) !== 'pdf') {
            return null;
        }
        try {
            $pdf = $this->contenu($doc);
        } catch (\RuntimeException) {
            return null; // SharePoint injoignable : nouvel essai à la prochaine ouverture
        }
        if ($pdf === null) {
            return null;
        }
        self::garder($this->pdo, (string) $doc['item_id'], PdfTexte::texte($pdf), 'pdf');
        return $this->lire($doc);
    }
}
