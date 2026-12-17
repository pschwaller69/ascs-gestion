<?php
declare(strict_types=1);

namespace Ascs\Domain;

use PDO;

/**
 * Journal de tous les mails envoyés par l'application (table envoi_mail) : factures, confirmations des demandes en ligne,
 * devis coupon, liens des animateurs, rappels des chèques de caution, mail des tâches du bureau, mailings (demande de Patrick
 * du 17/12/2026). Le type est déduit de l'objet et de la colonne « par ».
 */
final class JournalMails
{
    public const TYPES = [
        'hors_mailing' => 'Tous sauf mailings',
        'facture' => 'Factures',
        'demande' => 'Confirmations des demandes en ligne',
        'devis' => 'Devis coupon et autres mails d\'une inscription',
        'animateurs' => 'Liens des animateurs et contrôleurs',
        'caution' => 'Rappels des chèques de caution',
        'bureau' => 'Tâches du bureau',
        'mailing' => 'Mailings',
        'autre' => 'Autres',
        'tous' => 'Tous',
    ];

    /** Condition SQL de chaque type (dans l'ordre : le premier qui correspond donne le type). */
    private const CONDITIONS = [
        'mailing' => "(e.par LIKE 'mailing %' OR e.par LIKE 'test mailing%')",
        'facture' => "e.objet LIKE 'Facture %'",
        'demande' => "e.par LIKE 'demande en ligne%'",
        'caution' => "e.par LIKE 'rappel caution%'",
        'bureau' => "e.par LIKE 'alerte bureau%'",
        'animateurs' => "(e.objet LIKE 'Liste de présence%' OR e.objet = 'Vos listes de présence')",
        'devis' => 'e.inscription_id IS NOT NULL',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function type(array $e): string
    {
        $par = (string) ($e['par'] ?? '');
        $objet = (string) ($e['objet'] ?? '');
        return match (true) {
            str_starts_with($par, 'mailing ') || str_starts_with($par, 'test mailing') => 'mailing',
            str_starts_with($objet, 'Facture ') => 'facture',
            str_starts_with($par, 'demande en ligne') => 'demande',
            str_starts_with($par, 'rappel caution') => 'caution',
            str_starts_with($par, 'alerte bureau') => 'bureau',
            str_starts_with($objet, 'Liste de présence') || $objet === 'Vos listes de présence' => 'animateurs',
            !empty($e['inscription_id']) => 'devis',
            default => 'autre',
        };
    }

    /** @return array{lignes:list<array>,total:int,echecs:int} */
    public function liste(string $type, string $q, string $etat, string $du, string $au, int $page, int $parPage): array
    {
        $where = [];
        $args = [];
        $tous = array_values(self::CONDITIONS);
        if ($type === 'hors_mailing') {
            $where[] = 'NOT ' . self::CONDITIONS['mailing'];
        } elseif ($type === 'autre') {
            $where[] = 'NOT (' . implode(' OR ', $tous) . ')';
        } elseif (isset(self::CONDITIONS[$type])) {
            // ce type, et aucun des types placés avant lui
            $avant = array_slice(self::CONDITIONS, 0, (int) array_search($type, array_keys(self::CONDITIONS), true));
            $where[] = self::CONDITIONS[$type] . ($avant ? ' AND NOT (' . implode(' OR ', $avant) . ')' : '');
        }
        foreach ($q === '' ? [] : (preg_split('/\s+/', $q) ?: []) as $mot) {
            $like = Input::like($mot);
            $where[] = "(e.destinataire LIKE ? ESCAPE '!' OR e.objet LIKE ? ESCAPE '!' OR a.nom LIKE ? ESCAPE '!' OR a.prenom LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like, $like);
        }
        if ($etat === 'echec') {
            $where[] = 'e.ok = 0';
        } elseif ($etat === 'ok') {
            $where[] = 'e.ok = 1';
        }
        if ($du !== '') {
            $where[] = 'e.date_envoi >= ?';
            $args[] = $du . ' 00:00:00';
        }
        if ($au !== '') {
            $where[] = 'e.date_envoi <= ?';
            $args[] = $au . ' 23:59:59';
        }
        $from = 'FROM envoi_mail e LEFT JOIN inscription i ON i.id = e.inscription_id LEFT JOIN adherent a ON a.id = i.adherent_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $st = $this->pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN e.ok = 0 THEN 1 ELSE 0 END), 0) AS echecs $from");
        $st->execute($args);
        $c = $st->fetch();
        $st = $this->pdo->prepare("SELECT e.*, a.id AS adherent_id, a.nom, a.prenom $from ORDER BY e.id DESC LIMIT " . (int) $parPage . ' OFFSET ' . (int) (($page - 1) * $parPage));
        $st->execute($args);
        $lignes = $st->fetchAll();
        foreach ($lignes as &$l) {
            $l['type'] = self::type($l);
        }
        return ['lignes' => $lignes, 'total' => (int) $c['n'], 'echecs' => (int) $c['echecs']];
    }
}
