<?php

namespace App\Console\Commands;

use App\Enums\AuditEvent;
use App\Models\DocumentVersion;
use App\Services\Documents\Crypto\DocumentCipher;
use App\Services\Documents\Crypto\KeyProvider;
use App\Services\Security\AuditLogger;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rotation des clés maîtresses : chaque clé de fichier encore emballée avec une ancienne clé
 * maîtresse est ré-emballée avec la clé active. Les fichiers ne sont pas réécrits.
 * Rejouable : les versions déjà à jour sont ignorées.
 */
class RotateDocumentKeys extends Command
{
    protected $signature = 'ged:keys-rotate {--dry-run : Compte les versions concernées sans rien modifier}';

    protected $description = 'Ré-emballe les clés des fichiers avec la clé maîtresse active';

    public function handle(DocumentCipher $cipher, KeyProvider $keys, AuditLogger $audit): int
    {
        $active = $keys->activeKeyId();
        // Fichier, aperçu PDF d'un fichier Office et texte extrait (étape 3) : tout ce qui dépend
        // encore d'une ancienne clé maîtresse.
        $query = DocumentVersion::query()->where(fn ($q) => $q
            ->where(fn ($f) => $f->where('encryption', DocumentCipher::FORMAT)->where(fn ($k) => $k->where('key_id', '!=', $active)->orWhereNull('key_id')))
            ->orWhere(fn ($p) => $p->whereNotNull('preview_key_id')->where('preview_key_id', '!=', $active))
            ->orWhere(fn ($t) => $t->whereNotNull('extracted_text')->where('extracted_text', 'not like', 't1:'.$active.':%')));

        $total = (clone $query)->count();
        $this->components->info("Clé active : {$active}. Versions à ré-emballer : {$total}.");

        if ($this->option('dry-run') || $total === 0) {
            return self::SUCCESS;
        }

        $done = 0;
        $failed = 0;

        $query->with('document:id,company_id')->orderBy('id')->each(function (DocumentVersion $version) use ($cipher, &$done, &$failed) {
            try {
                $companyId = (int) ($version->company_id ?? $version->document?->company_id);
                $active = $cipher->activeKeyId();
                $changes = [];

                if ($version->isEncrypted() && $version->key_id !== $active) {
                    $changes += $cipher->rewrap((string) $version->wrapped_key, (string) $version->key_id, $companyId);
                }

                if ($version->preview_key_id !== null && $version->preview_key_id !== $active) {
                    $preview = $cipher->rewrap((string) $version->preview_wrapped_key, (string) $version->preview_key_id, $companyId);
                    $changes += ['preview_key_id' => $preview['key_id'], 'preview_wrapped_key' => $preview['wrapped_key']];
                }

                if ($version->extracted_text !== null && DocumentCipher::textKeyId($version->extracted_text) !== $active) {
                    $context = 'version:'.$version->id;
                    $changes['extracted_text'] = $cipher->encryptString($cipher->decryptString($version->extracted_text, $companyId, $context), $companyId, $context);
                }

                $version->forceFill($changes)->save();
                $done++;
            } catch (Throwable $e) {
                $failed++;
                $this->components->error("Version {$version->id} : ".$e->getMessage());
            }
        });

        $audit->log(AuditEvent::DocumentKeysRotated, $failed === 0, details: [
            'active_key' => $active,
            'rewrapped' => $done,
            'failed' => $failed,
        ]);

        $this->components->info("{$done} version(s) ré-emballée(s), {$failed} échec(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
