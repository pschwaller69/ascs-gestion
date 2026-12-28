<?php
declare(strict_types=1);

namespace Ascs\Web\Controllers;

use Ascs\Domain\Banque;
use Ascs\Web\App;

/** Financier : comptes bancaires, ventilation, import des relevés, contrôles, export pour Excel. */
final class BanqueController
{
    private Banque $b;

    public function __construct(private readonly App $app)
    {
        $this->b = new Banque($app->pdo);
    }

    private function options(): array
    {
        $pdo = $this->app->pdo;
        return [
            'sections' => $pdo->query('SELECT id, titre FROM section_principale ORDER BY titre')->fetchAll(\PDO::FETCH_KEY_PAIR),
            'types' => $pdo->query('SELECT id, libelle FROM type_compte ORDER BY libelle')->fetchAll(\PDO::FETCH_KEY_PAIR),
        ];
    }

    /** Règles d'affectation automatique (traitement automatique de WinDev). */
    public function regles(array $p, ?string $err = null, ?array $saisie = null): string
    {
        $r = new \Ascs\Domain\RegleBanque($this->app->pdo);
        $sid = $this->app->saisonId();
        $edit = isset($_GET['modifier']) ? $r->trouverParId((int) $_GET['modifier']) : null;
        // « Faire un bouton de cette ventilation » depuis une ligne bancaire déjà ventilée
        if ($saisie === null && !$edit && isset($_GET['depuis']) && ($l = $this->b->ligne((int) $_GET['depuis'])) && $l['details'] && abs((float) $l['valeur']) > 0.005) {
            $parts = [];
            foreach ($l['details'] as $d) {
                $parts[] = ['sp' => $d['section_principale_id'], 'tc' => $d['type_compte_id'], 'part' => round((float) $d['valeur'] / (float) $l['valeur'] * 100, 2),
                    'libelle' => count($l['details']) > 1 ? (string) $d['observation'] : ''];
            }
            $reste = 100 - array_sum(array_column($parts, 'part'));
            $parts[count($parts) - 1]['part'] = round($parts[count($parts) - 1]['part'] + $reste, 2);
            $mots = \Ascs\Domain\RegleBanque::motsDistinctifs((string) $l['libelle']);
            $saisie = ['id' => '', 'mode' => 'bouton', 'motif' => implode(' ', array_slice($mots, 0, 2)), 'montant' => '',
                'libelle' => trim((string) ($l['observation'] ?: ($l['details'][0]['observation'] ?? '') ?: $l['libelle'])), 'actif' => 1,
                'l' => $parts];
            foreach ($saisie['l'] as &$x) {
                $x['part'] = rtrim(rtrim(number_format((float) $x['part'], 2, ',', ''), '0'), ',');
            }
            unset($x);
            $saisie['libelle'] = trim((string) preg_replace('/\s*-?\s*Traitement Automatique fait le [\d\/]+\s*$/u', '', $saisie['libelle']));
        }
        return $this->app->render('banque/regles', ['regles' => $r->liste(), 'comptes' => $r->compter($sid), 'nonVentilees' => $r->nonVentilees($sid),
            'edit' => $edit, 'err' => $err, 'saisie' => $saisie] + $this->options(), 'Règles d\'affectation', 'financier', $err ? 422 : 200);
    }

    public function regleEnregistrer(array $p): string
    {
        $r = new \Ascs\Domain\RegleBanque($this->app->pdo);
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        $mt = trim((string) ($_POST['montant'] ?? ''));
        $montant = $mt === '' ? null : abs((float) str_replace([',', ' ', '€'], ['.', '', ''], $mt));
        $err = $r->enregistrer($id, (string) ($_POST['motif'] ?? ''), (string) ($_POST['mode'] ?? ''), $montant ?: null, (string) ($_POST['libelle'] ?? ''),
            array_values((array) ($_POST['l'] ?? [])), !empty($_POST['actif']));
        if ($err) {
            if ($id) {
                $_GET['modifier'] = (string) $id;
            }
            return $this->regles($p, $err, $_POST);
        }
        $this->app->flash('ok', 'Règle enregistrée.');
        $this->app->redirect('/banque/regles');
    }

