<?php
declare(strict_types=1);

namespace Ascs\Domain;

use Ascs\Parametres;
use PDO;

/**
 * Bulletin d'inscription en ligne (repris du bulletin papier 2026/2027) : règlement intérieur à accepter,
 * attestation CE, canaux, assurance « groupements sportifs », règlement prévu (moyens et aides) avec récapitulatif
 * du montant, signature (« Je soussigné(e) … », fait à, le). Stocké dans demande_complement (JSON).
 */
final class Bulletin
{
    public const REGLEMENT_DEFAUT = <<<'TXT'
Tout adhérent doit avoir remis son dossier complet avant la reprise des cours et avoir l'accord de l'intervenant, en fonction de sa capacité et de son niveau, pour pratiquer l'activité.
Toute inscription ou tout renouvellement d'inscription est ferme et définitif.
Aucune cotisation annuelle n'est remboursée, sauf sur avis médical d'un spécialiste interdisant l'activité suite à une blessure grave survenue pendant l'activité. Montant remboursé = (cotisation − adhésion et frais de dossier) ÷ 12 × nombre de mois d'interdiction.
Tout adhérent, majeur ou mineur, ne respectant pas le règlement intérieur pourra être exclu définitivement sans remboursement. Il en va de même en cas de paiement refusé en cours d'année.
Il est interdit de fumer dans tous les locaux.
Les adhérents ne doivent apporter aucun objet susceptible, même involontairement, d'endommager le matériel ou les locaux. Tout matériel ou objet extérieur doit être accepté par l'ASCS.
Ne venez avec aucun objet de valeur : l'ASCS décline toute responsabilité en cas de vol ou de perte dans ses locaux.
Les parents accompagnent et récupèrent les jeunes enfants devant la salle aux heures prévues ; l'ASCS décline toute responsabilité une fois le cours terminé. Les parents ne sont pas admis pendant les cours.
Toute absence est signalée aux parents afin de dégager la responsabilité de l'association.
Une tenue adaptée est exigée selon l'activité. Un complément de règlement peut être demandé selon les activités pratiquées.
Un certificat médical est demandé pour les activités sportives (danse, Pilates et musculation inclus).
L'adhésion autorise l'ASCS à utiliser les photos prises pendant les cours et manifestations pour tous ses besoins.
Une seule séance d'essai, gratuite, est autorisée pour les non-adhérents.
Tir à l'arc – pas de tir extérieur : toute personne souhaitant l'utiliser doit être accompagnée par un encadrant ou un licencié FFTA validé par le conseil d'administration et son président.
TXT;

    /** Moyens de paiement proposés (cadre « réservé à l'ASCS » du bulletin). */
    public const MOYENS = ['cheque' => 'Chèque', 'especes' => 'Espèces', 'ancv' => 'Chèques ANCV', 'cb' => 'Carte bancaire'];

    /** Frais de gestion par dossier payé en chèques ANCV / ANCV Connect. */
    public const FRAIS_ANCV = 5.0;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function reglementInterieur(): string
    {
        $t = trim((string) (Parametres::get($this->pdo, 'reglement_interieur') ?? ''));
        return $t !== '' ? $t : self::REGLEMENT_DEFAUT;
    }

    /** @return list<array{cle:string,libelle:string,montant:float,condition:string}> aides du bulletin, montants de Paramétrage des aides */
    public static function aides(): array
    {
        $m = [];
        foreach (Aides::liste() as $a) {
            $m[$a['cle']] = (float) $a['montant'];
        }
        return [
            ['cle' => 'coupon_sport', 'libelle' => 'Coupon sport (mairie)', 'montant' => $m['coupon_sport'] ?? 48.0,
                'condition' => 'Aide de la mairie déduite à l\'inscription, contre un chèque de caution du même montant, rendu au versement de l\'aide par la mairie. Devis à faire valider en mairie.'],
            ['cle' => 'coupon_culture', 'libelle' => 'Coupon culture (mairie)', 'montant' => $m['coupon_culture'] ?? 90.0,
                'condition' => 'Comme le coupon sport, pour une activité culturelle.'],
            ['cle' => 'pass_region', 'libelle' => 'Carte Pass\'Région', 'montant' => $m['pass_region'] ?? 30.0,
                'condition' => 'Aide de la Région sur la cotisation annuelle, versée une fois l\'inscription entièrement réglée. Photo de la carte et code à 4 chiffres ci-dessous, ou carte à montrer au bureau.'],
            ['cle' => 'pass_sport', 'libelle' => 'Pass\'Sport', 'montant' => $m['pass_sport'] ?? 50.0,
                'condition' => 'Activités sportives uniquement. Indiquez le code reçu par mail (CAF, MSA ou Crous).'],
            ['cle' => 'pass_senior', 'libelle' => 'Pass\'Région Senior', 'montant' => $m['pass_senior'] ?? 15.0, 'age_min' => 65,
                'condition' => 'Aide de la Région sur la cotisation annuelle, versée une fois l\'inscription entièrement réglée. Photo de la carte et code à 4 chiffres ci-dessous, ou carte à montrer au bureau.'],
        ];
    }

