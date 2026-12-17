<?php
declare(strict_types=1);

namespace Ascs\Domain;

use Ascs\Config;
use Ascs\Documents\Reglages;
use Ascs\Mail\Envoi;
use Ascs\Mail\Sms;
use Ascs\Parametres;
use Ascs\Web\App;
use PDO;

/**
 * Mailings et SMS en nombre : choix des destinataires, file d'envoi par lots, désinscription.
 * Rien ne part sans validation du bureau ; les refus (mail, SMS) et les adresses marquées invalides sont toujours exclus.
 */
final class Mailing
{
    public const CIBLES = [
        'saison' => 'Inscrits de la saison',
        'section' => 'Inscrits de sections choisies',
        'non_reinscrits' => 'Inscrits la saison précédente, pas encore réinscrits',
        'anciens' => 'Anciens adhérents (inscrits avant, pas cette saison)',
        'section_importante' => 'Information importante à une section (saison en cours)',
        'ca' => 'Membres du CA à jour de leur adhésion (saison en cours)',
    ];

    /**
     * Mails sans lien de désinscription, envoyés aussi aux personnes désinscrites des mails d'information (jamais aux adresses invalides) :
     * message important à une section, et messages aux membres du conseil d'administration (convocations, comptes rendus).
     */
    public const SANS_DESINSCRIPTION = ['section_importante', 'ca'];

    public static function sansDesinscription(string $cible): bool
    {
        return in_array($cible, self::SANS_DESINSCRIPTION, true);
    }

    /** Cibles qui portent sur la saison en cours (d'après la date), quelle que soit la saison choisie en haut de page. */
    public static function saisonEnCours(string $cible): bool
    {
        return self::important($cible) || $cible === 'ca';
    }

    /**
     * Messages de service : une seule section de la saison en cours (cours annulé, changement d'horaire…).
     * Pas de lien de désinscription, et ils partent aussi aux personnes désinscrites des mails d'information
     * (pas à celles dont l'adresse est invalide). Toutes les autres cibles sont des mails d'information, avec désinscription.
     */
    public const IMPORTANTES = ['section_importante'];

    public static function important(string $cible): bool
    {
        return in_array($cible, self::IMPORTANTES, true);
    }

    /** Envois par lot : o2switch limite le nombre de mails par heure ; le reste part aux lots suivants (bouton ou tâche cron). */
    public const LOT_MAIL = 40;
    public const LOT_SMS = 20;

    public function __construct(private readonly PDO $pdo)
    {
    }

