<?php
declare(strict_types=1);

namespace Ascs\Ged;

/**
 * Texte d'un PDF, pour y chercher des montants. Utilise pdftotext (poppler) quand le serveur l'a et permet exec(),
 * sinon une lecture simple des flux de texte (suffisante pour les factures produites par un logiciel).
 * Un PDF scanné (image seule) ne donne aucun texte : il reste rapprochable par son nom et sa date.
 */
final class PdfTexte
{
    public static function texte(string $pdf): string
    {
        if (!str_starts_with(ltrim(substr($pdf, 0, 1024)), '%PDF')) {
            return '';
        }
        $t = self::pdftotext($pdf);
        return $t ?? self::lectureSimple($pdf);
    }

    /** Montants écrits à la française (1 234,56 ; 1234,56) ou à l'anglaise (1234.56), positifs, sans doublon. @return list<float> */
    public static function montants(string $texte, int $max = 40): array
    {
        $out = [];
        if (preg_match_all('/(?<![\d,.])(\d{1,3}(?:[ \x{00A0}\x{202F}.]\d{3})+|\d{1,6})[,.](\d{2})(?![\d])(?![.,]\d)/u', $texte, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $v = round((float) (preg_replace('/[^\d]/u', '', $x[1]) . '.' . $x[2]), 2);
                if ($v > 0 && $v < 1000000) {
                    $out[number_format($v, 2, '.', '')] = $v;
                }
                if (count($out) >= $max) {
                    break;
                }
            }
        }
        return array_values($out);
    }

    private static function pdftotext(string $pdf): ?string
    {
        static $bin = false;
        if ($bin === false) {
            $bin = null;
            $off = array_map('trim', explode(',', (string) ini_get('disable_functions')));
            if (function_exists('exec') && !in_array('exec', $off, true)) {
                foreach (['/usr/bin/pdftotext', '/usr/local/bin/pdftotext'] as $b) {
                    if (@is_executable($b)) {
                        $bin = $b;
                        break;
                    }
                }
            }
        }
        if ($bin === null) {
            return null;
        }
        $f = tempnam(sys_get_temp_dir(), 'ged');
        if ($f === false) {
            return null;
        }
        try {
            file_put_contents($f, $pdf);
            $lignes = [];
            $code = 1;
            @exec(escapeshellarg($bin) . ' -q -layout -l 5 ' . escapeshellarg($f) . ' - 2>/dev/null', $lignes, $code);
            return $code === 0 ? implode("\n", $lignes) : null;
        } finally {
            @unlink($f);
        }
    }

    /** Lecture des flux (compressés FlateDecode ou non) : chaînes des opérateurs Tj / TJ / ' / ". */
    public static function lectureSimple(string $pdf): string
    {
        $texte = [];
        if (!preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m)) {
            return '';
        }
        foreach (array_slice($m[1], 0, 200) as $flux) {
            $d = @gzuncompress($flux);
            if ($d === false) {
                $d = @gzinflate(substr($flux, 2));
            }
            if ($d === false) {
                $d = $flux;
            }
            if (!str_contains($d, 'Tj') && !str_contains($d, 'TJ')) {
                continue;
            }
            if (preg_match_all('/\[(.*?)\]\s*TJ|\((.*?)(?<!\\\\)\)\s*(?:Tj|\'|")/s', $d, $t, PREG_SET_ORDER)) {
                foreach ($t as $x) {
                    if (($x[1] ?? '') !== '') {
                        preg_match_all('/\((.*?)(?<!\\\\)\)/s', $x[1], $s);
                        $texte[] = implode('', array_map([self::class, 'chaine'], $s[1]));
                    } else {
                        $texte[] = self::chaine($x[2] ?? '');
                    }
                }
            }
        }
        return mb_strcut(implode("\n", $texte), 0, 200000);
    }

    private static function chaine(string $s): string
    {
        $s = preg_replace_callback('/\\\\([0-7]{1,3})/', static fn ($o) => chr(octdec($o[1]) & 255), $s) ?? $s;
        $s = strtr($s, ['\\n' => "\n", '\\r' => '', '\\t' => ' ', '\\(' => '(', '\\)' => ')', '\\\\' => '\\']);
        return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
}
