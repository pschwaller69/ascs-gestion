<?php
declare(strict_types=1);

namespace Ascs\Domain;

use PDO;

/**
 * Demandes reçues en ligne (inscriptions et cours d'essai), validées par le bureau :
 * fiche existante ou nouvelle, une inscription par activité demandée (montant 0 pour un essai).
 * Le choix est gardé pour être rejoué si un import WinDev (mode transition) efface les inscriptions.
 */
final class Demandes
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** 2026-11-07… -> 07/11/2026 */
    private static function jma(?string $iso): string
    {
        return $iso && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) ? "$m[3]/$m[2]/$m[1]" : '';
    }

    public function trouver(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT d.*, c.libelle AS canal, sa.titre AS saison FROM demande d LEFT JOIN canal c ON c.id = d.canal_id LEFT JOIN saison sa ON sa.id = d.saison_id WHERE d.id = ?');
        $st->execute([$id]);
        $d = $st->fetch();
        if (!$d) {
            return null;
        }
        $ids = json_decode((string) $d['sections'], true) ?: [];
        $d['liste_sections'] = [];
        if ($ids) {
            $in = implode(',', array_map('intval', $ids));
            $d['liste_sections'] = $this->pdo->query("SELECT id, titre, montant, essai FROM section WHERE id IN ($in) ORDER BY titre")->fetchAll();
        }
        // Bulletin d'inscription en ligne (téléphone domicile, attestation CE, canaux, règlement prévu, signature)
        try {
            $d['complement'] = (new Bulletin($this->pdo))->lire((int) $d['id']);
        } catch (\PDOException) {
            $d['complement'] = null;
        }
        return $d;
    }

    /** @return array<string,int> */
    public function compteurs(): array
    {
        $c = ['a_traiter' => 0, 'valide' => 0, 'refuse' => 0];
        foreach ($this->pdo->query('SELECT statut, COUNT(*) n FROM demande GROUP BY statut') as $r) {
            $c[$r['statut']] = (int) $r['n'];
        }
        return $c;
    }

    /** @return list<array<string,mixed>> */
    public function liste(string $statut, int $limite = 300): array
    {
        $st = $this->pdo->prepare("SELECT d.*, (SELECT date_debut FROM saison WHERE id = d.saison_id) AS debut_saison, (SELECT COALESCE(SUM(p.montant),0) FROM paiement_en_ligne p WHERE p.demande_id = d.id AND p.statut = 'paye') AS paye_en_ligne FROM demande d WHERE d.statut = ? ORDER BY d.cree_le " . ($statut === 'a_traiter' ? 'ASC' : 'DESC') . ' LIMIT ' . (int) $limite);
        $st->execute([$statut]);
        $out = [];
        foreach ($st->fetchAll() as $d) {
            $ids = json_decode((string) $d['sections'], true) ?: [];
            $d['titres'] = $ids ? implode(', ', $this->pdo->query('SELECT titre FROM section WHERE id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY titre')->fetchAll(PDO::FETCH_COLUMN)) : '';
            // À traiter : où était la personne la saison précédente (fiche probable), pour choisir les bons cours
            $d['annee_derniere'] = null;
            if ($statut === 'a_traiter' && ($fid = $this->ficheProbable($d))) {
                $d['annee_derniere'] = self::texteAnneeDerniere($this->anneeDerniere($fid, (int) $d['saison_id']));
            }
            $out[] = $d;
        }
        return $out;
    }

    /**
     * Où était la personne la dernière saison avant celle de la demande (hors cours d'essai) : activités et créneaux,
     * pour la mettre dans les bons cours. @return array{saison:string,cours:list<array{titre:string,creneaux:string}>}|null
     */
    public function anneeDerniere(int $adherentId, int $saisonId): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT i.section_id, s.titre, sa.titre AS saison FROM inscription i JOIN section s ON s.id = i.section_id JOIN saison sa ON sa.id = i.saison_id
             WHERE i.adherent_id = ? AND s.essai = 0 AND sa.date_debut < (SELECT date_debut FROM saison WHERE id = ?)
               AND sa.date_debut = (SELECT MAX(s2.date_debut) FROM inscription i2 JOIN saison s2 ON s2.id = i2.saison_id JOIN section x2 ON x2.id = i2.section_id
                                    WHERE i2.adherent_id = ? AND x2.essai = 0 AND s2.date_debut < (SELECT date_debut FROM saison WHERE id = ?))
             ORDER BY s.titre'
        );
        $st->execute([$adherentId, $saisonId, $adherentId, $saisonId]);
        $l = $st->fetchAll();
        if (!$l) {
            return null;
        }
        $ref = new Referentiel($this->pdo);
        $cours = [];
        foreach ($l as $r) {
            $cr = array_map(static fn ($c) => (Referentiel::JOURS[(int) $c['jour']] ?? '?') . ($c['heure_debut'] ? ' ' . substr((string) $c['heure_debut'], 0, 5) : ''), $ref->creneaux((int) $r['section_id']));
            $cours[] = ['titre' => (string) $r['titre'], 'creneaux' => implode(', ', $cr)];
        }
        return ['saison' => (string) $l[0]['saison'], 'cours' => $cours];
    }

    /** Texte court : « 2025-2026 : Judo (Mardi 18:00), Yoga » ; null si rien. */
    public static function texteAnneeDerniere(?array $a): ?string
    {
        if (!$a) {
            return null;
        }
        return $a['saison'] . ' : ' . implode(', ', array_map(static fn ($c) => $c['titre'] . ($c['creneaux'] !== '' ? ' (' . $c['creneaux'] . ')' : ''), $a['cours']));
    }

    /** Fiche probable d'une demande : lien de réinscription / fiche retrouvée, sinon un seul candidat sûr (niveau A). */
    public function ficheProbable(array $d): ?int
    {
        $lien = (new Reinscription($this->pdo))->ficheDeLaDemande((int) $d['id']);
        if ($lien) {
            return (int) $lien['id'];
        }
        $a = array_values(array_filter($this->candidats($d), static fn ($c) => $c['niveau'] === 'A'));
        return count($a) === 1 ? (int) $a[0]['id'] : null;
    }

    public function candidats(array $d): array
    {
        return (new DuplicateFinder($this->pdo))->chercher([
            'nom' => $d['nom'], 'prenom' => $d['prenom'], 'mail' => $d['mail'],
            'telephone1' => $d['telephone'], 'date_naissance' => $d['date_naissance'],
        ]);
    }

    public static function ficheDepuis(array $d): array
    {
        return array_merge(Adherents::vide(), [
            'nom' => (string) $d['nom'], 'prenom' => (string) $d['prenom'], 'genre' => (string) $d['genre'],
            'date_naissance' => (string) $d['date_naissance'], 'mail' => (string) $d['mail'], 'telephone1' => (string) $d['telephone'],
            'adresse' => (string) $d['adresse'], 'code_postal' => (string) $d['code_postal'], 'ville' => (string) $d['ville'],
            'nom_parent' => (string) $d['nom_parent'], 'prenom_parent' => (string) $d['prenom_parent'],
            'telephone2' => (string) ($d['complement']['telephone2'] ?? ''), 'attestation_ce' => !empty($d['complement']['attestation_ce']) ? '1' : '',
            'canal_autre' => (string) ($d['complement']['canal_autre'] ?? ''),
        ]);
    }

    /**
     * @param array<string,mixed> $in adherent ('nouveau' | id), completer, saison_id, creer[] (sections retenues), montant[sid], champs de fiche
     * @param bool $rejeu true après un import WinDev : une fiche « très probable » déjà présente est reprise au lieu d'en créer une nouvelle
     * @return array{ok:bool,erreurs:array<string,string>,inscriptions:list<int>,reglements?:int}
     */
    public function valider(int $id, array $in, string $par, bool $rejeu = false): array
    {
        $d = $this->trouver($id);
        if (!$d || $d['statut'] !== 'a_traiter') {
            return ['ok' => false, 'erreurs' => ['_' => 'Cette demande a déjà été traitée.'], 'inscriptions' => []];
        }
        $err = [];
        $saison = Input::int($in, 'saison_id');
        if ($saison === null || (int) $this->pdo->query('SELECT COUNT(*) FROM saison WHERE id = ' . $saison)->fetchColumn() === 0) {
            $err['saison_id'] = 'Choisissez la saison.';
        }
        $retenues = [];
        $montants = (array) ($in['montant'] ?? []);
        foreach ($d['liste_sections'] as $s) {
            if (!in_array((string) $s['id'], array_map('strval', (array) ($in['creer'] ?? [])), true)) {
                continue;
            }
            $m = Input::montant(['m' => (string) ($montants[$s['id']] ?? '')], 'm');
            if ($m === null || (float) $m < 0) {
                $err['montant_' . $s['id']] = 'Montant invalide pour ' . $s['titre'] . '.';
            }
            $retenues[(int) $s['id']] = $m;
        }
        if (!$retenues && !$err) {
            $err['creer'] = 'Cochez au moins une activité à inscrire (ou refusez la demande).';
        }
        $adh = new Adherents($this->pdo);
        $choix = (string) ($in['adherent'] ?? '');
        $fiche = null;
        if ($choix === 'nouveau') {
            if ($rejeu) {
                $tres = array_values(array_filter($this->candidats($d), static fn ($c) => $c['niveau'] === 'A'));
                if (count($tres) === 1) {
                    $choix = (string) $tres[0]['id'];
                }
            }
        }
        if ($choix === 'nouveau') {
            [$fiche, $e] = $adh->nettoyer($in);
            $err += $e;
        } elseif (!ctype_digit($choix) || !$adh->trouver((int) $choix)) {
            $err['adherent'] = 'Choisissez une fiche existante ou « Nouvelle fiche ».';
        }
        if ($err) {
            return ['ok' => false, 'erreurs' => $err, 'inscriptions' => []];
        }

        $propre = !$this->pdo->inTransaction();
        if ($propre) {
            $this->pdo->beginTransaction();
        }
        try {
            $note = $d['droit_image'] === null ? null
                : 'Droit à l\'image : ' . ((int) $d['droit_image'] === 1 ? 'oui' : 'NON') . ' (demande en ligne du ' . self::jma($d['cree_le']) . ')';
            if ($fiche !== null) {
                if ($note) {
                    $fiche['remarques'] = trim(($fiche['remarques'] ?? '') . "\n" . $note);
                }
                $adherentId = $adh->creer($fiche);
            } else {
                $adherentId = (int) $choix;
                // Lien de réinscription de cette fiche : coordonnées modifiées par la personne reprises si le bureau le veut
                if (!empty($in['maj_fiche'])) {
                    $ri = new Reinscription($this->pdo);
                    $lien = $ri->ficheDeLaDemande($id);
                    if ($lien && (int) $lien['id'] === $adherentId) {
                        $ri->mettreAJour($adherentId, Reinscription::changements($lien, $d));
                    }
                }
                if (!empty($in['completer'])) {
                    $this->completer($adherentId, $d);
                }
                if ($note) {
                    $st = $this->pdo->prepare('SELECT remarques FROM adherent WHERE id = ?');
                    $st->execute([$adherentId]);
                    $this->pdo->prepare('UPDATE adherent SET remarques = ? WHERE id = ?')
                        ->execute([trim((string) $st->fetchColumn() . "\n" . $note), $adherentId]);
                }
            }
            $comp = $d['complement'] ?? null;
            $canaux = array_unique(array_filter(array_map('intval', array_merge([$d['canal_id']], (array) ($comp['canaux'] ?? [])))));
            foreach ($canaux as $canal) {
                $st = $this->pdo->prepare('SELECT COUNT(*) FROM adherent_canal WHERE adherent_id = ? AND canal_id = ?');
                $st->execute([$adherentId, $canal]);
                if ((int) $st->fetchColumn() === 0) {
                    $this->pdo->prepare('INSERT INTO adherent_canal (adherent_id, canal_id) VALUES (?,?)')->execute([$adherentId, $canal]);
                }
            }
            if ($comp && $fiche === null && !empty($in['completer'])) {
                // Fiche existante complétée : téléphone domicile et autre canal si vides, attestation CE si demandée
                foreach (['telephone2' => $comp['telephone2'] ?? null, 'canal_autre' => $comp['canal_autre'] ?? null] as $col => $val) {
                    if ($val) {
                        $this->pdo->prepare("UPDATE adherent SET $col = ? WHERE id = ? AND " . self::vide($col))->execute([$val, $adherentId]);
                    }
                }
                if (!empty($comp['attestation_ce'])) {
                    $this->pdo->prepare('UPDATE adherent SET attestation_ce = 1 WHERE id = ?')->execute([$adherentId]);
                }
            }
            $insc = new Inscriptions($this->pdo);
            $creees = [];
            $dejaInscrit = [];
            $essais = 0;
            if ($d['type'] === 'essai') {
                // Cours d'essai : noté sur l'activité (listes de présence, fiche), sans inscription ni montant
                $up = \Ascs\Db::upsertStatement($this->pdo, 'cours_essai', ['demande_id', 'adherent_id', 'section_id', 'saison_id', 'date_essai', 'cree_le', 'par'], ['demande_id', 'section_id']);
                foreach (array_keys($retenues) as $sid) {
                    $up->execute([$id, $adherentId, (int) $sid, (int) $saison, $d['date_essai'] ?: null, date('Y-m-d H:i:s'), mb_substr($par, 0, 150)]);
                    $essais++;
                }
                $retenues = [];
            }
            foreach ($retenues as $sid => $montant) {
                $exist = $insc->existante($adherentId, $sid, (int) $saison);
                if ($exist) {
                    $creees[] = $exist;
                    $dejaInscrit[] = $exist;
                    continue;
                }
                $rem = 'Demande en ligne ' . $d['reference']
                    . ($d['date_essai'] ? ', essai prévu le ' . self::jma($d['date_essai']) : '')
                    . ($d['remarques'] ? ' : ' . $d['remarques'] : '')
                    . ($comp ? "\n" . Bulletin::resumeReglement($comp) . "\nRèglement intérieur accepté en ligne par " . $comp['soussigne']
                        . ' (fait à ' . ($comp['fait_a'] ?: '?') . ' le ' . self::jma((string) $comp['signe_le']) . ')' : '');
                $creees[] = $insc->creer([
                    'adherent_id' => $adherentId, 'section_id' => $sid, 'saison_id' => $saison,
                    'date_inscription' => $d['date_essai'] ?: substr((string) $d['cree_le'], 0, 10), 'fait_a' => 'En ligne',
                    'montant' => $montant, 'remarques' => mb_substr($rem, 0, 5000),
                ]);
            }
            $garde = array_intersect_key($in, array_flip(['adherent', 'completer', 'maj_fiche', 'saison_id', 'creer', 'montant', ...array_keys(Adherents::vide())]));
            if ($fiche !== null) {
                $garde['adherent'] = 'nouveau';
            }
            $this->pdo->prepare('UPDATE demande SET statut = ?, adherent_id = ?, inscriptions = ?, choix = ?, traite_le = ?, traite_par = ? WHERE id = ?')
                ->execute(['valide', $adherentId, json_encode($creees), json_encode($garde, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s'), $par, $id]);
            // Paiement en ligne HelloAsso déjà fait : ses règlements vont sur les inscriptions créées
            $reglements = (new \Ascs\HelloAsso\PaiementEnLigne($this->pdo))->creerReglements($id);
            if ($propre) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($propre) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return ['ok' => true, 'erreurs' => [], 'inscriptions' => $creees, 'reglements' => $reglements, 'essais' => $essais, 'deja' => $dejaInscrit];
    }

    private function completer(int $adherentId, array $d): void
    {
        $map = ['mail' => $d['mail'], 'telephone1' => $d['telephone'], 'date_naissance' => $d['date_naissance'], 'adresse' => $d['adresse'],
            'code_postal' => $d['code_postal'], 'ville' => $d['ville'], 'nom_parent' => $d['nom_parent'], 'prenom_parent' => $d['prenom_parent']];
        foreach ($map as $col => $val) {
            if ($val !== null && $val !== '') {
                $this->pdo->prepare("UPDATE adherent SET $col = ? WHERE id = ? AND " . self::vide($col))->execute([$val, $adherentId]);
            }
        }
    }

    public function refuser(int $id, string $par): bool
    {
        $st = $this->pdo->prepare("UPDATE demande SET statut = 'refuse', traite_le = ?, traite_par = ? WHERE id = ? AND statut = 'a_traiter'");
        $st->execute([date('Y-m-d H:i:s'), $par, $id]);
        return $st->rowCount() > 0;
    }

    public function retablir(int $id): bool
    {
        $st = $this->pdo->prepare("UPDATE demande SET statut = 'a_traiter', traite_le = NULL, traite_par = NULL WHERE id = ? AND statut = 'refuse'");
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }

    /**
     * Après un import WinDev (mode transition) : les demandes validées dont toutes les inscriptions ont disparu
     * sont revalidées avec le choix du bureau. @return array{rejouees:int,a_revoir:int}
     */
    public function rejouerApresImport(): array
    {
        $r = ['rejouees' => 0, 'a_revoir' => 0];
        $exist = $this->pdo->prepare('SELECT COUNT(*) FROM inscription WHERE id = ?');
        foreach ($this->pdo->query("SELECT id, inscriptions, choix, traite_par FROM demande WHERE statut = 'valide'")->fetchAll() as $d) {
            $ids = json_decode((string) $d['inscriptions'], true) ?: [];
            $reste = 0;
            foreach ($ids as $i) {
                $exist->execute([(int) $i]);
                $reste += (int) $exist->fetchColumn();
            }
            if ($reste > 0) {
                continue;
            }
            $this->pdo->prepare("UPDATE demande SET statut = 'a_traiter', adherent_id = NULL, inscriptions = NULL WHERE id = ?")->execute([$d['id']]);
            $res = $this->valider((int) $d['id'], json_decode((string) $d['choix'], true) ?: [], (string) $d['traite_par'], true);
            $res['ok'] ? $r['rejouees']++ : $r['a_revoir']++;
        }
        return $r;
    }

    /** Validation automatique des cours d'essai (Paramétrage > Inscriptions en ligne, cochée par défaut). */
    public function essaisAuto(): bool
    {
        return \Ascs\Parametres::get($this->pdo, 'essai_auto') !== '0';
    }

    /**
     * Valide seul une demande de cours d'essai quand la fiche ne fait pas de doute :
     * une seule fiche « très probable » (même nom et date de naissance), sinon une seule « probable » (même nom, même mail
     * ou téléphone), ou aucune fiche approchante (nouvelle fiche). Noms proches ou plusieurs fiches possibles : laissée au bureau.
     * @return array{ok:bool,raison:string}
     */
    public function validerEssaiAuto(int $id): array
    {
        $d = $this->trouver($id);
        if (!$d || $d['type'] !== 'essai' || $d['statut'] !== 'a_traiter') {
            return ['ok' => false, 'raison' => 'pas un cours d\'essai à traiter'];
        }
        if (!$this->essaisAuto()) {
            return ['ok' => false, 'raison' => 'validation automatique désactivée'];
        }
        $cands = $this->candidats($d);
        $par = static fn (string $n): array => array_values(array_filter($cands, static fn ($c) => $c['niveau'] === $n));
        [$a, $b, $c] = [$par('A'), $par('B'), $par('C')];
        if (count($a) === 1) {
            $choix = (string) $a[0]['id'];
        } elseif (!$a && count($b) === 1) {
            $choix = (string) $b[0]['id'];
        } elseif (!$a && !$b && !$c) {
            $choix = 'nouveau';
        } else {
            return ['ok' => false, 'raison' => 'fiche approchante ou plusieurs fiches possibles : à vérifier'];
        }
        $sections = array_map(static fn ($s) => (string) $s['id'], $d['liste_sections']);
        $in = self::ficheDepuis($d) + ['adherent' => $choix, 'completer' => '1', 'saison_id' => (string) $d['saison_id'],
            'creer' => $sections, 'montant' => array_fill_keys($sections, '0')];
        $in['adherent'] = $choix;
        $r = $this->valider($id, $in, 'Validation automatique');
        return ['ok' => $r['ok'], 'raison' => $r['ok'] ? ($choix === 'nouveau' ? 'nouvelle fiche' : 'fiche existante') : implode(' ', $r['erreurs'])];
    }

    /** Cours d'essai encore à traiter (envoyés avant l'activation, ou fiche douteuse depuis corrigée) : @return int validés */
    public function validerEssaisEnAttente(): int
    {
        if (!$this->essaisAuto()) {
            return 0;
        }
        $n = 0;
        foreach ($this->pdo->query("SELECT id FROM demande WHERE type = 'essai' AND statut = 'a_traiter' ORDER BY cree_le")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $n += $this->validerEssaiAuto((int) $id)['ok'] ? 1 : 0;
        }
        return $n;
    }

    /** Condition « champ vide » : une date ne se compare pas à '' (MariaDB strict refuse : erreur 1292). */
    private static function vide(string $col): string
    {
        return str_starts_with($col, 'date_') ? "$col IS NULL" : "($col IS NULL OR $col = '')";
    }
}
