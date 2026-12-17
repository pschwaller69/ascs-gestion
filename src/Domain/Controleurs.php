<?php
declare(strict_types=1);

namespace Ascs\Domain;

use PDO;

/**
 * Contrôleurs : bénévoles qui passent dans les cours pour vérifier que tout le monde est inscrit.
 * Chacun a un lien personnel, sans mot de passe, qui ouvre la liste de n'importe quel cours (comme l'animateur),
 * avec la possibilité de noter une personne non inscrite pour que le bureau la relance.
 */
final class Controleurs
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string,mixed>> */
    public function liste(): array
    {
        return $this->pdo->query('SELECT c.*, m.mail FROM controleur c LEFT JOIN controleur_mail m ON m.controleur_id = c.id ORDER BY c.nom')->fetchAll();
    }

    public function un(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT c.*, m.mail FROM controleur c LEFT JOIN controleur_mail m ON m.controleur_id = c.id WHERE c.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** $mail facultatif : sert à lui envoyer son lien. */
    public function creer(string $nom, string $mail = ''): ?string
    {
        $nom = mb_substr(trim(preg_replace('/\s+/', ' ', $nom) ?? ''), 0, 100);
        if ($nom === '') {
            return 'Indiquez le nom du contrôleur.';
        }
        $mail = mb_strtolower(trim($mail));
        if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            return 'Adresse mail invalide : ' . $mail . '.';
        }
        $this->pdo->prepare('INSERT INTO controleur (nom, jeton, cree_le) VALUES (?, ?, ?)')->execute([$nom, Referentiel::uuid(), date('Y-m-d H:i:s')]);
        if ($mail !== '') {
            $this->definirMail((int) $this->pdo->lastInsertId(), $mail);
        }
        return null;
    }

    /** Enregistre (ou efface, si vide) le mail du contrôleur. @return ?string erreur */
    public function definirMail(int $id, string $mail): ?string
    {
        $mail = mb_strtolower(trim($mail));
        if ($mail !== '' && (!filter_var($mail, FILTER_VALIDATE_EMAIL) || mb_strlen($mail) > 150)) {
            return 'Adresse mail invalide : ' . $mail . '.';
        }
        $this->pdo->prepare('DELETE FROM controleur_mail WHERE controleur_id = ?')->execute([$id]);
        if ($mail !== '') {
            $this->pdo->prepare('INSERT INTO controleur_mail (controleur_id, mail) VALUES (?, ?)')->execute([$id, $mail]);
        }
        return null;
    }

    public function nouveauJeton(int $id): void
    {
        $this->pdo->prepare('UPDATE controleur SET jeton = ? WHERE id = ?')->execute([Referentiel::uuid(), $id]);
    }

    public function supprimer(int $id): void
    {
        $this->pdo->prepare('DELETE FROM controleur_mail WHERE controleur_id = ?')->execute([$id]);
        $this->pdo->prepare('DELETE FROM controleur WHERE id = ?')->execute([$id]);
    }

    public function parJeton(string $jeton): ?array
    {
        if (!preg_match('/^[0-9a-f-]{36}$/i', $jeton)) {
            return null;
        }
        $st = $this->pdo->prepare('SELECT * FROM controleur WHERE jeton = ?');
        $st->execute([strtolower($jeton)]);
        return $st->fetch() ?: null;
    }

    /**
     * Tous les cours de la saison qui ont des inscrits (les cartes rattachées sont dans leur cours), avec leurs créneaux.
     * @return list<array{id:int,titre:string,essai:bool,inscrits:int,creneaux:list<array{jour:int,heure:string}>}>
     */
    public function cours(int $saisonId): array
    {
        $pr = new Presences($this->pdo);
        $ref = new Referentiel($this->pdo);
        $cachees = (new Cartes($this->pdo))->rattachees();
        $out = [];
        foreach ($this->pdo->query('SELECT id, titre, essai FROM section ORDER BY titre')->fetchAll() as $s) {
            if (in_array((int) $s['id'], $cachees, true)) {
                continue;
            }
            $n = count($pr->inscrits((int) $s['id'], $saisonId));
            if ($n === 0) {
                continue;
            }
            $out[] = ['id' => (int) $s['id'], 'titre' => (string) $s['titre'], 'essai' => (bool) (int) $s['essai'], 'inscrits' => $n,
                'creneaux' => array_map(static fn ($c) => ['jour' => (int) $c['jour'], 'heure' => $c['heure_debut'] ? substr((string) $c['heure_debut'], 0, 5) : ''], $ref->creneaux((int) $s['id']))];
        }
        return $out;
    }
}
