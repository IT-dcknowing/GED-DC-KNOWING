<?php

namespace App\Services\Documents\Processing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Valeurs comptables proposées à partir du texte extrait (décision T4) : règles locales, aucun envoi
 * à l'extérieur. Les valeurs ne sont qu'une proposition : l'utilisateur les accepte (ou non) dans la
 * fiche du document.
 *
 * - Date : la première date plausible proche d'un mot « date », « facture du », « émis le »…, sinon
 *   la première date plausible (années 2000 à l'an prochain).
 * - Montant (FCFA, entier) : sur une ligne « net à payer », « total TTC », « total », « montant »
 *   (dans cet ordre de priorité), sinon le plus grand montant suivi de FCFA, XOF ou F CFA.
 * - Tiers : un tiers déjà connu dans la compagnie dont le nom figure dans le texte (le plus long).
 */
class FieldSuggester
{
    private const MONTHS = [
        'janvier' => 1, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6,
        'juillet' => 7, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'decembre' => 12,
    ];

    private const AMOUNT_KEYWORDS = ['net a payer', 'total ttc', 'montant ttc', 'total a payer', 'total', 'montant'];

    /**
     * @param  list<string>  $knownTiers
     * @return array{document_date?: string, amount?: int, tiers?: string}
     */
    public function suggest(string $text, array $knownTiers = []): array
    {
        $plain = mb_strtolower(Str::ascii($text));
        $suggestions = [];

        if ($date = $this->date($plain)) {
            $suggestions['document_date'] = $date;
        }

        if (($amount = $this->amount($plain)) !== null) {
            $suggestions['amount'] = $amount;
        }

        if ($tiers = $this->tiers($plain, $knownTiers)) {
            $suggestions['tiers'] = $tiers;
        }

        return $suggestions;
    }

    private function date(string $text): ?string
    {
        $months = implode('|', array_keys(self::MONTHS));
        $pattern = '/(?<![0-9])(?:(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})|(\d{4})-(\d{2})-(\d{2})|(\d{1,2})(?:er)? ('.$months.') (\d{4}))(?![0-9])/';
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $first = null;

        foreach ($matches as $m) {
            $date = $this->toDate($m);

            if ($date === null) {
                continue;
            }

            $before = substr($text, max(0, $m[0][1] - 40), min(40, $m[0][1]));

            if (preg_match('/(date|facture du|emise? le|du|le)\s*:?\s*$/', $before)) {
                return $date;
            }

            $first ??= $date;
        }

        return $first;
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $m
     */
    private function toDate(array $m): ?string
    {
        $v = fn (int $i) => isset($m[$i]) && $m[$i][0] !== '' ? $m[$i][0] : null;

        [$day, $month, $year] = match (true) {
            $v(1) !== null => [(int) $v(1), (int) $v(2), (int) $v(3)],
            $v(4) !== null => [(int) $v(6), (int) $v(5), (int) $v(4)],
            default => [(int) $v(7), self::MONTHS[$v(8)] ?? 0, (int) $v(9)],
        };

        if (! checkdate($month, $day, $year) || $year < 2000 || $year > (int) date('Y') + 1) {
            return null;
        }

        return CarbonImmutable::create($year, $month, $day)->toDateString();
    }

    private function amount(string $text): ?int
    {
        $number = '(\d{1,3}(?:[ .\x{00A0}\x{202F}]\d{3})+|\d{3,12})(?:,\d{1,2})?';

        foreach (self::AMOUNT_KEYWORDS as $keyword) {
            if (preg_match_all('/'.preg_quote($keyword, '/').'[^\n\d]{0,30}'.$number.'/u', $text, $m)) {
                $values = array_filter(array_map(fn ($s) => $this->toInt($s), $m[1]));

                if ($values !== []) {
                    return max($values);
                }
            }
        }

        if (preg_match_all('/'.$number.'\s*(?:f\s?cfa|fcfa|xof|cfa)/u', $text, $m)) {
            $values = array_filter(array_map(fn ($s) => $this->toInt($s), $m[1]));

            return $values === [] ? null : max($values);
        }

        return null;
    }

    private function toInt(string $value): ?int
    {
        $digits = preg_replace('/\D/', '', $value);

        if ($digits === '' || strlen($digits) > 12) {
            return null;
        }

        $amount = (int) $digits;

        return $amount > 0 ? $amount : null;
    }

    /**
     * @param  list<string>  $knownTiers
     */
    private function tiers(string $text, array $knownTiers): ?string
    {
        $best = null;

        foreach ($knownTiers as $tiers) {
            $needle = mb_strtolower(Str::ascii(trim($tiers)));

            if (mb_strlen($needle) < 3) {
                continue;
            }

            if (preg_match('/(?<![a-z0-9])'.preg_quote($needle, '/').'(?![a-z0-9])/', $text) && ($best === null || mb_strlen($tiers) > mb_strlen($best))) {
                $best = $tiers;
            }
        }

        return $best;
    }
}
