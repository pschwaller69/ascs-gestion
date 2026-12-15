<?php
declare(strict_types=1);

namespace Ascs\Mail;

use Ascs\Config;
use PDO;

/**
 * Envoi d'un mail avec pièces jointes par la fonction mail() de PHP (serveur mail d'o2switch).
 * MAIL_TRANSPORT=fichier (tests) : le mail est écrit dans storage/mails au lieu d'être envoyé.
 * Chaque envoi est tracé dans la table envoi_mail.
 */
final class Envoi
{
    /**
     * @param string $flux « transactionnel » (factures, confirmations, liens) ou « mailing » (envois en nombre) :
     *                     un mailing passe par le compte SMTP_MAILING_* s'il existe, pour ne pas abîmer la réputation de l'autre.
     */
    public function __construct(private readonly PDO $pdo, private readonly string $flux = 'transactionnel')
    {
    }

    /** Compte SMTP à utiliser pour un flux : [utilisateur, mot de passe], ou null sans SMTP. @return ?array{0:string,1:string} */
    public static function compte(string $flux): ?array
    {
        $c = Config::load();
        if ($c['smtp_host'] === '') {
            return null;
        }
        if ($flux === 'mailing' && filter_var($c['smtp_mailing_user'], FILTER_VALIDATE_EMAIL)) {
            return [$c['smtp_mailing_user'], $c['smtp_mailing_pass']];
        }
        return filter_var($c['smtp_user'], FILTER_VALIDATE_EMAIL) ? [$c['smtp_user'], $c['smtp_pass']] : null;
    }

