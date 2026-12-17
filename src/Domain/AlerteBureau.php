<?php
declare(strict_types=1);

namespace Ascs\Domain;

use Ascs\Documents\Reglages;
use Ascs\Mail\Envoi;
use Ascs\Parametres;
use PDO;

/**
 * Mail des tâches du bureau (demandes de Patrick du 17/12/2026) : par défaut à contact@ascs.fr, du lundi au jeudi à partir de 14 h,
 * une fois par jour, seulement s'il y a quelque chose à faire : inscriptions à valider, remise de chèques (le dernier jour d'envoi
 * avant le 1er ou le 15, ou en retard), garanties par carte à confirmer, changements de cours des animateurs, personnes venues
 * au moins 2 fois sans inscription sur 4 semaines (la liste complète des venus sans inscription suit, essais compris).
 * Tâche bin/envois.php. Réglages sur la page Demandes.
 */
final class AlerteBureau
{
    public const ADRESSE_DEFAUT = 'contact@ascs.fr';
    public const JOURS_DEFAUT = [1, 2, 3, 4];
    public const HEURE_DEFAUT = 14;
    public const MAX_LIGNES = 25;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{actif:bool,adresse:string,jours:list<int>,heure:int,dernier:?string} */
    public function reglages(): array
    {
        $j = Parametres::get($this->pdo, 'alerte_bureau_jours');
        return [
            'actif' => Parametres::get($this->pdo, 'alerte_bureau_actif') !== '0',
            'adresse' => Parametres::get($this->pdo, 'alerte_bureau_adresse') ?: self::ADRESSE_DEFAUT,
            'jours' => $j !== null ? array_values(array_filter(array_map('intval', explode(',', $j)))) : self::JOURS_DEFAUT,
            'heure' => (int) (Parametres::get($this->pdo, 'alerte_bureau_heure') ?? self::HEURE_DEFAUT),
            'dernier' => Parametres::get($this->pdo, 'alerte_bureau_envoye'),
        ];
    }

