<?php
declare(strict_types=1);

namespace Ascs\Ged;

use Ascs\Config;
use RuntimeException;

/**
 * Lecture des justificatifs scannés par Azure AI Document Intelligence (modèle prebuilt-invoice par défaut) :
 * texte, fournisseur, date, numéro et total de la facture. Offre gratuite F0 : 500 pages par mois, 2 premières pages
 * de chaque document, 20 appels par minute, 4 Mo par fichier.
 */
final class Ocr
{
    private const API = '2024-11-30';

    public function __construct(private readonly string $endpoint, private readonly string $cle, private readonly string $modele = 'prebuilt-invoice')
    {
    }

    public static function depuisConfig(?array $c = null): ?self
    {
        $c ??= Config::load();
        return $c['ocr_endpoint'] !== '' && $c['ocr_cle'] !== '' ? new self($c['ocr_endpoint'], $c['ocr_cle'], $c['ocr_modele'] ?: 'prebuilt-invoice') : null;
    }

    /**
     * @return array{texte:string,pages:int,fournisseur:?string,date:?string,numero:?string,total:?float}
     */
    public function analyser(string $contenu, string $type): array
    {
        $url = $this->endpoint . '/documentintelligence/documentModels/' . rawurlencode($this->modele) . ':analyze?api-version=' . self::API . '&pages=1-2&locale=fr-FR';
        [$code, $rep, $entetes] = $this->http('POST', $url, ['Content-Type: ' . $type], $contenu);
        if ($code === 429) {
            // F0 : 20 appels par minute ; on attend la fenêtre suivante une fois
            sleep(min(60, max(5, preg_match('/^retry-after:\s*(\d+)/mi', $entetes, $ra) ? (int) $ra[1] : 20)));
            [$code, $rep, $entetes] = $this->http('POST', $url, ['Content-Type: ' . $type], $contenu);
        }
        if ($code !== 202 || !preg_match('/^operation-location:\s*(\S+)/mi', $entetes, $m)) {
            throw new RuntimeException(self::erreur('Analyse refusée', $code, $rep));
        }
        $op = trim($m[1]);
        for ($i = 0; $i < 20; $i++) {
            // F0 : 20 appels par minute en tout (envoi + lectures du résultat) ; un document prend en général 2 à 4 s
            sleep($i === 0 ? 3 : 4);
            [$code, $rep] = $this->http('GET', $op, [], null);
            $r = json_decode($rep, true) ?: [];
            if ($code === 429) {
                sleep(10);
                continue;
            }
            if ($code !== 200) {
                throw new RuntimeException(self::erreur('Résultat illisible', $code, $rep));
            }
            $st = (string) ($r['status'] ?? '');
            if ($st === 'succeeded') {
                return self::lire($r['analyzeResult'] ?? []);
            }
            if ($st === 'failed') {
                throw new RuntimeException('Analyse échouée : ' . (string) ($r['error']['message'] ?? 'raison inconnue'));
            }
        }
        throw new RuntimeException('Analyse trop longue (abandonnée).');
    }

    /** @return array{texte:string,pages:int,fournisseur:?string,date:?string,numero:?string,total:?float} */
    public static function lire(array $a): array
    {
        $f = $a['documents'][0]['fields'] ?? [];
        $txt = static fn (?array $x): ?string => $x ? (trim((string) ($x['valueString'] ?? $x['content'] ?? '')) ?: null) : null;
        $montant = static function (?array $x): ?float {
            if (!$x) {
                return null;
            }
            if (isset($x['valueCurrency']['amount'])) {
                return round(abs((float) $x['valueCurrency']['amount']), 2);
            }
            if (isset($x['valueNumber'])) {
                return round(abs((float) $x['valueNumber']), 2);
            }
            return null;
        };
        $total = $montant($f['InvoiceTotal'] ?? null) ?? $montant($f['AmountDue'] ?? null) ?? $montant($f['Total'] ?? null);
        $date = (string) ($f['InvoiceDate']['valueDate'] ?? $f['TransactionDate']['valueDate'] ?? '');
        return [
            'texte' => (string) ($a['content'] ?? ''),
            'pages' => max(1, count($a['pages'] ?? [])),
            'fournisseur' => ($v = $txt($f['VendorName'] ?? $f['MerchantName'] ?? null)) !== null ? mb_substr(preg_replace('/\s+/u', ' ', $v) ?? $v, 0, 120) : null,
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
            'numero' => ($v = $txt($f['InvoiceId'] ?? null)) !== null ? mb_substr($v, 0, 60) : null,
            'total' => $total && $total > 0 ? $total : null,
        ];
    }

    /** Type MIME accepté par le service, d'après l'extension ; null si le fichier n'est pas analysable. */
    public static function type(string $nom): ?string
    {
        return match (strtolower(pathinfo($nom, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'heic', 'heif' => 'image/heif',
            'tif', 'tiff' => 'image/tiff',
            default => null,
        };
    }

    private static function erreur(string $quoi, int $code, string $rep): string
    {
        $r = json_decode($rep, true) ?: [];
        $msg = (string) ($r['error']['message'] ?? $r['error']['innererror']['message'] ?? '');
        $conseil = match (true) {
            $code === 401 => ' (clé OCR_CLE refusée)',
            $code === 403 => ' (accès refusé ou quota gratuit du mois atteint)',
            $code === 404 => ' (OCR_ENDPOINT ou modèle introuvable)',
            $code === 429 => ' (trop de requêtes)',
            $code === 0 => ' (service injoignable)',
            default => '',
        };
        return $quoi . ' : code ' . $code . $conseil . ($msg !== '' ? ' — ' . $msg : '') . '.';
    }

    /** @return array{0:int,1:string,2:string} */
    private function http(string $methode, string $url, array $entetes, ?string $corps): array
    {
        $ch = curl_init($url);
        $recus = '';
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => array_merge(['Ocp-Apim-Subscription-Key: ' . $this->cle], $entetes),
            CURLOPT_HEADERFUNCTION => static function ($c, $h) use (&$recus) {
                $recus .= $h;
                return strlen($h);
            },
        ]);
        if ($corps !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corps);
        }
        $res = curl_exec($ch);
        $code = $res === false ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return [$code, $res === false ? '' : (string) $res, $recus];
    }
}
