<?php
declare(strict_types=1);

namespace Ascs\Ged;

use Ascs\Config;
use Ascs\Contacts\Graph;
use PDO;
use RuntimeException;

/**
 * Renommage et classement assistés des justificatifs dans SharePoint :
 * - les scans déposés dans le dossier « à classer » (GED_A_CLASSER) reçoivent un nom « JJ.MM.AA - TIERS - Facture n° » et un dossier
 *   « Compte/<saison>/<NN - MOIS> » d'après la date et le fournisseur lus (OCR ou nom) ;
 * - les fichiers déjà rangés dont le nom ne suit pas la règle, ou dont la date du nom ne correspond pas à la facture, reçoivent un nom.
 * Rien n'est fait sans validation ; chaque opération est notée dans ged_classement et peut être annulée.
 * Seuls le nom et le dossier changent (PATCH du driveItem) : jamais de suppression.
 */
final class Classement
{
    private const MOIS = [1 => 'JANVIER', 2 => 'FEVRIER', 3 => 'MARS', 4 => 'AVRIL', 5 => 'MAI', 6 => 'JUIN', 7 => 'JUILLET', 8 => 'AOUT',
        9 => 'SEPTEMBRE', 10 => 'OCTOBRE', 11 => 'NOVEMBRE', 12 => 'DECEMBRE'];
    /** Types de documents dont le nom suit une autre règle (banque, chèques) : jamais renommés. */
    private const EXCLUS = ['releve', 'commission', 'remise', 'cheque'];

    private array $cfg;
    private ?Graph $graph;

    public function __construct(private readonly PDO $pdo, ?Graph $graph = null, ?array $cfg = null)
    {
        $this->cfg = $cfg ?? Config::load();
        $this->graph = $graph ?? Graph::depuisConfig($this->cfg, false);
    }

    public function dossierAClasser(): string
    {
        return (string) $this->cfg['ged_a_classer'];
    }

    /** Le nom suit-il la règle « JJ.MM.AA - TIERS … » ? */
    public static function conforme(string $nom): bool
    {
        return (bool) preg_match('/^\d{2}\.\d{2}\.\d{2} - \S/u', $nom);
    }

    /** Saison « AAAA-AAAA » d'une date (septembre → août). */
    public static function saison(string $date): string
    {
        $a = (int) substr($date, 0, 4);
        $m = (int) substr($date, 5, 2);
        return $m >= 9 ? $a . '-' . ($a + 1) : ($a - 1) . '-' . $a;
    }

    /** Numéro du mois dans la saison : septembre = 01 … août = 12. */
    public static function rangMois(int $mois): int
    {
        return $mois >= 9 ? $mois - 8 : $mois + 4;
    }

    /** Tiers pour un nom de fichier : majuscules sans accents, sans forme juridique ni ponctuation gênante. */
    public static function tiers(string $t): string
    {
        $t = Nom::sansAccents(mb_strtoupper(trim($t)));
        $t = (string) preg_replace('/\b(S\.?A\.?S\.?U?|S\.?A\.?R\.?L\.?|E\.?U\.?R\.?L\.?|S\.?A\.?|SCI|SNC)\b\.?/u', ' ', $t);
        $t = (string) preg_replace('/[^A-Z0-9&\' ]+/u', ' ', $t);
        $t = trim((string) preg_replace('/\s+/', ' ', $t));
        return mb_substr($t, 0, 40);
    }

    /** Nom de fichier sans caractères refusés par SharePoint. */
    public static function propre(string $nom): string
    {
        $nom = (string) preg_replace('/["*:<>?\/\\\\|#%]+/u', ' ', $nom);
        $nom = trim((string) preg_replace('/\s+/u', ' ', $nom), " .");
        return mb_substr($nom, 0, 200);
    }

