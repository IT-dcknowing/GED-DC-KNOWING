<?php

namespace App\Services\Documents\Processing;

use App\Models\Document;
use App\Services\Documents\Crypto\DocumentCipher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Index de recherche dans le contenu (décision T3) : chaque mot normalisé (minuscules, sans accents)
 * est remplacé par une empreinte HMAC propre à la compagnie. La base ne contient aucun mot lisible ;
 * une recherche trouve les mots entiers, tous présents dans le document.
 */
class TextIndex
{
    public function __construct(private readonly DocumentCipher $cipher) {}

    /**
     * Mots distincts d'un texte, normalisés (2 caractères au moins).
     *
     * @return list<string>
     */
    public static function words(string $text, ?int $limit = null): array
    {
        $normalized = mb_strtolower(Str::ascii($text));
        $words = preg_split('/[^a-z0-9]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $unique = [];

        foreach ($words as $word) {
            if (strlen($word) >= 2 && strlen($word) <= 60) {
                $unique[$word] = true;

                if ($limit !== null && count($unique) >= $limit) {
                    break;
                }
            }
        }

        return array_keys($unique);
    }

    /** Remplace l'index d'un document par les mots de sa version courante. */
    public function replace(Document $document, string $text): int
    {
        $companyId = (int) $document->company_id;
        $tokens = array_map(fn (string $w) => $this->cipher->wordToken($w, $companyId), self::words($text, (int) config('processing.max_tokens', 20000)));

        DB::transaction(function () use ($document, $companyId, $tokens) {
            DB::table('document_search_tokens')->where('document_id', $document->id)->delete();

            foreach (array_chunk($tokens, 500) as $chunk) {
                DB::table('document_search_tokens')->insert(array_map(fn (string $t) => [
                    'company_id' => $companyId,
                    'document_id' => $document->id,
                    'token' => $t,
                ], $chunk));
            }
        });

        return count($tokens);
    }

    public function clear(Document $document): void
    {
        DB::table('document_search_tokens')->where('document_id', $document->id)->delete();
    }

    /**
     * Sous-requête des documents dont le contenu contient TOUS les mots de $query (null : aucun mot
     * exploitable). À combiner avec la visibilité du compte, jamais utilisée seule.
     */
    public function matchingIds(string $query, int $companyId): ?\Illuminate\Database\Query\Builder
    {
        $words = array_slice(self::words($query), 0, 8);

        if ($words === []) {
            return null;
        }

        $tokens = array_map(fn (string $w) => $this->cipher->wordToken($w, $companyId), $words);

        return DB::table('document_search_tokens')->select('document_id')
            ->where('company_id', $companyId)->whereIn('token', $tokens)
            ->groupBy('document_id')->havingRaw('count(distinct token) = ?', [count($tokens)]);
    }

    /**
     * Restreint une requête de documents à ceux dont le contenu contient TOUS les mots de $query.
     * Aucun mot exploitable (moins de 2 caractères) : aucun résultat par le contenu.
     *
     * @param  Builder<Document>  $documents
     */
    public function whereContains(Builder $documents, string $query, int $companyId): bool
    {
        $words = array_slice(self::words($query), 0, 8);

        if ($words === []) {
            return false;
        }

        foreach ($words as $word) {
            $token = $this->cipher->wordToken($word, $companyId);
            $documents->whereIn('documents.id', fn ($q) => $q->select('document_id')->from('document_search_tokens')
                ->where('company_id', $companyId)->where('token', $token));
        }

        return true;
    }
}