    // ------------------------------------------------------------------ dates des aides (Paramétrage > En ligne)

    /** Date limite de demande (jj/mm) : après, l'aide n'est plus proposée dans le formulaire. Vide : pas de limite. */
    public const LIMITES_DEFAUT = ['coupon_sport' => '08/11', 'coupon_culture' => '08/11', 'pass_sport' => '31/12', 'pass_region' => '', 'pass_senior' => ''];
    /**
     * Garantie par carte (jj/mm) : quand la personne paie par carte sur HelloAsso, le montant de l'aide est programmé
     * en dernière échéance à cette date, et annulé quand l'aide est confirmée (mairie). Vide : pas de garantie.
     */
    public const GARANTIES_DEFAUT = ['coupon_sport' => '15/01', 'coupon_culture' => '15/01', 'pass_sport' => '31/12', 'pass_region' => '', 'pass_senior' => ''];

    /** Nature d'activité exigée par une aide (vide : toutes les activités). */
    public const NATURE_AIDE = ['coupon_sport' => 'sport', 'coupon_culture' => 'culture', 'pass_sport' => 'sport'];
    /** Âge minimum d'une aide. */
    public const AGE_MIN = ['pass_senior' => 65];
    public const NATURES = ['sport' => 'Sport', 'culture' => 'Culture', 'aucune' => 'Ni l\'un ni l\'autre'];

    /** Nature par défaut d'une famille, d'après son nom (réglable dans Paramétrage > Aides). */
    public static function natureParDefaut(string $titre): string
    {
        $t = DuplicateFinder::norm($titre);
        if (preg_match('/sport|bien|gym|danse|martia|forme/i', $t)) {
            return 'sport';
        }
        if (preg_match('/cultur|musiq|\bart|theatr|chant|photo|loisir|atelier|couture|langu/i', $t)) {
            return 'culture';
        }
        return 'aucune';
    }

