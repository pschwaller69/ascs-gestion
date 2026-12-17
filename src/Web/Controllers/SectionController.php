<?php
declare(strict_types=1);

namespace Ascs\Web\Controllers;

use Ascs\Documents\Reglages;
use Ascs\Domain\Presences;
use Ascs\Mail\Envoi;
use Ascs\Web\App;

/** Inscrits par section, feuille d'émargement, lien de la liste de présence des animateurs. */
final class SectionController
{
    private Presences $pr;

    public function __construct(private readonly App $app)
    {
        $this->pr = new Presences($app->pdo);
    }

    public function index(array $p): string
    {
        return $this->app->render('sections/index', ['sections' => $this->pr->sections($this->app->saisonId()),
            'animateurs' => (new \Ascs\Domain\Animateurs($this->app->pdo))->liste((int) ($this->pr->saisonCourante()['id'] ?? $this->app->saisonId())),
            'controleurs' => (new \Ascs\Domain\Controleurs($this->app->pdo))->liste(),
            'changements' => (new \Ascs\Domain\Changements($this->app->pdo))->liste($this->app->saisonId()),
            'aRelancer' => (new \Ascs\Domain\Participants($this->app->pdo))->compter($this->app->saisonId())], 'Inscriptions par section');
    }

    private function section(array $p): array
    {
        $s = $this->pr->section((int) $p['id']);
        if (!$s) {
            $this->app->flash('erreur', 'Section introuvable.');
            $this->app->redirect('/sections');
        }
        return $s;
    }

    public function fiche(array $p): string
    {
        $s = $this->section($p);
        $sid = $this->app->saisonId();
        return $this->app->render('sections/fiche', [
            's' => $s, 'inscrits' => $this->pr->inscrits((int) $s['id'], $sid), 'creneaux' => $this->pr->creneaux((int) $s['id']),
            'seances' => $this->pr->seances((int) $s['id'], $sid), 'assiduite' => $this->pr->assiduite((int) $s['id'], $sid),
            'grille' => $this->pr->grille((int) $s['id'], $sid),
            'participants' => ($pa = new \Ascs\Domain\Participants($this->app->pdo))->duCours((int) $s['id'], $sid), 'grilleParticipants' => $pa->grille((int) $s['id'], $sid),
            'lien' => App::urlAbsolue('/presence/' . $s['presence_token']),
            'lienAnimateur' => ($m = \Ascs\Domain\Animateurs::mails((string) $s['mail_animateur1'])) ? App::urlAbsolue('/animateur/' . (new \Ascs\Domain\Animateurs($this->app->pdo))->jeton($m[0]), ['s' => $s['id']]) : null,
            'saisonCourante' => $sid === (int) ($this->pr->saisonCourante()['id'] ?? 0),
        ], $s['titre']);
    }

    public function emargement(array $p): string
    {
        $s = $this->section($p);
        $sid = $this->app->saisonId();
        $nb = max(4, min(16, (int) ($_GET['colonnes'] ?? 10)));
        $depuis = \Ascs\Domain\Input::date($_GET, 'depuis') ?? date('Y-m-d');
        $dates = $this->pr->prochainesSeances((int) $s['id'], $depuis, $nb);
        $saison = $this->app->pdo->prepare('SELECT titre FROM saison WHERE id = ?');
        $saison->execute([$sid]);
        return $this->app->renderPublic('sections/emargement', [
            's' => $s, 'inscrits' => $this->pr->inscrits((int) $s['id'], $sid), 'creneaux' => $this->pr->creneaux((int) $s['id']),
            'dates' => $dates, 'colonnes' => $nb, 'grille' => $this->pr->grille((int) $s['id'], $sid), 'depuis' => $depuis, 'saison' => (string) $saison->fetchColumn(),
        ], 'Émargement ' . $s['titre']);
    }