    /**
     * Fichiers à proposer : vue « a_classer » (dossier de dépôt), « hors_regle » (nom hors règle) ou « dates » (date du nom
     * différente de la facture de plus de 45 jours), pour une saison (dossier Compte/<saison>) sauf pour « a_classer ».
     * @return list<array{doc:array<string,mixed>,nom:?string,dossier:?string,raison:string}>
     */
    public function propositions(string $vue, string $saison, int $max = 100): array
    {
        $exclus = "'" . implode("','", self::EXCLUS) . "'";
        $base = "SELECT e.*, o.fournisseur AS ocr_fournisseur, o.date_facture AS ocr_date, o.numero AS ocr_numero, o.total AS ocr_total, o.statut AS ocr_statut
            FROM ged_element e LEFT JOIN ged_ocr o ON o.item_id = e.item_id
            WHERE e.suivi = 1 AND e.dossier = 0 AND (e.genre IS NULL OR e.genre NOT IN ($exclus))";
        $ac = $this->dossierAClasser();
        if ($vue === 'a_classer') {
            $st = $this->pdo->prepare($base . " AND e.chemin LIKE ? ESCAPE '!' ORDER BY e.modifie_le DESC LIMIT " . $max);
            $st->execute([self::like($ac . '/') ]);
        } else {
            $st = $this->pdo->prepare($base . " AND e.chemin LIKE ? ESCAPE '!' AND e.chemin NOT LIKE ? ESCAPE '!' ORDER BY e.date_doc DESC, e.nom");
            $st->execute([self::like('Compte/' . $saison . '/'), self::like($ac . '/')]);
        }
        $out = [];
        foreach ($st->fetchAll() as $d) {
            $p = $this->proposer($d, $vue === 'a_classer');
            if ($vue === 'hors_regle' && self::conforme((string) $d['nom'])) {
                continue;
            }
            if ($vue === 'dates' && !$p['date_douteuse']) {
                continue;
            }
            $out[] = ['doc' => $d, 'nom' => $p['nom'], 'dossier' => $p['dossier'], 'raison' => $p['raison']];
            if (count($out) >= $max) {
                break;
            }
        }
        return $out;
    }

    /** @return array{nom:?string,dossier:?string,raison:string,date_douteuse:bool} */
    public function proposer(array $d, bool $aClasser): array
    {
        $ext = strtolower(pathinfo((string) $d['nom'], PATHINFO_EXTENSION));
        $n = Nom::lire((string) $d['nom'], dirname((string) $d['chemin']));
        $dateNom = !$n['date_approchee'] ? $n['date_doc'] : null;
        $dateOcr = $d['ocr_date'] ?? null;
        $douteuse = $dateNom && $dateOcr && abs(strtotime($dateNom) - strtotime((string) $dateOcr)) > 45 * 86400;
        $date = $dateOcr ?: $dateNom;
        $tiers = $d['ocr_fournisseur'] ? self::tiers((string) $d['ocr_fournisseur']) : (self::conforme((string) $d['nom']) ? self::tiers((string) $n['tiers']) : '');
        if (!$date || $tiers === '') {
            $attente = ($d['ocr_statut'] ?? null) === null && Ocr::type((string) $d['nom']) !== null;
            return ['nom' => null, 'dossier' => $aClasser ? null : dirname((string) $d['chemin']), 'date_douteuse' => (bool) $douteuse,
                'raison' => $attente ? 'en attente de lecture (OCR)' : 'date ou fournisseur introuvable : nom à saisir'];
        }
        $objet = $d['ocr_numero'] ? 'Facture ' . self::propre(str_replace(['/', '\\'], '-', (string) $d['ocr_numero'])) : ($n['objet'] && self::conforme((string) $d['nom']) ? (string) $n['objet'] : 'Facture');
        $nom = self::propre(date('d.m.y', strtotime($date)) . ' - ' . $tiers . ' - ' . $objet) . ($ext !== '' ? '.' . $ext : '');
        $dossier = $aClasser || $douteuse ? $this->dossierDuMois($date) : dirname((string) $d['chemin']);
        $raison = $aClasser ? 'à classer' : ($douteuse ? 'date du nom (' . date('d/m/Y', strtotime((string) $dateNom)) . ') ≠ date de la facture' : 'nom hors règle');
        if ($d['ocr_total']) {
            $raison .= ' · ' . number_format((float) $d['ocr_total'], 2, ',', ' ') . ' €';
        }
        return ['nom' => $nom === $d['nom'] ? null : $nom, 'dossier' => $dossier, 'raison' => $raison, 'date_douteuse' => (bool) $douteuse];
    }