    public function regleAction(array $p): void
    {
        $r = new \Ascs\Domain\RegleBanque($this->app->pdo);
        $id = (int) $p['id'];
        match ((string) ($_POST['action'] ?? '')) {
            'monter' => $r->deplacer($id, -1),
            'descendre' => $r->deplacer($id, 1),
            'supprimer' => $r->supprimer($id),
            default => null,
        };
        $this->app->redirect('/banque/regles#r' . $id);
    }

    public function reglesAppliquer(array $p): void
    {
        $n = (new \Ascs\Domain\RegleBanque($this->app->pdo))->appliquer($this->app->saisonId());
        $this->app->flash('ok', $n ? $n . ' opération(s) ventilée(s) par les règles.' : 'Aucune opération non ventilée ne correspond aux règles.');
        $this->app->redirect('/banque/regles');
    }

    public function index(array $p): string
    {
        $comptes = $this->b->comptes();
        $numero = Banque::actuel((string) ($_GET['compte'] ?? ($comptes[0]['numero'] ?? '')));
        $filtre = in_array($_GET['filtre'] ?? '', ['a_ventiler', 'credit', 'debit'], true) ? $_GET['filtre'] : '';
        $q = trim((string) ($_GET['q'] ?? ''));
        $cle = (string) ($_GET['p'] ?? (isset($_GET['toutes']) ? 'toutes' : ''));
        $periodes = $this->b->periodes();
        $note = null;
        if ($cle === 'toutes') {
            $periode = null;
        } else {
            $periode = $cle !== '' ? $this->b->periode($cle) : null;
            if (!$periode) {
                // Par défaut : la saison choisie en haut de page ; si le compte n'y a aucune opération, la dernière saison qui en a.
                $periode = $this->b->periode('s' . $this->app->saisonId());
                if ($periode && $numero !== '' && !$this->b->nbOperations($numero, $periode)) {
                    foreach ($periodes as $pp) {
                        if ($pp['cle'][0] === 's' && $this->b->nbOperations($numero, $pp)) {
                            $note = 'Aucune opération sur ce compte en ' . mb_strtolower($periode['libelle']) . ' : affichage de la ' . mb_strtolower($pp['libelle']) . '.';
                            $periode = $pp;
                            break;
                        }
                    }
                }
            }
        }
        // Retenu pour revenir à la même liste après une ventilation (filtre, période, recherche).
        $_SESSION['banque_liste'] = ['filtre' => $filtre, 'p' => $cle, 'q' => $q];
        return $this->app->render('banque/index', [
            'comptes' => $comptes, 'numero' => $numero, 'filtre' => $filtre, 'q' => $q, 'periodes' => $periodes, 'periode' => $periode, 'note' => $note,
            'lignes' => $lignes = ($numero !== '' ? $this->b->lignes($numero, $periode, $filtre, $q) : []),
            'justifs' => (new \Ascs\Ged\Rapprochement($this->app->pdo))->compter(array_map(static fn ($l) => (int) $l['id'], $lignes)),
        ], 'Compte bancaire', 'financier');
    }

    /** Adresse de la dernière liste affichée (filtre, période, recherche), pour ce compte. @return array<string,string> */
    public static function liste(string $numero): array
    {
        $v = (array) ($_SESSION['banque_liste'] ?? []);
        return ['compte' => Banque::actuel($numero)] + array_filter(['filtre' => (string) ($v['filtre'] ?? ''), 'p' => (string) ($v['p'] ?? ''), 'q' => (string) ($v['q'] ?? '')], static fn ($x) => $x !== '');
    }