    /** Présences de la saison, toutes sections : séances notées, dernière séance, moyenne de présents. */
    public function presences(array $p): string
    {
        $sid = $this->app->saisonId();
        return $this->app->render('sections/presences', ['sections' => $this->pr->sections($sid), 'resume' => $this->pr->resume($sid)], 'Présences aux cours');
    }

    public function nouveauLien(array $p): void
    {
        $s = $this->section($p);
        $this->pr->nouveauJeton((int) $s['id']);
        $this->app->flash('ok', 'Nouveau lien créé : l\'ancien ne fonctionne plus. Envoyez le nouveau à l\'animateur.');
        $this->app->redirect('/sections/' . $s['id']);
    }

    public function envoyerLien(array $p): void
    {
        $s = $this->section($p);
        $this->app->flash(...$this->envoyer($s));
        $this->app->redirect('/sections/' . $s['id']);
    }

    /** Envoie à chaque animateur son lien personnel (tous ses cours sur une page). */
    public function envoyerTous(array $p): void
    {
        $ok = 0;
        $ko = [];
        // Sections vides ou arrêtées exclues : un animateur qui n'a que des cours sans inscrit ne reçoit rien
        foreach ((new \Ascs\Domain\Animateurs($this->app->pdo))->liste((int) ($this->pr->saisonCourante()['id'] ?? $this->app->saisonId()), true) as $a) {
            [$type, $msg] = $this->envoyerAnimateur($a);
            $type === 'ok' ? $ok++ : $ko[] = $a['mail'] . ' (' . $msg . ')';
        }
        $this->app->flash($ko ? 'erreur' : 'ok', sprintf('%d lien(s) envoyé(s) aux animateurs.', $ok) . ($ko ? ' Échecs : ' . implode(' ; ', $ko) : ''));
        $this->app->redirect('/sections');
    }

    public function envoyerLienAnimateur(array $p): void
    {
        $a = $this->animateurPoste();
        $this->app->flash(...$this->envoyerAnimateur($a));
        $this->app->redirect('/sections#animateurs');
    }

    public function nouveauLienAnimateur(array $p): void
    {
        $a = $this->animateurPoste();
        (new \Ascs\Domain\Animateurs($this->app->pdo))->nouveauJeton($a['mail']);
        $this->app->flash('ok', 'Nouveau lien créé pour ' . $a['mail'] . ' : l\'ancien ne fonctionne plus. Envoyez-lui le nouveau.');
        $this->app->redirect('/sections#animateurs');
    }

    private function animateurPoste(): array
    {
        $mail = mb_strtolower(trim((string) ($_POST['mail'] ?? '')));
        foreach ((new \Ascs\Domain\Animateurs($this->app->pdo))->liste((int) ($this->pr->saisonCourante()['id'] ?? $this->app->saisonId())) as $a) {
            if ($a['mail'] === $mail) {
                return $a;
            }
        }
        $this->app->flash('erreur', 'Animateur introuvable.');
        $this->app->redirect('/sections#animateurs');
    }

    /** @return array{0:string,1:string} */
    private function envoyerAnimateur(array $a): array
    {
        $r = (new Reglages($this->app->pdo))->tous();
        $lien = App::urlAbsolue('/animateur/' . $a['jeton']);
        $cours = implode("\n", array_map(static fn ($s) => '  - ' . $s['titre'], $a['sections']));
        $texte = "Bonjour,\n\nVoici votre lien pour la liste de présence de vos cours :\n" . $cours . "\n\n" . $lien
            . "\n\nIl s'ouvre sur téléphone, sans mot de passe. Un onglet par cours : cochez les présents à chaque séance puis enregistrez."
            . " Vous pouvez aussi appeler ou envoyer un SMS à un adhérent, prévenir tout le cours par SMS (un retard, une annulation) et changer un adhérent de cours."
            . "\nSur la page, le bouton « Installer » met la liste sur l'écran d'accueil du téléphone."
            . "\nCe lien est personnel, merci de ne pas le transmettre.\n\nMerci,\n" . ($r['association'] ?: 'ASCS');
        $e = (new Envoi($this->app->pdo))->envoyer($r['expediteur'], $r['association'] ?: 'ASCS', $a['mail'],
            'Vos listes de présence', $texte, [], null, (string) ($this->app->user['email'] ?? ''));
        return $e ? ['erreur', $e] : ['ok', 'Lien envoyé à ' . $a['mail'] . '.'];
    }