    private function saisonPrecedente(int $saisonId): ?int
    {
        $st = $this->pdo->prepare('SELECT id FROM saison WHERE date_debut < (SELECT date_debut FROM saison WHERE id = ?) ORDER BY date_debut DESC LIMIT 1');
        $st->execute([$saisonId]);
        $v = $st->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    /**
     * Destinataires d'une cible, une ligne par adresse (ou par numéro) : une famille qui partage un mail ne reçoit qu'un message.
     * @param list<int> $sections
     * @return array{retenus:list<array<string,mixed>>,exclus:array<string,int>}
     */
    public function destinataires(string $canal, string $cible, int $saisonId, array $sections = []): array
    {
        $args = [];
        $sql = 'SELECT a.id, a.nom, a.prenom, a.mail, a.telephone1, a.telephone2, a.refus_mail, a.refus_sms, a.adresse_mail_invalide FROM adherent a WHERE ';
        $essaiExclu = ' AND i.section_id NOT IN (SELECT id FROM section WHERE essai = 1)';
        switch ($cible) {
            case 'saison':
                $sql .= 'EXISTS (SELECT 1 FROM inscription i WHERE i.adherent_id = a.id AND i.saison_id = ?' . $essaiExclu . ')';
                $args[] = $saisonId;
                break;
            case 'section_importante':
                $sections = array_slice(array_values(array_filter(array_map('intval', $sections))), 0, 1);
                // fallthrough : mêmes inscrits qu'une section choisie
            case 'section':
                $sections = array_values(array_filter(array_map('intval', $sections)));
                if (!$sections) {
                    return ['retenus' => [], 'exclus' => []];
                }
                $sql .= 'EXISTS (SELECT 1 FROM inscription i WHERE i.adherent_id = a.id AND i.saison_id = ? AND i.section_id IN (' . implode(',', array_fill(0, count($sections), '?')) . '))';
                $args = [$saisonId, ...$sections];
                break;
            case 'ca':
                // Membres du CA inscrits à une section de la saison (hors cours d'essai) dont l'inscription est entièrement réglée
                // (règlements à venir compris, comme partout : tout ce qui est sûr).
                $sql .= 'a.membre_ca = 1 AND EXISTS (SELECT 1 FROM inscription i WHERE i.adherent_id = a.id AND i.saison_id = ?' . $essaiExclu . '
                    AND i.montant - (SELECT COALESCE(SUM(r.montant), 0) FROM reglement r WHERE r.inscription_id = i.id) <= 0.005)';
                $args[] = $saisonId;
                break;
            case 'non_reinscrits':
                $prec = $this->saisonPrecedente($saisonId);
                if ($prec === null) {
                    return ['retenus' => [], 'exclus' => []];
                }
                $sql .= 'EXISTS (SELECT 1 FROM inscription i WHERE i.adherent_id = a.id AND i.saison_id = ?' . $essaiExclu . ')
                    AND NOT EXISTS (SELECT 1 FROM inscription i WHERE i.adherent_id = a.id AND i.saison_id = ?' . $essaiExclu . ')';
                $args = [$prec, $saisonId];
                break;
            case 'anciens':
                $sql .= 'EXISTS (SELECT 1 FROM inscription i JOIN saison s ON s.id = i.saison_id WHERE i.adherent_id = a.id AND s.date_debut < (SELECT date_debut FROM saison WHERE id = ?))
                    AND NOT EXISTS (SELECT 1 FROM inscription i WHERE i.adherent_id = a.id AND i.saison_id = ?)';
                $args = [$saisonId, $saisonId];
                break;
            default:
                return ['retenus' => [], 'exclus' => []];
        }
        $st = $this->pdo->prepare($sql . ' ORDER BY a.nom, a.prenom');
        $st->execute($args);
        $retenus = [];
        $vus = [];
        $exclus = ['refus' => 0, 'sans' => 0, 'invalide' => 0, 'doublon' => 0];
        // Un refus vaut pour l'adresse ou le numéro, pas seulement pour la fiche : une famille qui partage un mail
        // et se désinscrit depuis l'une des fiches ne doit plus rien recevoir par les autres.
        // Message important d'une section : le refus des mails d'information ne compte pas (les SMS refusés restent exclus).
        $ignorerRefus = $canal === 'mail' && self::sansDesinscription($cible);
        $refuses = $ignorerRefus ? [] : $this->refuses($canal);
        foreach ($st->fetchAll() as $a) {
            if ($canal === 'sms') {
                if ((int) $a['refus_sms'] === 1) {
                    $exclus['refus']++;
                    continue;
                }
                $num = Sms::mobile((string) $a['telephone1']) ?? Sms::mobile((string) $a['telephone2']);
                if ($num === null) {
                    $exclus['sans']++;
                    continue;
                }
                if (isset($refuses[$num])) {
                    $exclus['refus']++;
                    continue;
                }
                $cle = $num;
            } else {
                if ((int) $a['refus_mail'] === 1 && !$ignorerRefus) {
                    $exclus['refus']++;
                    continue;
                }
                $m = mb_strtolower(trim((string) $a['mail']));
                if ($m === '') {
                    $exclus['sans']++;
                    continue;
                }
                if ((int) $a['adresse_mail_invalide'] === 1 || !filter_var($m, FILTER_VALIDATE_EMAIL)) {
                    $exclus['invalide']++;
                    continue;
                }
                if (isset($refuses[$m])) {
                    $exclus['refus']++;
                    continue;
                }
                $cle = $m;
            }
            if (isset($vus[$cle])) {
                $exclus['doublon']++;
                continue;
            }
            $vus[$cle] = true;
            $retenus[] = ['adherent_id' => (int) $a['id'], 'nom' => $a['nom'], 'prenom' => $a['prenom'], 'adresse' => $cle];
        }
        return ['retenus' => $retenus, 'exclus' => array_filter($exclus)];
    }