    /** Dossier du mois dans la saison : le dossier existant de ce mois (« 03 - NOVEMBRE », « 03 - NOVEMBRE 2024 »), sinon « NN - MOIS ». */
    public function dossierDuMois(string $date): string
    {
        $saison = self::saison($date);
        $mois = (int) substr($date, 5, 2);
        $st = $this->pdo->prepare("SELECT e.nom FROM ged_element e WHERE e.dossier = 1 AND e.chemin LIKE ? ESCAPE '!' AND e.chemin NOT LIKE ? ESCAPE '!'");
        $st->execute([self::like('Compte/' . $saison . '/'), self::like('Compte/' . $saison . '/') . '/%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $nom) {
            $c = Nom::sansAccents(mb_strtoupper((string) $nom));
            if (preg_match('/^\d{2}\s*-\s*' . self::MOIS[$mois] . '\b/', $c)) {
                return 'Compte/' . $saison . '/' . $nom;
            }
        }
        return 'Compte/' . $saison . '/' . sprintf('%02d - %s', self::rangMois($mois), self::MOIS[$mois]);
    }

    /**
     * Renomme et/ou déplace un fichier dans SharePoint. Le dossier de destination est créé s'il manque.
     * @return string le nouveau chemin
     */
    public function appliquer(string $itemId, string $nom, string $dossier, string $par): string
    {
        $st = $this->pdo->prepare('SELECT * FROM ged_element WHERE item_id = ? AND dossier = 0 AND suivi = 1');
        $st->execute([$itemId]);
        $e = $st->fetch();
        if (!$e) {
            throw new RuntimeException('Fichier introuvable dans l\'index.');
        }
        if (in_array((string) $e['genre'], self::EXCLUS, true)) {
            throw new RuntimeException('Relevés, factures de commissions, remises et chèques ne sont pas renommés.');
        }
        $ext = pathinfo((string) $e['nom'], PATHINFO_EXTENSION);
        $nom = self::propre($nom);
        if ($nom === '') {
            throw new RuntimeException('Nom vide.');
        }
        if ($ext !== '' && strtolower(pathinfo($nom, PATHINFO_EXTENSION)) !== strtolower($ext)) {
            $nom .= '.' . $ext; // l'extension ne change jamais
        }
        $dossier = trim(str_replace('\\', '/', $dossier), '/');
        $premiers = array_map([Nom::class, 'compact'], explode(',', (string) $this->cfg['ged_dossiers']));
        if ($dossier === '' || !in_array(Nom::compact(explode('/', $dossier)[0]), $premiers, true)) {
            throw new RuntimeException('Le dossier doit être dans un des dossiers suivis (' . $this->cfg['ged_dossiers'] . ').');
        }
        $index = new Index($this->pdo, $this->graph, $this->cfg);
        $drive = $index->drive();
        $parent = $this->assurerDossier($drive, $dossier);
        if ($parent === (string) $e['parent_id'] && $nom === (string) $e['nom']) {
            return (string) $e['chemin'];
        }
        $final = $this->deplacer($drive, $itemId, $nom, $parent);
        $this->pdo->prepare('INSERT INTO ged_classement (item_id, ancien_nom, ancien_parent_id, ancien_chemin, nouveau_nom, nouveau_parent_id, nouveau_chemin, quand, par)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$itemId, $e['nom'], $e['parent_id'], $e['chemin'], $final['name'], $parent,
                $dossier . '/' . $final['name'], date('Y-m-d H:i:s'), mb_substr($par, 0, 150) ?: null]);
        $index->recalculer();
        return $dossier . '/' . $final['name'];
    }