    /** @return array{0:string,1:string} type et message */
    private function envoyer(array $s): array
    {
        $mails = \Ascs\Domain\Animateurs::mails((string) $s['mail_animateur1']);
        if (!$mails) {
            return ['erreur', 'Pas de mail d\'animateur valide pour cette section (Paramétrage > Sections).'];
        }
        $r = (new Reglages($this->app->pdo))->tous();
        $lien = App::urlAbsolue('/presence/' . $s['presence_token']);
        $texte = "Bonjour,\n\nVoici le lien de la liste de présence de la section " . $s['titre'] . " :\n" . $lien
            . "\n\nIl s'ouvre sur téléphone, sans mot de passe : cochez les présents à chaque séance puis enregistrez."
            . "\nSur la page, le bouton « Installer » met la liste sur l'écran d'accueil du téléphone.\nCe lien est personnel, merci de ne pas le transmettre.\n\nMerci,\n" . ($r['association'] ?: 'ASCS');
        $erreurs = [];
        foreach ($mails as $m) {
            $e = (new Envoi($this->app->pdo))->envoyer($r['expediteur'], $r['association'] ?: 'ASCS', $m,
                'Liste de présence – ' . $s['titre'], $texte, [], null, (string) ($this->app->user['email'] ?? ''));
            if ($e) {
                $erreurs[] = $m . ' : ' . $e;
            }
        }
        return $erreurs ? ['erreur', implode(' ; ', $erreurs)] : ['ok', 'Lien envoyé à ' . implode(' et ', $mails) . '.'];
    }

    public function changementVu(array $p): void
    {
        (new \Ascs\Domain\Changements($this->app->pdo))->marquerVu((int) $p['id']);
        $this->app->redirect('/sections#changements');
    }

    public function changementAnnuler(array $p): void
    {
        $err = (new \Ascs\Domain\Changements($this->app->pdo))->annuler((int) $p['id']);
        $this->app->flash($err ? 'erreur' : 'ok', $err ?? 'Changement annulé : l\'adhérent est revenu dans son cours d\'origine.');
        $this->app->redirect('/sections#changements');
    }

    /** Personnes venues aux cours sans être inscrites (ajoutées par les animateurs) : à relancer. */
    public function aRelancer(array $p): string
    {
        $tous = isset($_GET['tous']);
        return $this->app->render('sections/a_relancer', [
            'participants' => (new \Ascs\Domain\Participants($this->app->pdo))->aRelancer($this->app->saisonId(), $tous), 'tous' => $tous,
        ], 'Venus sans inscription');
    }

    public function statutParticipant(array $p): void
    {
        (new \Ascs\Domain\Participants($this->app->pdo))->changerStatut((int) $p['id'], (string) ($_POST['statut'] ?? ''));
        $this->app->redirect('/sections/a-relancer', isset($_POST['tous']) ? ['tous' => 1] : []);
    }

    /* ---------- Cartes de séances ---------- */

    public function cartes(array $p): string
    {
        $c = new \Ascs\Domain\Cartes($this->app->pdo);
        $c->detecter();
        $sections = $this->app->pdo->query('SELECT s.id, s.titre, s.montant, s.section_principale_id, s.essai FROM section s ORDER BY s.titre')->fetchAll();
        $porteurs = $c->porteurs($this->app->saisonId());
        $recharges = [];
        foreach ($porteurs as $po) {
            $recharges[(int) $po['inscription_id']] = $c->recharges((int) $po['inscription_id']);
        }
        return $this->app->render('sections/cartes', [
            'reglages' => $c->reglages(), 'sections' => $sections, 'porteurs' => $porteurs, 'recharges' => $recharges,
            'filtre' => (string) ($_GET['filtre'] ?? ''),
        ], 'Cartes de séances');
    }

