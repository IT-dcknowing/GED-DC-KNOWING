<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Codes générés automatiquement (02/12/2026) : trois premières lettres du nom, en majuscules et
 * sans accent, suivies d'un numéro à deux chiffres au moins : « Transformation digitale » donne
 * TRA-01, puis TRA-02 si TRA-01 est déjà pris ; « ABS Corporation » donne ABS-01.
 *
 * Un premier mot de moins de trois lettres est complété par les mots suivants (« La Poste » : LAP).
 * Aucun code n'est saisi : il ne se modifie plus ensuite, car il sert au nommage et au journal.
 */
final class CodeGenerator
{
    /**
     * @param  callable(string): bool  $taken  vrai si le code est déjà utilisé
     */
    public static function next(string $label, callable $taken): string
    {
        $prefix = self::prefix($label);

        for ($number = 1; ; $number++) {
            $code = $prefix.'-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);

            if (! $taken($code)) {
                return $code;
            }
        }
    }

    public static function prefix(string $label): string
    {
        $words = preg_split('/[^A-Z0-9]+/', mb_strtoupper(Str::ascii($label)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $prefix = '';

        foreach ($words as $word) {
            $prefix .= substr($word, 0, 3 - strlen($prefix));

            if (strlen($prefix) >= 3) {
                break;
            }
        }

        return str_pad($prefix, 3, 'X');
    }
}
