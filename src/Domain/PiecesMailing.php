<?php
declare(strict_types=1);

namespace Ascs\Domain;

use Ascs\Web\App;
use PDO;

/**
 * Pièces jointes des mailings (mode mixte) : les petits fichiers partent en pièce jointe, tant que leur total reste
 * sous SEUIL_JOINT ; les autres sont remplacés dans le mail par un lien de téléchargement (/document/<jeton>).
 * Un mail léger passe mieux les filtres anti-spam et ménage le serveur d'envoi (un fichier de 2 Mo × 800 adresses = 1,6 Go).
 * Les fichiers sont gardés dans storage/mailing/<campagne>/ (jamais servis directement par le web).
 */
final class PiecesMailing
{
    /** Total des pièces jointes à un mail : au-delà, les fichiers suivants (les plus gros) passent en lien. */
    public const SEUIL_JOINT = 500 * 1024;
    public const TAILLE_MAX = 10 * 1024 * 1024;
    public const NOMBRE_MAX = 5;

    /** Types acceptés (lus dans le contenu du fichier, pas dans son nom). */
    public const TYPES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function dossier(int $campagneId): string
    {
        return dirname(__DIR__, 2) . '/storage/mailing/' . $campagneId;
    }

    /** @return list<array<string,mixed>> pièces de la campagne, plus petites d'abord, avec 'mode' = joint | lien */
    public function liste(int $campagneId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM campagne_piece WHERE campagne_id = ? ORDER BY taille, id');
        $st->execute([$campagneId]);
        $total = 0;
        $out = [];
        foreach ($st->fetchAll() as $p) {
            $joint = $total + (int) $p['taille'] <= self::SEUIL_JOINT;
            if ($joint) {
                $total += (int) $p['taille'];
            }
            $out[] = $p + ['mode' => $joint ? 'joint' : 'lien', 'url' => App::urlAbsolue('/document/' . $p['jeton'])];
        }
        return $out;
    }

    /**
     * Ce que reçoit chaque destinataire : pièces jointes (contenu lu une fois par lot) et liens à mettre dans le texte.
     * @return array{jointes:list<array{nom:string,contenu:string,type:string}>,liens:list<array{nom:string,taille:int,url:string}>}
     */
    public function pourEnvoi(int $campagneId): array
    {
        $r = ['jointes' => [], 'liens' => []];
        foreach ($this->liste($campagneId) as $p) {
            $f = self::dossier($campagneId) . '/' . $p['fichier'];
            if ($p['mode'] === 'joint' && is_file($f)) {
                $r['jointes'][] = ['nom' => (string) $p['nom'], 'contenu' => (string) file_get_contents($f), 'type' => (string) $p['type']];
            } else {
                $r['liens'][] = ['nom' => (string) $p['nom'], 'taille' => (int) $p['taille'], 'url' => (string) $p['url']];
            }
        }
        return $r;
    }

