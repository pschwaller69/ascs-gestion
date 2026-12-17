<?php
declare(strict_types=1);

namespace Ascs\Domain;

use Ascs\Parametres;
use PDO;

/**
 * Réductions par période (demande de Patrick du 16/12/2026) : par exemple −35 % pour toute inscription à partir du 1er janvier,
 * sauf les cartes de séances et le jogging ; d'autres en fin de saison.
 *
 * Calcul, sur le tarif normal de la personne (réduction Rillieux déjà déduite) :
 *   on retire l'adhésion et les frais de dossier de la saison (Rillieux ou extérieurs), on applique le pourcentage au reste,
 *   arrondi à l'euro inférieur, puis on rajoute adhésion et frais (ils ne sont jamais réduits).
 *   Ex. extérieur 300 € : 300 − 10 − 30 = 260 → 169 → 209 €. Rillieux 290 € : 290 − 10 − 20 = 260 → 169 → 199 €.
 * Une période s'applique d'après la date de l'inscription (ou de la demande en ligne) ; si plusieurs se recouvrent, la plus récente gagne.
 * Seul le montant proposé change : le bureau peut toujours taper un autre montant.
 * Réglage : Paramétrage > Réductions (paramètre « reductions », JSON).
 */
final class Reductions
{
    public const CLE = 'reductions';

    /** @var ?\WeakMap<PDO,self> */
    private static ?\WeakMap $instances = null;
    private ?array $liste = null;
    /** @var array<int,array> */
    private array $frais = [];
    /** @var array<string,?int> */
    private array $saisons = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Instance partagée (les gabarits calculent un prix par section). */
    public static function pour(PDO $pdo): self
    {
        self::$instances ??= new \WeakMap();
        return self::$instances[$pdo] ??= new self($pdo);
    }

    /** @return list<array{id:string,libelle:string,du:string,au:?string,pourcentage:float,exclues:list<int>}> triées par date de début */
    public function liste(): array
    {
        if ($this->liste === null) {
            $l = json_decode((string) Parametres::get($this->pdo, self::CLE), true);
            $this->liste = [];
            foreach (is_array($l) ? $l : [] as $r) {
                if (!is_array($r) || empty($r['id']) || empty($r['du'])) {
                    continue;
                }
                $this->liste[] = ['id' => (string) $r['id'], 'libelle' => (string) ($r['libelle'] ?? ''), 'du' => (string) $r['du'],
                    'au' => ($r['au'] ?? '') !== '' ? (string) $r['au'] : null, 'pourcentage' => (float) ($r['pourcentage'] ?? 0),
                    'exclues' => array_values(array_map('intval', (array) ($r['exclues'] ?? [])))];
            }
            usort($this->liste, static fn ($a, $b) => strcmp($a['du'], $b['du']));
        }
        return $this->liste;
    }

    public function trouver(string $id): ?array
    {
        foreach ($this->liste() as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }
        return null;
    }

    /**
     * Crée ou modifie une période. @param array<string,mixed> $in libelle, du, au, pourcentage, exclues[]
     * @return array<string,string> erreurs par champ (vide = enregistré)
     */
    public function enregistrer(array $in, ?string $id = null): array
    {
        $err = [];
        $libelle = mb_substr(trim((string) ($in['libelle'] ?? '')), 0, 80);
        $du = self::date((string) ($in['du'] ?? ''));
        $au = trim((string) ($in['au'] ?? '')) === '' ? null : self::date((string) $in['au']);
        $p = (float) str_replace([',', '%', ' '], ['.', '', ''], (string) ($in['pourcentage'] ?? ''));
        if ($du === null) {
            $err['du'] = 'Date de début invalide.';
        }
        if (trim((string) ($in['au'] ?? '')) !== '' && $au === null) {
            $err['au'] = 'Date de fin invalide.';
        } elseif ($du !== null && $au !== null && $au < $du) {
            $err['au'] = 'La date de fin est avant la date de début.';
        }
        if ($p <= 0 || $p >= 100) {
            $err['pourcentage'] = 'Pourcentage entre 1 et 99.';
        }
        if ($err) {
            return $err;
        }
        $r = ['id' => $id ?? bin2hex(random_bytes(6)), 'libelle' => $libelle !== '' ? $libelle : '−' . self::pct($p) . ' %',
            'du' => $du, 'au' => $au, 'pourcentage' => round($p, 2),
            'exclues' => array_values(array_unique(array_map('intval', (array) ($in['exclues'] ?? []))))];
        $l = array_values(array_filter($this->liste(), static fn ($x) => $x['id'] !== $r['id']));
        $l[] = $r;
        $this->sauver($l);
        return [];
    }

