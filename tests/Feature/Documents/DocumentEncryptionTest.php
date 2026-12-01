<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditEvent;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Company;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\Documents\Crypto\DocumentCipher;
use App\Services\Documents\Crypto\DocumentIntegrityException;
use App\Services\Documents\Crypto\KeyProvider;
use App\Services\Organisation\DocumentStorageService;
use App\Services\Organisation\ExerciseService;
use App\Services\Organisation\FolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Chiffrement des documents au repos (exigence de sécurité du 01/12/2026) : fichiers illisibles
 * sur le disque, restitution identique après contrôle des droits, intégrité, isolation entre
 * compagnies, rotation des clés et migration des fichiers antérieurs.
 */
class DocumentEncryptionTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private const SECRET = 'CONTENU-CONFIDENTIEL-0123456789';

    private Department $compta;

    private Client $client;

    private User $collaborator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
        Storage::fake('local');

        $this->compta = Department::create(['code' => 'DEP-01', 'name' => 'Comptabilité', 'is_active' => true]);
        app(FolderService::class)->ensureCabinetTree();
        $this->client = Client::create(['code' => 'CLI-0042', 'name' => 'KANGA DISTRIBUTION', 'is_active' => true]);
        $this->client->departments()->attach($this->compta->id);
        app(FolderService::class)->createForClient($this->client);
        app(ExerciseService::class)->open($this->client, 2026, null);
        $this->collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]);
    }

    private function content(string $body = self::SECRET): string
    {
        return "%PDF-1.4\n% {$body}\n".str_repeat("ligne de test du relevé\n", 40)."%%EOF\n";
    }

    private function deposit(string $content, string $name = 'releve.pdf'): Document
    {
        $id = $this->actingAs($this->collaborator)->post('/api/v1/documents', [
            'space' => 'client',
            'client_id' => $this->client->id,
            'document_type_id' => DocumentType::query()->where('code', 'REL-BQ')->value('id'),
            'exercise' => 2026,
            'document_date' => '2026-03-31',
            'tiers' => 'SGBCI',
            'label' => 'Relevé mars',
            'files' => [UploadedFile::fake()->createWithContent($name, $content)],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.0.id');

        return Document::query()->findOrFail($id);
    }

    private function download(Document $document)
    {
        return $this->actingAs($this->collaborator)->get("/api/v1/documents/{$document->id}/download", ['Accept' => 'application/json']);
    }

    public function test_the_stored_file_is_encrypted_and_reveals_nothing(): void
    {
        $document = $this->deposit($this->content());
        $version = DocumentVersion::query()->findOrFail($document->current_version_id);
        $raw = Storage::disk('local')->get($version->storage_path);

        $this->assertStringStartsWith("GEDENC1\0", $raw);
        $this->assertStringNotContainsString(self::SECRET, $raw);
        $this->assertStringNotContainsString('%PDF', $raw);
        $this->assertStringEndsWith('.gedenc', $version->storage_path);
        $this->assertSame(DocumentCipher::FORMAT, $version->encryption);
        $this->assertSame('test1', $version->key_id);
        $this->assertNotEmpty($version->wrapped_key);
        $this->assertSame(64, strlen((string) $version->content_hmac));
        $this->assertNull($version->sha256);
        $this->assertSame($document->company_id, $version->company_id);

        // Jamais exposés par l'API.
        $this->assertArrayNotHasKey('wrapped_key', $version->toArray());
        $this->assertArrayNotHasKey('storage_path', $version->toArray());
        $json = $this->actingAs($this->collaborator)->getJson("/api/v1/documents/{$document->id}/versions")->assertOk()->getContent();
        $this->assertStringNotContainsString('wrapped_key', $json);
        $this->assertStringNotContainsString((string) $version->wrapped_key, $json);
    }

    public function test_download_and_preview_return_the_original_bytes(): void
    {
        $content = $this->content();
        $document = $this->deposit($content);

        $response = $this->download($document)->assertOk();
        $this->assertSame($content, $response->streamedContent());
        $this->assertSame((string) strlen($content), $response->headers->get('Content-Length'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $preview = $this->actingAs($this->collaborator)->get("/api/v1/documents/{$document->id}/preview")->assertOk();
        $this->assertSame($content, $preview->streamedContent());
        $this->assertSame('application/pdf', $preview->headers->get('Content-Type'));
    }

    public function test_a_file_spanning_many_blocks_is_restored_exactly(): void
    {
        config(['documents.chunk_size' => 64]);
        $content = $this->content().random_bytes(1000);
        $document = $this->deposit($content);

        $this->assertSame($content, $this->download($document)->assertOk()->streamedContent());

        // Contenu exactement multiple de la taille des blocs : dernier bloc correctement marqué.
        $exact = substr($this->content('exact'), 0, 64 * 12);
        $this->assertSame(768, strlen($exact));
        $other = $this->deposit($exact, 'exact.pdf');
        $this->assertSame($exact, $this->download($other)->assertOk()->streamedContent());
    }

    public function test_a_tampered_file_is_refused_and_logged(): void
    {
        $document = $this->deposit($this->content());
        $version = DocumentVersion::query()->findOrFail($document->current_version_id);
        $raw = Storage::disk('local')->get($version->storage_path);
        $raw[40] = chr(ord($raw[40]) ^ 0x01);
        Storage::disk('local')->put($version->storage_path, $raw);

        $this->download($document)->assertStatus(409)->assertJsonPath('code', 'FILE_INTEGRITY');
        $this->actingAs($this->collaborator)->get("/api/v1/documents/{$document->id}/preview", ['Accept' => 'application/json'])
            ->assertStatus(409);

        $log = AuditLog::query()->where('event', AuditEvent::DocumentIntegrityFailed)->latest('id')->firstOrFail();
        $this->assertSame('failure', $log->result);
        $this->assertSame('test1', $log->details['key_id']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($log->details));
        $this->assertStringNotContainsString((string) $version->wrapped_key, json_encode($log->details));
        $this->assertSame(0, AuditLog::query()->where('event', AuditEvent::DocumentDownloaded)->count());
    }

    public function test_a_truncated_file_is_detected(): void
    {
        config(['documents.chunk_size' => 64]);
        $document = $this->deposit($this->content());
        $version = DocumentVersion::query()->findOrFail($document->current_version_id);
        $path = Storage::disk('local')->path($version->storage_path);
        $raw = (string) file_get_contents($path);

        // Dernier bloc retiré : chaque bloc restant est valide, mais la fin manque.
        file_put_contents($path, substr($raw, 0, strlen($raw) - 30));

        $this->expectException(DocumentIntegrityException::class);
        app(DocumentStorageService::class)->stream($version->setRelation('document', $document), fn () => null);
    }

    public function test_swapping_files_between_versions_is_detected(): void
    {
        $first = $this->deposit($this->content('premier'));
        $second = $this->deposit($this->content('second'), 'autre.pdf');
        $a = DocumentVersion::query()->findOrFail($first->current_version_id);
        $b = DocumentVersion::query()->findOrFail($second->current_version_id);

        // Le fichier de B remplace celui de A sur le disque.
        Storage::disk('local')->put($a->storage_path, Storage::disk('local')->get($b->storage_path));

        $this->download($first)->assertStatus(409)->assertJsonPath('code', 'FILE_INTEGRITY');
        $this->assertSame($this->content('second'), $this->download($second)->assertOk()->streamedContent());
    }

    public function test_a_file_cannot_be_decrypted_in_the_context_of_another_company(): void
    {
        $document = $this->deposit($this->content());
        $version = DocumentVersion::query()->findOrFail($document->current_version_id);
        $other = Company::create(['name' => 'AUTRE CABINET', 'slug' => 'autre', 'code' => 'AUT', 'is_active' => true]);

        $this->expectException(DocumentIntegrityException::class);
        app(DocumentCipher::class)->decryptFile(
            Storage::disk('local')->path($version->storage_path),
            (string) $version->key_id,
            (string) $version->wrapped_key,
            $other->id,
            $version->storage_path,
            fn () => null,
        );
    }

    public function test_a_user_of_another_company_cannot_reach_the_file(): void
    {
        $document = $this->deposit($this->content());
        $other = Company::create(['name' => 'AUTRE CABINET', 'slug' => 'autre', 'code' => 'AUT', 'is_active' => true]);
        $stranger = $this->makeUser(RoleName::Collaborator, ['company_id' => $other->id]);

        $this->actingAs($stranger)->getJson("/api/v1/documents/{$document->id}/download")->assertNotFound();
        $this->actingAs($stranger)->getJson("/api/v1/documents/{$document->id}/preview")->assertNotFound();
    }

    public function test_the_same_file_is_still_detected_as_a_duplicate(): void
    {
        $content = $this->content();
        $document = $this->deposit($content);

        $this->actingAs($this->collaborator)->post('/api/v1/documents', [
            'space' => 'client',
            'client_id' => $this->client->id,
            'document_type_id' => DocumentType::query()->where('code', 'REL-BQ')->value('id'),
            'exercise' => 2026,
            'document_date' => '2026-03-31',
            'files' => [UploadedFile::fake()->createWithContent('copie.pdf', $content)],
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors(['files' => 'déjà été déposé']);

        $this->actingAs($this->collaborator)->post("/api/v1/documents/{$document->id}/versions", [
            'file' => UploadedFile::fake()->createWithContent('releve.pdf', $content),
            'note' => 'Même fichier redéposé',
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'identique à la version courante']);
    }

    public function test_key_rotation_rewraps_keys_and_keeps_access(): void
    {
        $content = $this->content();
        $document = $this->deposit($content);
        $before = DocumentVersion::query()->findOrFail($document->current_version_id);
        $raw = Storage::disk('local')->get($before->storage_path);

        config(['documents.active_key' => 'test2']);
        $this->artisan('ged:keys-rotate')->assertSuccessful();

        $after = $before->fresh();
        $this->assertSame('test2', $after->key_id);
        $this->assertNotSame($before->wrapped_key, $after->wrapped_key);
        $this->assertSame($raw, Storage::disk('local')->get($after->storage_path));
        $this->assertSame($content, $this->download($document)->assertOk()->streamedContent());
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::DocumentKeysRotated)->count());

        // Rejouable sans effet.
        $this->artisan('ged:keys-rotate')->assertSuccessful();
        $this->assertSame($after->wrapped_key, $after->fresh()->wrapped_key);
    }

    /**
     * Ramène une version à l'état d'avant le chiffrement : fichier en clair et SHA-256.
     */
    private function makeLegacy(Document $document, string $content): DocumentVersion
    {
        $version = DocumentVersion::query()->findOrFail($document->current_version_id);
        Storage::disk('local')->delete($version->storage_path);
        $path = 'documents/'.$document->company_id.'/ancien-fichier.pdf';
        Storage::disk('local')->put($path, $content);
        $version->forceFill([
            'storage_path' => $path, 'encryption' => 'none', 'key_id' => null, 'wrapped_key' => null,
            'content_hmac' => null, 'sha256' => hash('sha256', $content), 'company_id' => null,
        ])->save();

        return $version;
    }

    public function test_existing_plain_files_are_migrated_without_loss(): void
    {
        $content = $this->content();
        $document = $this->deposit($content);
        $version = $this->makeLegacy($document, $content);

        // Fichier antérieur lisible pendant la période de migration.
        $this->assertSame($content, $this->download($document)->assertOk()->streamedContent());

        $this->artisan('ged:documents-encrypt', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('local')->assertExists('documents/'.$document->company_id.'/ancien-fichier.pdf');
        $this->assertSame('none', $version->fresh()->encryption);

        $this->artisan('ged:documents-encrypt')->assertSuccessful();

        $migrated = $version->fresh();
        $this->assertSame(DocumentCipher::FORMAT, $migrated->encryption);
        $this->assertSame($document->company_id, $migrated->company_id);
        $this->assertNull($migrated->sha256);
        $this->assertNotNull($migrated->content_hmac);
        Storage::disk('local')->assertMissing('documents/'.$document->company_id.'/ancien-fichier.pdf');
        $this->assertStringNotContainsString(self::SECRET, Storage::disk('local')->get($migrated->storage_path));
        $this->assertSame($content, $this->download($document)->assertOk()->streamedContent());
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::DocumentsEncrypted)->count());

        // Rejouable : rien à faire.
        $this->artisan('ged:documents-encrypt')->expectsOutputToContain('Versions en clair à chiffrer : 0')->assertSuccessful();
        $this->artisan('ged:documents-verify')->assertSuccessful();
    }

    public function test_a_plain_file_that_no_longer_matches_its_fingerprint_is_left_untouched(): void
    {
        $content = $this->content();
        $document = $this->deposit($content);
        $version = $this->makeLegacy($document, $content);
        Storage::disk('local')->put($version->storage_path, $content.'modifié');

        $this->artisan('ged:documents-encrypt')->assertFailed();

        $this->assertSame('none', $version->fresh()->encryption);
        $this->assertSame($content.'modifié', Storage::disk('local')->get($version->storage_path));
        $this->assertCount(1, Storage::disk('local')->files('documents/'.$document->company_id));
    }

    public function test_the_verify_command_reports_an_altered_file(): void
    {
        $document = $this->deposit($this->content());
        $version = DocumentVersion::query()->findOrFail($document->current_version_id);
        $raw = Storage::disk('local')->get($version->storage_path);
        $raw[strlen($raw) - 3] = chr(ord($raw[strlen($raw) - 3]) ^ 0xFF);
        Storage::disk('local')->put($version->storage_path, $raw);

        $this->artisan('ged:documents-verify')->assertFailed();
    }

    public function test_a_missing_key_configuration_blocks_the_deposit_with_a_clear_error(): void
    {
        config(['documents.keys' => '']);

        try {
            app(KeyProvider::class)->activeKeyId();
            $this->fail('Une configuration absente doit être refusée.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('GED_DOCUMENT_KEYS', $e->getMessage());
        }

        config(['documents.keys' => 'test1:'.base64_encode('trop court')]);
        $this->expectException(RuntimeException::class);
        app(KeyProvider::class)->masterKey('test1');
    }

    public function test_encryption_never_overwrites_an_existing_file(): void
    {
        Storage::disk('local')->put('documents/source.bin', 'contenu');
        Storage::disk('local')->put('documents/existant.gedenc', 'NE PAS ECRASER');

        try {
            app(DocumentCipher::class)->encryptFile(
                Storage::disk('local')->path('documents/source.bin'),
                Storage::disk('local')->path('documents/existant.gedenc'),
                $this->defaultCompanyId(),
                'documents/existant.gedenc',
            );
            $this->fail('La destination existante doit être refusée.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('inaccessible', $e->getMessage());
        }

        $this->assertSame('NE PAS ECRASER', Storage::disk('local')->get('documents/existant.gedenc'));
    }

    public function test_the_key_generator_prints_a_valid_key_without_writing_it(): void
    {
        $env = base_path('.env');
        $before = is_file($env) ? md5_file($env) : null;

        $this->artisan('ged:keys-generate', ['--id' => 'k2027'])->expectsOutputToContain('k2027:')->assertSuccessful();
        $this->artisan('ged:keys-generate', ['--id' => 'mauvais id'])->assertFailed();

        $this->assertSame($before, is_file($env) ? md5_file($env) : null);
    }

    public function test_file_routes_are_rate_limited(): void
    {
        foreach (['api.v1.documents.preview', 'api.v1.documents.download', 'api.v1.documents.versions.download'] as $name) {
            $this->assertContains('throttle:document-files', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }

        $document = $this->deposit($this->content());
        for ($i = 0; $i < 120; $i++) {
            app(\Illuminate\Cache\RateLimiter::class)->hit(md5('document-files'.'document-files|'.$this->collaborator->id), 60);
        }

        $this->download($document)->assertStatus(429);
    }
}