    /** Adresses (ou numéros de portable) portées par au moins une fiche qui refuse ce canal. @return array<string,true> */
    private function refuses(string $canal): array
    {
        $out = [];
        if ($canal === 'sms') {
            foreach ($this->pdo->query('SELECT telephone1, telephone2 FROM adherent WHERE refus_sms = 1')->fetchAll() as $a) {
                foreach ([$a['telephone1'], $a['telephone2']] as $t) {
                    if (($n = Sms::mobile((string) $t)) !== null) {
                        $out[$n] = true;
                    }
                }
            }
            return $out;
        }
        foreach ($this->pdo->query("SELECT mail FROM adherent WHERE refus_mail = 1 AND mail IS NOT NULL AND mail <> ''")->fetchAll(PDO::FETCH_COLUMN) as $m) {
            $out[mb_strtolower(trim((string) $m))] = true;
        }
        return $out;
    }

    /** @param list<int> $sections */
    public function creer(string $canal, string $cible, int $saisonId, array $sections, string $objet, string $texte, string $par): int
    {
        $d = $this->destinataires($canal, $cible, $saisonId, $sections);
        $this->pdo->beginTransaction();
        $this->pdo->prepare('INSERT INTO campagne (canal, cible, saison_id, sections, objet, texte, cree_le, par, statut) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$canal, $cible, $saisonId, json_encode(array_values(array_map('intval', $sections))), mb_substr($objet, 0, 255), $texte, date('Y-m-d H:i:s'), mb_substr($par, 0, 150), 'brouillon']);
        $id = (int) $this->pdo->lastInsertId();
        $ins = $this->pdo->prepare('INSERT INTO campagne_destinataire (campagne_id, adherent_id, adresse, prenom, nom, statut) VALUES (?,?,?,?,?,?)');
        foreach ($d['retenus'] as $r) {
            $ins->execute([$id, $r['adherent_id'], $r['adresse'], $r['prenom'], $r['nom'], 'a_envoyer']);
        }
        $this->pdo->commit();
        return $id;
    }

    public function campagne(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT c.*,
                (SELECT COUNT(*) FROM campagne_destinataire d WHERE d.campagne_id = c.id) AS total,
                (SELECT COUNT(*) FROM campagne_destinataire d WHERE d.campagne_id = c.id AND d.statut = \'envoye\') AS envoyes,
                (SELECT COUNT(*) FROM campagne_destinataire d WHERE d.campagne_id = c.id AND d.statut = \'echec\') AS echecs,
                (SELECT COUNT(*) FROM campagne_destinataire d WHERE d.campagne_id = c.id AND d.statut = \'retire\') AS retires
            FROM campagne c WHERE c.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function campagnes(int $limite = 50): array
    {
        $ids = $this->pdo->query('SELECT id FROM campagne ORDER BY id DESC LIMIT ' . (int) $limite)->fetchAll(PDO::FETCH_COLUMN);
        return array_values(array_filter(array_map(fn ($i) => $this->campagne((int) $i), $ids)));
    }

    /** Destinataire d'une campagne avec le nom du parent, lu sur la fiche (pour {prenom_parent} et {nom_parent}). */
    private const SELECT_DEST = 'SELECT d.*, a.prenom_parent, a.nom_parent FROM campagne_destinataire d LEFT JOIN adherent a ON a.id = d.adherent_id';

    /** @return list<array<string,mixed>> */
    public function destinatairesCampagne(int $id): array
    {
        $st = $this->pdo->prepare(self::SELECT_DEST . ' WHERE d.campagne_id = ? ORDER BY d.nom, d.prenom');
        $st->execute([$id]);
        return $st->fetchAll();
    }

    /** Retire ou remet un destinataire tant que la campagne n'est pas partie. */
    public function basculer(int $campagneId, int $destId): void
    {
        $this->pdo->prepare("UPDATE campagne_destinataire SET statut = CASE statut WHEN 'retire' THEN 'a_envoyer' WHEN 'a_envoyer' THEN 'retire' ELSE statut END
            WHERE id = ? AND campagne_id = ? AND campagne_id IN (SELECT id FROM campagne WHERE statut = 'brouillon')")->execute([$destId, $campagneId]);
    }

    public function modifier(int $id, string $objet, string $texte): void
    {
        $this->pdo->prepare("UPDATE campagne SET objet = ?, texte = ? WHERE id = ? AND statut = 'brouillon'")->execute([mb_substr($objet, 0, 255), $texte, $id]);
    }

    public function valider(int $id, string $par): void
    {
        $this->pdo->prepare("UPDATE campagne SET statut = 'validee', valide_le = ?, valide_par = ? WHERE id = ? AND statut = 'brouillon'")
            ->execute([date('Y-m-d H:i:s'), mb_substr($par, 0, 150), $id]);
    }

    public function supprimer(int $id): bool
    {
        $c = $this->campagne($id);
        if (!$c || $c['statut'] !== 'brouillon') {
            return false;
        }
        (new PiecesMailing($this->pdo))->toutRetirer($id);
        $this->pdo->prepare('DELETE FROM campagne_destinataire WHERE campagne_id = ?')->execute([$id]);
        $this->pdo->prepare('DELETE FROM campagne WHERE id = ?')->execute([$id]);
        return true;
    }

    /** Variables d'un message, avec leur explication (aide des formulaires). */
    public const VARIABLES = [
        '{prenom_parent}' => 'prénom du parent, à qui l\'on écrit d\'habitude (celui de l\'adhérent si la fiche n\'a pas de parent)',
        '{nom_parent}' => 'nom du parent (même règle)',
        '{prenom}' => 'prénom de l\'adhérent (l\'enfant pour un mineur)',
        '{nom}' => 'nom de l\'adhérent',
        '{lien_reinscription}' => 'lien de réinscription personnel (formulaire déjà rempli ; un lien par enfant quand la famille partage l\'adresse)',
    ];

    /** Texte d'aide des variables, pour le formulaire du message. */
    public static function aideVariables(string $canal): string
    {
        $l = [];
        foreach (self::VARIABLES as $v => $sens) {
            $l[] = $v . ' : ' . $sens;
        }
        if ($canal === 'mail') {
            $l[] = '{documents} : liens des pièces jointes trop lourdes pour partir avec le mail (sinon ajoutés à la fin)';
        }
        return 'Remplacés pour chaque destinataire — ' . implode(' ; ', $l) . '.';
    }

    /** Valeurs des variables de nom pour un destinataire : sans parent sur la fiche (adulte), celles de l'adhérent. @return array<string,string> */
    public static function valeursNoms(array $d): array
    {
        $prenom = trim((string) ($d['prenom'] ?? ''));
        $nom = trim((string) ($d['nom'] ?? ''));
        $pp = trim((string) ($d['prenom_parent'] ?? ''));
        $np = trim((string) ($d['nom_parent'] ?? ''));
        return [
            '{prenom_parent}' => $pp !== '' ? $pp : $prenom,
            '{nom_parent}' => $np !== '' ? $np : $nom,
            '{prenom}' => $prenom,
            '{nom}' => $nom,
        ];
    }

    /**
     * Texte personnalisé : {prenom}, {nom}, {prenom_parent}, {nom_parent} et {lien_reinscription} remplacés ;
     * {documents} (ou la fin du texte) reçoit les liens des fichiers trop lourds pour être joints.
     * Pour un mail d'information, lien de désinscription ajouté ;
     * pour un mail sans désinscription ($pied, voir pied()), simple rappel de la raison de l'envoi.
     * @param list<array{nom:string,taille:int,url:string}> $liens
     */
    public static function personnaliser(string $texte, array $d, string $canal, ?string $pied = null, array $liens = []): string
    {
        $t = strtr($texte, self::valeursNoms($d));
        if ($canal === 'mail') {
            $bloc = PiecesMailing::texteLiens($liens);
            $t = str_contains($t, '{documents}') ? str_replace('{documents}', $bloc, $t) : ($bloc !== '' ? rtrim($t) . "\n\n" . $bloc : $t);
        } else {
            $t = str_replace('{documents}', '', $t);
        }
        if (str_contains($t, '{lien_reinscription}')) {
            // Lien de réinscription personnel (par mail : un lien par membre de la famille qui partage l'adresse)
            $ri = new Reinscription(\Ascs\Db::partagee());
            $id = (int) ($d['adherent_id'] ?? $d['id'] ?? 0);
            $t = str_replace('{lien_reinscription}', $id > 0 ? ($canal === 'mail' ? $ri->texteMailing($id) : $ri->lien($id)) : '', $t);
        }
        if ($canal === 'mail') {
            $t .= $pied !== null
                ? "\n\n--\n" . $pied
                : "\n\n--\nPour ne plus recevoir les mails d'information de l'association : " . self::lienDesinscription((int) $d['adherent_id']);
        }
        return $t;
    }

    public static function lienDesinscription(int $adherentId): string
    {
        return App::urlAbsolue('/desinscription/' . self::jeton($adherentId));
    }

    /** Pied d'un mail sans désinscription (raison de l'envoi), null pour un mail d'information. */
    public function pied(array $c): ?string
    {
        if ((string) $c['cible'] === 'ca') {
            return 'Vous recevez ce message en tant que membre du conseil d\'administration de l\'association.';
        }
        $s = $this->sectionImportante($c);
        return $s === null ? null : 'Vous recevez ce message car vous êtes inscrit(e) à la section ' . $s . ' cette saison.';
    }

    /** Nom de la section d'un message important, null pour un mail d'information. */
    public function sectionImportante(array $c): ?string
    {
        if (!self::important((string) $c['cible'])) {
            return null;
        }
        $id = (int) ((json_decode((string) $c['sections'], true) ?: [0])[0] ?? 0);
        $st = $this->pdo->prepare('SELECT titre FROM section WHERE id = ?');
        $st->execute([$id]);
        return (string) ($st->fetchColumn() ?: 'concernée');
    }

    /**
     * En-têtes d'un mail de mailing. Tous portent la référence du mailing (X-ASCS-Ref), retrouvée dans les avis de rejet.
     * Les mails d'information ont en plus la désinscription en un clic (RFC 2369 et 8058), demandée par Gmail, Yahoo, Outlook :
     * lien web (POST sans confirmation) et adresse de la boîte des mailings (objet « desinscription <jeton> »).
     * @return list<string>
     */
    public static function entetes(array $c, array $d): array
    {
        $l = ['X-ASCS-Ref: c' . (int) $c['id'] . '-d' . (int) ($d['id'] ?? 0)];
        if (self::sansDesinscription((string) $c['cible'])) {
            return $l;
        }
        $jeton = self::jeton((int) $d['adherent_id']);
        $cibles = ['<' . self::lienDesinscription((int) $d['adherent_id']) . '>'];
        $boite = Envoi::compte('mailing')[0] ?? null;
        if ($boite !== null) {
            $cibles[] = '<mailto:' . $boite . '?subject=desinscription%20' . $jeton . '>';
        }
        $l[] = 'List-Unsubscribe: ' . implode(', ', $cibles);
        $l[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        $l[] = 'List-Id: Informations ASCS <informations.ascs.fr>';
        $l[] = 'Precedence: bulk';
        return $l;
    }

    /** Envoie le lot suivant des campagnes validées. @return array{envoyes:int,echecs:int,restants:int} */
    public function envoyerLot(?int $campagneId = null): array
    {
        $r = ['envoyes' => 0, 'echecs' => 0, 'restants' => 0];
        // Un seul envoi à la fois : la tâche automatique et le bouton « Envoyer le lot » ne doivent pas servir deux fois le même destinataire.
        $verrou = @fopen(dirname(__DIR__, 2) . '/storage/envois-lot.lock', 'c');
        if ($verrou && !flock($verrou, LOCK_EX | LOCK_NB)) {
            $r['occupe'] = true;
            return $r;
        }
        $where = "c.statut IN ('validee','en_cours')" . ($campagneId ? ' AND c.id = ' . (int) $campagneId : '');
        $reg = (new Reglages($this->pdo))->tous();
        $envoi = new Envoi($this->pdo, 'mailing');
        $sms = Sms::depuisConfig();
        foreach ($this->pdo->query("SELECT c.* FROM campagne c WHERE $where ORDER BY c.id")->fetchAll() as $c) {
            if ($c['canal'] === 'sms' && !$sms) {
                continue; // sans passerelle : les SMS partent depuis le téléphone de l'association (page de l'envoi)
            }
            $lot = $c['canal'] === 'sms' ? self::LOT_SMS : self::LOT_MAIL;
            $section = $this->pied($c);
            $st = $this->pdo->prepare(self::SELECT_DEST . " WHERE d.campagne_id = ? AND d.statut = 'a_envoyer' ORDER BY d.id LIMIT $lot");
            $st->execute([$c['id']]);
            $pj = $c['canal'] === 'mail' ? (new PiecesMailing($this->pdo))->pourEnvoi((int) $c['id']) : ['jointes' => [], 'liens' => []];
            $this->pdo->prepare("UPDATE campagne SET statut = 'en_cours' WHERE id = ?")->execute([$c['id']]);
            $prendre = $this->pdo->prepare("UPDATE campagne_destinataire SET statut = 'en_envoi' WHERE id = ? AND statut = 'a_envoyer'");
            // Refus relus au moment de l'envoi : une personne désinscrite après la préparation du brouillon ne reçoit rien.
            // (Message important à une section : les désinscrits des mails d'information le reçoivent quand même, sauf refus de SMS.)
            $refusMaintenant = ($section === null || $c['canal'] === 'sms') ? $this->refuses((string) $c['canal']) : [];
            $retirer = $this->pdo->prepare("UPDATE campagne_destinataire SET statut = 'retire', erreur = ? WHERE id = ? AND statut = 'a_envoyer'");
            foreach ($st->fetchAll() as $d) {
                if (isset($refusMaintenant[mb_strtolower(trim((string) $d['adresse']))]) || isset($refusMaintenant[(string) $d['adresse']])) {
                    $retirer->execute(['désinscrit(e) depuis la préparation', $d['id']]);
                    continue;
                }
                // Réservé avant l'envoi : si le traitement est coupé en route, le destinataire n'est pas servi une seconde fois.
                $prendre->execute([$d['id']]);
                if ($prendre->rowCount() !== 1) {
                    continue;
                }
                $texte = self::personnaliser((string) $c['texte'], $d, (string) $c['canal'], $section, $pj['liens']);
                $erreur = $c['canal'] === 'sms'
                    ? ($sms ? $sms->envoyer((string) $d['adresse'], $texte) : 'Passerelle SMS non configurée.')
                    : $envoi->envoyer($reg['expediteur'], $reg['association'] ?: 'ASCS', (string) $d['adresse'], (string) $c['objet'], $texte, $pj['jointes'], null, 'mailing ' . $c['id'], self::entetes($c, $d));
                $this->pdo->prepare('UPDATE campagne_destinataire SET statut = ?, erreur = ?, envoye_le = ? WHERE id = ?')
                    ->execute([$erreur ? 'echec' : 'envoye', $erreur, date('Y-m-d H:i:s'), $d['id']]);
                $erreur ? $r['echecs']++ : $r['envoyes']++;
                if ($erreur && $c['canal'] === 'mail' && (str_contains($erreur, 'Adresse d\'envoi') || str_contains($erreur, 'identifiant ou mot de passe') || str_contains($erreur, 'connexion impossible'))) {
                    break 2; // réglage manquant : inutile d'insister
                }
            }
            $reste = $this->pdo->prepare("SELECT COUNT(*) FROM campagne_destinataire WHERE campagne_id = ? AND statut = 'a_envoyer'");
            $reste->execute([$c['id']]);
            $n = (int) $reste->fetchColumn();
            $r['restants'] += $n;
            if ($n === 0) {
                $this->pdo->prepare("UPDATE campagne SET statut = 'terminee', termine_le = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $c['id']]);
            }
            if ($campagneId === null) {
                break; // un lot par passage (limite horaire du serveur mail)
            }
        }
        return $r;
    }

    /**
     * SMS envoyés à la main depuis le téléphone (application Messages ouverte par l'application) : marqués envoyés.
     * @param list<int> $ids
     */
    public function marquerEnvoyes(int $campagneId, array $ids): int
    {
        $n = 0;
        $st = $this->pdo->prepare("UPDATE campagne_destinataire SET statut = 'envoye', envoye_le = ?, erreur = 'depuis le téléphone' WHERE id = ? AND campagne_id = ? AND statut = 'a_envoyer'");
        foreach ($ids as $id) {
            $st->execute([date('Y-m-d H:i:s'), (int) $id, $campagneId]);
            $n += $st->rowCount();
        }
        $this->pdo->prepare("UPDATE campagne SET statut = 'en_cours' WHERE id = ? AND statut = 'validee'")->execute([$campagneId]);
        $reste = $this->pdo->prepare("SELECT COUNT(*) FROM campagne_destinataire WHERE campagne_id = ? AND statut = 'a_envoyer'");
        $reste->execute([$campagneId]);
        if ((int) $reste->fetchColumn() === 0) {
            $this->pdo->prepare("UPDATE campagne SET statut = 'terminee', termine_le = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $campagneId]);
        }
        return $n;
    }

    /** Adresses ou numéros de test enregistrés (Paramétrage), un par ligne ou séparés par des virgules. @return list<string> */
    public function destinatairesTest(string $canal): array
    {
        $brut = (string) (Parametres::get($this->pdo, $canal === 'sms' ? 'test_tels' : 'test_mails') ?? '');
        return array_values(array_filter(array_map('trim', preg_split('/[,;\r\n]+/', $brut))));
    }

    /**
     * Envoi de test : le message de la campagne, préfixé [TEST], personnalisé avec le premier destinataire,
     * vers les adresses ou numéros donnés (enregistrés pour la prochaine fois). Ne touche pas aux destinataires de la campagne.
     * @return array{envoyes:list<string>,erreurs:list<string>,liens:list<string>} liens : SMS à ouvrir dans Messages (sans passerelle)
     */
    public function envoyerTest(int $campagneId, string $saisie, string $par): array
    {
        $c = $this->campagne($campagneId);
        $r = ['envoyes' => [], 'erreurs' => [], 'liens' => []];
        if (!$c) {
            return $r;
        }
        $canal = (string) $c['canal'];
        $cibles = [];
        foreach (array_filter(array_map('trim', preg_split('/[,;\r\n]+/', $saisie))) as $x) {
            $ok = $canal === 'sms' ? Sms::mobile($x) : (filter_var($x, FILTER_VALIDATE_EMAIL) ? mb_strtolower($x) : null);
            $ok === null ? $r['erreurs'][] = $x . ' : ' . ($canal === 'sms' ? 'pas un numéro de portable' : 'adresse invalide') : $cibles[$ok] = true;
        }
        $cibles = array_slice(array_keys($cibles), 0, 5);
        Parametres::set($this->pdo, $canal === 'sms' ? 'test_tels' : 'test_mails', implode(', ', $cibles));
        $st = $this->pdo->prepare(self::SELECT_DEST . " WHERE d.campagne_id = ? AND d.statut <> 'retire' ORDER BY d.nom, d.prenom LIMIT 1");
        $st->execute([$campagneId]);
        $modele = $st->fetch() ?: ['prenom' => 'Prénom', 'nom' => 'NOM', 'prenom_parent' => 'Prénom du parent', 'nom_parent' => 'NOM DU PARENT', 'adherent_id' => 0];
        $pj = $canal === 'mail' ? (new PiecesMailing($this->pdo))->pourEnvoi($campagneId) : ['jointes' => [], 'liens' => []];
        $texte = self::personnaliser((string) $c['texte'], $modele, $canal, $this->pied($c), $pj['liens']);
        if ($canal === 'sms') {
            $sms = Sms::depuisConfig();
            foreach ($cibles as $num) {
                if ($sms) {
                    $e = $sms->envoyer($num, '[TEST] ' . $texte);
                    $e ? $r['erreurs'][] = $num . ' : ' . $e : $r['envoyes'][] = $num;
                } else {
                    $r['liens'][] = 'sms:' . $num . '?&body=' . rawurlencode('[TEST] ' . $texte);
                    $r['envoyes'][] = $num;
                }
            }
            return $r;
        }
        $reg = (new Reglages($this->pdo))->tous();
        $envoi = new Envoi($this->pdo, 'mailing');
        foreach ($cibles as $a) {
            $e = $envoi->envoyer($reg['expediteur'], $reg['association'] ?: 'ASCS', $a, '[TEST] ' . $c['objet'], $texte, $pj['jointes'], null, 'test mailing ' . $campagneId . ' (' . $par . ')',
                self::entetes($c, array_merge($modele, ['id' => 0])));
            $e ? $r['erreurs'][] = $a . ' : ' . $e : $r['envoyes'][] = $a;
        }
        return $r;
    }

    /** Jeton de désinscription : signature de l'identifiant, sans rien stocker. */
    public static function jeton(int $adherentId): string
    {
        return $adherentId . '-' . substr(hash_hmac('sha256', 'desinscription:' . $adherentId, self::secret()), 0, 24);
    }

    public static function verifierJeton(string $jeton): ?int
    {
        if (!preg_match('/^(\d+)-([0-9a-f]{24})$/', $jeton, $m)) {
            return null;
        }
        return hash_equals(self::jeton((int) $m[1]), $jeton) ? (int) $m[1] : null;
    }

    private static function secret(): string
    {
        static $s = null;
        if ($s === null) {
            $pdo = \Ascs\Db::partagee();
            $s = Parametres::get($pdo, 'secret_liens');
            if (!$s) {
                $s = bin2hex(random_bytes(32));
                Parametres::set($pdo, 'secret_liens', $s);
            }
        }
        return $s;
    }

    public function desinscrire(int $adherentId): bool
    {
        return (new Marques($this->pdo))->poser($adherentId, 'refus_mail', 1, 'lien de désinscription');
    }
}