    public function cartesReglage(array $p): void
    {
        $c = new \Ascs\Domain\Cartes($this->app->pdo);
        $sid = (int) ($_POST['section_id'] ?? 0);
        if (($_POST['action'] ?? '') === 'retirer') {
            $c->retirer($sid);
            $this->app->flash('ok', 'La section n\'est plus gérée à la carte.');
        } elseif ($sid > 0) {
            $c->enregistrer($sid, (int) ($_POST['seances'] ?? 10), (int) ($_POST['cours_id'] ?? 0) ?: null);
            $this->app->flash('ok', 'Réglage de la carte enregistré.');
        }
        $this->app->redirect('/sections/cartes#reglages');
    }

    public function cartesRecharger(array $p): void
    {
        $montant = trim((string) ($_POST['montant'] ?? ''));
        $date = \Ascs\Domain\Input::date($_POST, 'date') ?? date('Y-m-d');
        $err = (new \Ascs\Domain\Cartes($this->app->pdo))->recharger((int) $p['inscription'], (int) ($_POST['seances'] ?? 0),
            $montant === '' ? null : (float) str_replace([' ', ','], ['', '.'], $montant), $date, (string) ($_POST['note'] ?? ''), (string) ($this->app->user['email'] ?? ''));
        $this->app->flash($err ? 'erreur' : 'ok', $err ?? 'Carte ajoutée. Pensez à enregistrer son règlement sur l\'inscription.');
        $this->app->redirect('/sections/cartes#i' . (int) $p['inscription']);
    }

    public function cartesSupprimerRecharge(array $p): void
    {
        (new \Ascs\Domain\Cartes($this->app->pdo))->supprimerRecharge((int) $p['id']);
        $this->app->flash('ok', 'Carte supprimée.');
        $this->app->redirect('/sections/cartes');
    }

    /** Contrôleurs bénévoles : créer, changer le lien, supprimer. */
    public function controleurs(array $p): void
    {
        $c = new \Ascs\Domain\Controleurs($this->app->pdo);
        $id = (int) ($_POST['id'] ?? 0);
        switch ($_POST['action'] ?? '') {
            case 'creer':
                $err = $c->creer((string) ($_POST['nom'] ?? ''), (string) ($_POST['mail'] ?? ''));
                $this->app->flash($err ? 'erreur' : 'ok', $err ?? (trim((string) ($_POST['mail'] ?? '')) !== ''
                    ? 'Contrôleur ajouté : « Envoyer le lien » lui envoie son lien par mail.' : 'Contrôleur ajouté : copiez son lien et envoyez-le-lui (ou indiquez son mail).'));
                break;
            case 'mail':
                $err = $c->definirMail($id, (string) ($_POST['mail'] ?? ''));
                $this->app->flash($err ? 'erreur' : 'ok', $err ?? 'Mail du contrôleur enregistré.');
                break;
            case 'lien':
                $c->nouveauJeton($id);
                $this->app->flash('ok', 'Nouveau lien créé : l\'ancien ne fonctionne plus. Envoyez-lui le nouveau.');
                break;
            case 'supprimer':
                $c->supprimer($id);
                $this->app->flash('ok', 'Contrôleur supprimé : son lien ne fonctionne plus.');
                break;
        }
        $this->app->redirect('/sections#controleurs');
    }