    /**
     * Dossier de ventilation : pour chaque opération à ventiler, tout ce qui sert à décider sur une seule page
     * (ventilation proposée, opérations semblables, documents probables avec le début de leur texte).
     */
    public function dossier(array $p): string
    {
        @set_time_limit(120);
        $comptes = $this->b->comptes();
        $numero = Banque::actuel((string) ($_GET['compte'] ?? ($comptes[0]['numero'] ?? '')));
        $cle = (string) ($_GET['p'] ?? 'toutes');
        $periode = $this->b->periode($cle);
        $q = trim((string) ($_GET['q'] ?? ''));
        $toutes = $numero !== '' ? $this->b->lignes($numero, $periode, 'a_ventiler', $q) : [];
        $liste = array_values(array_filter($toutes, static fn ($l) => !Banque::estRemise($l)));
        $parPage = 10;
        $page = max(1, min((int) ($_GET['page'] ?? 1), (int) ceil(count($liste) / $parPage) ?: 1));
        $_SESSION['banque_dossier'] = array_filter(['compte' => $numero, 'p' => $cle, 'q' => $q, 'page' => $page > 1 ? (string) $page : ''], static fn ($x) => $x !== '');

        $r = new \Ascs\Ged\Rapprochement($this->app->pdo);
        $textes = new \Ascs\Ged\Texte($this->app->pdo);
        $regles = new \Ascs\Domain\RegleBanque($this->app->pdo);
        $fin = microtime(true) + 20; // les textes jamais lus sont demandés à SharePoint pendant 20 s au plus
        $fiches = [];
        foreach (array_slice($liste, ($page - 1) * $parPage, $parPage) as $l) {
            $liens = $r->liens((int) $l['id']);
            $docs = [];
            foreach ($r->propositions($l, 3) as $x) {
                $docs[] = $x + ['texte' => $textes->lire($x['doc'], microtime(true) < $fin)];
            }
            $fiches[] = ['ligne' => $l, 'liens' => $liens, 'docs' => $docs, 'proposition' => $this->b->proposition((string) $l['libelle'], (float) $l['valeur']),
                'boutons' => array_values(array_filter($regles->boutons((string) $l['libelle']), static fn ($b) => $b['suggeree'])), 'precedentes' => $this->b->precedentes($l),
                'mots' => array_slice(\Ascs\Domain\RegleBanque::motsDistinctifs((string) $l['libelle']), 0, 1)];
        }
        return $this->app->render('banque/dossier', ['comptes' => $comptes, 'numero' => $numero, 'periodes' => $this->b->periodes(), 'cle' => $periode ? $cle : 'toutes', 'q' => $q,
            'total' => count($liste), 'remises' => count($toutes) - count($liste), 'page' => $page, 'parPage' => $parPage, 'fiches' => $fiches,
            'etat' => \Ascs\Ged\Index::configure() ? (new \Ascs\Ged\Index($this->app->pdo))->etat() : null] + $this->options(), 'Dossier de ventilation', 'financier');
    }

    /** Opération suivante à ventiler dans la dernière liste affichée (hors remises de chèques), sinon la première qui reste. */
    private function suivante(array $l): ?int
    {
        $v = self::liste((string) $l['numero_compte']);
        $reste = array_values(array_filter($this->b->lignes((string) $l['numero_compte'], $this->b->periode((string) ($v['p'] ?? '')), 'a_ventiler', (string) ($v['q'] ?? '')),
            static fn ($x) => !Banque::estRemise($x) && (int) $x['id'] !== (int) $l['id']));
        $rang = static fn ($x) => substr((string) $x['date_operation'], 0, 10) . sprintf('%012d', (int) $x['id']);
        foreach ($reste as $x) {
            if ($rang($x) < $rang($l)) {
                return (int) $x['id'];
            }
        }
        return $reste ? (int) $reste[0]['id'] : null;
    }

    public function nommer(array $p): void
    {
        $this->b->nommer((string) ($_POST['numero'] ?? ''), (string) ($_POST['nom'] ?? ''));
        $this->app->redirect('/banque', ['compte' => (string) ($_POST['numero'] ?? '')]);
    }

