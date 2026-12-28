<?php
declare(strict_types=1);

namespace Ascs\Web\Controllers;

use Ascs\Domain\Banque;
use Ascs\Ged\Classement;
use Ascs\Ged\Index;
use Ascs\Ged\Rapprochement;
use Ascs\Web\App;

/** Justificatifs (mini-GED) : recherche dans les documents SharePoint indexés et lettrage avec les opérations bancaires. */
final class GedController
{
    private Rapprochement $r;

    public function __construct(private readonly App $app)
    {
        $this->r = new Rapprochement($app->pdo);
    }

    private static function montant(string $s): ?float
    {
        $s = trim(str_replace(['€', ' ', "\u{00A0}"], '', $s));
        if ($s === '') {
            return null;
        }
        $s = str_contains($s, ',') ? str_replace(['.', ','], ['', '.'], $s) : $s;
        return is_numeric($s) ? abs(round((float) $s, 2)) : null;
    }

    private static function date(string $s): ?string
    {
        $s = trim($s);
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $s, $m) || preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $s, $m)) {
            [$a, $mo, $j] = strlen($m[1]) === 4 ? [(int) $m[1], (int) $m[2], (int) $m[3]] : [(int) $m[3], (int) $m[2], (int) $m[1]];
            return checkdate($mo, $j, $a) ? sprintf('%04d-%02d-%02d', $a, $mo, $j) : null;
        }
        return null;
    }

    public function index(array $p): string
    {
        $i = new Index($this->app->pdo);
        $q = trim((string) ($_GET['q'] ?? ''));
        $mt = (string) ($_GET['montant'] ?? '');
        $du = (string) ($_GET['du'] ?? '');
        $au = (string) ($_GET['au'] ?? '');
        $cherche = $q !== '' || trim($mt) !== '' || $du !== '' || $au !== '';
        $resultats = $cherche ? $this->r->rechercher($q, self::montant($mt), self::date($du), self::date($au)) : [];
        $operations = [];
        foreach ($resultats as $d) {
            if ((int) $d['nb_liens']) {
                $operations[(string) $d['item_id']] = $this->r->operationsDe((string) $d['item_id']);
            }
        }
        return $this->app->render('ged/index', [
            'configure' => Index::configure(), 'etat' => $i->etat(), 'ocr' => $i->etatOcr(), 'derniere' => $i->derniere(), 'dossiers' => \Ascs\Config::load()['ged_dossiers'],
            'q' => $q, 'montant' => $mt, 'du' => $du, 'au' => $au, 'cherche' => $cherche, 'resultats' => $resultats, 'operations' => $operations,
        ], 'Justificatifs', 'financier');
    }

    public function synchroniser(array $p): void
    {
        if (!Index::configure()) {
            $this->app->flash('erreur', 'Justificatifs non configurés : voir le README, partie « Justificatifs ».');
            $this->app->redirect('/justificatifs');
        }
        @set_time_limit(180);
        $r = (new Index($this->app->pdo))->executer(60, 5);
        $this->app->flash($r['ok'] ? 'ok' : 'erreur', 'Justificatifs : ' . $r['resume'] . '.');
        $this->app->redirect('/justificatifs');
    }

    /** Opérations sans justificatif d'un compte sur une période, avec la meilleure proposition. */
    public function sans(array $p): string
    {
        $b = new Banque($this->app->pdo);
        $comptes = $b->comptes();
        $numero = Banque::actuel((string) ($_GET['compte'] ?? ($comptes[0]['numero'] ?? '')));
        $periodes = $b->periodes();
        $cle = (string) ($_GET['p'] ?? ('s' . $this->app->saisonId()));
        $periode = $b->periode($cle) ?? ($periodes[0] ?? null);
        $sens = in_array($_GET['sens'] ?? '', ['debit', 'credit'], true) ? (string) $_GET['sens'] : '';
        $liste = $numero !== '' ? $this->r->sansJustificatif($numero, $periode) : [];
        $total = $numero !== '' && $periode ? count(array_filter($b->lignes($numero, $periode), static fn ($l) => !(int) $l['virement_interne'])) : 0;
        if ($sens !== '') {
            $liste = array_values(array_filter($liste, static fn ($x) => $sens === 'debit' ? (float) $x['ligne']['valeur'] < 0 : (float) $x['ligne']['valeur'] > 0));
        }
        return $this->app->render('ged/sans', [
            'comptes' => $comptes, 'numero' => $numero, 'periodes' => $periodes, 'periode' => $periode, 'sens' => $sens,
            'liste' => $liste, 'total' => $total, 'configure' => Index::configure(),
        ], 'Opérations sans justificatif', 'financier');
    }

    public function relierSurs(array $p): void
    {
        $b = new Banque($this->app->pdo);
        $numero = (string) ($_POST['compte'] ?? '');
        $periode = $b->periode((string) ($_POST['p'] ?? ''));
        $n = $numero !== '' && $periode ? $this->r->relierSurs($numero, $periode, (string) ($this->app->user['email'] ?? '')) : 0;
        $this->app->flash('ok', $n ? $n . ' justificatif(s) relié(s).' : 'Aucune proposition sûre à relier.');
        $this->app->redirect('/justificatifs/sans', ['compte' => $numero, 'p' => $_POST['p'] ?? null, 'sens' => $_POST['sens'] ?? null]);
    }

    public function relier(array $p): void
    {
        $id = (int) $p['id'];
        $ok = $this->r->relier($id, (string) ($_POST['item'] ?? ''), (string) ($this->app->user['email'] ?? ''));
        $this->app->flash($ok ? 'ok' : 'erreur', $ok ? 'Justificatif relié.' : 'Opération ou document introuvable.');
        $this->retour($id);
    }

    public function retirer(array $p): void
    {
        $id = (int) $p['id'];
        $this->r->retirer($id, (string) ($_POST['item'] ?? ''));
        $this->app->flash('ok', 'Lien retiré (le document reste dans SharePoint).');
        $this->retour($id);
    }

    private function retour(int $id): never
    {
        if (($_POST['retour'] ?? '') === 'sans') {
            $this->app->redirect('/justificatifs/sans', ['compte' => $_POST['compte'] ?? null, 'p' => $_POST['p'] ?? null, 'sens' => $_POST['sens'] ?? null]);
        }
        $this->app->redirect('/banque/ligne/' . $id . '#justificatifs');
    }

    /** Renommage et classement assistés : dossier à classer, noms hors règle, dates à vérifier. */
    public function classement(array $p): string
    {
        $c = new Classement($this->app->pdo);
        $vue = in_array($_GET['vue'] ?? '', ['a_classer', 'hors_regle', 'dates'], true) ? (string) $_GET['vue'] : 'a_classer';
        $saisonDefaut = Classement::saison(date('Y-m-d'));
        $saison = preg_match('/^\d{4}-\d{4}$/', (string) ($_GET['saison'] ?? '')) ? (string) $_GET['saison'] : $saisonDefaut;
        $saisons = [];
        for ($a = (int) substr($saisonDefaut, 0, 4); $a >= 2023; $a--) {
            $saisons[] = $a . '-' . ($a + 1);
        }
        return $this->app->render('ged/classement', [
            'configure' => Index::configure(), 'vue' => $vue, 'saison' => $saison, 'saisons' => $saisons,
            'liste' => Index::configure() ? $c->propositions($vue, $saison) : [], 'journal' => $c->journal(),
            'aClasser' => $c->dossierAClasser(),
        ], 'Classement des justificatifs', 'financier');
    }

    public function classer(array $p): void
    {
        @set_time_limit(300);
        $c = new Classement($this->app->pdo);
        $par = (string) ($this->app->user['email'] ?? '');
        $ok = 0;
        $erreurs = [];
        foreach ((array) ($_POST['f'] ?? []) as $id => $f) {
            if (!is_array($f) || empty($f['ok'])) {
                continue;
            }
            try {
                $c->appliquer((string) $id, trim((string) ($f['nom'] ?? '')), trim((string) ($f['dossier'] ?? '')), $par);
                $ok++;
            } catch (\RuntimeException $e) {
                $erreurs[] = trim((string) ($f['nom'] ?? $id)) . ' : ' . $e->getMessage();
                if (str_contains($e->getMessage(), 'code 403')) {
                    break; // droit d'écriture absent : inutile d'essayer les suivants
                }
            }
        }
        if ($ok) {
            $this->app->flash('ok', $ok . ' fichier(s) renommé(s) ou rangé(s) dans SharePoint.');
        }
        if ($erreurs) {
            $this->app->flash('erreur', implode(' | ', array_slice($erreurs, 0, 5)) . (count($erreurs) > 5 ? ' …' : ''));
        }
        if (!$ok && !$erreurs) {
            $this->app->flash('info', 'Aucun fichier coché.');
        }
        $this->app->redirect('/justificatifs/classement', ['vue' => $_POST['vue'] ?? null, 'saison' => $_POST['saison'] ?? null]);
    }

    public function annulerClassement(array $p): void
    {
        try {
            (new Classement($this->app->pdo))->annuler((int) $p['id'], (string) ($this->app->user['email'] ?? ''));
            $this->app->flash('ok', 'Fichier remis à son ancien nom et dans son ancien dossier.');
        } catch (\RuntimeException $e) {
            $this->app->flash('erreur', $e->getMessage());
        }
        $this->app->redirect('/justificatifs/classement', ['vue' => $_POST['vue'] ?? null, 'saison' => $_POST['saison'] ?? null]);
    }

    private function document(array $p): array
    {
        $doc = (new \Ascs\Ged\Texte($this->app->pdo))->document((string) $p['item']);
        if (!$doc) {
            $this->app->flash('erreur', 'Document introuvable (retiré de SharePoint ou hors des dossiers suivis).');
            $this->app->redirect('/justificatifs');
        }
        return $doc;
    }

    /** Texte d'un justificatif, pour le lire sans ouvrir SharePoint. */
    public function texte(array $p): string
    {
        $doc = $this->document($p);
        return $this->app->render('ged/texte', ['doc' => $doc, 'texte' => (new \Ascs\Ged\Texte($this->app->pdo))->lire($doc, true),
            'operations' => $this->r->operationsDe((string) $doc['item_id']), 'ocr' => (new Index($this->app->pdo))->etatOcr()], 'Texte du document', 'financier');
    }

    /** Le fichier lui-même (PDF ou image), lu dans SharePoint par l'application. */
    public function fichier(array $p): ?string
    {
        $doc = $this->document($p);
        $type = \Ascs\Ged\Texte::TYPES[\Ascs\Ged\Texte::extension($doc)] ?? null;
        try {
            $contenu = $type ? (new \Ascs\Ged\Texte($this->app->pdo))->contenu($doc, 20_000_000) : null;
        } catch (\RuntimeException) {
            $contenu = null;
        }
        if ($contenu === null) {
            $this->app->flash('erreur', 'Fichier non affichable ici : ouvrez-le dans SharePoint.');
            $this->app->redirect('/justificatifs/' . $doc['item_id'] . '/texte');
        }
        header('Content-Type: ' . $type);
        header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode((string) $doc['nom']));
        return $contenu;
    }

    public function ocr(array $p): void
    {
        $doc = $this->document($p);
        @set_time_limit(180);
        try {
            (new Index($this->app->pdo))->ocrUn($doc);
            $this->app->flash('ok', 'Document lu par OCR.');
        } catch (\RuntimeException $e) {
            $this->app->flash('erreur', $e->getMessage());
        }
        $this->app->redirect('/justificatifs/' . $doc['item_id'] . '/texte');
    }

    /** Bloc « Justificatifs » de la page d'une opération : liens, propositions, recherche. @return array<string,mixed> */
    public static function bloc(App $app, array $l): array
    {
        $r = new Rapprochement($app->pdo);
        $jq = trim((string) ($_GET['jq'] ?? ''));
        $jm = (string) ($_GET['jm'] ?? '');
        $liens = $r->liens((int) $l['id']);
        $relies = array_flip(array_map(static fn ($x) => (string) $x['item_id'], $liens));
        return [
            'configure' => Index::configure(),
            'liens' => $liens,
            'propositions' => array_values(array_filter($r->propositions($l), static fn ($x) => !isset($relies[(string) $x['doc']['item_id']]))),
            'jq' => $jq, 'jm' => $jm,
            'trouves' => $jq !== '' || trim($jm) !== '' ? array_slice($r->rechercher($jq, self::montant($jm)), 0, 30) : null,
        ];
    }
}