    /** Envoie son lien à un contrôleur (id) ou à tous ceux qui ont un mail (sans id). */
    public function envoyerControleurs(array $p): void
    {
        $c = new \Ascs\Domain\Controleurs($this->app->pdo);
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $ct = $c->un($id);
            $this->app->flash(...($ct ? $this->envoyerControleur($ct) : ['erreur', 'Contrôleur introuvable.']));
            $this->app->redirect('/sections#controleurs');
        }
        $ok = 0;
        $ko = [];
        $sans = [];
        foreach ($c->liste() as $ct) {
            if (trim((string) ($ct['mail'] ?? '')) === '') {
                $sans[] = $ct['nom'];
                continue;
            }
            [$type, $msg] = $this->envoyerControleur($ct);
            $type === 'ok' ? $ok++ : $ko[] = $ct['nom'] . ' (' . $msg . ')';
        }
        $this->app->flash($ko ? 'erreur' : 'ok', sprintf('%d lien(s) envoyé(s) aux contrôleurs.', $ok)
            . ($sans ? ' Sans mail : ' . implode(', ', $sans) . '.' : '') . ($ko ? ' Échecs : ' . implode(' ; ', $ko) : ''));
        $this->app->redirect('/sections#controleurs');
    }

    /** @return array{0:string,1:string} */
    private function envoyerControleur(array $ct): array
    {
        $mail = trim((string) ($ct['mail'] ?? ''));
        if ($mail === '') {
            return ['erreur', 'Pas de mail pour ' . $ct['nom'] . ' : indiquez-le d\'abord.'];
        }
        $r = (new Reglages($this->app->pdo))->tous();
        $lien = App::urlAbsolue('/controle/' . $ct['jeton']);
        $texte = 'Bonjour ' . $ct['nom'] . ",\n\nVoici votre lien pour contrôler les inscriptions aux cours :\n" . $lien
            . "\n\nIl s'ouvre sur téléphone, sans mot de passe. Les cours de la saison sont rangés par jour, en commençant par aujourd'hui :"
            . " ouvrez celui où vous passez pour voir les inscrits, et notez une personne non inscrite pour que le bureau la relance."
            . "\nSur la page, le bouton « Installer » met la liste sur l'écran d'accueil du téléphone."
            . "\nCe lien est personnel, merci de ne pas le transmettre.\n\nMerci,\n" . ($r['association'] ?: 'ASCS');
        $e = (new Envoi($this->app->pdo))->envoyer($r['expediteur'], $r['association'] ?: 'ASCS', $mail,
            'Liste de présence – contrôle des inscriptions', $texte, [], null, (string) ($this->app->user['email'] ?? ''));
        return $e ? ['erreur', $e] : ['ok', 'Lien envoyé à ' . $ct['nom'] . ' (' . $mail . ').'];
    }

    /* ---------- Activités arrêtées ---------- */

    public function arrets(array $p): string
    {
        $a = new \Ascs\Domain\Arrets($this->app->pdo);
        $saison = (int) ($this->pr->saisonCourante()['id'] ?? $this->app->saisonId());
        return $this->app->render('sections/arrets', [
            'arrets' => $a->tous(), 'principales' => $a->principales($saison),
            'sections' => $this->app->pdo->query('SELECT s.id, s.titre, s.section_principale_id, s.essai FROM section s ORDER BY s.titre')->fetchAll(),
            'saisonId' => $saison,
        ], 'Activités arrêtées', 'parametrage');
    }

    public function arretsEnregistrer(array $p): void
    {
        $a = new \Ascs\Domain\Arrets($this->app->pdo);
        $type = (string) ($_POST['type'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        if (($_POST['action'] ?? '') === 'reprendre') {
            $a->reprendre($type, $id);
            $this->app->flash('ok', 'Activité de nouveau proposée.');
        } elseif ($id > 0) {
            $a->arreter($type, $id, (int) ($this->pr->saisonCourante()['id'] ?? $this->app->saisonId()));
            $this->app->flash('ok', 'Activité arrêtée : elle n\'est plus proposée, son historique est gardé.');
        }
        $this->app->redirect('/activites-arretees');
    }
}