    public function ligne(array $p): string
    {
        $l = $this->b->ligne((int) $p['id']);
        if (!$l) {
            $this->app->flash('erreur', 'Ligne introuvable.');
            $this->app->redirect('/banque');
        }
        $regles = new \Ascs\Domain\RegleBanque($this->app->pdo);
        $saisie = null;
        $bouton = null;
        // Bouton de ventilation rapide : la ventilation de la règle remplit le formulaire, à vérifier puis enregistrer.
        if (isset($_GET['regle']) && ($r = $regles->trouverParId((int) $_GET['regle'])) && $r['lignes'] && !$l['virement_interne']) {
            $v = \Ascs\Domain\RegleBanque::ventilation($r);
            $saisie = [];
            foreach (Banque::repartir($v, (float) $l['valeur']) as $k => $m) {
                $pl = $v['lignes'][$k];
                $saisie[] = ['section_principale_id' => $pl['section_principale_id'], 'type_compte_id' => $pl['type_compte_id'],
                    'montant' => number_format(abs($m), 2, ',', ''), 'observation' => count($v['lignes']) > 1 ? $pl['libelle'] : $pl['observation']];
            }
            $bouton = (string) $r['libelle'];
            if (trim((string) $l['observation']) === '') {
                $l['observation'] = $bouton;
            }
        }
        return $this->app->render('banque/ligne', ['l' => $l, 'proposition' => $l['details'] || $saisie ? null : $this->b->proposition((string) $l['libelle'], (float) $l['valeur']),
            'err' => null, 'saisie' => $saisie, 'bouton' => $bouton, 'boutons' => $l['virement_interne'] ? [] : $regles->boutons((string) $l['libelle']),
            'justif' => GedController::bloc($this->app, $l)] + $this->options(), 'Ligne bancaire', 'financier');
    }

    public function ventiler(array $p): ?string
    {
        $id = (int) $p['id'];
        $lignes = array_values(array_filter((array) ($_POST['v'] ?? []), 'is_array'));
        $err = $this->b->ventiler($id, $lignes, !empty($_POST['virement_interne']), (string) ($_POST['observation'] ?? ''));
        if ($err) {
            $l = $this->b->ligne($id);
            return $this->app->render('banque/ligne', ['l' => $l, 'proposition' => null, 'err' => $err, 'saisie' => $lignes, 'justif' => GedController::bloc($this->app, $l)]
                + $this->options(), 'Ligne bancaire', 'financier', 422);
        }
        $relies = 0;
        if (!\Ascs\Web\ModeTest::actif($this->app->pdo)) {
            $r = new \Ascs\Ged\Rapprochement($this->app->pdo);
            foreach (array_slice(array_filter((array) ($_POST['docs'] ?? []), 'is_string'), 0, 10) as $item) {
                $relies += (int) $r->relier($id, $item, (string) ($this->app->user['email'] ?? ''));
            }
        }
        $this->app->flash('ok', 'Ventilation enregistrée.' . ($relies ? ' ' . $relies . ' justificatif(s) relié(s).' : '') . ($this->app->transition() ? ' Mode essai : le prochain import WinDev remettra la ventilation de WinDev.' : ''));
        $l = $this->b->ligne($id);
        if (!empty($_POST['suite']) && ($n = $this->suivante($l))) {
            $this->app->redirect('/banque/ligne/' . $n);
        }
        if (($_POST['retour'] ?? '') === 'dossier') {
            $this->app->redirect('/banque/dossier', (array) ($_SESSION['banque_dossier'] ?? []));
        }
        $this->app->redirect('/banque', self::liste((string) $l['numero_compte']));
        return null;
    }

    /* Import des relevés */

    public function import(array $p): string
    {
        return $this->app->render('banque/import', ['releves' => new \Ascs\Domain\RelevesBanque($this->app->pdo), 'comptes' => $this->b->comptes(), 'apercu' => null, 'numero' => '', 'format' => '', 'erreurs' => [], 'alertes' => []], 'Import d\'un relevé', 'financier');
    }

