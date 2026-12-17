<?php
declare(strict_types=1);

namespace Ascs\Web\Controllers;

use Ascs\Domain\Reductions;
use Ascs\Domain\ResultatSections;
use Ascs\Web\App;

/** Paramétrage > Tarifs et réductions : frais ASCS par saison (adhésion, frais de dossier Rillieux / extérieurs) et réductions par période. */
final class TarifsController
{
    private Reductions $r;

    public function __construct(private readonly App $app)
    {
        $this->r = new Reductions($app->pdo);
    }

    public function index(array $p): string
    {
        return $this->page(null, [], []);
    }

    public function modifier(array $p): string
    {
        $red = $this->r->trouver((string) ($p['cle'] ?? ''));
        if (!$red) {
            $this->app->flash('erreur', 'Cette réduction n\'existe plus.');
            $this->app->redirect('/parametres/tarifs');
        }
        return $this->page($red, [], []);
    }

    public function enregistrer(array $p): string
    {
        $id = isset($p['cle']) ? (string) $p['cle'] : null;
        if ($id !== null && !$this->r->trouver($id)) {
            $this->app->redirect('/parametres/tarifs');
        }
        $err = $this->r->enregistrer($_POST, $id);
        if ($err) {
            return $this->page($id ? $this->r->trouver($id) : null, $err, $_POST, 422);
        }
        $this->app->flash('ok', 'Réduction enregistrée. Les montants proposés en tiennent compte dès maintenant (inscriptions déjà saisies inchangées).');
        $this->app->redirect('/parametres/tarifs');
    }

    public function supprimer(array $p): void
    {
        $this->r->supprimer((string) ($p['cle'] ?? ''));
        $this->app->flash('ok', 'Réduction supprimée.');
        $this->app->redirect('/parametres/tarifs');
    }

    /** Feuille A4 des tarifs : extérieurs / Rillieux, normaux et avec une réduction par période. */
    public function imprimer(array $p): string
    {
        $g = new \Ascs\Domain\GrilleTarifs($this->app->pdo);
        $saison = $g->saison();
        $red = $g->reductions($saison);
        $choixRed = (string) ($_GET['reduction'] ?? ($red['defaut']['id'] ?? ''));
        $reduction = null;
        foreach ($red['liste'] as $x) {
            if ($x['id'] === $choixRed) {
                $reduction = $x;
            }
        }
        $choix = ($_GET['activites'] ?? '') === 'saison' ? 'saison' : 'ouvertes';
        $groupes = $g->groupes($saison, $reduction, $choix);
        if (!$groupes && !isset($_GET['activites'])) {
            $choix = 'saison'; // rien d'ouvert en ligne : activités de la saison
            $groupes = $g->groupes($saison, $reduction, $choix);
        }
        return $this->app->renderPublic('parametres/tarifs_imprimer', [
            'saison' => $saison, 'frais' => (new ResultatSections($this->app->pdo))->frais($saison['id']),
            'reductions' => $red['liste'], 'reduction' => $reduction, 'choix' => $choix, 'groupes' => $groupes,
        ], 'Tarifs ' . $saison['titre']);
    }

    public function frais(array $p): void
    {
        $rs = new ResultatSections($this->app->pdo);
        $n = static fn ($v) => (float) str_replace([',', ' ', '€'], ['.', '', ''], (string) $v);
        foreach ((array) ($_POST['frais'] ?? []) as $sid => $f) {
            $v = [$n($f['adhesion'] ?? ''), $n($f['rillieux'] ?? ''), $n($f['exterieur'] ?? '')];
            if ((int) $sid <= 0 || min($v) < 0 || max($v) > 500) {
                $this->app->flash('erreur', 'Montants invalides : indiquez des montants entre 0 et 500 €.');
                $this->app->redirect('/parametres/tarifs#frais');
            }
            $rs->reglerFrais((int) $sid, ...$v);
        }
        $this->app->flash('ok', 'Frais d\'adhésion et de dossier enregistrés.');
        $this->app->redirect('/parametres/tarifs#frais');
    }

    public function rillieux(array $p): void
    {
        $ids = array_map('intval', (array) ($_POST['sans_rillieux'] ?? []));
        // Les sections non affichées (arrêtées, essais) gardent leur réglage
        $affichees = array_map('intval', (array) ($_POST['affichees'] ?? []));
        $garder = array_diff(\Ascs\Domain\Tarifs::sansRillieux($this->app->pdo), $affichees);
        \Ascs\Domain\Tarifs::enregistrerSansRillieux($this->app->pdo, array_merge($ids, $garder));
        $this->app->flash('ok', 'Sections sans réduction Rillieux enregistrées.');
        $this->app->redirect('/parametres/tarifs#rillieux');
    }

    private function page(?array $red, array $err, array $post, int $status = 200): string
    {
        $pdo = $this->app->pdo;
        $rs = new ResultatSections($pdo);
        $saisons = $pdo->query('SELECT id, titre FROM saison ORDER BY date_debut DESC, id DESC LIMIT 4')->fetchAll();
        foreach ($saisons as &$s) {
            $s['frais'] = $rs->frais((int) $s['id']);
        }
        unset($s);
        $sections = $pdo->query('SELECT id, titre, montant FROM section WHERE essai = 0 ORDER BY titre')->fetchAll();
        $arretees = (new \Ascs\Domain\Arrets($pdo))->sections();
        $sections = array_values(array_filter($sections, static fn ($s) => !in_array((int) $s['id'], $arretees, true)));
        $exclues = $post ? array_map('intval', (array) ($post['exclues'] ?? [])) : ($red['exclues'] ?? $this->r->exclusionsParDefaut());
        return $this->app->render('parametres/tarifs', [
            'saisons' => $saisons, 'reductions' => $this->r->liste(), 'red' => $red, 'err' => $err, 'sections' => $sections, 'exclues' => $exclues,
            'v' => [
                'libelle' => (string) ($post['libelle'] ?? $red['libelle'] ?? ''),
                'du' => (string) ($post['du'] ?? $red['du'] ?? ''),
                'au' => (string) ($post['au'] ?? $red['au'] ?? ''),
                'pourcentage' => (string) ($post['pourcentage'] ?? (isset($red['pourcentage']) ? Reductions::pct($red['pourcentage']) : '')),
            ],
            'enCours' => $this->r->active(null),
            'sansRillieux' => \Ascs\Domain\Tarifs::sansRillieux($pdo),
        ], 'Tarifs et réductions', 'parametrage', $status);
    }
}