    /** Familles d'activités avec leur nature. @return list<array{id:int,titre:string,nature:string}> */
    public function familles(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT f.id, f.titre, a.nature FROM famille_section f LEFT JOIN famille_aide a ON a.famille_section_id = f.id ORDER BY f.titre')->fetchAll() as $f) {
            $out[] = ['id' => (int) $f['id'], 'titre' => (string) $f['titre'], 'nature' => $f['nature'] ?: self::natureParDefaut((string) $f['titre'])];
        }
        return $out;
    }

    /** Nature de chaque activité (par sa famille). @param list<int> $ids @return array<int,string> */
    public function natures(array $ids = []): array
    {
        $fam = array_column($this->familles(), 'nature', 'id');
        $sql = 'SELECT s.id, sp.famille_section_id FROM section s LEFT JOIN section_principale sp ON sp.id = s.section_principale_id'
            . ($ids ? ' WHERE s.id IN (' . implode(',', array_map('intval', $ids)) . ')' : '');
        $out = [];
        foreach ($this->pdo->query($sql)->fetchAll() as $r) {
            $out[(int) $r['id']] = $fam[(int) $r['famille_section_id']] ?? 'aucune';
        }
        return $out;
    }

    /** L'aide s'applique-t-elle à au moins une des activités choisies ? */
    public function aidePossible(string $cle, array $sectionIds): bool
    {
        $nat = self::NATURE_AIDE[$cle] ?? null;
        return $nat === null || in_array($nat, $this->natures(array_map('intval', $sectionIds)), true);
    }

    /** Qui a droit à chaque aide (texte modifiable dans Paramétrage > Aides, à revoir chaque saison). */
    public const DROITS_DEFAUT = [
        'coupon_sport' => 'Enfants et jeunes de 6 à 16 ans habitant Rillieux-la-Pape, dont la famille perçoit l\'allocation de rentrée scolaire.',
        'coupon_culture' => 'Mêmes bénéficiaires que le coupon sport (6 à 16 ans, Rillieux-la-Pape, allocation de rentrée scolaire).',
        'pass_senior' => 'Personnes de plus de 65 ans ayant la carte PASS\'Région (Auvergne-Rhône-Alpes).',
        'pass_region' => 'Jeunes ayant la carte PASS\'Région jeunes de la Région Auvergne-Rhône-Alpes (lycéens, apprentis, jeunes en formation).',
        'pass_sport' => 'Jeunes de 6 à 17 ans dont le quotient familial CAF ou MSA est de 699 € ou moins ; jeunes de 6 à 19 ans bénéficiaires de l\'AEEH ; 16 à 30 ans bénéficiaires de l\'AAH ; étudiants boursiers de moins de 28 ans.',
    ];

    public function droitAide(string $cle): string
    {
        $v = Parametres::get($this->pdo, 'aide_' . $cle . '_droit');
        return $v === null || trim($v) === '' ? (self::DROITS_DEFAUT[$cle] ?? '') : trim($v);
    }

    public function reglageAide(string $cle, string $type): string
    {
        $defaut = ($type === 'limite' ? self::LIMITES_DEFAUT : self::GARANTIES_DEFAUT)[$cle] ?? '';
        $v = Parametres::get($this->pdo, 'aide_' . $cle . '_' . $type);
        return $v === null ? $defaut : trim($v);
    }

    /** Année où commence la saison des inscriptions en ligne. */
    public function anneeSaison(): int
    {
        $d = $this->pdo->query('SELECT date_debut FROM saison WHERE id = ' . (int) Parametres::get($this->pdo, 'en_ligne_saison'))->fetchColumn();
        return $d ? (int) substr((string) $d, 0, 4) : (int) date('Y');
    }

    /** « jj/mm » -> date de la saison : septembre à décembre dans l'année de début, janvier à août dans la suivante. */
    public static function dateDansSaison(string $jjmm, int $anneeDebut): ?string
    {
        if (!preg_match('/^(\d{1,2})\/(\d{1,2})$/', trim($jjmm), $m) || !checkdate((int) $m[2], (int) $m[1], 2024)) {
            return null;
        }
        $annee = (int) $m[2] >= 9 ? $anneeDebut : $anneeDebut + 1;
        return sprintf('%04d-%02d-%02d', $annee, (int) $m[2], (int) $m[1]);
    }

    public function limiteAide(string $cle): ?string
    {
        return self::dateDansSaison($this->reglageAide($cle, 'limite'), $this->anneeSaison());
    }

    public function garantieAide(string $cle): ?string
    {
        $d = self::dateDansSaison($this->reglageAide($cle, 'garantie'), $this->anneeSaison());
        // Prélevée comme échéance HelloAsso : jamais après le 27 du mois (refus de HelloAsso sinon).
        return $d === null ? null : \Ascs\HelloAsso\PaiementEnLigne::jourAutorise(new \DateTimeImmutable($d))->format('Y-m-d');
    }

    /** Qui confirme l'aide (texte des garanties) : la mairie, l'État ou la Région. */
    public static function organismeAide(string $cle): string
    {
        return match ($cle) {
            'coupon_sport', 'coupon_culture' => 'la mairie',
            'pass_sport' => 'l\'organisme du Pass\'Sport',
            'pass_region', 'pass_senior' => 'la Région',
            default => 'l\'organisme qui la verse',
        };
    }

    /** Aides proposées dans le formulaire aujourd'hui (date limite non dépassée), avec leur date limite. */
    public function aidesOuvertes(?string $aujourdhui = null): array
    {
        $auj = $aujourdhui ?? date('Y-m-d');
        $out = [];
        foreach (self::aides() as $a) {
            $lim = $this->limiteAide($a['cle']);
            if ($lim !== null && $auj > $lim) {
                continue;
            }
            $out[] = $a + ['nature' => self::NATURE_AIDE[$a['cle']] ?? '', 'limite' => $lim, 'garantie' => $this->garantieAide($a['cle']), 'droit' => $this->droitAide($a['cle'])];
        }
        return $out;
    }

    /**
     * Lit et contrôle la partie « bulletin » du formulaire d'inscription.
     * @return array{0:array<string,mixed>,1:array<string,string>}
     */
    public function nettoyer(array $in, array $d): array
    {
        $err = [];
        $c = [];
        $tel2 = trim((string) ($in['telephone2'] ?? ''));
        $c['telephone2'] = $tel2 !== '' ? mb_substr($tel2, 0, 30) : null;
        if ($tel2 !== '' && strlen(preg_replace('/\D/', '', $tel2)) < 9) {
            $err['telephone2'] = 'Numéro incomplet.';
        }
        $c['attestation_ce'] = ($in['attestation_ce'] ?? '') === '1' ? 1 : 0;
        $canaux = (int) $this->pdo->query('SELECT COUNT(*) FROM canal')->fetchColumn() ? $this->pdo->query('SELECT id FROM canal')->fetchAll(PDO::FETCH_COLUMN) : [];
        $c['canaux'] = array_values(array_intersect(array_map('intval', (array) ($in['canaux'] ?? [])), array_map('intval', $canaux)));
        $c['canal_autre'] = mb_substr(trim((string) ($in['canal_autre'] ?? '')), 0, 100) ?: null;

        $ass = (string) ($in['assurance'] ?? '');
        if (!in_array($ass, ['oui', 'non'], true)) {
            $err['assurance'] = 'Indiquez si vous souscrivez l\'assurance « groupements sportifs ».';
        }
        $c['assurance'] = $ass ?: null;
        $c['assurance_option'] = $ass === 'oui' ? mb_substr(trim((string) ($in['assurance_option'] ?? '')), 0, 10) : null;

        $c['moyens'] = array_values(array_intersect(array_keys(self::MOYENS), (array) ($in['moyens'] ?? [])));
        $c['nb_cheques'] = in_array('cheque', $c['moyens'], true) ? max(1, min($this->maxCheques((int) ($d['saison_id'] ?? 0)), (int) ($in['nb_cheques'] ?? 1))) : null;
        // Aides dont la date limite est passée : refusées même si le formulaire a été ouvert avant
        $c['aides'] = array_values(array_intersect(array_column($this->aidesOuvertes(), 'cle'), (array) ($in['aides'] ?? [])));
        // Coupon sport / Pass'Sport : activité sportive ; coupon culture : activité culturelle (famille de la section)
        $sids = array_map('intval', json_decode((string) ($d['sections'] ?? '[]'), true) ?: []);
        $c['aides'] = array_values(array_filter($c['aides'], fn ($k) => $this->aidePossible($k, $sids)));
        // Pass'Région Senior : plus de 65 ans
        $age = !empty($d['date_naissance']) ? EnLigne::age((string) $d['date_naissance']) : null;
        $c['aides'] = array_values(array_filter($c['aides'], static fn ($k) => !isset(self::AGE_MIN[$k]) || ($age !== null && $age >= self::AGE_MIN[$k])));
        $c['code_pass_sport'] = null;
        if (in_array('pass_sport', $c['aides'], true)) {
            // Code reçu par mail, de la forme XX-XXXX-XXXX (tirets et espaces facultatifs à la saisie)
            $brut = strtoupper((string) preg_replace('/[\s\-]+/', '', (string) ($in['code_pass_sport'] ?? '')));
            if ($brut === '') {
                $err['code_pass_sport'] = 'Indiquez le code Pass\'Sport reçu par mail (XX-XXXX-XXXX).';
            } elseif (!preg_match('/^[A-Z0-9]{10}$/', $brut)) {
                $err['code_pass_sport'] = 'Le code Pass\'Sport a la forme XX-XXXX-XXXX (10 caractères).';
            } else {
                $c['code_pass_sport'] = substr($brut, 0, 2) . '-' . substr($brut, 2, 4) . '-' . substr($brut, 6, 4);
            }
        }
        if (!$c['moyens'] && !$c['aides']) {
            $err['moyens'] = 'Indiquez comment vous comptez régler.';
        }

        $c['soussigne'] = mb_substr(trim((string) ($in['soussigne'] ?? '')), 0, 120);
        if ($c['soussigne'] === '') {
            $err['soussigne'] = 'Écrivez votre nom et prénom pour signer.';
        }
        if (empty($in['reglement_lu'])) {
            $err['reglement_lu'] = 'Cochez la case pour confirmer avoir lu le règlement intérieur.';
        }
        $c['fait_a'] = mb_substr(trim((string) ($in['fait_a'] ?? '')), 0, 60) ?: ($d['ville'] ?? null);
        $c['signe_le'] = date('Y-m-d H:i:s');
        $c['recap'] = $this->recap($d, $c);
        return [$c, $err];
    }

    /**
     * Récapitulatif du montant : tarifs des activités (réduction Rillieux), aides déduites, frais ANCV, reste à régler.
     * @return array{lignes:list<array{libelle:string,montant:float}>,total:float,aides:list<array{libelle:string,montant:float}>,frais:float,reste:float,rillieux:bool}
     */
    public function recap(array $d, array $c): array
    {
        $ids = array_map('intval', json_decode((string) ($d['sections'] ?? '[]'), true) ?: []);
        $rill = Tarifs::habitantRillieux($d['ville'] ?? null, $d['code_postal'] ?? null);
        $lignes = [];
        if ($ids) {
            $st = $this->pdo->query('SELECT id, titre, montant FROM section WHERE id IN (' . implode(',', $ids) . ') ORDER BY titre');
            foreach ($st->fetchAll() as $s) {
                $lignes[] = ['libelle' => (string) $s['titre'], 'montant' => Tarifs::propose($this->pdo, $s, $rill, substr((string) ($d['cree_le'] ?? ''), 0, 10) ?: null, ((int) ($d['saison_id'] ?? 0)) ?: null)];
            }
        }
        $total = array_sum(array_column($lignes, 'montant'));
        $aides = [];
        foreach (self::aides() as $a) {
            if (in_array($a['cle'], $c['aides'] ?? [], true)) {
                $aides[] = ['libelle' => $a['libelle'], 'montant' => $a['montant']];
            }
        }
        $frais = in_array('ancv', $c['moyens'] ?? [], true) ? self::FRAIS_ANCV : 0.0;
        $reste = max(0.0, $total - array_sum(array_column($aides, 'montant'))) + $frais;
        return ['lignes' => $lignes, 'total' => $total, 'aides' => $aides, 'frais' => $frais, 'reste' => round($reste, 2), 'rillieux' => $rill];
    }

    /** Pièces à apporter selon les activités et les aides choisies. @return list<string> */
    public function pieces(array $d, array $c): array
    {
        $ids = array_map('intval', json_decode((string) ($d['sections'] ?? '[]'), true) ?: []);
        $p = [];
        if ($ids) {
            $sport = (int) $this->pdo->query('SELECT COUNT(*) FROM section s JOIN section_principale sp ON sp.id = s.section_principale_id
                JOIN famille_section f ON f.id = sp.famille_section_id WHERE s.id IN (' . implode(',', $ids) . ") AND (LOWER(f.titre) LIKE '%sport%' OR LOWER(f.titre) LIKE '%bien%')")->fetchColumn();
            $danse = (int) $this->pdo->query('SELECT COUNT(*) FROM section WHERE id IN (' . implode(',', $ids) . ") AND (UPPER(titre) LIKE '%DANSE%' OR UPPER(titre) LIKE '%PILATES%' OR UPPER(titre) LIKE '%MUSCU%')")->fetchColumn();
            if ($sport || $danse) {
                $p[] = 'Un certificat médical (activité sportive, danse, Pilates et musculation compris)';
            }
        }
        $coupons = array_intersect(['coupon_sport', 'coupon_culture'], $c['aides'] ?? []);
        $garantieCarte = ($c['moyens'] ?? []) === ['cb'] && array_filter(array_map(fn ($k) => $this->garantieAide($k), $coupons));
        if ($coupons && !$garantieCarte) {
            $p[] = 'Le coupon de la mairie et un chèque de caution du même montant';
        }
        if (array_intersect(['pass_region', 'pass_senior'], $c['aides'] ?? []) && empty($c['carte_region']['photo'])) {
            $p[] = 'La carte PASS\'Région (ou sa copie, côté numéro)';
        }
        return $p;
    }

    /** Horaires du bureau pour déposer les chèques (Paramétrage > En ligne). */
    public const HORAIRES_DEFAUT = 'du lundi au jeudi de 14 h à 18 h';

    public function horairesBureau(): string
    {
        $h = trim((string) \Ascs\Parametres::get($this->pdo, 'horaires_bureau'));
        return $h !== '' ? $h : self::HORAIRES_DEFAUT;
    }

    /**
     * Nombre de chèques possible (3 au plus) : encaissés le 1er ou le 15, à partir de la prochaine de ces dates, puis le même jour
     * les mois suivants ; le dernier au plus tard le 31/12 de l'année où commence la saison (règle ASCS). Toujours 1 chèque possible.
     */
    public function maxCheques(int $saisonId, ?string $aujourdhui = null): int
    {
        $st = $this->pdo->prepare('SELECT date_debut FROM saison WHERE id = ?');
        $st->execute([$saisonId]);
        $debut = $st->fetchColumn();
        $limite = ($debut ? substr((string) $debut, 0, 4) : date('Y')) . '-12-31';
        $j = new \DateTimeImmutable($aujourdhui ?? date('Y-m-d'));
        $d = (int) $j->format('j');
        $premier = $d <= 1 ? $j->setDate((int) $j->format('Y'), (int) $j->format('n'), 1)
            : ($d <= 15 ? $j->setDate((int) $j->format('Y'), (int) $j->format('n'), 15) : $j->modify('first day of next month'));
        $n = 0;
        while ($n < 3 && $premier->modify('+' . $n . ' month')->format('Y-m-d') <= $limite) {
            $n++;
        }
        return max(1, $n);
    }

    /** À déposer au bureau de l'association (pas au cours) : les chèques. @return list<string> */
    public function auBureau(array $c): array
    {
        $p = [];
        if (in_array('cheque', $c['moyens'] ?? [], true)) {
            $n = (int) ($c['nb_cheques'] ?? 1);
            $p[] = $n > 1 ? $n . ' chèques à l\'ordre de l\'ASCS, encaissés le 1er ou le 15 de chaque mois' : 'Le chèque à l\'ordre de l\'ASCS';
        }
        return $p;
    }

    public function enregistrer(int $demandeId, array $c): void
    {
        $this->pdo->prepare('DELETE FROM demande_complement WHERE demande_id = ?')->execute([$demandeId]);
        $this->pdo->prepare('INSERT INTO demande_complement (demande_id, donnees) VALUES (?,?)')->execute([$demandeId, json_encode($c, JSON_UNESCAPED_UNICODE)]);
    }

    public function lire(int $demandeId): ?array
    {
        $st = $this->pdo->prepare('SELECT donnees FROM demande_complement WHERE demande_id = ?');
        $st->execute([$demandeId]);
        $v = $st->fetchColumn();
        return $v === false ? null : (json_decode((string) $v, true) ?: null);
    }

    /** Texte « règlement prévu » repris dans les remarques de l'inscription. */
    public static function resumeReglement(array $c): string
    {
        $m = array_map(static fn ($k) => $k === 'cheque' && ($c['nb_cheques'] ?? 1) > 1 ? $c['nb_cheques'] . ' chèques' : self::MOYENS[$k], $c['moyens'] ?? []);
        $a = [];
        foreach (self::aides() as $x) {
            if (in_array($x['cle'], $c['aides'] ?? [], true)) {
                $a[] = $x['libelle'] . ($x['cle'] === 'pass_sport' && !empty($c['code_pass_sport']) ? ' (code ' . $c['code_pass_sport'] . ')' : '');
            }
        }
        $r = $c['recap'] ?? null;
        return 'Règlement prévu : ' . implode(', ', array_merge($m, $a)) . ($r ? ' ; reste à régler annoncé ' . number_format((float) $r['reste'], 2, ',', ' ') . ' €' : '')
            . ' ; assurance groupements sportifs : ' . (($c['assurance'] ?? '') === 'oui' ? 'oui' . (!empty($c['assurance_option']) ? ' (option ' . $c['assurance_option'] . ')' : '') : 'non');
    }
}
