<?php
declare(strict_types=1);

namespace Ascs\Domain;

/**
 * Tarifs : le tarif enregistré sur la section est celui des extérieurs.
 * Les habitants de Rillieux-la-Pape ont 10 € de réduction, sauf les sections cochées « même tarif pour tous » dans Paramétrage > Tarifs et réductions
 * (par défaut : jogging, marche, J'adore chanter, bénévole, conseil d'administration).
 */
final class Tarifs
{
    public const REDUCTION_RILLIEUX = 10.0;

    /** Habitant de Rillieux-la-Pape : code postal 69140 ou ville « Rillieux… » (Crépieux fait partie de la commune). */
    public static function habitantRillieux(?string $ville, ?string $codePostal): bool
    {
        $cp = preg_replace('/\D/', '', (string) $codePostal);
        $v = DuplicateFinder::norm((string) $ville);
        return $cp === '69140' || str_contains($v, 'rillieux') || str_contains($v, 'crepieux');
    }

    public const CLE_SANS_RILLIEUX = 'sans_reduction_rillieux';
    /** @var ?list<int> */
    private static ?array $sansRillieux = null;

    /** Règle par défaut (titre) : jogging, marche, J'adore chanter / chorale, bénévole, conseil d'administration. */
    public static function sansReductionParDefaut(string $titreSection): bool
    {
        $t = DuplicateFinder::norm($titreSection);
        return str_contains($t, 'jogging') || str_contains($t, 'marche') || str_contains($t, 'chanter') || str_contains($t, 'chorale')
            || str_contains($t, 'benevole') || (str_contains($t, 'conseil') && str_contains($t, 'administration'));
    }

    /**
     * Sections sans réduction Rillieux (même tarif pour tous) : réglées dans Paramétrage > Tarifs et réductions
     * (paramètre sans_reduction_rillieux), sinon la règle par défaut d'après le titre. @return list<int>
     */
    public static function sansRillieux(\PDO $pdo): array
    {
        if (self::$sansRillieux === null) {
            $v = \Ascs\Parametres::get($pdo, self::CLE_SANS_RILLIEUX);
            if ($v !== null) {
                self::$sansRillieux = array_values(array_map('intval', json_decode($v, true) ?: []));
            } else {
                self::$sansRillieux = [];
                foreach ($pdo->query('SELECT id, titre FROM section')->fetchAll() as $r) {
                    if (self::sansReductionParDefaut((string) $r['titre'])) {
                        self::$sansRillieux[] = (int) $r['id'];
                    }
                }
            }
        }
        return self::$sansRillieux;
    }

    /** @param list<int> $ids */
    public static function enregistrerSansRillieux(\PDO $pdo, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        \Ascs\Parametres::set($pdo, self::CLE_SANS_RILLIEUX, json_encode($ids));
        self::$sansRillieux = null;
    }

    /** Section sans réduction Rillieux : d'après le réglage si on connaît la section, sinon d'après le titre. */
    public static function sansReduction(string $titreSection, ?int $sectionId = null): bool
    {
        if ($sectionId !== null && $sectionId > 0) {
            return in_array($sectionId, self::sansRillieux(\Ascs\Db::partagee()), true);
        }
        return self::sansReductionParDefaut($titreSection);
    }

    /** Tarif de la personne. Un tarif inférieur ou égal à la réduction (séance à 5 €…) n'est jamais réduit. */
    public static function montant(float $tarifSection, string $titreSection, bool $rillieux, ?int $sectionId = null): float
    {
        if (!$rillieux || $tarifSection <= self::REDUCTION_RILLIEUX || self::sansReduction($titreSection, $sectionId)) {
            return $tarifSection;
        }
        return $tarifSection - self::REDUCTION_RILLIEUX;
    }

    /**
     * Montant proposé pour une inscription à cette date : tarif (réduction Rillieux) puis réduction de la période en cours
     * (Paramétrage > Réductions), adhésion et frais de dossier non réduits. @param array{id:int|string,titre:string,montant:float|string} $section
     */
    public static function propose(\PDO $pdo, array $section, bool $rillieux, ?string $date = null, ?int $saisonId = null): float
    {
        $normal = self::montant((float) $section['montant'], (string) $section['titre'], $rillieux, isset($section['id']) ? (int) $section['id'] : null);
        return Reductions::pour($pdo)->montant($normal, (int) $section['id'], $rillieux, $date, $saisonId);
    }
}
