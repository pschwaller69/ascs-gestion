<?php
declare(strict_types=1);

namespace Ascs\Ged;

use Ascs\Config;
use Ascs\Contacts\Graph;
use Ascs\Db;
use Ascs\Parametres;
use PDO;
use RuntimeException;

/**
 * Index des justificatifs : copie, dans la base, de l'arborescence de la bibliothèque SharePoint de l'association
 * (noms, chemins, dates, liens), tenue à jour par la requête « delta » de Microsoft Graph. Rien n'est jamais écrit
 * dans SharePoint : l'application a seulement le droit de lecture sur ce site (Sites.Selected, rôle read).
 */
final class Index
{
    /** Pages de 200 éléments lues par passage ; la suite est reprise au passage suivant. */
    private const PAGES_PAR_PASSAGE = 40;
    /** PDF plus gros : pas de lecture des montants. */
    private const TAILLE_MAX_PDF = 10_000_000;

    private ?Graph $graph;
    private array $cfg;

    public function __construct(private readonly PDO $pdo, ?Graph $graph = null, ?array $cfg = null)
    {
        $this->cfg = $cfg ?? Config::load();
        $this->graph = $graph ?? Graph::depuisConfig($this->cfg, false);
    }

    public static function configure(?array $c = null): bool
    {
        $c ??= Config::load();
        return trim($c['ged_site']) !== '' && Graph::depuisConfig($c, false) !== null;
    }

    public function actif(): bool
    {
        return $this->graph !== null && trim($this->cfg['ged_site']) !== '';
    }

    /** @return list<string> dossiers suivis, en majuscules sans accents */
    public function dossiers(): array
    {
        return array_values(array_filter(array_map(static fn ($d) => Nom::compact(trim($d)), explode(',', $this->cfg['ged_dossiers']))));
    }

    /** @return array{quand:?string,resume:?string,ok:bool} */
    public function derniere(): array
    {
        $d = json_decode((string) Parametres::get($this->pdo, 'ged_derniere'), true);
        return is_array($d) ? $d + ['quand' => null, 'resume' => null, 'ok' => false] : ['quand' => null, 'resume' => null, 'ok' => false];
    }

    /** @return array{fichiers:int,lus:int,montants:int,a_lire:int} */
    public function etat(): array
    {
        $q = fn (string $sql) => (int) $this->pdo->query($sql)->fetchColumn();
        return [
            'fichiers' => $q('SELECT COUNT(*) FROM ged_element WHERE suivi = 1 AND dossier = 0'),
            'lus' => $q("SELECT COUNT(*) FROM ged_element WHERE suivi = 1 AND dossier = 0 AND texte_lu = 1 AND LOWER(nom) LIKE '%.pdf'"),
            'montants' => $q('SELECT COUNT(DISTINCT item_id) FROM ged_montant'),
            'a_lire' => $q("SELECT COUNT(*) FROM ged_element WHERE suivi = 1 AND dossier = 0 AND texte_lu = 0 AND LOWER(nom) LIKE '%.pdf'"),
        ];
    }