    /**
     * Ajoute un fichier envoyé par le formulaire ($_FILES['piece']) à un brouillon.
     * @return ?string message d'erreur
     */
    public function ajouter(int $campagneId, array $fichier): ?string
    {
        if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE || ($fichier['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE) {
            return 'Fichier trop lourd pour le serveur (' . ini_get('upload_max_filesize') . ' au plus).';
        }
        if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $fichier['tmp_name'])) {
            return 'Fichier non reçu.';
        }
        return $this->enregistrer($campagneId, (string) $fichier['name'], (string) $fichier['tmp_name']);
    }

    /** Enregistre un fichier déjà sur le disque (tests, ou ajout depuis le formulaire). @return ?string message d'erreur */
    public function enregistrer(int $campagneId, string $nom, string $chemin): ?string
    {
        $st = $this->pdo->prepare("SELECT statut, canal FROM campagne WHERE id = ?");
        $st->execute([$campagneId]);
        $c = $st->fetch();
        if (!$c || $c['statut'] !== 'brouillon') {
            return 'Les pièces jointes ne se changent que sur un brouillon.';
        }
        if ($c['canal'] !== 'mail') {
            return 'Pas de pièce jointe pour un SMS.';
        }
        $n = $this->pdo->prepare('SELECT COUNT(*) FROM campagne_piece WHERE campagne_id = ?');
        $n->execute([$campagneId]);
        if ((int) $n->fetchColumn() >= self::NOMBRE_MAX) {
            return self::NOMBRE_MAX . ' fichiers au plus par envoi.';
        }
        $taille = (int) filesize($chemin);
        if ($taille <= 0) {
            return 'Fichier vide.';
        }
        if ($taille > self::TAILLE_MAX) {
            return 'Fichier trop lourd (10 Mo au plus).';
        }
        $type = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($chemin);
        // Les fichiers Office récents sont des zip : le type exact se déduit de l'extension, si elle correspond.
        $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
        if (in_array($type, ['application/zip', 'application/octet-stream'], true)) {
            $type = (string) (array_search($ext, self::TYPES, true) ?: $type);
            if (!in_array($ext, ['docx', 'xlsx', 'odt', 'ods'], true)) {
                $type = 'refuse';
            }
        }
        if (!isset(self::TYPES[$type])) {
            return 'Type de fichier non accepté : PDF, image (JPG, PNG, GIF), Word, Excel ou LibreOffice.';
        }
        $propre = self::nomPropre($nom, self::TYPES[$type]);
        $dir = self::dossier($campagneId);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            return 'Impossible de créer le dossier des pièces jointes.';
        }
        $fichier = bin2hex(random_bytes(12)) . '.' . self::TYPES[$type];
        if (!(is_uploaded_file($chemin) ? move_uploaded_file($chemin, "$dir/$fichier") : copy($chemin, "$dir/$fichier"))) {
            return 'Impossible d\'enregistrer le fichier.';
        }
        $this->pdo->prepare('INSERT INTO campagne_piece (campagne_id, nom, type, taille, fichier, jeton, ajoute_le, telechargements) VALUES (?,?,?,?,?,?,?,0)')
            ->execute([$campagneId, $propre, $type, $taille, $fichier, bin2hex(random_bytes(16)), date('Y-m-d H:i:s')]);
        return null;
    }

    /** Nom affiché et envoyé : sans chemin ni caractères gênants, avec la bonne extension. */
    public static function nomPropre(string $nom, string $ext): string
    {
        $base = trim((string) preg_replace('/[\x00-\x1f"\\\\\/:*?<>|]+/u', ' ', pathinfo(basename(str_replace('\\', '/', $nom)), PATHINFO_FILENAME)));
        $base = mb_substr($base !== '' ? $base : 'document', 0, 120);
        return $base . '.' . $ext;
    }

    public function retirer(int $campagneId, int $pieceId): bool
    {
        $st = $this->pdo->prepare("SELECT p.* FROM campagne_piece p JOIN campagne c ON c.id = p.campagne_id WHERE p.id = ? AND p.campagne_id = ? AND c.statut = 'brouillon'");
        $st->execute([$pieceId, $campagneId]);
        $p = $st->fetch();
        if (!$p) {
            return false;
        }
        @unlink(self::dossier($campagneId) . '/' . $p['fichier']);
        $this->pdo->prepare('DELETE FROM campagne_piece WHERE id = ?')->execute([$pieceId]);
        return true;
    }

    /** Brouillon supprimé : fichiers et lignes effacés. */
    public function toutRetirer(int $campagneId): void
    {
        foreach ($this->liste($campagneId) as $p) {
            @unlink(self::dossier($campagneId) . '/' . $p['fichier']);
        }
        @rmdir(self::dossier($campagneId));
        $this->pdo->prepare('DELETE FROM campagne_piece WHERE campagne_id = ?')->execute([$campagneId]);
    }

    /** Pièce demandée par un lien de téléchargement (compte les téléchargements). @return ?array{0:array,1:string} [pièce, chemin] */
    public function parJeton(string $jeton, bool $compter = true): ?array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $jeton)) {
            return null;
        }
        $st = $this->pdo->prepare('SELECT * FROM campagne_piece WHERE jeton = ?');
        $st->execute([$jeton]);
        $p = $st->fetch();
        if (!$p) {
            return null;
        }
        $f = self::dossier((int) $p['campagne_id']) . '/' . $p['fichier'];
        if (!is_file($f)) {
            return null;
        }
        if ($compter) {
            $this->pdo->prepare('UPDATE campagne_piece SET telechargements = telechargements + 1 WHERE id = ?')->execute([$p['id']]);
        }
        return [$p, $f];
    }

    /** Bloc ajouté au texte quand des fichiers passent en lien (ou mis à la place de {documents}). @param list<array{nom:string,taille:int,url:string}> $liens */
    public static function texteLiens(array $liens): string
    {
        if (!$liens) {
            return '';
        }
        $l = [count($liens) > 1 ? 'Documents à télécharger :' : 'Document à télécharger :'];
        foreach ($liens as $x) {
            $l[] = '- ' . $x['nom'] . ' (' . self::taille($x['taille']) . ') : ' . $x['url'];
        }
        return implode("\n", $l);
    }

    public static function taille(int $octets): string
    {
        if ($octets <= 0) {
            return '0 Ko';
        }
        return $octets >= 1024 * 1024 ? number_format($octets / 1048576, 1, ',', ' ') . ' Mo' : max(1, (int) round($octets / 1024)) . ' Ko';
    }
}
