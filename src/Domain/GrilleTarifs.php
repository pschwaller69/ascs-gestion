<?php
declare(strict_types=1);

namespace Ascs\Domain;

use PDO;

/**
 * Grille des tarifs à imprimer sur une page A4 (demande de Patrick du 17/12/2026) : pour chaque activité, tarif extérieurs et
 * tarif Rillieux, et les mêmes après une réduction par période (Paramétrage > Tarifs et réductions).
 * Les montants sont ceux que le logiciel propose (Tarifs::montant puis Reductions::calculer) : la feuille ne peut pas dire
 * autre chose que le formulaire d'inscription.
 */
final class GrilleTarifs
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Saison d'une date (sinon la plus récente). @return array{id:int,titre:string,date_debut:?string,date_fin:?string} */
    public function saison(?string $date = null): array
    {
        $date = $date ?: date('Y-m-d');
        $st = $this->pdo->prepare('SELECT id, titre, date_debut, date_fin FROM saison WHERE date_debut <= ? AND date_fin >= ? ORDER BY date_debut DESC LIMIT 1');
        $st->execute([$date, $date]);
        $s = $st->fetch() ?: $this->pdo->query('SELECT id, titre, date_debut, date_fin FROM saison ORDER BY date_debut DESC, id DESC LIMIT 1')->fetch();
        return $s ? ['id' => (int) $s['id'], 'titre' => (string) $s['titre'], 'date_debut' => $s['date_debut'], 'date_fin' => $s['date_fin']]
            : ['id' => 0, 'titre' => '', 'date_debut' => null, 'date_fin' => null];
    }

    /**
     * Réductions utiles pour la saison : celles qui touchent ses dates. Par défaut, celle en cours aujourd'hui, sinon la prochaine.
     * @return array{liste:list<array>,defaut:?array}
     */
    public function reductions(array $saison): array
    {
        $r = Reductions::pour($this->pdo);
        $deb = (string) ($saison['date_debut'] ?? '0000-00-00');
        $fin = (string) ($saison['date_fin'] ?? '9999-12-31');
        $liste = array_values(array_filter($r->liste(), static fn ($x) => $x['du'] <= $fin && ($x['au'] === null || $x['au'] >= $deb)));
        $defaut = $r->active(null);
        if ($defaut === null || !in_array($defaut['id'], array_column($liste, 'id'), true)) {
            $defaut = null;
            foreach ($liste as $x) {
                if ($x['du'] > date('Y-m-d')) {
                    $defaut = $x; // la prochaine (liste triée par début)
                    break;
                }
            }
        }
        return ['liste' => $liste, 'defaut' => $defaut];
    }

    /**
     * Lignes de la feuille, regroupées par famille (Sport, Culture…).
     * @param 'ouvertes'|'saison' $choix ouvertes = activités ouvertes à l'inscription en ligne ; saison = activités avec des inscrits cette saison
     * @return list<array{famille:string,lignes:list<array<string,mixed>>}>
     */
    public function groupes(array $saison, ?array $reduction, string $choix = 'ouvertes'): array
    {
        $red = Reductions::pour($this->pdo);
        $ref = new Referentiel($this->pdo);
        $jours = [1 => 'Lun.', 2 => 'Mar.', 3 => 'Mer.', 4 => 'Jeu.', 5 => 'Ven.', 6 => 'Sam.', 7 => 'Dim.'];
        $ids = $this->sections((int) $saison['id'], $choix);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $lignes = $this->pdo->query("SELECT s.id, s.titre, s.montant, COALESCE(f.titre, '') AS famille
            FROM section s LEFT JOIN section_principale sp ON sp.id = s.section_principale_id LEFT JOIN famille_section f ON f.id = sp.famille_section_id
            WHERE s.id IN ($in) ORDER BY f.titre, s.titre")->fetchAll();
        $groupes = [];
        foreach ($lignes as $s) {
            $titre = (string) $s['titre'];
            $ext = Tarifs::montant((float) $s['montant'], $titre, false, (int) $s['id']);
            $ril = Tarifs::montant((float) $s['montant'], $titre, true, (int) $s['id']);
            $l = [
                'id' => (int) $s['id'], 'titre' => $titre, 'creneaux' => implode(', ', array_map(static fn ($c) => ($jours[(int) $c['jour']] ?? '?')
                    . ($c['heure_debut'] ? ' ' . str_replace(':', 'h', substr((string) $c['heure_debut'], 0, 5)) : ''), $ref->creneaux((int) $s['id']))),
                'exterieur' => $ext, 'rillieux' => $ril, 'meme_prix' => $ext === $ril,
                'exterieur_reduit' => null, 'rillieux_reduit' => null, 'sans_reduction' => false,
            ];
            if ($reduction !== null) {
                $e = $red->calculer($ext, (int) $s['id'], false, $reduction['du'], (int) $saison['id']);
                $r = $red->calculer($ril, (int) $s['id'], true, $reduction['du'], (int) $saison['id']);
                // la période choisie, pas une autre qui commencerait le même jour
                $vraie = static fn ($c) => $c['reduction'] !== null && $c['reduction']['id'] === $reduction['id'];
                $l['exterieur_reduit'] = $vraie($e) ? $e['montant'] : $ext;
                $l['rillieux_reduit'] = $vraie($r) ? $r['montant'] : $ril;
                $l['sans_reduction'] = !$vraie($e) && !$vraie($r);
            }
            $groupes[(string) $s['famille'] ?: 'Autres activités'][] = $l;
        }
        $out = [];
        foreach ($groupes as $famille => $l) {
            $out[] = ['famille' => $famille, 'lignes' => $l];
        }
        usort($out, static fn ($a, $b) => ($a['famille'] === 'Autres activités') <=> ($b['famille'] === 'Autres activités') ?: strcmp($a['famille'], $b['famille']));
        return $out;
    }

    /**
     * Activités payantes à mettre sur la feuille (sans les sections d'essai, arrêtées, bénévole et conseil d'administration).
     * @return list<int>
     */
    public function sections(int $saisonId, string $choix): array
    {
        $arretees = (new Arrets($this->pdo))->sections();
        if ($choix === 'ouvertes') {
            $st = $this->pdo->query('SELECT s.id, s.titre FROM section s JOIN section_en_ligne e ON e.section_id = s.id WHERE e.ouvert = 1 AND s.essai = 0 AND s.montant > 0');
        } else {
            $st = $this->pdo->prepare('SELECT s.id, s.titre FROM section s WHERE s.essai = 0 AND s.montant > 0
                AND EXISTS (SELECT 1 FROM inscription i WHERE i.section_id = s.id AND i.saison_id = ?)');
            $st->execute([$saisonId]);
        }
        $out = [];
        foreach ($st->fetchAll() as $s) {
            $t = DuplicateFinder::norm((string) $s['titre']);
            if (in_array((int) $s['id'], $arretees, true) || str_contains($t, 'benevole') || (str_contains($t, 'conseil') && str_contains($t, 'administration'))) {
                continue;
            }
            $out[] = (int) $s['id'];
        }
        return $out;
    }
}
