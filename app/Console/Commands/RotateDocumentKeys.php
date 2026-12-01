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
        $query = DocumentVersion::query()
            ->where('encryption', DocumentCipher::FORMAT)
            ->where(fn ($q) => $q->where('key_id', '!=', $active)->orWhereNull('key_id'));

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
                $new = $cipher->rewrap((string) $version->wrapped_key, (string) $version->key_id, $companyId);
                $version->forceFill($new)->save();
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
