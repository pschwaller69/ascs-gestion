<?php
declare(strict_types=1);

namespace Ascs\Domain;

use Ascs\Documents\Reglages;
use Ascs\Mail\Envoi;
use Ascs\Parametres;
use PDO;

/**
 * Mail au bureau quand des inscriptions attendent d'être validées (demande de Patrick du 17/12/2026) :
 * par défaut à contact@ascs.fr, du lundi au jeudi à partir de 14 h, une fois par jour, seulement s'il y a quelque chose à traiter
 * (demandes en ligne et adhésions HelloAsso « à traiter »). Tâche bin/envois.php. Réglages sur la page Demandes.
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

    /** Ce qui attend le bureau. @return array{demandes:list<array>,inscriptions:int,essais:int,helloasso:int} */
    public function enAttente(): array
    {
        $d = $this->pdo->query("SELECT id, type, cree_le, nom, prenom, sections FROM demande WHERE statut = 'a_traiter' ORDER BY cree_le")->fetchAll();
        $titres = array_column($this->pdo->query('SELECT id, titre FROM section')->fetchAll(), 'titre', 'id');
        foreach ($d as &$x) {
            $x['activites'] = implode(', ', array_filter(array_map(static fn ($id) => $titres[(int) $id] ?? null, json_decode((string) $x['sections'], true) ?: [])));
        }
        unset($x);
        $ha = 0;
        try {
            $ha = (int) $this->pdo->query("SELECT COUNT(*) FROM helloasso_item WHERE statut = 'a_traiter'")->fetchColumn();
        } catch (\PDOException) {
        }
        return ['demandes' => $d, 'inscriptions' => count(array_filter($d, static fn ($x) => $x['type'] !== 'essai')),
            'essais' => count(array_filter($d, static fn ($x) => $x['type'] === 'essai')), 'helloasso' => $ha];
    }

    /** @return array{0:string,1:string} objet, texte ; null si rien à traiter */
    public function message(array $a): ?array
    {
        $parts = [];
        if ($a['inscriptions']) {
            $parts[] = $a['inscriptions'] . ' inscription' . ($a['inscriptions'] > 1 ? 's' : '') . ' en ligne';
        }
        if ($a['essais']) {
            $parts[] = $a['essais'] . ' cours d\'essai';
        }
        if ($a['helloasso']) {
            $parts[] = $a['helloasso'] . ' adhésion' . ($a['helloasso'] > 1 ? 's' : '') . ' HelloAsso';
        }
        if (!$parts) {
            return null;
        }
        $liste = self::joindre($parts);
        $t = "Bonjour,\n\nÀ valider dans le logiciel de l'association : " . $liste . ".\n";
        if ($a['demandes']) {
            $t .= "\nDemandes en ligne (" . \Ascs\Web\App::urlAbsolue('/demandes') . ") :\n";
            foreach (array_slice($a['demandes'], 0, self::MAX_LIGNES) as $x) {
                $t .= '- ' . date('d/m', strtotime((string) $x['cree_le'])) . ' ' . trim($x['nom'] . ' ' . $x['prenom'])
                    . ($x['type'] === 'essai' ? ' (essai)' : '') . ($x['activites'] !== '' ? ' — ' . $x['activites'] : '') . "\n";
            }
            if (count($a['demandes']) > self::MAX_LIGNES) {
                $t .= '… et ' . (count($a['demandes']) - self::MAX_LIGNES) . " autre(s).\n";
            }
        }
        if ($a['helloasso']) {
            $t .= "\nAdhésions HelloAsso : " . \Ascs\Web\App::urlAbsolue('/helloasso') . "\n";
        }
        $t .= "\nMessage automatique (Demandes > réglages en bas de page pour le modifier ou l'arrêter).";
        return ['À valider : ' . $liste, $t];
    }

    /** Envoie le mail maintenant (s'il y a quelque chose à traiter). @return array{envoye:bool,erreur:?string,rien:bool} */
    public function envoyer(string $par): array
    {
        $m = $this->message($this->enAttente());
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
        $res = $this->envoyer('tâche automatique');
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