    /**
     * Un passage : lecture des changements de la bibliothèque, puis des montants de quelques PDF.
     * @return array{ok:bool,resume:string,changes:int,textes:int}
     */
    public function executer(int $maxTextes = 40): array
    {
        if (!$this->actif()) {
            return ['ok' => false, 'resume' => 'non configuré', 'changes' => 0, 'textes' => 0];
        }
        $changes = 0;
        $textes = 0;
        try {
            $drive = $this->drive();
            $changes = $this->delta($drive);
            $textes = $this->lireTextes($drive, $maxTextes);
            (new Rapprochement($this->pdo))->reattacher();
            $e = $this->etat();
            $resume = $changes . ' changement(s) lu(s), ' . $e['fichiers'] . ' justificatif(s) indexé(s)'
                . ($textes ? ', montants lus dans ' . $textes . ' PDF' : '') . ($e['a_lire'] ? ' (' . $e['a_lire'] . ' PDF encore à lire)' : '');
            $ok = true;
        } catch (\Throwable $ex) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $resume = $ex instanceof RuntimeException ? $ex->getMessage() : 'Erreur : ' . $ex->getMessage();
            $ok = false;
        }
        Parametres::set($this->pdo, 'ged_derniere', (string) json_encode(['quand' => date('Y-m-d H:i:s'), 'resume' => $resume, 'ok' => $ok], JSON_UNESCAPED_UNICODE));
        return ['ok' => $ok, 'resume' => $resume, 'changes' => $changes, 'textes' => $textes];
    }

    /** Identifiant de la bibliothèque (drive), retrouvé depuis l'adresse du site et gardé en base. */
    public function drive(): string
    {
        $site = rtrim(trim($this->cfg['ged_site']), '/');
        $biblio = trim($this->cfg['ged_bibliotheque']) ?: 'Documents';
        $memo = json_decode((string) Parametres::get($this->pdo, 'ged_drive'), true);
        if (is_array($memo) && ($memo['site'] ?? '') === $site && ($memo['biblio'] ?? '') === $biblio && !empty($memo['drive'])) {
            return (string) $memo['drive'];
        }
        $u = parse_url(preg_match('#^https?://#', $site) ? $site : 'https://' . $site);
        if (empty($u['host'])) {
            throw new RuntimeException('GED_SITE invalide : mettre l\'adresse du site, par exemple https://ascs.sharepoint.com/sites/ASCS.');
        }
        $chemin = rtrim($u['path'] ?? '', '/');
        [$code, $s] = $this->graph->appel('GET', '/sites/' . $u['host'] . ($chemin !== '' ? ':' . $chemin : ''));
        if ($code !== 200 || empty($s['id'])) {
            throw new RuntimeException(self::erreur('Site SharePoint introuvable (' . $site . ')', $code, $s)
                . ' Vérifier GED_SITE et le droit de l\'application sur ce site (Sites.Selected, rôle read).');
        }
        [$code, $d] = $this->graph->appel('GET', '/sites/' . rawurlencode((string) $s['id']) . '/drives?$select=id,name,webUrl');
        if ($code !== 200) {
            throw new RuntimeException(self::erreur('Bibliothèques du site illisibles', $code, $d));
        }
        $choix = null;
        foreach ($d['value'] ?? [] as $dr) {
            $nom = Nom::compact((string) ($dr['name'] ?? ''));
            if ($nom === Nom::compact($biblio) || ($choix === null && in_array($nom, ['DOCUMENTS', 'DOCUMENTSPARTAGES', 'SHAREDDOCUMENTS'], true))) {
                $choix = $dr;
                if ($nom === Nom::compact($biblio)) {
                    break;
                }
            }
        }
        if (!$choix) {
            $noms = implode(', ', array_map(static fn ($x) => (string) ($x['name'] ?? ''), $d['value'] ?? []));
            throw new RuntimeException('Bibliothèque « ' . $biblio . ' » absente du site (bibliothèques : ' . ($noms ?: 'aucune') . '). Régler GED_BIBLIOTHEQUE.');
        }
        Parametres::set($this->pdo, 'ged_drive', (string) json_encode(['site' => $site, 'biblio' => $biblio, 'drive' => $choix['id']]));
        Parametres::set($this->pdo, 'ged_delta', null);
        return (string) $choix['id'];
    }

    /** Lecture des changements depuis le dernier passage (tout, la première fois). */
    private function delta(string $drive): int
    {
        $url = Parametres::get($this->pdo, 'ged_delta')
            ?: '/drives/' . rawurlencode($drive) . '/root/delta?$select=id,name,parentReference,file,folder,size,lastModifiedDateTime,webUrl,deleted,root';
        $n = 0;
        $maintenant = date('Y-m-d H:i:s');
        $up = Db::upsertStatement($this->pdo, 'ged_element',
            ['item_id', 'parent_id', 'nom', 'dossier', 'racine', 'taille', 'modifie_le', 'web_url', 'suivi', 'texte_lu', 'vu_le'], ['item_id'], ['suivi']);
        $del = $this->pdo->prepare('DELETE FROM ged_element WHERE item_id = ?');
        $delM = $this->pdo->prepare('DELETE FROM ged_montant WHERE item_id = ?');
        $avant = $this->pdo->prepare('SELECT modifie_le, texte_lu FROM ged_element WHERE item_id = ?');
        for ($page = 0; $page < self::PAGES_PAR_PASSAGE; $page++) {
            [$code, $r] = $this->graph->appel('GET', $url);
            if ($code === 410) {
                // Jeton de suite expiré : tout relire
                Parametres::set($this->pdo, 'ged_delta', null);
                $url = '/drives/' . rawurlencode($drive) . '/root/delta?$select=id,name,parentReference,file,folder,size,lastModifiedDateTime,webUrl,deleted,root';
                continue;
            }
            if ($code !== 200) {
                throw new RuntimeException(self::erreur('Lecture de la bibliothèque refusée', $code, $r));
            }
            $this->pdo->beginTransaction();
            foreach ($r['value'] ?? [] as $it) {
                $id = (string) ($it['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $n++;
                if (isset($it['deleted'])) {
                    $del->execute([$id]);
                    $delM->execute([$id]);
                    continue;
                }
                $mod = isset($it['lastModifiedDateTime']) ? date('Y-m-d H:i:s', strtotime((string) $it['lastModifiedDateTime'])) : null;
                $avant->execute([$id]);
                $a = $avant->fetch();
                // Fichier modifié depuis la dernière lecture : ses montants seront relus
                $lu = $a && (string) $a['modifie_le'] === (string) $mod ? (int) $a['texte_lu'] : 0;
                if (!$lu) {
                    $delM->execute([$id]);
                }
                $up->execute([
                    'item_id' => $id, 'parent_id' => isset($it['root']) ? null : ($it['parentReference']['id'] ?? null),
                    'nom' => mb_substr(Nom::masquer((string) ($it['name'] ?? '')), 0, 255), 'dossier' => isset($it['folder']) || isset($it['root']) ? 1 : 0,
                    'racine' => isset($it['root']) ? 1 : 0,
                    // taille des fichiers seulement (celle d'un dossier, cumulée, dépasse vite la colonne INT)
                    'taille' => isset($it['file'], $it['size']) ? min((int) $it['size'], 2147483647) : null, 'modifie_le' => $mod,
                    'web_url' => $it['webUrl'] ?? null, 'suivi' => 0, 'texte_lu' => $lu, 'vu_le' => $maintenant,
                ]);
            }
            $this->pdo->commit();
            if (!empty($r['@odata.nextLink'])) {
                $url = (string) $r['@odata.nextLink'];
                Parametres::set($this->pdo, 'ged_delta', $url);
                continue;
            }
            if (!empty($r['@odata.deltaLink'])) {
                Parametres::set($this->pdo, 'ged_delta', (string) $r['@odata.deltaLink']);
            }
            break;
        }
        if ($n) {
            $this->recalculer();
        }
        return $n;
    }

    /** Chemins complets, dossiers suivis et champs lus dans les noms (après chaque lecture de changements). */
    public function recalculer(): void
    {
        $tous = [];
        foreach ($this->pdo->query('SELECT item_id, parent_id, nom, racine FROM ged_element')->fetchAll() as $r) {
            $tous[(string) $r['item_id']] = $r;
        }
        $chemins = [];
        $chemin = function (string $id, int $prof = 0) use (&$chemin, &$chemins, $tous): ?string {
            if (isset($chemins[$id])) {
                return $chemins[$id];
            }
            $e = $tous[$id] ?? null;
            if (!$e || $prof > 30) {
                return null;
            }
            if ((int) $e['racine']) {
                return $chemins[$id] = '';
            }
            $p = $e['parent_id'] !== null ? $chemin((string) $e['parent_id'], $prof + 1) : null;
            return $chemins[$id] = $p === null ? null : ($p === '' ? '' : $p . '/') . $e['nom'];
        };
        $suivis = $this->dossiers();
        $maj = $this->pdo->prepare('UPDATE ged_element SET chemin = ?, suivi = ?, date_doc = ?, date_approchee = ?, tiers = ?, objet = ?, genre = ?, compte = ?, montant_nom = ? WHERE item_id = ?');
        $orphelins = [];
        $this->pdo->beginTransaction();
        foreach ($tous as $id => $e) {
            $c = $chemin((string) $id);
            if ($c === null) {
                // Parent disparu (dossier supprimé) : l'élément n'existe plus dans la bibliothèque
                $orphelins[] = (string) $id;
                continue;
            }
            $premier = Nom::compact(explode('/', $c)[0]);
            $suivi = $c !== '' && in_array($premier, $suivis, true) && str_contains($c, '/') ? 1 : 0;
            $n = $suivi ? Nom::lire((string) $e['nom'], dirname($c)) : null;
            $maj->execute([$c, $suivi, $n['date_doc'] ?? null, (int) ($n['date_approchee'] ?? false), $n['tiers'] ?? null, isset($n['objet']) ? mb_substr((string) $n['objet'], 0, 255) : null,
                $n['genre'] ?? null, $n['compte'] ?? null, $n['montant_nom'] ?? null, $id]);
        }
        foreach ($orphelins as $id) {
            $this->pdo->prepare('DELETE FROM ged_element WHERE item_id = ?')->execute([$id]);
            $this->pdo->prepare('DELETE FROM ged_montant WHERE item_id = ?')->execute([$id]);
        }
        $this->pdo->commit();
    }

    /** Montants des PDF pas encore lus (les plus récents d'abord). */
    private function lireTextes(string $drive, int $max): int
    {
        if ($max <= 0) {
            return 0;
        }
        $st = $this->pdo->prepare("SELECT item_id, taille FROM ged_element WHERE suivi = 1 AND dossier = 0 AND texte_lu = 0 AND LOWER(nom) LIKE '%.pdf'
            ORDER BY date_doc DESC, modifie_le DESC LIMIT " . $max);
        $st->execute();
        $ins = $this->pdo->prepare('INSERT INTO ged_montant (item_id, montant) VALUES (?, ?)');
        $fait = $this->pdo->prepare('UPDATE ged_element SET texte_lu = 1 WHERE item_id = ?');
        $n = 0;
        $debut = time();
        foreach ($st->fetchAll() as $f) {
            if (time() - $debut > 90) {
                break;
            }
            $id = (string) $f['item_id'];
            $pdf = (int) $f['taille'] <= self::TAILLE_MAX_PDF
                ? $this->graph->telecharger('/drives/' . rawurlencode($drive) . '/items/' . rawurlencode($id) . '/content', self::TAILLE_MAX_PDF) : null;
            $this->pdo->prepare('DELETE FROM ged_montant WHERE item_id = ?')->execute([$id]);
            foreach ($pdf !== null ? PdfTexte::montants(PdfTexte::texte($pdf)) : [] as $m) {
                $ins->execute([$id, $m]);
            }
            $fait->execute([$id]);
            $n++;
        }
        return $n;
    }

    /** Tout relire depuis le début au prochain passage (après un changement de GED_DOSSIERS, par exemple). */
    public function reinitialiser(): void
    {
        Parametres::set($this->pdo, 'ged_delta', null);
        Parametres::set($this->pdo, 'ged_drive', null);
    }

    private static function erreur(string $quoi, int $code, array $r): string
    {
        $msg = (string) ($r['error']['message'] ?? '');
        $conseil = match (true) {
            $code === 401 => ' (identifiants M365_ refusés ou secret expiré)',
            $code === 403 => ' (accès refusé : l\'application n\'a pas encore le droit de lecture sur ce site)',
            $code === 404 => ' (introuvable)',
            default => '',
        };
        return $quoi . ' : code ' . $code . $conseil . ($msg !== '' ? ' — ' . $msg : '') . '.';
    }
}