    /**
     * @param list<array{nom:string,contenu:string,type:string}> $pieces
     * @param list<string> $entetesSup en-têtes en plus (désinscription, référence du mailing), une ligne chacun
     * @return ?string message d'erreur, null si envoyé
     */
    public function envoyer(string $expediteur, string $nomExpediteur, string $a, string $objet, string $texte, array $pieces, ?int $inscriptionId, string $par, array $entetesSup = []): ?string
    {
        if (\Ascs\Web\ModeTest::actif()) {
            // Compte de test : le mail part vers l'adresse de test (celle de l'association), jamais au vrai destinataire
            $test = \Ascs\Web\ModeTest::adresseMails($this->pdo);
            if (!filter_var($a, FILTER_VALIDATE_EMAIL)) {
                return 'Adresse du destinataire invalide.';
            }
            if ($test === null) {
                $this->pdo->prepare('INSERT INTO envoi_mail (date_envoi, destinataire, objet, inscription_id, ok, erreur, par) VALUES (?,?,?,?,?,?,?)')
                    ->execute([date('Y-m-d H:i:s'), mb_substr($a, 0, 150), mb_substr('[MODE TEST, NON ENVOYÉ] ' . $objet, 0, 255), $inscriptionId, 0, 'Mode test : mail non envoyé.', mb_substr($par, 0, 150)]);
                return null;
            }
            $texte = 'MODE TEST : ce mail aurait été envoyé à ' . $a . ".\n----------------------------------------\n\n" . $texte;
            $objet = '[TEST pour ' . $a . '] ' . $objet;
            $par .= ' [mode test]';
            $a = $test;
        }
        $erreur = null;
        $c = Config::load();
        // Avec un compte SMTP, l'expéditeur est ce compte (sinon le serveur refuse) ; les réponses vont à l'adresse de réponse.
        $reponse = $this->reponse() ?: $expediteur;
        $compte = self::compte($this->flux);
        if ($compte !== null) {
            $expediteur = $compte[0];
        }
        if (!filter_var($a, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'Adresse du destinataire invalide.';
        } elseif (!filter_var($expediteur, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'Adresse d\'envoi non renseignée : Paramétrage > Facture.';
        }
        if ($erreur === null) {
            $limite = 'ascs-' . bin2hex(random_bytes(12));
            $entetes = [
                'From: ' . self::nom($nomExpediteur) . ' <' . $expediteur . '>',
                'Reply-To: ' . (filter_var($reponse, FILTER_VALIDATE_EMAIL) ? $reponse : $expediteur),
                'Date: ' . date('r'),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($expediteur, '@'), 1) . '>',
                'MIME-Version: 1.0',
                'Content-Type: multipart/mixed; boundary="' . $limite . '"',
            ];
            foreach ($entetesSup as $l) {
                $entetes[] = str_replace(["\r", "\n"], ' ', $l);
            }
            $corps = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $texte))));
            foreach ($pieces as $p) {
                // Nom en ASCII (accents retirés) pour les vieux logiciels, et nom exact en UTF-8 (RFC 2231) pour les autres
                $ascii = (string) (@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $p['nom']) ?: $p['nom']);
                $nom = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $ascii), '-') ?: 'document';
                $utf8 = $nom !== $p['nom'] ? "; filename*=UTF-8''" . rawurlencode((string) $p['nom']) : '';
                $corps .= "--$limite\r\nContent-Type: {$p['type']}; name=\"$nom\"\r\nContent-Transfer-Encoding: base64\r\n"
                    . "Content-Disposition: attachment; filename=\"$nom\"$utf8\r\n\r\n" . chunk_split(base64_encode($p['contenu']));
            }
            $corps .= "--$limite--\r\n";
            $erreur = $this->transmettre($a, self::entete($objet), $corps, $entetes, $expediteur);
        }
        $this->pdo->prepare('INSERT INTO envoi_mail (date_envoi, destinataire, objet, inscription_id, ok, erreur, par) VALUES (?,?,?,?,?,?,?)')
            ->execute([date('Y-m-d H:i:s'), mb_substr($a, 0, 150), mb_substr($objet, 0, 255), $inscriptionId, $erreur === null ? 1 : 0, $erreur, mb_substr($par, 0, 150)]);
        return $erreur;
    }

    /** @param list<string> $entetes */
    private function transmettre(string $a, string $objet, string $corps, array $entetes, string $expediteur): ?string
    {
        if (strtolower(Config::load()['mail_transport']) === 'fichier') {
            $dir = dirname(__DIR__, 2) . '/storage/mails';
            if (!is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml',
                "To: $a\r\nSubject: $objet\r\n" . implode("\r\n", $entetes) . "\r\n\r\n" . $corps);
            return null;
        }
        $c = Config::load();
        if ($c['smtp_host'] !== '') {
            [$u, $pw] = self::compte($this->flux) ?? [$c['smtp_user'], $c['smtp_pass']];
            $smtp = self::$smtp[$u] ??= new Smtp($c['smtp_host'], (int) $c['smtp_port'], $u, $pw, strtolower($c['smtp_securite']));
            return $smtp->envoyer($expediteur, $a, "To: $a\r\nSubject: $objet\r\n" . implode("\r\n", $entetes) . "\r\n\r\n" . $corps);
        }
        $ok = @mail($a, $objet, $corps, implode("\r\n", $entetes), '-f' . $expediteur);
        return $ok ? null : 'Le serveur a refusé l\'envoi du mail.';
    }

    /** @var array<string,Smtp> une connexion par compte */
    private static array $smtp = [];

    /** Adresse où arrivent les réponses (Paramétrage > Facture), si elle est renseignée. */
    private function reponse(): string
    {
        return (string) (\Ascs\Parametres::get($this->pdo, 'doc_reponse') ?? '');
    }

    /** Nom affiché de l'expéditeur : entre guillemets s'il contient une virgule, un point, etc. (sinon l'adresse est mal lue). */
    private static function nom(string $s): string
    {
        $s = trim(str_replace(["\r", "\n", '"', '\\', '<', '>'], ' ', $s));
        if (preg_match('/[^\x20-\x7e]/', $s)) {
            return self::entete($s);
        }
        return preg_match('/[^A-Za-z0-9 !#$%&\'*+\/=?^_`{|}~-]/', $s) ? '"' . $s . '"' : $s;
    }

    /** En-tête encodé (accents) selon la RFC 2047. */
    private static function entete(string $s): string
    {
        $s = str_replace(["\r", "\n"], ' ', $s);
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    /** @return list<array<string,mixed>> */
    public function historique(int $inscriptionId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM envoi_mail WHERE inscription_id = ? ORDER BY id DESC');
        $st->execute([$inscriptionId]);
        return $st->fetchAll();
    }
}
