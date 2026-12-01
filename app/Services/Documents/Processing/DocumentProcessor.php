<?php

namespace App\Services\Documents\Processing;

use App\Enums\AuditEvent;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\Documents\Crypto\DocumentCipher;
use App\Services\Organisation\DocumentStorageService;
use App\Services\Organisation\NotificationService;
use App\Services\Security\AuditLogger;

/**
 * Traitement en arrière-plan d'une version (étape 3, décisions T1 à T6), lancé par la file
 * (ProcessDocumentVersion) après chaque dépôt, nouvelle version ou restauration :
 *
 * 1. antivirus si le fichier n'a pas pu être analysé au dépôt ; fichier infecté : bloqué, retiré de
 *    l'index, journalisé, Responsables GED prévenus ;
 * 2. aperçu PDF d'un fichier Office (LibreOffice, dossier en mémoire vive), chiffré comme un fichier ;
 * 3. texte extrait (en mémoire), stocké chiffré ; index de mots chiffrés si c'est la version courante ;
 * 4. valeurs comptables proposées (date, tiers, montant), jamais appliquées automatiquement.
 *
 * Rejouable : chaque étape déjà faite est sautée (sauf demande de retraitement complet).
 */
class DocumentProcessor
{
    public function __construct(
        private readonly DocumentStorageService $storage,
        private readonly VirusScanner $scanner,
        private readonly ExternalTools $tools,
        private readonly TextExtractor $extractor,
        private readonly FieldSuggester $suggester,
        private readonly TextIndex $index,
        private readonly DocumentCipher $cipher,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function process(DocumentVersion $version, bool $force = false): void
    {
        $document = Document::query()->withoutGlobalScopes()->find($version->document_id);

        if ($document === null || ! $this->storage->exists($version->storage_path)) {
            return;
        }

        $version->setRelation('document', $document);
        $companyId = (int) ($version->company_id ?? $document->company_id);

        // 1. Antivirus (T1) : seulement si l'analyse du dépôt n'a pas pu se faire.
        if ($version->scan_status === ScanResult::NOT_SCANNED || $force) {
            $result = $this->scanner->scan($this->storage->chunks($version));

            if ($result->status !== ScanResult::NOT_SCANNED) {
                $version->forceFill(['scan_status' => $result->status])->save();
            }

            if ($result->isInfected()) {
                $this->quarantine($document, $version, (string) $result->signature);

                return;
            }
        }

        if ($version->scan_status === ScanResult::INFECTED) {
            return;
        }

        if ($version->text_status !== 'en_attente' && ! $force) {
            return;
        }

        $tooLarge = (int) $version->size_bytes > (int) config('processing.max_parse_bytes', 50 * 1024 * 1024);
        $content = $tooLarge ? null : implode('', iterator_to_array($this->storage->chunks($version), false));
        $extension = strtolower((string) $version->extension);

        // 2. Aperçu PDF d'un fichier Office (T2).
        $previewPdf = null;

        if (in_array($extension, TextExtractor::OFFICE, true) && $content !== null) {
            $previewPdf = $this->officePreview($version, $content, $companyId, $force);
        }

        // 3. Texte extrait, chiffré, et index (T3).
        $result = $content === null
            ? ['status' => TextExtractor::TOO_LARGE, 'text' => null]
            : $this->extractor->extract($content, $extension, $previewPdf);
        $content = null;

        $suggestions = $result['text'] !== null
            ? $this->suggester->suggest($result['text'], $this->knownTiers($companyId))
            : [];

        $version->forceFill([
            'text_status' => $result['status'],
            'extracted_text' => $result['text'] !== null ? $this->cipher->encryptString($result['text'], $companyId, 'version:'.$version->id) : null,
            'suggested_fields' => $suggestions ?: null,
            'processed_at' => now(),
        ])->save();

        if ($document->current_version_id === $version->id) {
            $result['text'] !== null ? $this->index->replace($document, $result['text']) : $this->index->clear($document);
        }
    }

    private function officePreview(DocumentVersion $version, string $content, int $companyId, bool $force): ?string
    {
        if ($version->preview_storage_path !== null && ! $force) {
            return implode('', iterator_to_array($this->storage->previewChunks($version), false));
        }

        if (! $this->tools->officeAvailable()) {
            $version->forceFill(['preview_status' => 'indisponible'])->save();

            return null;
        }

        try {
            $pdf = $this->tools->officeToPdf($content, (string) $version->extension);
            $stored = $this->storage->storePreview($pdf, $companyId);
            $previous = $version->preview_storage_path;
            $version->forceFill([
                'preview_status' => 'disponible',
                'preview_storage_path' => $stored['path'],
                'preview_key_id' => $stored['key_id'],
                'preview_wrapped_key' => $stored['wrapped_key'],
                'preview_size_bytes' => $stored['size'],
            ])->save();

            if ($previous !== null && $previous !== $stored['path']) {
                $this->storage->delete($previous);
            }

            return $pdf;
        } catch (\Throwable $e) {
            report($e);
            $version->forceFill(['preview_status' => 'erreur'])->save();

            return null;
        }
    }

    private function quarantine(Document $document, DocumentVersion $version, string $signature): void
    {
        $this->index->clear($document);
        $version->forceFill(['text_status' => TextExtractor::NO_TEXT, 'extracted_text' => null, 'suggested_fields' => null, 'processed_at' => now()])->save();

        $this->audit->log(AuditEvent::DocumentVirusDetected, false, details: [
            'document' => $document->auditReference(),
            'version' => $version->version_number,
            'signature' => $signature,
            'moment' => 'analyse différée',
        ], companyId: (int) $document->company_id);

        $this->notifications->virusDetected($document, $signature);
    }

    /**
     * @return list<string>
     */
    private function knownTiers(int $companyId): array
    {
        return Document::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereNotNull('tiers')
            ->distinct()->limit(2000)->pluck('tiers')->all();
    }
}