    public function lire(array $p): string
    {
        $numero = preg_replace('/\D/', '', (string) ($_POST['numero'] ?? '')) ?: preg_replace('/\D/', '', (string) ($_POST['numero_autre'] ?? ''));
        $f = $_FILES['releve'] ?? null;
        $nomFichier = (string) ($f['name'] ?? '');
        if ($numero === '' && ($duFichier = Banque::numeroDuFichier($nomFichier)) !== null) {
            $numero = $duFichier; // « Autre compte » sans numéro : celui du nom du fichier
        }
        if ($numero === '' || !$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name']) || (int) $f['size'] > 5 * 1024 * 1024) {
            $this->app->flash('erreur', 'Choisissez le compte et le fichier du relevé (CSV ou OFX, 5 Mo au plus).');
            $this->app->redirect('/banque/import');
        }
        $lu = Banque::lire((string) file_get_contents((string) $f['tmp_name']));
        $apercu = $this->b->preparer($numero, $lu['lignes']);
        $alertes = $this->b->alertesCompte($numero, $apercu, $nomFichier);
        if (!$alertes && !array_filter($apercu, static fn ($l) => !$l['deja'])) {
            (new \Ascs\Domain\RelevesBanque($this->app->pdo))->releveLu($numero, $apercu); // rien de nouveau : compte à jour
        }
        $_SESSION['import_banque'] = ['numero' => $numero, 'lignes' => $lu['lignes'], 'quand' => time(), 'alertes' => $alertes];
        return $this->app->render('banque/import', ['releves' => new \Ascs\Domain\RelevesBanque($this->app->pdo), 'comptes' => $this->b->comptes(), 'apercu' => $apercu, 'numero' => $numero, 'format' => $lu['format'], 'erreurs' => $lu['erreurs'],
            'alertes' => $alertes] + $this->options(),
            'Import d\'un relevé', 'financier');
    }

    public function confirmer(array $p): void
    {
        $i = $_SESSION['import_banque'] ?? null;
        if ($i && !empty($i['alertes']) && empty($_POST['forcer'])) {
            $this->app->flash('erreur', 'Le relevé ne semble pas être celui du compte ' . $i['numero'] . ' : cochez la confirmation pour l\'importer quand même, ou choisissez de nouveau le compte et le fichier.');
            $this->app->redirect('/banque/import');
        }
        unset($_SESSION['import_banque']);
        if (!$i || time() - (int) $i['quand'] > 3600) {
            $this->app->flash('erreur', 'Import expiré : choisissez de nouveau le fichier.');
            $this->app->redirect('/banque/import');
        }
        $r = $this->b->importer((string) $i['numero'], (array) $i['lignes']);
        (new \Ascs\Domain\RelevesBanque($this->app->pdo))->releveLu((string) $i['numero'], (array) $i['lignes']);
        $this->app->flash('ok', sprintf('%d ligne(s) ajoutée(s), dont %d ventilée(s) automatiquement et %d remise(s) de chèques rapprochée(s) ; %d déjà présente(s).',
            $r['ajoutees'], $r['auto'], $r['remises'], $r['deja']) . ($this->app->transition() ? ' Mode essai : ces lignes disparaîtront au prochain import WinDev.' : '') . ($r['sans_saison'] ? sprintf(' %d ligne(s) hors saison ignorée(s) : créez la saison.', $r['sans_saison']) : ''));
        $this->app->redirect('/banque', ['compte' => $i['numero'], 'filtre' => 'a_ventiler']);
    }

    /** « Rien de nouveau » sur l'accueil : le compte est à jour aujourd'hui. */
    public function releveAJour(array $p): void
    {
        $ok = (new \Ascs\Domain\RelevesBanque($this->app->pdo))->marquer((string) ($_POST['numero'] ?? ''));
        $this->app->flash($ok ? 'ok' : 'erreur', $ok ? 'Compte noté à jour aujourd\'hui.' : 'Compte inconnu.');
        $this->app->redirect('/');
    }

