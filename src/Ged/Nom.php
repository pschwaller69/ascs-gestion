<?php
declare(strict_types=1);

namespace Ascs\Ged;

/**
 * Lecture du nom d'un justificatif, d'après le classement de la bibliothèque « Compte » :
 *   « JJ.MM.AA - TIERS - SECTION - objet.pdf » (ou JJ.MM.AAAA, sans tirets avant 2024) ;
 *   « MM.AA - … » (mois seulement) ; « Remise Chèque AAAAMMJJ » ;
 *   « Extrait de comptes Compte 07348 000211783 01 … au AAAA-MM-JJ » (relevé), « Facture de commissions Compte … au AAAA-MM-JJ » ;
 *   photos de chèques : « AAAAMMJJhhmmss.. - NOM - VILLE - chèque n 1234567 ».
 * Le dossier « saison / NN - MOIS » donne un mois par défaut quand le nom n'a pas de date.
 */
final class Nom
{
    private const MOIS = ['JANVIER' => 1, 'FEVRIER' => 2, 'MARS' => 3, 'AVRIL' => 4, 'MAI' => 5, 'JUIN' => 6, 'JUILLET' => 7, 'AOUT' => 8,
        'SEPTEMBRE' => 9, 'OCTOBRE' => 10, 'NOVEMBRE' => 11, 'DECEMBRE' => 12];

    /**
     * @return array{date_doc:?string,date_approchee:bool,tiers:?string,objet:?string,genre:string,compte:?string,montant_nom:?float,cheque:?string}
     */
    public static function lire(string $nom, string $chemin = ''): array
    {
        $base = preg_replace('/\.[A-Za-z0-9]{2,5}$/', '', $nom) ?? $nom;
        // Suffixe ajouté par le scanner : « -05112026182356 »
        $base = trim((string) preg_replace('/-\d{14}$/', '', $base));
        $r = ['date_doc' => null, 'date_approchee' => false, 'tiers' => null, 'objet' => null, 'genre' => 'document', 'compte' => null, 'montant_nom' => null, 'cheque' => null];
        $maj = self::sansAccents(mb_strtoupper($base));

        if (preg_match('/^(EXTRAIT DE COMPTES?|FACTURE DE COMMISSIONS?) COMPTE (\d{5}) (\d{9}) (\d{2}).*?AU (\d{4})-(\d{2})-(\d{2})/', $maj, $m)) {
            $r['genre'] = str_starts_with($m[1], 'EXTRAIT') ? 'releve' : 'commission';
            $r['compte'] = ltrim($m[3], '0') . $m[4];
            $r['date_doc'] = self::iso((int) $m[5], (int) $m[6], (int) $m[7]);
            $r['tiers'] = 'SOCIETE GENERALE';
            $r['objet'] = $r['genre'] === 'releve' ? 'Extrait de comptes' : 'Facture de commissions';
            return $r;
        }
        if (preg_match('/^(\d{2}\.\d{2}\s*-?\s*)?(EXTRAIT DE COMPTES?) COMPTE (\d{5}) (\d{9}) (\d{2})/', $maj, $m)) {
            $r['genre'] = 'releve';
            $r['compte'] = ltrim($m[4], '0') . $m[5];
        }
        if (preg_match('/^(\d{14,16}) - (.*)$/u', $base, $m) && str_contains(self::sansAccents(mb_strtoupper($chemin)), 'CHEQUES')) {
            // Photo de chèque : horodatage du scanner, puis émetteur et ville lus sur le chèque
            $r['genre'] = 'cheque';
            $r['date_doc'] = self::iso((int) substr($m[1], 0, 4), (int) substr($m[1], 4, 2), (int) substr($m[1], 6, 2));
            $parts = array_map('trim', explode(' - ', $m[2]));
            $r['tiers'] = self::propre($parts[0] ?? '');
            if (preg_match('/ch[eè]que\s*n[°o]?\s*(\d{5,8})/iu', $m[2], $c)) {
                $r['cheque'] = $c[1];
            }
            $r['objet'] = 'Chèque' . ($r['cheque'] ? ' n° ' . $r['cheque'] : '');
            return $r;
        }
        if (preg_match('/^REMISE (?:DE )?CHEQUES?\s*(\d{4})(\d{2})(\d{2})/', $maj, $m)) {
            $r['genre'] = 'remise';
            $r['date_doc'] = self::iso((int) $m[1], (int) $m[2], (int) $m[3]);
            $r['tiers'] = 'REMISE CHEQUES';
            $r['objet'] = 'Remise de chèques';
            return $r;
        }

        $reste = $base;
        if (preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{2}|\d{4})\s*-?\s*(.*)$/u', $base, $m)) {
            $an = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
            $r['date_doc'] = self::iso($an, (int) $m[2], (int) $m[1]);
            $reste = $m[4];
        } elseif (preg_match('/^(\d{2})[.\s]?(\d{2})\s*-?\s+(.*)$/u', $base, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            // « 10.26 - FRAIS KMS », « 0426 NDF … » : mois et année seulement
            $r['date_doc'] = self::iso(2000 + (int) $m[2], (int) $m[1], 1);
            $r['date_approchee'] = true;
            $reste = $m[3];
        }
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s+-\s+|\s+[–—]\s+/u', $reste) ?: []), static fn ($p) => $p !== ''));
        if ($parts) {
            $r['tiers'] = self::propre(array_shift($parts));
            $r['objet'] = $parts ? implode(' - ', $parts) : null;
        }
        $majReste = self::sansAccents(mb_strtoupper($reste));
        if (preg_match('/\b(REMISE (?:DE )?CHEQUES?)\b/', $majReste)) {
            $r['genre'] = 'remise';
        } elseif (preg_match('/\b(NDF|NOTE DE FRAIS|FRAIS (?:DE )?DEPLACEMENT|FRAIS KMS?)\b/', $majReste)) {
            $r['genre'] = 'ndf';
        } elseif (preg_match('/\b(FACTURE|FACT|FA\d|TICKET)\b/', $majReste)) {
            $r['genre'] = 'facture';
        } elseif (preg_match('/\b(SALAIRE|BULLETIN|DSN)\b/', $majReste)) {
            $r['genre'] = 'paie';
        } elseif (preg_match('/\b(VIREMENT|VIRT?|AVIS)\b/', $majReste)) {
            $r['genre'] = 'virement';
        }
        if ($r['genre'] === 'document' && $r['compte']) {
            $r['genre'] = 'releve';
        }
        // Montant écrit dans le nom : « 1939 EUR », « 142,50 € »
        if (preg_match('/(\d{1,3}(?:[ .]\d{3})*|\d+)(?:,(\d{2}))?\s*(?:€|EUR\b|EUROS?\b)/u', $majReste, $m)) {
            $r['montant_nom'] = (float) (str_replace([' ', '.'], '', $m[1]) . '.' . ($m[2] ?? '00'));
        }
        if (!$r['date_doc'] && ($d = self::moisDuChemin($chemin))) {
            $r['date_doc'] = $d;
            $r['date_approchee'] = true;
        }
        return $r;
    }

