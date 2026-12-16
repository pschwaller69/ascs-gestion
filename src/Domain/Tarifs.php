<?php
declare(strict_types=1);

namespace Ascs\Domain;

/**
 * Tarifs : le tarif enregistré sur la section est celui des extérieurs.
 * Les habitants de Rillieux-la-Pape ont 10 € de réduction, sauf pour le jogging, la marche, le bénévolat et le conseil d'administration (même tarif pour tous).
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

    /** Sections sans réduction Rillieux : jogging, marche, bénévole et conseil d'administration (même tarif pour tous). */
    public static function sansReduction(string $titreSection): bool
    {
        $t = DuplicateFinder::norm($titreSection);
        return str_contains($t, 'jogging') || str_contains($t, 'marche') || str_contains($t, 'benevole') || (str_contains($t, 'conseil') && str_contains($t, 'administration'));
    }

    public static function montant(float $tarifSection, string $titreSection, bool $rillieux): float
    {
        if (!$rillieux || $tarifSection <= 0 || self::sansReduction($titreSection)) {
            return $tarifSection;
        }
        return max(0.0, $tarifSection - self::REDUCTION_RILLIEUX);
    }

    /**
     * Montant proposé pour une inscription à cette date : tarif (réduction Rillieux) puis réduction de la période en cours
     * (Paramétrage > Réductions), adhésion et frais de dossier non réduits. @param array{id:int|string,titre:string,montant:float|string} $section
     */
    public static function propose(\PDO $pdo, array $section, bool $rillieux, ?string $date = null, ?int $saisonId = null): float
    {
        $normal = self::montant((float) $section['montant'], (string) $section['titre'], $rillieux);
        return Reductions::pour($pdo)->montant($normal, (int) $section['id'], $rillieux, $date, $saisonId);
    }
}
