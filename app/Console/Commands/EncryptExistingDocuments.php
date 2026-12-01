<?php

namespace App\Console\Commands;

use App\Enums\AuditEvent;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\Documents\Crypto\DocumentCipher;
use App\Services\Organisation\DocumentStorageService;
use App\Services\Security\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Migration des fichiers déposés avant le chiffrement (exigence du 01/12/2026, choix 5).
 *
 * Pour chaque version « none » : chiffrement vers un nouveau fichier, vérification par
 * déchiffrement complet (SHA-256 et taille identiques à l'original), mise à jour de la base,
 * puis suppression de l'original en clair. En cas d'écart, l'original est conservé intact.
 * Rejouable : les versions déjà chiffrées sont ignorées.
 *
 * Faire une sauvegarde de la base et du dossier storage/app/private avant de lancer la commande.
 */
class EncryptExistingDocuments extends Command
{
    protected $signature = 'ged:documents-encrypt
        {--dry-run : Liste les versions à chiffrer sans rien modifier}
        {--keep-originals : Conserve les fichiers en clair après vérification (déconseillé)}';

    protected $description = 'Chiffre les fichiers documentaires déposés avant la mise en place du chiffrement';

    public function handle(DocumentCipher $cipher, DocumentStorageService $storage, AuditLogger $audit): int
    {
        $query = DocumentVersion::query()->where(fn ($q) => $q->where('encryption', 'none')->orWhereNull('encryption'));
        $total = (clone $query)->count();

        $this->components->info("Versions en clair à chiffrer : {$total}.");

        if ($total === 0) {
            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $query->orderBy('id')->each(function (DocumentVersion $version) use ($storage) {
                $present = is_file($storage->absolutePath($version->storage_path)) ? 'présent' : 'INTROUVABLE';
                $this->line("  version {$version->id} (document {$version->document_id}, v{$version->version_number}, {$version->size_bytes} octets) : fichier {$present}");
            });

            return self::SUCCESS;
        }

        $done = 0;
        $failed = 0;
        $disk = Storage::disk(DocumentStorageService::DISK);

        $query->orderBy('id')->each(function (DocumentVersion $version) use ($cipher, $storage, $disk, &$done, &$failed) {
            try {
                $this->encryptOne($version, $cipher, $storage, $disk);
                $done++;
            } catch (Throwable $e) {
                $failed++;
                $this->components->error("Version {$version->id} : ".$e->getMessage());
            }
        });

        $audit->log(AuditEvent::DocumentsEncrypted, $failed === 0, details: [
            'encrypted' => $done,
            'failed' => $failed,
            'originals_kept' => (bool) $this->option('keep-originals'),
        ]);

        $this->components->info("{$done} version(s) chiffrée(s), {$failed} échec(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function encryptOne(DocumentVersion $version, DocumentCipher $cipher, DocumentStorageService $storage, $disk): void
    {
        $source = $storage->absolutePath($version->storage_path);

        if (! is_file($source)) {
            throw new \RuntimeException('fichier introuvable, version laissée en l\'état.');
        }

        $sha256 = (string) hash_file('sha256', $source);
        $size = (int) filesize($source);

        if ($version->sha256 !== null && ! hash_equals((string) $version->sha256, $sha256)) {
            throw new \RuntimeException('le fichier ne correspond plus à l\'empreinte enregistrée au dépôt, version laissée en l\'état.');
        }

        $companyId = (int) ($version->company_id
            ?? Document::query()->withoutGlobalScopes()->whereKey($version->document_id)->value('company_id'));

        if ($companyId === 0) {
            throw new \RuntimeException('compagnie du document introuvable.');
        }

        $path = 'documents/'.$companyId.'/'.Str::uuid()->toString().'.gedenc';
        $disk->makeDirectory('documents/'.$companyId);

        try {
            $keys = $cipher->encryptFile($source, $disk->path($path), $companyId, $path);

            // Vérification complète avant de toucher à l'original.
            $context = hash_init('sha256');
            $restored = 0;
            $cipher->decryptFile($disk->path($path), $keys['key_id'], $keys['wrapped_key'], $companyId, $path, function (string $chunk) use ($context, &$restored) {
                hash_update($context, $chunk);
                $restored += strlen($chunk);
            });

            if (! hash_equals($sha256, hash_final($context)) || $restored !== $size) {
                throw new \RuntimeException('la vérification après chiffrement a échoué, original conservé.');
            }

            $hmac = $cipher->contentHmac($source, $companyId);
            $original = $version->storage_path;

            DB::transaction(fn () => $version->forceFill([
                'company_id' => $companyId,
                'storage_path' => $path,
                'encryption' => DocumentCipher::FORMAT,
                'key_id' => $keys['key_id'],
                'wrapped_key' => $keys['wrapped_key'],
                'content_hmac' => $hmac,
                'sha256' => null,
                'size_bytes' => $size,
            ])->save());
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }

        if (! $this->option('keep-originals')) {
            $disk->delete($original);
        }

        $this->line("  version {$version->id} chiffrée.");
    }
}
