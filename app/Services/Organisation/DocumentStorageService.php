<?php

namespace App\Services\Organisation;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stockage des fichiers déposés (lot 3.2, décisions Q-03, Q-04, D3).
 *
 * - Disque privé `local` (storage/app/private) : aucun fichier n'est servi directement, tout
 *   passe par l'API après contrôle des droits.
 * - Nom technique aléatoire, rangé par compagnie ; le nom lisible est en base.
 * - Liste blanche Q-04, 500 Mo au plus. Le contenu réel est contrôlé (type MIME détecté).
 */
class DocumentStorageService
{
    public const DISK = 'local';

    public const MAX_BYTES = 500 * 1024 * 1024;

    /** Extension => types MIME acceptés (détectés sur le contenu). */
    public const ALLOWED = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'tif' => ['image/tiff'],
        'tiff' => ['image/tiff'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'txt' => ['text/plain'],
    ];

    /**
     * Contrôle puis enregistre un fichier.
     *
     * @return array{storage_path: string, original_name: string, mime_type: string, extension: string, size_bytes: int, sha256: string}
     */
    public function store(UploadedFile $file, int $companyId): array
    {
        $extension = $this->check($file);
        $mime = $this->detectMime($file);
        $sha256 = (string) hash_file('sha256', $file->getRealPath());

        $path = Storage::disk(self::DISK)->putFileAs('documents/'.$companyId, $file, Str::uuid()->toString().'.'.$extension);

        return [
            'storage_path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => $mime,
            'extension' => $extension,
            'size_bytes' => (int) $file->getSize(),
            'sha256' => $sha256,
        ];
    }

    public function absolutePath(string $storagePath): string
    {
        return Storage::disk(self::DISK)->path($storagePath);
    }

    public function exists(string $storagePath): bool
    {
        return Storage::disk(self::DISK)->exists($storagePath);
    }

    /**
     * Retourne l'extension (en minuscules) si le fichier est accepté.
     */
    public function check(UploadedFile $file, ?int $maxBytes = null): string
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['files' => 'Le fichier n\'a pas pu être reçu.']);
        }

        $extension = strtolower($file->getClientOriginalExtension());

        if (! array_key_exists($extension, self::ALLOWED)) {
            throw ValidationException::withMessages([
                'files' => "Format refusé (.{$extension}). Formats acceptés : PDF, JPG, PNG, TIFF, DOCX, XLSX, DOC, XLS, ODT, ODS, CSV, TXT.",
            ]);
        }

        // Taille maximale réglée dans les Paramètres (S3), jamais au-delà du plafond Q-04.
        $max = min($maxBytes ?? self::MAX_BYTES, self::MAX_BYTES);

        if ($file->getSize() > $max) {
            throw ValidationException::withMessages(['files' => 'Le fichier dépasse la taille maximale autorisée ('.intdiv($max, 1024 * 1024).' Mo).']);
        }

        if ($file->getSize() === 0) {
            throw ValidationException::withMessages(['files' => 'Le fichier est vide.']);
        }

        if (! in_array($this->detectMime($file), self::ALLOWED[$extension], true)) {
            throw ValidationException::withMessages([
                'files' => "Le contenu du fichier ne correspond pas à son extension (.{$extension}).",
            ]);
        }

        return $extension;
    }

    /**
     * Type MIME lu dans le contenu du fichier (jamais déduit de l'extension ni de l'en-tête envoyé).
     */
    public function detectMime(UploadedFile $file): string
    {
        return (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
    }

    /**
     * Les formats qu'un navigateur affiche sans risque dans la visionneuse.
     */
    public static function previewable(string $mime): bool
    {
        return in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'text/plain', 'text/csv'], true);
    }
}