    public function delaiReleves(array $p): void
    {
        $j = (int) ($_POST['delai'] ?? 0);
        if ($j < 10 || $j > 730) {
            $this->app->flash('erreur', 'Délai : entre 10 et 730 jours.');
        } else {
            (new \Ascs\Domain\RelevesBanque($this->app->pdo))->reglerDelai($j);
            $this->app->flash('ok', 'Délai enregistré : ' . $j . ' jours.');
        }
        $this->app->redirect('/banque/import');
    }

    public function controle(array $p): string
    {
        return $this->app->render('banque/controle', $this->b->controles($this->app->saisonId()), 'Contrôle des comptes', 'financier');
    }

    /**
     * Export pour le comptable. Sans période choisie : la page de choix. Sinon un classeur Excel
     * (Synthèse, Journal de banque, Ventilation, Par catégorie, Par section, À justifier), ou le CSV de ventilation.
     */
    public function export(array $p): string
    {
        $periodes = $this->b->periodes();
        $comptes = $this->b->comptes();
        if (!isset($_GET['periode'])) {
            $defaut = 's' . $this->app->saisonId();
            // Saison précédente proposée d'abord quand la saison en cours vient de commencer : c'est elle que le comptable clôture.
            $cour = $this->b->periode($defaut);
            if ($cour && $cour['du'] > date('Y-m-d', strtotime('-4 months'))) {
                foreach ($periodes as $i => $pp) {
                    if ($pp['cle'] === $defaut && isset($periodes[$i + 1]) && $periodes[$i + 1]['cle'][0] === 's') {
                        $defaut = $periodes[$i + 1]['cle'];
                        break;
                    }
                }
            }
            return $this->app->render('banque/export', ['periodes' => $periodes, 'comptes' => $comptes, 'defaut' => $defaut, 'xlsx' => \Ascs\Documents\Xlsx::disponible(), 'apercu' => null],
                'Export pour le comptable', 'financier');
        }
        $per = $this->b->periode((string) $_GET['periode'], (string) ($_GET['du'] ?? ''), (string) ($_GET['au'] ?? ''));
        if (!$per) {
            $this->app->flash('erreur', 'Période invalide : choisissez une saison, une année, ou deux dates (jj/mm/aaaa).');
            $this->app->redirect('/banque/export');
        }
        $numeros = array_values(array_filter(array_map('strval', (array) ($_GET['comptes'] ?? [])), static fn ($n) => preg_match('/^\d+$/', $n)));
        if (($_GET['format'] ?? '') === 'sections' && \Ascs\Documents\Xlsx::disponible()) {
            [$rs, $saison, $prec, $saisonPrec] = $this->resultatSections($per, true);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="resultat-sections-ascs-' . $saison . '.xlsx"');
            return \Ascs\Documents\ClasseurSections::construire($rs, $saison, $per, $prec, $saisonPrec)->contenu();
        }
        $d = $this->b->comptable($per, $numeros);
        if (($_GET['format'] ?? '') === 'apercu') {
            return $this->app->render('banque/export', ['periodes' => $periodes, 'comptes' => $comptes, 'defaut' => $per['cle'], 'xlsx' => \Ascs\Documents\Xlsx::disponible(), 'apercu' => $d,
                'sections' => $this->resultatSections($per, false), 'choisis' => $numeros, 'du' => $_GET['du'] ?? '', 'au' => $_GET['au'] ?? ''], 'Export pour le comptable', 'financier');
        }
        $nom = 'comptes-ascs-' . $per['du'] . '-au-' . $per['au'];
        if (($_GET['format'] ?? '') === 'csv' || !\Ascs\Documents\Xlsx::disponible()) {
            $out = fopen('php://temp', 'r+');
            fwrite($out, "\xEF\xBB\xBF");
            $nb = static fn ($v) => $v === null ? '' : number_format((float) $v, 2, ',', '');
            fputcsv($out, ['Compte', 'Date', 'Libellé', 'Section principale', 'Catégorie', 'Recette', 'Dépense', 'Observation'], ';', '"', '');
            foreach ($d['ventilation'] as $r) {
                fputcsv($out, csv_sur([$r['compte'], date('d/m/Y', strtotime($r['date'])), $r['libelle'], $r['section'], $r['categorie'],
                    $r['valeur'] > 0 ? $nb($r['valeur']) : '', $r['valeur'] < 0 ? $nb(-$r['valeur']) : '', $r['observation']]), ';', '"', '');
            }
            rewind($out);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $nom . '.csv"');
            return (string) stream_get_contents($out);
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nom . '.xlsx"');
        return self::classeur($d)->contenu();
    }

    /**
     * Résultat par section de la saison de la période (et de la saison précédente pour comparer).
     * @return array{0:array,1:string,2:?array,3:string}
     */
    private function resultatSections(array $per, bool $avecPrecedente): array
    {
        $rs = new \Ascs\Domain\ResultatSections($this->app->pdo);
        $sid = preg_match('/^s(\d+)$/', $per['cle'], $m) ? (int) $m[1] : ($this->b->saisonDe($per['du']) ?? $this->app->saisonId());
        $st = $this->app->pdo->prepare('SELECT id, titre FROM saison WHERE date_debut < (SELECT date_debut FROM saison WHERE id = ?) ORDER BY date_debut DESC LIMIT 1');
        $st->execute([$sid]);
        $p = $st->fetch();
        $titre = $this->app->pdo->prepare('SELECT titre FROM saison WHERE id = ?');
        $titre->execute([$sid]);
        $prec = null;
        if ($avecPrecedente && $p && ($pp = $this->b->periode('s' . $p['id']))) {
            $prec = $rs->calculer((int) $p['id'], $pp);
        }
        return [$rs->calculer($sid, $per), (string) $titre->fetchColumn(), $prec, $p ? (string) $p['titre'] : ''];
    }

    /** Frais ASCS retenus par inscription (adhésion, frais de dossier Rillieux / extérieurs) pour une saison. */
    public function fraisAscs(array $p): void
    {
        $sid = (int) ($_POST['saison_id'] ?? 0);
        $n = static fn (string $k) => (float) str_replace([',', ' ', '€'], ['.', '', ''], (string) ($_POST[$k] ?? ''));
        $v = [$n('adhesion'), $n('rillieux'), $n('exterieur')];
        if ($sid <= 0 || min($v) < 0 || max($v) > 500) {
            $this->app->flash('erreur', 'Montants invalides : indiquez des montants entre 0 et 500 €.');
        } else {
            (new \Ascs\Domain\ResultatSections($this->app->pdo))->reglerFrais($sid, ...$v);
            $this->app->flash('ok', 'Frais ASCS enregistrés pour cette saison.');
        }
        $this->app->redirect('/banque/export?' . http_build_query(['periode' => (string) ($_POST['periode'] ?? 's' . $sid), 'format' => 'apercu']) . '#sections');
    }

    private static function classeur(array $d): \Ascs\Documents\Xlsx
    {
        $x = new \Ascs\Documents\Xlsx();
        $eu = static fn ($v) => $v === null ? null : ['v' => (float) $v, 't' => 'euro'];
        $eg = static fn ($v) => $v === null ? null : ['v' => (float) $v, 't' => 'euro_gras'];
        $g = static fn ($v) => ['v' => $v, 't' => 'gras'];
        $dt = static fn ($v) => $v ? ['v' => $v, 't' => 'date'] : null;
        $per = $d['periode'];

        $l = [[$g('ASCS — comptes bancaires'), $g($per['libelle'])], ['Période', $dt($per['du']), $dt($per['au'])], ['Édité le', $dt(date('Y-m-d'))], [],
            [$g('Compte'), $g('Numéro'), $g('Solde d\'ouverture'), $g('Recettes'), $g('Dépenses'), $g('Solde de clôture'), $g('Dernier solde relevé'), $g('Écart'), $g('Opérations')]];
        $t = ['ouverture' => 0.0, 'recettes' => 0.0, 'depenses' => 0.0, 'cloture' => 0.0];
        foreach ($d['comptes'] as $c) {
            $l[] = [$c['nom'], $c['numero'], $eu($c['ouverture']), $eu($c['recettes']), $eu($c['depenses']), $eu($c['cloture']), $eu($c['solde_banque']), $eu($c['ecart']), $c['nb']];
            foreach ($t as $k => $_) {
                $t[$k] += (float) $c[$k];
            }
        }
        $l[] = [$g('Total'), '', $eg($t['ouverture']), $eg($t['recettes']), $eg($t['depenses']), $eg($t['cloture'])];
        $l[] = [];
        $l[] = ['Les recettes et dépenses incluent les virements entre comptes de l\'association (' . number_format($d['internes'], 2, ',', ' ') . ' € au net) ; ils sont exclus des totaux par catégorie.'];
        $l[] = [$g('Résultat par catégorie (hors virements internes)')];
        $l[] = [$g('Catégorie'), $g('Recettes'), $g('Dépenses'), $g('Solde')];
        $tr = $td = 0.0;
        foreach ($d['categories'] as $k => $v) {
            $l[] = [$k, $eu($v['recettes']), $eu($v['depenses']), $eu($v['recettes'] - $v['depenses'])];
            $tr += $v['recettes'];
            $td += $v['depenses'];
        }
        $l[] = [$g('Résultat'), $eg($tr), $eg($td), $eg($tr - $td)];
        if ($d['a_justifier']) {
            $l[] = [];
            $l[] = [count($d['a_justifier']) . ' opération(s) non ventilée(s) : voir la feuille « À justifier ».'];
        }
        $x->feuille('Synthèse', $l, [34, 14, 16, 16, 16, 16, 18, 12, 11], false);

        $l = [['Compte', 'Date', 'Date valeur', 'Libellé', 'Débit', 'Crédit', 'Solde', 'Ventilation', 'Observation', 'Reste à ventiler']];
        foreach ($d['journal'] as $r) {
            $l[] = [$r['compte'], $dt($r['date']), $dt($r['date_valeur']), $r['libelle'], $eu($r['debit']), $eu($r['credit']), $eu($r['solde']), $r['ventilation'], $r['observation'], $eu($r['reste'])];
        }
        $x->feuille('Journal de banque', $l, [11, 11, 11, 50, 13, 13, 14, 40, 40, 14]);

        $l = [['Compte', 'Date', 'Libellé', 'Section principale', 'Catégorie', 'Recette', 'Dépense', 'Montant', 'Observation']];
        foreach ($d['ventilation'] as $r) {
            $l[] = [$r['compte'], $dt($r['date']), $r['libelle'], $r['section'], $r['categorie'], $eu($r['valeur'] > 0 ? $r['valeur'] : null), $eu($r['valeur'] < 0 ? -$r['valeur'] : null), $eu($r['valeur']), $r['observation']];
        }
        $x->feuille('Ventilation', $l, [11, 11, 50, 22, 20, 13, 13, 13, 40]);

        foreach (['categories' => ['Par catégorie', 'Catégorie'], 'sections' => ['Par section', 'Section principale']] as $k => [$titre, $col]) {
            $l = [[$col, 'Recettes', 'Dépenses', 'Solde']];
            foreach ($d[$k] as $n => $v) {
                $l[] = [$n, $eu($v['recettes']), $eu($v['depenses']), $eu($v['recettes'] - $v['depenses'])];
            }
            $x->feuille($titre, $l, [28, 15, 15, 15]);
        }

        $l = [['Compte', 'Date', 'Libellé', 'Montant', 'Reste à ventiler']];
        foreach ($d['a_justifier'] as $r) {
            $l[] = [$r['compte'], $dt($r['date']), $r['libelle'], $eu($r['valeur']), $eu($r['reste'])];
        }
        $x->feuille('À justifier', $l, [11, 11, 60, 14, 16]);
        return $x;
    }
}