    /**
     * Photos de chèques : le scanner a pu écrire dans le nom le numéro de compte lu sur le chèque (« 10278 07329 00020491301 »).
     * Ces parties (9 chiffres ou plus) sont remplacées par « ••• » avant d'entrer dans la base ; le numéro de chèque (7 chiffres) reste.
     */
    public static function masquer(string $nom): string
    {
        if (!preg_match('/^(\d{14,16}) - (.*)$/u', $nom, $m)) {
            return $nom;
        }
        $ext = preg_match('/(\.[A-Za-z0-9]{2,5})$/', $m[2], $x) ? $x[1] : '';
        $corps = $ext !== '' ? substr($m[2], 0, -strlen($ext)) : $m[2];
        $parts = array_map(static fn ($p) => preg_match_all('/\d/', $p) >= 9 ? '•••' : $p, explode(' - ', $corps));
        return $m[1] . ' - ' . implode(' - ', $parts) . $ext;
    }

    /** Premier jour du mois d'après le dossier « 2025-2026/03 - NOVEMBRE » ou « 2023-2024/Mars 2024 ». */
    public static function moisDuChemin(string $chemin): ?string
    {
        $c = self::sansAccents(mb_strtoupper($chemin));
        if (!preg_match('#(\d{4})-(\d{4})#', $c, $s)) {
            return null;
        }
        foreach (array_reverse(explode('/', $c)) as $seg) {
            foreach (self::MOIS as $mot => $mois) {
                if (preg_match('/\b' . $mot . '\b/', $seg)) {
                    $an = preg_match('/\b(20\d{2})\b/', $seg, $a) ? (int) $a[1] : ($mois >= 9 ? (int) $s[1] : (int) $s[2]);
                    return self::iso($an, $mois, 1);
                }
            }
        }
        return null;
    }

    /** Mots significatifs (majuscules sans accents, 3 lettres ou plus, hors mots trop courants). @return list<string> */
    public static function mots(string $texte): array
    {
        static $vides = ['FACTURE', 'FACT', 'FACTURES', 'NDF', 'ASCS', 'FRAIS', 'PRLV', 'SEPA', 'VIR', 'VIREMENT', 'CARTE', 'AVIS', 'POUR', 'DES', 'LES',
            'DU', 'DE', 'LA', 'LE', 'ET', 'OU', 'MME', 'MR', 'MLE', 'MLLE', 'MONSIEUR', 'MADAME', 'SAS', 'SARL', 'EUR', 'EUROS', 'REF', 'COMPTE', 'ASSO',
            'TIR', 'ARC', 'COURS', 'SAISON', 'MOIS', 'PRESTATION', 'COMMANDE', 'RECU', 'EMIS', 'SEPT', 'OCT', 'NOV', 'DEC', 'JANV', 'FEV', 'AVR', 'JUIL'];
        $t = preg_replace('/[^A-Z0-9]+/', ' ', self::sansAccents(mb_strtoupper($texte))) ?? '';
        $out = [];
        foreach (explode(' ', $t) as $w) {
            if (strlen($w) >= 3 && !ctype_digit($w) && !in_array($w, $vides, true)) {
                $out[$w] = true;
            }
        }
        return array_keys($out);
    }

    public static function compact(string $texte): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', self::sansAccents(mb_strtoupper($texte))) ?? '';
    }

    public static function sansAccents(string $s): string
    {
        if (class_exists(\Normalizer::class)) {
            $s = (string) \Normalizer::normalize($s, \Normalizer::FORM_D);
            return (string) preg_replace('/\p{Mn}+/u', '', $s);
        }
        return strtr($s, ['É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'À' => 'A', 'Â' => 'A', 'Ç' => 'C', 'Î' => 'I', 'Ï' => 'I', 'Ô' => 'O', 'Û' => 'U', 'Ù' => 'U', 'Ü' => 'U']);
    }

    private static function propre(string $s): ?string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', str_replace(['…', '’', '_'], ' ', $s)));
        return $s === '' ? null : mb_substr($s, 0, 120);
    }

    private static function iso(int $a, int $m, int $j): ?string
    {
        return checkdate($m, $j, $a) && $a >= 2000 && $a <= 2100 ? sprintf('%04d-%02d-%02d', $a, $m, $j) : null;
    }
}