    /** Remet le fichier à son ancien nom et dans son ancien dossier. */
    public function annuler(int $id, string $par): void
    {
        $st = $this->pdo->prepare('SELECT * FROM ged_classement WHERE id = ? AND annule_le IS NULL');
        $st->execute([$id]);
        $j = $st->fetch();
        if (!$j) {
            throw new RuntimeException('Opération introuvable ou déjà annulée.');
        }
        $index = new Index($this->pdo, $this->graph, $this->cfg);
        $this->deplacer($index->drive(), (string) $j['item_id'], (string) $j['ancien_nom'], (string) $j['ancien_parent_id']);
        $this->pdo->prepare('UPDATE ged_classement SET annule_le = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $id]);
        $index->recalculer();
    }

    /** @return list<array<string,mixed>> */
    public function journal(int $max = 30): array
    {
        return $this->pdo->query('SELECT * FROM ged_classement ORDER BY id DESC LIMIT ' . max(1, $max))->fetchAll();
    }

    /** @return array{name:string,id:string} */
    private function deplacer(string $drive, string $itemId, string $nom, string $parent): array
    {
        $base = pathinfo($nom, PATHINFO_FILENAME);
        $ext = pathinfo($nom, PATHINFO_EXTENSION);
        for ($i = 1; $i <= 9; $i++) {
            $essai = $i === 1 ? $nom : $base . ' (' . $i . ')' . ($ext !== '' ? '.' . $ext : '');
            [$code, $r] = $this->graph->appel('PATCH', '/drives/' . rawurlencode($drive) . '/items/' . rawurlencode($itemId),
                ['name' => $essai, 'parentReference' => ['id' => $parent]]);
            if ($code === 200) {
                $this->pdo->prepare('UPDATE ged_element SET nom = ?, parent_id = ?, web_url = COALESCE(?, web_url), modifie_le = COALESCE(?, modifie_le) WHERE item_id = ?')
                    ->execute([mb_substr((string) $r['name'], 0, 255), $parent, $r['webUrl'] ?? null,
                        isset($r['lastModifiedDateTime']) ? date('Y-m-d H:i:s', strtotime((string) $r['lastModifiedDateTime'])) : null, $itemId]);
                return ['name' => (string) $r['name'], 'id' => $itemId];
            }
            if ($code !== 409) {
                throw new RuntimeException(self::erreur('Renommage refusé', $code, $r));
            }
        }
        throw new RuntimeException('Un fichier porte déjà ce nom dans le dossier.');
    }

    /** Identifiant du dossier (chemin dans la bibliothèque), créé au besoin, segment par segment. */
    private function assurerDossier(string $drive, string $chemin): string
    {
        $st = $this->pdo->query('SELECT item_id FROM ged_element WHERE racine = 1');
        $parent = (string) $st->fetchColumn();
        if ($parent === '') {
            throw new RuntimeException('Index vide : lancer d\'abord une mise à jour.');
        }
        $cherche = $this->pdo->prepare('SELECT item_id, nom FROM ged_element WHERE dossier = 1 AND parent_id = ?');
        foreach (explode('/', $chemin) as $seg) {
            $seg = self::propre($seg);
            $cherche->execute([$parent]);
            $trouve = null;
            foreach ($cherche->fetchAll() as $f) {
                if (Nom::compact((string) $f['nom']) === Nom::compact($seg)) {
                    $trouve = (string) $f['item_id'];
                    break;
                }
            }
            if ($trouve === null) {
                [$code, $r] = $this->graph->appel('POST', '/drives/' . rawurlencode($drive) . '/items/' . rawurlencode($parent) . '/children',
                    ['name' => $seg, 'folder' => new \stdClass(), '@microsoft.graph.conflictBehavior' => 'fail']);
                if ($code === 409) {
                    [$code, $r] = $this->graph->appel('GET', '/drives/' . rawurlencode($drive) . '/items/' . rawurlencode($parent) . ':/' . rawurlencode($seg));
                }
                if (!in_array($code, [200, 201], true) || empty($r['id'])) {
                    throw new RuntimeException(self::erreur('Création du dossier « ' . $seg . ' » refusée', $code, $r));
                }
                $trouve = (string) $r['id'];
                $this->pdo->prepare('INSERT INTO ged_element (item_id, parent_id, nom, dossier, racine, suivi, texte_lu, vu_le, web_url) VALUES (?, ?, ?, 1, 0, 0, 0, ?, ?)')
                    ->execute([$trouve, $parent, $seg, date('Y-m-d H:i:s'), $r['webUrl'] ?? null]);
            }
            $parent = $trouve;
        }
        return $parent;
    }

    private static function like(string $s): string
    {
        return strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }

    private static function erreur(string $quoi, int $code, array $r): string
    {
        $msg = (string) ($r['error']['message'] ?? '');
        $conseil = $code === 403 ? ' (l\'application n\'a que le droit de lecture sur le site : lui donner le rôle « write », voir le README)' : '';
        return $quoi . ' : code ' . $code . $conseil . ($msg !== '' ? ' — ' . $msg : '') . '.';
    }
}