    public function supprimer(string $id): void
    {
        $this->sauver(array_values(array_filter($this->liste(), static fn ($x) => $x['id'] !== $id)));
    }

    /** Période qui s'applique à cette date (la plus récente si plusieurs). */
    public function active(?string $date): ?array
    {
        $date = substr((string) ($date ?: date('Y-m-d')), 0, 10);
        $trouvee = null;
        foreach ($this->liste() as $r) {
            if ($r['du'] <= $date && ($r['au'] === null || $date <= $r['au'])) {
                $trouvee = $r; // liste triée par début : la dernière trouvée est la plus récente
            }
        }
        return $trouvee;
    }

    /** Sections cochées « sans réduction » par défaut sur une nouvelle période : cartes de séances, jogging, bénévole, conseil d'administration. @return list<int> */
    public function exclusionsParDefaut(): array
    {
        $cartes = array_map('intval', $this->pdo->query('SELECT section_id FROM section_carte')->fetchAll(PDO::FETCH_COLUMN));
        $out = [];
        foreach ($this->pdo->query('SELECT id, titre FROM section WHERE essai = 0')->fetchAll() as $s) {
            $t = DuplicateFinder::norm((string) $s['titre']);
            if (in_array((int) $s['id'], $cartes, true) || (bool) preg_match('/alacarte|\d+(cours|seances?)/', $t)
                || str_contains($t, 'jogging') || str_contains($t, 'benevole') || (str_contains($t, 'conseil') && str_contains($t, 'administration'))) {
                $out[] = (int) $s['id'];
            }
        }
        return $out;
    }

    /**
     * Montant proposé après réduction.
     * @param float $normal tarif de la personne, réduction Rillieux comprise (Tarifs::montant)
     * @return array{montant:float,normal:float,reduction:?array}
     */
    public function calculer(float $normal, int $sectionId, bool $rillieux, ?string $date, ?int $saisonId = null): array
    {
        $r = $this->active($date);
        $non = ['montant' => $normal, 'normal' => $normal, 'reduction' => null];
        if ($r === null || $normal <= 0 || in_array($sectionId, $r['exclues'], true)) {
            return $non;
        }
        $saisonId = $saisonId ?: $this->saisonDe(substr((string) ($date ?: date('Y-m-d')), 0, 10));
        if (!$saisonId) {
            return $non;
        }
        $f = $this->frais[$saisonId] ??= (new ResultatSections($this->pdo))->frais($saisonId);
        $fixe = (float) $f['adhesion'] + (float) ($rillieux ? $f['rillieux'] : $f['exterieur']);
        $part = $normal - $fixe;
        if ($part <= 0) {
            return $non; // tarif réduit (bénévole…) : rien à réduire
        }
        $m = $fixe + floor(round($part * (100 - $r['pourcentage']) / 100, 4));
        return ['montant' => round($m, 2), 'normal' => $normal, 'reduction' => $r];
    }

    public function montant(float $normal, int $sectionId, bool $rillieux, ?string $date, ?int $saisonId = null): float
    {
        return $this->calculer($normal, $sectionId, $rillieux, $date, $saisonId)['montant'];
    }

    public static function pct(float $p): string
    {
        return rtrim(rtrim(number_format($p, 2, ',', ''), '0'), ',');
    }

    private function saisonDe(string $date): ?int
    {
        if (!array_key_exists($date, $this->saisons)) {
            $st = $this->pdo->prepare('SELECT id FROM saison WHERE date_debut <= ? AND date_fin >= ? ORDER BY date_debut DESC LIMIT 1');
            $st->execute([$date, $date]);
            $id = $st->fetchColumn();
            $this->saisons[$date] = $id !== false ? (int) $id : null;
        }
        return $this->saisons[$date];
    }

    private function sauver(array $l): void
    {
        Parametres::set($this->pdo, self::CLE, json_encode(array_values($l), JSON_UNESCAPED_UNICODE));
        $this->liste = null;
    }

    /** jj/mm/aaaa ou aaaa-mm-jj → aaaa-mm-jj */
    private static function date(string $s): ?string
    {
        $s = trim($s);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) || preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $s, $n)) {
            [$y, $mo, $d] = isset($m[1]) ? [(int) $m[1], (int) $m[2], (int) $m[3]] : [(int) $n[3], (int) $n[2], (int) $n[1]];
            return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }
        return null;
    }
}
