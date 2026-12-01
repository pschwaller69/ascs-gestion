<?php
declare(strict_types=1);

namespace Ascs\Contacts;

use Ascs\Config;
use RuntimeException;

/**
 * Accès minimal à Microsoft Graph avec le jeton de l'application (identifiants client, sans utilisateur connecté).
 */
final class Graph
{
    private ?string $jeton = null;
    private int $expire = 0;

    public function __construct(private readonly string $tenant, private readonly string $clientId, private readonly string $secret,
        private readonly string $loginUrl, private readonly string $graphUrl)
    {
    }

    /** Client configuré par le .env, ou null si les lignes M365_ ne sont pas remplies (M365_BOITE n'est exigée que pour les contacts). */
    public static function depuisConfig(?array $c = null, bool $boite = true): ?self
    {
        $c ??= Config::load();
        if ($c['m365_tenant'] === '' || $c['m365_client_id'] === '' || $c['m365_secret'] === '' || ($boite && $c['m365_boite'] === '')) {
            return null;
        }
        return new self($c['m365_tenant'], $c['m365_client_id'], $c['m365_secret'], rtrim($c['m365_login_url'], '/'), rtrim($c['m365_graph_url'], '/'));
    }

    private function jeton(): string
    {
        if ($this->jeton !== null && time() < $this->expire - 60) {
            return $this->jeton;
        }
        [$code, $corps] = $this->http('POST', $this->loginUrl . '/' . rawurlencode($this->tenant) . '/oauth2/v2.0/token',
            ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query(['client_id' => $this->clientId, 'client_secret' => $this->secret, 'scope' => 'https://graph.microsoft.com/.default', 'grant_type' => 'client_credentials']));
        $d = json_decode($corps, true);
        if ($code !== 200 || !isset($d['access_token'])) {
            throw new RuntimeException('Connexion à Microsoft 365 refusée : ' . ($d['error_description'] ?? $d['error'] ?? 'code ' . $code)
                . ' (vérifiez M365_TENANT, M365_CLIENT_ID et M365_CLIENT_SECRET, et la date d\'expiration du secret).');
        }
        $this->jeton = (string) $d['access_token'];
        $this->expire = time() + (int) ($d['expires_in'] ?? 3600);
        return $this->jeton;
    }

    /**
     * Appel de l'API. Renvoie [code HTTP, réponse décodée]. Réessaie après un « trop de requêtes » (429) ou une indisponibilité (503).
     * @return array{0:int,1:array<string,mixed>}
     */
    public function appel(string $methode, string $chemin, ?array $corps = null): array
    {
        for ($essai = 0; ; $essai++) {
            // Liens de suite (@odata.nextLink, @odata.deltaLink) : adresse complète renvoyée par Graph
            $url = preg_match('#^https?://#', $chemin) ? $chemin : $this->graphUrl . $chemin;
            [$code, $rep, $entetes] = $this->http($methode, $url,
                ['Authorization: Bearer ' . $this->jeton(), 'Content-Type: application/json', 'Accept: application/json'],
                $corps === null ? null : (string) json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true);
            if (in_array($code, [429, 503], true) && $essai < 3) {
                $attente = preg_match('/retry-after:\s*(\d+)/i', $entetes, $m) ? min(30, (int) $m[1]) : 2 + 2 * $essai;
                sleep($attente);
                continue;
            }
            return [$code, $rep === '' ? [] : (json_decode($rep, true) ?: [])];
        }
    }

    /**
     * Contenu d'un fichier (GET …/content) : Graph répond par une redirection vers une adresse de téléchargement
     * déjà signée, appelée sans le jeton. Null si le fichier dépasse $max octets ou n'est pas lisible.
     */
    public function telecharger(string $chemin, int $max): ?string
    {
        [$code, , $entetes] = $this->http('GET', $this->graphUrl . $chemin, ['Authorization: Bearer ' . $this->jeton()], null, true);
        if ($code < 300 || $code >= 400 || !preg_match('/^location:\s*(\S+)/mi', $entetes, $m)) {
            return null;
        }
        [$code, $corps] = $this->http('GET', trim($m[1]), [], null, false, $max);
        return $code === 200 ? $corps : null;
    }

    /** @return array{0:int,1:string,2:string} */
    private function http(string $methode, string $url, array $entetes, ?string $corps, bool $avecEntetes = false, int $max = 0): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Extension curl de PHP absente.');
        }
        $ch = curl_init($url);
        $recus = '';
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $entetes,
            CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HEADERFUNCTION => static function ($c, $h) use (&$recus) { $recus .= $h; return strlen($h); },
        ]);
        if ($corps !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corps);
        }
        if ($max > 0) {
            // Téléchargement : arrêt dès que la taille maximale est dépassée
            curl_setopt($ch, CURLOPT_NOPROGRESS, false);
            curl_setopt($ch, CURLOPT_XFERINFOFUNCTION, static fn ($c, $total, $recu) => ($total > $max || $recu > $max) ? 1 : 0);
        }
        $res = curl_exec($ch);
        if ($res === false && $max > 0 && curl_errno($ch) === CURLE_ABORTED_BY_CALLBACK) {
            return [413, '', $recus];
        }
        if ($res === false) {
            throw new RuntimeException('Microsoft 365 injoignable : ' . curl_error($ch));
        }
        return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string) $res, $recus];
    }
}
