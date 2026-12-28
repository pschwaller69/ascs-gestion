<?php
declare(strict_types=1);

namespace Ascs\Ged;

use Ascs\Domain\Banque;
use Ascs\Domain\Input;
use PDO;

/**
 * Rapprochement des opérations bancaires et des justificatifs de SharePoint : propositions notées (montant lu dans le PDF,
 * tiers du nom de fichier retrouvé dans le libellé, date, liens déjà faits pour le même libellé), liens validés par le bureau.
 */
final class Rapprochement
{
    /** Extensions retenues comme justificatifs (les exports Excel/CSV sont exclus des propositions). */
    private const EXT = ['pdf', 'jpg', 'jpeg', 'png', 'heic', 'msg', 'docx', 'doc'];
    /** Fenêtre de dates : justificatif jusqu'à 75 jours avant l'opération, 20 jours après. */
    private const AVANT = 75;
    private const APRES = 20;

    /** @var ?array<string,array<string,true>> clé de libellé => tiers déjà reliés */
    private ?array $appris = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function cle(array $l): string
    {
        return mb_substr((string) $l['numero_compte'] . '|' . substr((string) $l['date_operation'], 0, 10) . '|'
            . number_format((float) $l['valeur'], 2, '.', '') . '|' . Banque::cle((string) $l['libelle']), 0, 255);
    }

    /* ---------- Liens ---------- */

