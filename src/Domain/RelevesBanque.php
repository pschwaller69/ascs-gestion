<?php
declare(strict_types=1);

namespace Ascs\Domain;

use Ascs\Parametres;
use PDO;

/**
 * Relevés à télécharger à temps (demande de Patrick du 27/12/2026) : la banque ne laisse télécharger gratuitement que les
 * opérations récentes (environ 60 jours). Un compte est à jour à la date du dernier relevé récent importé, du dernier
 * « Rien de nouveau », ou à défaut de sa dernière opération. L'alerte apparaît à la moitié du délai, urgente aux trois quarts.
 */
final class RelevesBanque
{
    public const DELAI_DEFAUT = 60;
    /** Un fichier dont la dernière opération est plus vieille ne prouve pas que le compte est à jour. */
    private const FICHIER_RECENT = 14;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function delai(): int
    {
        return (int) (Parametres::get($this->pdo, 'banque_delai') ?: self::DELAI_DEFAUT);
    }

    public function reglerDelai(int $jours): void
    {
        Parametres::set($this->pdo, 'banque_delai', (string) max(10, min(730, $jours)));
    }

    /** Compte à jour à cette date (« Rien de nouveau »). Seulement un compte connu. */
    public function marquer(string $numero, ?string $jour = null): bool
    {
        $numero = Banque::actuel($numero);
        if (!in_array($numero, array_column((new Banque($this->pdo))->comptes(), 'numero'), true)) {
            return false;
        }
        $m = $this->marques();
        $m[$numero] = max($jour ?? date('Y-m-d'), $m[$numero] ?? '');
        Parametres::set($this->pdo, 'banque_releves', json_encode($m));
        return true;
    }

    /** Relevé lu ou importé : le compte est à jour si le fichier va jusqu'à ces derniers jours. @param list<array<string,mixed>> $lignes */
    public function releveLu(string $numero, array $lignes, ?string $jour = null): bool
    {
        $jour ??= date('Y-m-d');
        $dates = array_map(static fn ($d) => substr((string) $d, 0, 10), array_column($lignes, 'date'));
        if (!$dates || max($dates) < date('Y-m-d', strtotime($jour . ' -' . self::FICHIER_RECENT . ' days'))) {
            return false;
        }
        return $this->marquer($numero, $jour);
    }

    /**
     * Situation de chaque compte, le plus pressé d'abord.
     * @return list<array{numero:string,nom:string,a_jour:string,limite:string,reste:int,niveau:string}> niveau : ok | bientot | urgent | depasse
     */
    public function etat(?string $jour = null): array
    {
        $jour ??= date('Y-m-d');
        $delai = $this->delai();
        $m = $this->marques();
        $out = [];
        foreach ((new Banque($this->pdo))->comptes() as $c) {
            $aJour = max(substr((string) $c['derniere'], 0, 10), $m[$c['numero']] ?? '');
            $limite = date('Y-m-d', strtotime($aJour . ' +' . $delai . ' days'));
            $reste = (int) round((strtotime($limite . ' 12:00') - strtotime($jour . ' 12:00')) / 86400);
            $out[] = ['numero' => $c['numero'], 'nom' => $c['nom'] ?: 'Compte ' . $c['numero'], 'a_jour' => $aJour, 'limite' => $limite, 'reste' => $reste,
                'niveau' => $reste < 0 ? 'depasse' : ($reste <= $delai / 4 ? 'urgent' : ($reste <= $delai / 2 ? 'bientot' : 'ok'))];
        }
        usort($out, static fn ($a, $b) => $a['reste'] <=> $b['reste']);
        return $out;
    }

    /** Comptes à signaler sur l'accueil. */
    public function alertes(?string $jour = null): array
    {
        return array_values(array_filter($this->etat($jour), static fn ($x) => $x['niveau'] !== 'ok'));
    }

    /** @return array<string,string> */
    private function marques(): array
    {
        return json_decode((string) (Parametres::get($this->pdo, 'banque_releves') ?? ''), true) ?: [];
    }
}
