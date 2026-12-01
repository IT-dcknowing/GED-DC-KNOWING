<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Génère une clé maîtresse de 32 octets (base64) pour le chiffrement des documents.
 * La clé est seulement affichée : elle n'est écrite nulle part, et surtout pas dans le dépôt Git.
 */
class GenerateDocumentKey extends Command
{
    protected $signature = 'ged:keys-generate {--id= : Identifiant proposé pour la clé (lettres, chiffres, - et _)}';

    protected $description = 'Affiche une nouvelle clé de chiffrement des documents (à placer dans le .env ou le coffre de secrets)';

    public function handle(): int
    {
        $id = (string) ($this->option('id') ?: 'k'.now()->format('Ymd'));

        if (! preg_match('/^[A-Za-z0-9_-]{1,32}$/', $id)) {
            $this->components->error('Identifiant invalide : 1 à 32 caractères parmi lettres, chiffres, - et _.');

            return self::FAILURE;
        }

        $key = base64_encode(random_bytes(32));

        $this->line('Nouvelle clé maîtresse (à conserver dans un coffre de secrets, jamais dans Git) :');
        $this->newLine();
        $this->line($id.':'.$key);
        $this->newLine();
        $this->line('Ajoutez-la à GED_DOCUMENT_KEYS (séparateur : virgule), sans retirer les anciennes clés,');
        $this->line('puis indiquez « '.$id.' » dans GED_DOCUMENT_ACTIVE_KEY et lancez « php artisan ged:keys-rotate ».');

        return self::SUCCESS;
    }
}
