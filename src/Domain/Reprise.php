<?php
declare(strict_types=1);

namespace Ascs\Domain;

use PDO;

/**
 * Formulaire public d'inscription : un ancien adhérent tape son nom, son prénom et sa date de naissance ; si une seule fiche
 * correspond et qu'elle est complète, ses coordonnées (mail, téléphones, adresse, parent, genre) sont reprises sans jamais
 * être affichées (demande de Patrick du 17/12/2026, version « reprise sans affichage »). La demande est rattachée à la fiche,
 * comme avec le lien de réinscription. La personne peut cocher « mes coordonnées ont changé » pour en saisir de nouvelles.
 * Recherches limitées à MAX_PAR_HEURE par connexion.
 */
final class Reprise
{
    public const MAX_PAR_HEURE = 15;
    public const DUREE = 12 * 3600;
    /** Champs repris de la fiche (jamais renvoyés au navigateur). */
    public const CHAMPS = ['mail', 'telephone1', 'telephone2', 'adresse', 'code_postal', 'ville', 'nom_parent', 'prenom_parent'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function tropDeRecherches(string $ip): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM reprise_tentative WHERE ip = ? AND le >= ?');
        $st->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
        return (int) $st->fetchColumn() >= self::MAX_PAR_HEURE;
    }

    public function noterRecherche(string $ip): void
    {
        $this->pdo->prepare('INSERT INTO reprise_tentative (ip, le) VALUES (?, ?)')->execute([$ip, date('Y-m-d H:i:s')]);
        $this->pdo->prepare('DELETE FROM reprise_tentative WHERE le < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
    }

    /** Fiche unique et complète pour ce nom, ce prénom et cette date de naissance (accents, casse et espaces ignorés). */
    public function trouver(string $nom, string $prenom, string $dateNaissance): ?array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateNaissance) || DuplicateFinder::norm($nom) === '' || DuplicateFinder::norm($prenom) === '') {
            return null;
        }
        $st = $this->pdo->prepare('SELECT * FROM adherent WHERE date_naissance = ?');
        $st->execute([$dateNaissance]);
        $ok = array_values(array_filter($st->fetchAll(), static fn ($a) => DuplicateFinder::norm((string) $a['nom']) === DuplicateFinder::norm($nom)
            && DuplicateFinder::norm((string) $a['prenom']) === DuplicateFinder::norm($prenom)));
        if (count($ok) !== 1 || !self::complete($ok[0])) {
            return null;
        }
        return $ok[0];
    }

    /** Assez d'informations pour se passer des champs du formulaire : mail, portable, adresse ; parent pour un mineur. */
    public static function complete(array $a): bool
    {
        $v = static fn ($k) => trim((string) ($a[$k] ?? '')) !== '' && trim((string) ($a[$k] ?? '')) !== '0';
        if (!$v('mail') || !$v('telephone1') || !$v('adresse') || !$v('code_postal') || !$v('ville') || !isset($a['genre'])) {
            return false;
        }
        $age = (new \DateTimeImmutable((string) $a['date_naissance']))->diff(new \DateTimeImmutable('today'))->y;
        return $age >= 18 || ($v('nom_parent') && $v('prenom_parent'));
    }

    /**
     * Formulaire envoyé avec la reprise : champs vides complétés par la fiche (une valeur tapée garde la priorité).
     * Rien si la session ne correspond pas au nom, prénom et date envoyés. @return array{0:array,1:?int} [post, adherent_id]
     */
    public function completer(array $post, ?array $session): array
    {
        if (($post['reprise'] ?? '') !== '1' || !is_array($session) || time() - (int) ($session['le'] ?? 0) > self::DUREE) {
            return [$post, null];
        }
        $st = $this->pdo->prepare('SELECT * FROM adherent WHERE id = ?');
        $st->execute([(int) $session['id']]);
        $a = $st->fetch();
        if (!$a || DuplicateFinder::norm((string) ($post['nom'] ?? '')) !== DuplicateFinder::norm((string) $a['nom'])
            || DuplicateFinder::norm((string) ($post['prenom'] ?? '')) !== DuplicateFinder::norm((string) $a['prenom'])
            || (string) ($post['date_naissance'] ?? '') !== (string) $a['date_naissance']) {
            return [$post, null];
        }
        foreach (self::CHAMPS as $k) {
            if (trim((string) ($post[$k] ?? '')) === '') {
                $post[$k] = $k === 'code_postal' && (string) $a[$k] === '0' ? '' : (string) ($a[$k] ?? '');
            }
        }
        if (($post['genre'] ?? '') === '') {
            $post['genre'] = (string) (int) $a['genre'];
        }
        return [$post, (int) $a['id']];
    }
}