    /** @return ?string erreur */
    public function enregistrer(bool $actif, string $adresse, array $jours, int $heure): ?string
    {
        $adresses = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $adresse) ?: [])));
        foreach ($adresses as $a) {
            if (!filter_var($a, FILTER_VALIDATE_EMAIL)) {
                return 'Adresse invalide : ' . $a;
            }
        }
        if (!$adresses) {
            return 'Indiquez au moins une adresse.';
        }
        $jours = array_values(array_unique(array_filter(array_map('intval', $jours), static fn ($j) => $j >= 1 && $j <= 7)));
        sort($jours);
        Parametres::set($this->pdo, 'alerte_bureau_actif', $actif ? '1' : '0');
        Parametres::set($this->pdo, 'alerte_bureau_adresse', implode(', ', $adresses));
        Parametres::set($this->pdo, 'alerte_bureau_jours', implode(',', $jours));
        Parametres::set($this->pdo, 'alerte_bureau_heure', (string) max(0, min(23, $heure)));
        return null;
    }

    /**
     * Ce qui attend le bureau. Tâches qui déclenchent le mail : demandes et adhésions à valider, remise de chèques
     * (le dernier jour d'envoi avant la date de pose, ou en retard), garanties par carte à confirmer, changements de cours.
     * Pour information seulement (ne déclenchent pas le mail) : inscriptions non réglées.
     */
    public function enAttente(?string $aujourdhui = null): array
    {
        $auj = $aujourdhui ?? date('Y-m-d');
        $d = $this->pdo->query("SELECT id, type, cree_le, nom, prenom, sections FROM demande WHERE statut = 'a_traiter' ORDER BY cree_le")->fetchAll();
        $titres = array_column($this->pdo->query('SELECT id, titre FROM section')->fetchAll(), 'titre', 'id');
        foreach ($d as &$x) {
            $x['activites'] = implode(', ', array_filter(array_map(static fn ($id) => $titres[(int) $id] ?? null, json_decode((string) $x['sections'], true) ?: [])));
        }
        unset($x);
        $compte = function (string $sql, array $args = []): int {
            try {
                $st = $this->pdo->prepare($sql);
                $st->execute($args);
                return (int) $st->fetchColumn();
            } catch (\PDOException) {
                return 0;
            }
        };
        $saison = $compte('SELECT id FROM saison WHERE date_debut <= ? AND date_fin >= ? ORDER BY date_debut DESC LIMIT 1', [$auj, $auj]);
        return [
            'demandes' => $d,
            'inscriptions' => count(array_filter($d, static fn ($x) => $x['type'] !== 'essai')),
            'essais' => count(array_filter($d, static fn ($x) => $x['type'] === 'essai')),
            'helloasso' => $compte("SELECT COUNT(*) FROM helloasso_item WHERE statut = 'a_traiter'"),
            'remises' => $this->remisesAFaire($auj),
            'garanties' => $compte("SELECT COUNT(*) FROM paiement_en_ligne_garantie WHERE statut = 'prevue' AND date_prevue >= ? AND date_prevue <= ?", [$auj, date('Y-m-d', strtotime($auj . ' +14 days'))]),
            'changements' => $compte('SELECT COUNT(*) FROM changement_cours WHERE vu = 0 AND annule = 0'),
            'non_payees' => $saison ? (new Statistiques($this->pdo))->nonPayees($saison) : 0,
            'venus' => $saison ? $this->venusSansInscription($saison, $auj) : [],
        ];
    }

    public const JOURS_VENUES = 28;

    /**
     * Venus à un cours sans y être inscrits, sur les 4 dernières semaines : personnes avec une fiche notées présentes
     * (cours d'essai ou non) et personnes ajoutées par l'animateur. « À vérifier » : 2 venues ou plus sans inscription
     * (au-delà d'un essai), pour distinguer les essais des personnes qui viennent sans payer.
     * @return list<array{nom:string,cours:string,venues:int,derniere:string,essai:bool,ajoute:bool,a_verifier:bool}>
     */
    public function venusSansInscription(int $saisonId, string $auj): array
    {
        $depuis = date('Y-m-d', strtotime($auj . ' -' . self::JOURS_VENUES . ' days'));
        $out = [];
        try {
            // Fiches notées présentes dans un cours où elles n'ont pas d'inscription (cartes de séances du cours comprises)
            $st = $this->pdo->prepare('SELECT p.section_id, p.adherent_id, COUNT(*) AS venues, MAX(p.date_seance) AS derniere, s.titre AS cours, a.nom, a.prenom
                FROM presence p JOIN section s ON s.id = p.section_id JOIN adherent a ON a.id = p.adherent_id
                WHERE p.saison_id = ? AND p.present = 1 AND p.date_seance >= ? AND p.date_seance <= ?
                GROUP BY p.section_id, p.adherent_id, s.titre, a.nom, a.prenom');
            $st->execute([$saisonId, $depuis, $auj]);
            $pres = new Presences($this->pdo);
            $inscrits = [];
            $essai = $this->pdo->prepare('SELECT COUNT(*) FROM cours_essai WHERE adherent_id = ? AND section_id = ? AND saison_id = ?');
            foreach ($st->fetchAll() as $r) {
                $sid = (int) $r['section_id'];
                $inscrits[$sid] ??= array_flip(array_map('intval', array_column($pres->inscrits($sid, $saisonId), 'id')));
                if (isset($inscrits[$sid][(int) $r['adherent_id']])) {
                    continue;
                }
                $essai->execute([(int) $r['adherent_id'], $sid, $saisonId]);
                $e = (int) $essai->fetchColumn() > 0 || in_array((int) $r['adherent_id'], array_map('intval', array_column($pres->essais($sid, $saisonId), 'id')), true);
                $out[] = ['nom' => trim($r['nom'] . ' ' . $r['prenom']), 'cours' => (string) $r['cours'], 'venues' => (int) $r['venues'],
                    'derniere' => (string) $r['derniere'], 'essai' => $e, 'ajoute' => false, 'a_verifier' => (int) $r['venues'] >= 2];
            }
        } catch (\PDOException) {
        }
        try {
            // Personnes ajoutées par l'animateur (pas encore inscrites)
            $st = $this->pdo->prepare("SELECT pa.nom, pa.prenom, s.titre AS cours, COUNT(*) AS venues, MAX(pp.date_seance) AS derniere
                FROM presence_participant pp JOIN participant pa ON pa.id = pp.participant_id JOIN section s ON s.id = pa.section_id
                WHERE pa.saison_id = ? AND pa.statut IN ('a_relancer','relance') AND pp.present = 1 AND pp.date_seance >= ? AND pp.date_seance <= ?
                GROUP BY pa.id, pa.nom, pa.prenom, s.titre");
            $st->execute([$saisonId, $depuis, $auj]);
            foreach ($st->fetchAll() as $r) {
                $out[] = ['nom' => trim($r['nom'] . ' ' . $r['prenom']), 'cours' => (string) $r['cours'], 'venues' => (int) $r['venues'],
                    'derniere' => (string) $r['derniere'], 'essai' => false, 'ajoute' => true, 'a_verifier' => (int) $r['venues'] >= 2];
            }
        } catch (\PDOException) {
        }
        usort($out, static fn ($a, $b) => [$b['a_verifier'], $b['venues'], $a['nom']] <=> [$a['a_verifier'], $a['venues'], $b['nom']]);
        return $out;
    }

    /** Prochaine date de pose des chèques (le 1er ou le 15), aujourd'hui compris. */
    public static function prochainePose(string $auj): string
    {
        $t = new \DateTimeImmutable($auj);
        $j = (int) $t->format('j');
        return $j === 1 || $j === 15 ? $auj : ($j < 15 ? $t->format('Y-m-15') : $t->modify('first day of next month')->format('Y-m-d'));
    }

    /** Aujourd'hui est-il le dernier jour d'envoi (jours réglés) avant cette date de pose, ou la date elle-même ? */
    public function dernierJourAvant(string $pose, string $auj): bool
    {
        if ($auj === $pose) {
            return true;
        }
        $jours = $this->reglages()['jours'];
        for ($t = strtotime($auj . ' +1 day'); date('Y-m-d', $t) < $pose; $t = strtotime('+1 day', $t)) {
            if (in_array((int) date('N', $t), $jours, true)) {
                return false; // un autre jour d'envoi arrive avant la date de pose
            }
        }
        return in_array((int) date('N', strtotime($auj)), $jours, true);
    }

    /**
     * Remises à faire : chèques non remis des dates de pose passées (en retard), et ceux de la prochaine date de pose
     * le dernier jour d'envoi avant elle. @return list<array{date:string,n:int,total:float,cautions:int,retard:bool}>
     */
    public function remisesAFaire(string $auj): array
    {
        try {
            $r = new Remises($this->pdo);
            $dates = $r->datesEnAttente();
        } catch (\PDOException) {
            return [];
        }
        $pose = self::prochainePose($auj);
        $annonce = $this->dernierJourAvant($pose, $auj);
        $out = [];
        foreach ($dates as $x) {
            $date = substr((string) $x['date_reglement'], 0, 10);
            if ($date < $auj || ($annonce && $date === $pose)) {
                $cautions = count(array_filter($r->chequesAPoser($date), static fn ($c) => str_contains(mb_strtolower((string) $c['remarques']), 'caution')));
                $out[] = ['date' => $date, 'n' => (int) $x['n'], 'total' => (float) $x['total'], 'cautions' => $cautions, 'retard' => $date < $auj];
            }
        }
        return $out;
    }

    /** @return ?array{0:string,1:string} objet, texte ; null si rien à faire */
    public function message(array $a): ?array
    {
        $taches = [];
        $blocs = [];
        $pl = static fn (int $n, string $un, string $plusieurs) => $n . ' ' . ($n > 1 ? $plusieurs : $un);
        $val = [];
        if ($a['inscriptions']) {
            $val[] = $pl($a['inscriptions'], 'inscription en ligne', 'inscriptions en ligne');
        }
        if ($a['essais']) {
            $val[] = $a['essais'] . ' cours d\'essai';
        }
        if ($a['helloasso']) {
            $val[] = $pl($a['helloasso'], 'adhésion HelloAsso', 'adhésions HelloAsso');
        }
        if ($val) {
            $taches[] = self::joindre($val) . ' à valider';
            $b = '■ À VALIDER : ' . self::joindre($val) . "\n";
            if ($a['demandes']) {
                $b .= 'Demandes en ligne : ' . \Ascs\Web\App::urlAbsolue('/demandes') . "\n";
                foreach (array_slice($a['demandes'], 0, self::MAX_LIGNES) as $x) {
                    $b .= '- ' . date('d/m', strtotime((string) $x['cree_le'])) . ' ' . trim($x['nom'] . ' ' . $x['prenom'])
                        . ($x['type'] === 'essai' ? ' (essai)' : '') . ($x['activites'] !== '' ? ' — ' . $x['activites'] : '') . "\n";
                }
                if (count($a['demandes']) > self::MAX_LIGNES) {
                    $b .= '… et ' . (count($a['demandes']) - self::MAX_LIGNES) . " autre(s).\n";
                }
            }
            if ($a['helloasso']) {
                $b .= 'Adhésions HelloAsso : ' . \Ascs\Web\App::urlAbsolue('/helloasso') . "\n";
            }
            $blocs[] = $b;
        }
        if ($a['remises']) {
            $b = "■ REMISE DE CHÈQUES\n";
            foreach ($a['remises'] as $r) {
                $nb = count(Remises::decoupage($r['n']));
                $b .= '- ' . ($r['retard'] ? 'En retard : chèques du ' : 'Chèques à poser le ') . date('d/m/Y', strtotime($r['date'])) . ' : '
                    . $pl($r['n'], 'chèque', 'chèques') . ', ' . number_format($r['total'], 2, ',', ' ') . ' €'
                    . ($nb > 1 ? ' (' . $nb . ' bordereaux, 30 chèques au plus par remise)' : '')
                    . ($r['cautions'] ? ' — dont ' . $pl($r['cautions'], 'chèque de caution', 'chèques de caution') . ' : vérifier si les espèces sont arrivées' : '') . "\n";
                $taches[] = 'remise de chèques du ' . date('d/m', strtotime($r['date']));
            }
            $b .= 'Préparer la remise : ' . \Ascs\Web\App::urlAbsolue('/remises/nouvelle') . "\n";
            $blocs[] = $b;
        }
        if ($a['garanties']) {
            $taches[] = $pl($a['garanties'], 'garantie par carte', 'garanties par carte') . ' à confirmer';
            $blocs[] = '■ GARANTIES PAR CARTE : ' . $pl($a['garanties'], 'prélèvement prévu', 'prélèvements prévus')
                . " dans les 15 jours. Confirmer l'aide reçue (coupon, Pass…) pour l'annuler : " . \Ascs\Web\App::urlAbsolue('/garanties') . "\n";
        }
        if ($a['changements']) {
            $taches[] = $pl($a['changements'], 'changement de cours', 'changements de cours');
            $blocs[] = '■ CHANGEMENTS DE COURS faits par les animateurs, à voir (tarif parfois différent) : ' . $a['changements'] . ' — '
                . \Ascs\Web\App::urlAbsolue('/sections') . "#changements\n";
        }
        $venus = $a['venus'] ?? [];
        $aVerifier = count(array_filter($venus, static fn ($v) => $v['a_verifier']));
        if ($venus) {
            if ($aVerifier) {
                $taches[] = $pl($aVerifier, 'personne venue', 'personnes venues') . ' plusieurs fois sans inscription';
            }
            $b = '■ VENUS SANS INSCRIPTION (4 dernières semaines) : ' . \Ascs\Web\App::urlAbsolue('/sections/a-relancer') . "\n";
            foreach (array_slice($venus, 0, self::MAX_LIGNES) as $v) {
                $b .= ($v['a_verifier'] ? '- ⚠ ' : '- ') . $v['nom'] . ' — ' . $v['cours'] . ' : ' . $pl($v['venues'], 'venue', 'venues')
                    . ', dernière le ' . date('d/m', strtotime($v['derniere'])) . ' — '
                    . ($v['essai'] ? ($v['venues'] > 1 ? 'cours d\'essai, mais venu(e) ' . $v['venues'] . ' fois' : 'cours d\'essai')
                        : ($v['ajoute'] ? 'ajouté(e) par l\'animateur, pas inscrit(e)' : 'ni inscrit(e), ni cours d\'essai')) . "\n";
            }
            if (count($venus) > self::MAX_LIGNES) {
                $b .= '… et ' . (count($venus) - self::MAX_LIGNES) . " autre(s).\n";
            }
            $b .= "⚠ = venu(e) au moins 2 fois sans inscription.\n";
            $blocs[] = $b;
        }
        if (!$taches) {
            return null;
        }
        if ($a['non_payees']) {
            $blocs[] = 'Pour information : ' . $pl($a['non_payees'], 'inscription', 'inscriptions') . ' de la saison pas encore entièrement réglée'
                . ($a['non_payees'] > 1 ? 's' : '') . ".\n";
        }
        $t = "Bonjour,\n\nVoici les tâches du bureau du jour.\n\n" . implode("\n", $blocs)
            . "\nMessage automatique (page Demandes, en bas, pour le modifier ou l'arrêter).";
        return ['ASCS — à faire : ' . self::joindre($taches), $t];
    }

    /** Envoie le mail maintenant (s'il y a quelque chose à traiter). @return array{envoye:bool,erreur:?string,rien:bool} */
    public function envoyer(string $par, ?string $aujourdhui = null): array
    {
        $m = $this->message($this->enAttente($aujourdhui));
        if ($m === null) {
            return ['envoye' => false, 'erreur' => null, 'rien' => true];
        }
        $reg = (new Reglages($this->pdo))->tous();
        $envoi = new Envoi($this->pdo);
        $erreurs = [];
        foreach (array_filter(array_map('trim', explode(',', $this->reglages()['adresse']))) as $a) {
            $e = $envoi->envoyer($reg['expediteur'], $reg['association'] ?: 'ASCS', $a, $m[0], $m[1], [], null, 'alerte bureau (' . $par . ')');
            if ($e !== null) {
                $erreurs[] = $a . ' : ' . $e;
            }
        }
        return ['envoye' => !$erreurs, 'erreur' => $erreurs ? implode(' ; ', $erreurs) : null, 'rien' => false];
    }

    /** Tâche automatique : un passage par jour choisi, à partir de l'heure réglée. */
    public function tache(?int $maintenant = null): ?array
    {
        $t = $maintenant ?? time();
        $r = $this->reglages();
        $jour = date('Y-m-d', $t);
        if (!$r['actif'] || !in_array((int) date('N', $t), $r['jours'], true) || (int) date('G', $t) < $r['heure']
            || Parametres::get($this->pdo, 'alerte_bureau_le') === $jour) {
            return null;
        }
        Parametres::set($this->pdo, 'alerte_bureau_le', $jour);
        $res = $this->envoyer('tâche automatique', $jour);
        if ($res['envoye']) {
            Parametres::set($this->pdo, 'alerte_bureau_envoye', date('Y-m-d H:i', $t));
        }
        return $res;
    }

    private static function joindre(array $p): string
    {
        return count($p) > 1 ? implode(', ', array_slice($p, 0, -1)) . ' et ' . end($p) : $p[0];
    }
}