    /** Justificatifs reliés à une opération (document retiré de SharePoint : nom null). @return list<array<string,mixed>> */
    public function liens(int $compteId): array
    {
        $st = $this->pdo->prepare('SELECT g.item_id, g.cree_le, g.cree_par, e.nom, e.chemin, e.web_url, e.date_doc, e.tiers, e.objet
            FROM ged_lien g LEFT JOIN ged_element e ON e.item_id = g.item_id WHERE g.compte_id = ? ORDER BY g.id');
        $st->execute([$compteId]);
        return $st->fetchAll();
    }

    /** @param list<int> $ids @return array<int,int> nombre de justificatifs par opération */
    public function compter(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (array_chunk($ids, 500) as $lot) {
            foreach ($this->pdo->query('SELECT compte_id, COUNT(*) FROM ged_lien WHERE compte_id IN (' . implode(',', $lot) . ') GROUP BY compte_id')->fetchAll(PDO::FETCH_NUM) as $r) {
                $out[(int) $r[0]] = (int) $r[1];
            }
        }
        return $out;
    }

    public function relier(int $compteId, string $itemId, string $par): bool
    {
        $st = $this->pdo->prepare('SELECT * FROM compte WHERE id = ?');
        $st->execute([$compteId]);
        $l = $st->fetch();
        $st = $this->pdo->prepare('SELECT 1 FROM ged_element WHERE item_id = ? AND dossier = 0');
        $st->execute([$itemId]);
        if (!$l || !$st->fetchColumn()) {
            return false;
        }
        $st = $this->pdo->prepare('SELECT 1 FROM ged_lien WHERE compte_id = ? AND item_id = ?');
        $st->execute([$compteId, $itemId]);
        if (!$st->fetchColumn()) {
            $this->pdo->prepare('INSERT INTO ged_lien (compte_id, cle, item_id, cree_le, cree_par) VALUES (?, ?, ?, ?, ?)')
                ->execute([$compteId, self::cle($l), $itemId, date('Y-m-d H:i:s'), mb_substr($par, 0, 150) ?: null]);
        }
        $this->appris = null;
        return true;
    }

    public function retirer(int $compteId, string $itemId): void
    {
        $this->pdo->prepare('DELETE FROM ged_lien WHERE compte_id = ? AND item_id = ?')->execute([$compteId, $itemId]);
        $this->appris = null;
    }

    /**
     * Liens dont l'opération a disparu (import WinDev qui l'a retirée puis remise sous un autre numéro) :
     * rattachés à l'opération de même clé quand elle est unique. Les autres attendent (l'opération peut revenir).
     */
    public function reattacher(): int
    {
        $n = 0;
        $orph = $this->pdo->query('SELECT g.id, g.cle FROM ged_lien g LEFT JOIN compte c ON c.id = g.compte_id WHERE c.id IS NULL')->fetchAll();
        if (!$orph) {
            return 0;
        }
        $parCle = [];
        foreach ($this->pdo->query('SELECT id, numero_compte, date_operation, valeur, libelle FROM compte')->fetchAll() as $c) {
            $parCle[self::cle($c)][] = (int) $c['id'];
        }
        $maj = $this->pdo->prepare('UPDATE ged_lien SET compte_id = ? WHERE id = ?');
        foreach ($orph as $o) {
            $ids = $parCle[(string) $o['cle']] ?? [];
            if (count($ids) === 1) {
                try {
                    $maj->execute([$ids[0], (int) $o['id']]);
                    $n++;
                } catch (\PDOException) {
                    // déjà relié à cette opération : le doublon disparaît
                    $this->pdo->prepare('DELETE FROM ged_lien WHERE id = ?')->execute([(int) $o['id']]);
                }
            }
        }
        return $n;
    }

    /* ---------- Recherche ---------- */

    /**
     * Recherche dans les justificatifs indexés : mots du nom, du chemin ou du texte, montant (lu dans le PDF ou le nom), dates.
     * @return list<array<string,mixed>>
     */
    public function rechercher(string $q, ?float $montant = null, ?string $du = null, ?string $au = null, int $limite = 100): array
    {
        $w = ['e.suivi = 1', 'e.dossier = 0'];
        $a = [];
        foreach (array_slice(preg_split('/\s+/u', trim($q)) ?: [], 0, 6) as $mot) {
            if ($mot === '') {
                continue;
            }
            $w[] = "(e.chemin LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM ged_ocr o WHERE o.item_id = e.item_id AND (o.fournisseur LIKE ? ESCAPE '!' OR o.numero LIKE ? ESCAPE '!'))
                OR EXISTS (SELECT 1 FROM ged_texte t WHERE t.item_id = e.item_id AND t.texte LIKE ? ESCAPE '!'))";
            array_push($a, Input::like($mot), Input::like($mot), Input::like($mot), Input::like($mot));
        }
        if ($montant !== null && $montant > 0) {
            $w[] = '(e.montant_nom = ? OR EXISTS (SELECT 1 FROM ged_montant m WHERE m.item_id = e.item_id AND m.montant = ?))';
            $a[] = round($montant, 2);
            $a[] = round($montant, 2);
        }
        if ($du) {
            $w[] = 'e.date_doc >= ?';
            $a[] = $du;
        }
        if ($au) {
            $w[] = 'e.date_doc <= ?';
            $a[] = $au;
        }
        $st = $this->pdo->prepare('SELECT e.*, (SELECT COUNT(*) FROM ged_lien g WHERE g.item_id = e.item_id) AS nb_liens,
            o.fournisseur AS ocr_fournisseur, o.date_facture AS ocr_date, o.total AS ocr_total, o.numero AS ocr_numero
            FROM ged_element e LEFT JOIN ged_ocr o ON o.item_id = e.item_id AND o.statut = \'ok\'
            WHERE ' . implode(' AND ', $w) . ' ORDER BY e.date_doc DESC, e.nom LIMIT ' . max(1, min(500, $limite)));
        $st->execute($a);
        return $st->fetchAll();
    }

    /** Opérations reliées à un justificatif. @return list<array<string,mixed>> */
    public function operationsDe(string $itemId): array
    {
        $st = $this->pdo->prepare('SELECT c.id, c.numero_compte, c.date_operation, c.valeur, c.libelle FROM ged_lien g JOIN compte c ON c.id = g.compte_id
            WHERE g.item_id = ? ORDER BY c.date_operation');
        $st->execute([$itemId]);
        return $st->fetchAll();
    }

    /* ---------- Propositions ---------- */

    /**
     * Justificatifs proposés pour une opération, du plus probable au moins probable.
     * @return list<array{doc:array<string,mixed>,score:int,raisons:list<string>,sur:bool}>
     */
    public function propositions(array $l, int $max = 6): array
    {
        $d = substr((string) $l['date_operation'], 0, 10);
        $pool = $this->pool(date('Y-m-d', strtotime($d . ' -' . self::AVANT . ' days')), date('Y-m-d', strtotime($d . ' +' . self::APRES . ' days')), [abs((float) $l['valeur'])]);
        return $this->noter($l, $pool, $max);
    }

    /**
     * Opérations d'une période sans justificatif (hors virements internes), avec la meilleure proposition.
     * @return list<array{ligne:array<string,mixed>,proposition:?array}>
     */
    public function sansJustificatif(string $numero, ?array $periode): array
    {
        $lignes = array_values(array_filter((new Banque($this->pdo))->lignes($numero, $periode),
            static fn ($l) => !(int) $l['virement_interne']));
        $nb = $this->compter(array_map(static fn ($l) => (int) $l['id'], $lignes));
        $lignes = array_values(array_filter($lignes, static fn ($l) => empty($nb[(int) $l['id']])));
        if (!$lignes) {
            return [];
        }
        $dates = array_map(static fn ($l) => substr((string) $l['date_operation'], 0, 10), $lignes);
        $pool = $this->pool(date('Y-m-d', strtotime(min($dates) . ' -' . self::AVANT . ' days')), date('Y-m-d', strtotime(max($dates) . ' +' . self::APRES . ' days')),
            array_map(static fn ($l) => abs((float) $l['valeur']), $lignes));
        $out = [];
        foreach ($lignes as $l) {
            $p = $this->noter($l, $pool, 2);
            $meilleure = $p[0] ?? null;
            if ($meilleure && isset($p[1]) && $p[1]['score'] > $meilleure['score'] - 20) {
                $meilleure['sur'] = false;
            }
            $out[] = ['ligne' => $l, 'proposition' => $meilleure];
        }
        return $out;
    }

    /**
     * Justificatifs candidats : datés dans la fenêtre, ou portant un des montants cherchés (même hors fenêtre).
     * @param list<float> $montants
     * @return array<string,array<string,mixed>> par item_id, avec 'montants' (list<float>) et 'operations' (list<array>)
     */
    private function pool(string $du, string $au, array $montants): array
    {
        $docs = [];
        $st = $this->pdo->prepare("SELECT * FROM ged_element WHERE suivi = 1 AND dossier = 0 AND (genre IS NULL OR genre NOT IN ('releve', 'cheque'))
            AND date_doc >= ? AND date_doc <= ?");
        $st->execute([$du, $au]);
        foreach ($st->fetchAll() as $e) {
            $docs[(string) $e['item_id']] = $e;
        }
        $montants = array_values(array_unique(array_map(static fn ($m) => number_format((float) $m, 2, '.', ''), array_filter($montants, static fn ($m) => $m > 0))));
        foreach (array_chunk($montants, 300) as $lot) {
            $ph = implode(',', array_fill(0, count($lot), '?'));
            $st = $this->pdo->prepare("SELECT e.* FROM ged_element e WHERE e.suivi = 1 AND e.dossier = 0 AND (e.genre IS NULL OR e.genre NOT IN ('releve', 'cheque'))
                AND (e.montant_nom IN ($ph) OR e.item_id IN (SELECT item_id FROM ged_montant WHERE montant IN ($ph)))");
            $st->execute(array_merge($lot, $lot));
            foreach ($st->fetchAll() as $e) {
                $docs[(string) $e['item_id']] = $e;
            }
        }
        $docs = array_filter($docs, static fn ($e) => in_array(strtolower(pathinfo((string) $e['nom'], PATHINFO_EXTENSION)), self::EXT, true));
        if (!$docs) {
            return [];
        }
        foreach ($docs as $id => $e) {
            $docs[$id]['montants'] = [];
            $docs[$id]['operations'] = [];
            $docs[$id]['ocr'] = null;
        }
        foreach (array_chunk(array_keys($docs), 400) as $lot) {
            $ph = implode(',', array_fill(0, count($lot), '?'));
            $st = $this->pdo->prepare("SELECT item_id, fournisseur, date_facture, numero, total FROM ged_ocr WHERE statut = 'ok' AND item_id IN ($ph)");
            $st->execute($lot);
            foreach ($st->fetchAll() as $o) {
                $id = (string) $o['item_id'];
                $docs[$id]['ocr'] = $o;
                // Date lue sur la facture : plus précise que le mois du dossier
                if ($o['date_facture'] && ((int) $docs[$id]['date_approchee'] || !$docs[$id]['date_doc'])) {
                    $docs[$id]['date_doc'] = $o['date_facture'];
                    $docs[$id]['date_approchee'] = 0;
                }
            }
        }
        foreach ($docs as $id => $e) {
            $docs[$id]['mots'] = Nom::mots((string) $e['tiers'] . ' ' . (string) $e['objet'] . ' ' . (string) ($e['ocr']['fournisseur'] ?? ''));
        }
        foreach (array_chunk(array_keys($docs), 400) as $lot) {
            $ph = implode(',', array_fill(0, count($lot), '?'));
            $st = $this->pdo->prepare("SELECT item_id, montant FROM ged_montant WHERE item_id IN ($ph)");
            $st->execute($lot);
            foreach ($st->fetchAll(PDO::FETCH_NUM) as [$id, $m]) {
                $docs[(string) $id]['montants'][] = round((float) $m, 2);
            }
            $st = $this->pdo->prepare("SELECT g.item_id, c.id, c.date_operation, c.valeur FROM ged_lien g JOIN compte c ON c.id = g.compte_id WHERE g.item_id IN ($ph)");
            $st->execute($lot);
            foreach ($st->fetchAll() as $o) {
                $docs[(string) $o['item_id']]['operations'][] = $o;
            }
        }
        return $docs;
    }

    /** @return array<string,array<string,true>> */
    private function appris(): array
    {
        if ($this->appris === null) {
            $this->appris = [];
            foreach ($this->pdo->query('SELECT c.libelle, e.tiers FROM ged_lien g JOIN compte c ON c.id = g.compte_id JOIN ged_element e ON e.item_id = g.item_id
                WHERE e.tiers IS NOT NULL')->fetchAll() as $r) {
                $this->appris[Banque::cle((string) $r['libelle'])][Nom::compact((string) $r['tiers'])] = true;
            }
        }
        return $this->appris;
    }

    /** @return list<array{doc:array<string,mixed>,score:int,raisons:list<string>,sur:bool}> */
    private function noter(array $l, array $pool, int $max): array
    {
        $valeur = round(abs((float) $l['valeur']), 2);
        $lib = (string) $l['libelle'];
        $libMots = Nom::mots($lib);
        $libCompact = Nom::compact($lib);
        $cleLib = Banque::cle($lib);
        $appris = $this->appris()[$cleLib] ?? [];
        $dOp = strtotime(substr((string) $l['date_operation'], 0, 10));
        $libMaj = Nom::sansAccents(mb_strtoupper($lib));
        $remise = (bool) preg_match('/\bREM\s*CHQ|\bREMISE/', $libMaj);
        $frais = (bool) preg_match('/\b(?:COMMISSIONS?|FRAIS|COTIS\w*)\b/', $libMaj);
        $out = [];
        foreach ($pool as $doc) {
            $score = 0;
            $raisons = [];
            $fort = false;
            $montantOk = false;
            if ($valeur > 0 && ((float) $doc['montant_nom'] === $valeur || in_array($valeur, $doc['montants'], true))) {
                $score += 50;
                $raisons[] = 'montant ' . number_format($valeur, 2, ',', ' ') . ' € ' . ($doc['ocr'] && (float) $doc['ocr']['total'] === $valeur ? 'total de la facture (OCR)' : 'trouvé dans le document');
                $fort = $montantOk = true;
            }
            $tiers = (string) $doc['tiers'];
            $communs = array_values(array_intersect($doc['mots'], $libMots));
            if (!$communs) {
                foreach ($doc['mots'] as $m) {
                    if (strlen($m) >= 4 && str_contains($libCompact, $m)) {
                        $communs[] = $m;
                    }
                }
                foreach ([$tiers, (string) ($doc['ocr']['fournisseur'] ?? '')] as $t) {
                    if (!$communs && strlen(Nom::compact($t)) >= 5 && str_contains($libCompact, Nom::compact($t))) {
                        $communs[] = Nom::compact($t);
                    }
                }
            }
            if ($communs) {
                $score += 30 + 8 * min(2, count($communs) - 1);
                $raisons[] = '« ' . implode(', ', array_slice($communs, 0, 3)) . ' » dans le libellé';
                $fort = true;
            }
            if ($tiers !== '' && isset($appris[Nom::compact($tiers)])) {
                $score += 35;
                $raisons[] = 'déjà relié pour ce libellé';
                $fort = true;
            }
            if ($remise && $doc['genre'] === 'remise') {
                $score += 35;
                $raisons[] = 'remise de chèques';
                $fort = true;
            } elseif ($frais && $doc['genre'] === 'commission') {
                $score += 25 + ((string) $doc['compte'] === (string) $l['numero_compte'] ? 10 : 0);
                $raisons[] = 'facture de commissions';
                $fort = true;
            }
            if (!$fort) {
                continue;
            }
            if ($doc['date_doc']) {
                $ecart = (int) round(($dOp - strtotime((string) $doc['date_doc'])) / 86400);
                if ((int) $doc['date_approchee']) {
                    $score += abs($ecart) <= 45 ? 6 : 0;
                } else {
                    $score += (int) max(0, 20 - abs($ecart) / 2.5) - ($ecart < -7 ? 5 : 0);
                    if (abs($ecart) <= 10) {
                        $raisons[] = $ecart === 0 ? 'même date' : 'date proche (' . abs($ecart) . ' j)';
                    }
                }
            }
            $ailleurs = array_values(array_filter($doc['operations'], static fn ($o) => (int) $o['id'] !== (int) $l['id']));
            if ($ailleurs) {
                $score -= 15;
                $raisons[] = 'déjà relié à l\'opération du ' . date('d/m/Y', strtotime((string) $ailleurs[0]['date_operation']));
            }
            if ($score < 30) {
                continue;
            }
            $sur = $montantOk && count($raisons) >= 2 && !$ailleurs && $score >= 75;
            $out[] = ['doc' => $doc, 'score' => $score, 'raisons' => $raisons, 'sur' => $sur];
        }
        usort($out, static fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcmp((string) $b['doc']['date_doc'], (string) $a['doc']['date_doc']));
        return array_slice($out, 0, $max);
    }

    /**
     * Relie d'un coup les propositions sûres (montant trouvé dans le document et au moins une autre raison, sans concurrente proche).
     * @return int nombre de liens créés
     */
    public function relierSurs(string $numero, ?array $periode, string $par): int
    {
        $n = 0;
        $pris = [];
        foreach ($this->sansJustificatif($numero, $periode) as $r) {
            $p = $r['proposition'];
            if (!$p || !$p['sur'] || isset($pris[(string) $p['doc']['item_id']])) {
                continue;
            }
            if ($this->relier((int) $r['ligne']['id'], (string) $p['doc']['item_id'], $par)) {
                $pris[(string) $p['doc']['item_id']] = true;
                $n++;
            }
        }
        return $n;
    }
}
