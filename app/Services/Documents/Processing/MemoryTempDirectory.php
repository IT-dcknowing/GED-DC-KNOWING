<?php

namespace App\Services\Documents\Processing;

use Illuminate\Support\Str;

/**
 * Dossier temporaire en mémoire vive (décision T2). Les outils qui exigent un fichier (LibreOffice,
 * pdftoppm) n'y écrivent que si le dossier est réellement en mémoire (tmpfs ou ramfs d'après
 * /proc/mounts), ou explicitement déclaré comme tel ; sinon ces traitements sont désactivés.
 */
class MemoryTempDirectory
{
    public function available(): bool
    {
        return $this->root() !== null;
    }

    /**
     * Exécute $work dans un sous-dossier unique, effacé ensuite quoi qu'il arrive.
     *
     * @template T
     *
     * @param  callable(string): T  $work
     * @return T
     */
    public function run(callable $work)
    {
        $root = $this->root();

        if ($root === null) {
            throw new \RuntimeException('Aucun dossier temporaire en mémoire vive : traitement désactivé.');
        }

        $dir = $root.DIRECTORY_SEPARATOR.'ged-'.Str::uuid()->toString();

        if (! @mkdir($dir, 0700) && ! is_dir($dir)) {
            throw new \RuntimeException('Dossier temporaire en mémoire impossible à créer.');
        }

        try {
            return $work($dir);
        } finally {
            $this->wipe($dir);
        }
    }

    private function root(): ?string
    {
        $path = config('processing.memory_tmp');

        if (! is_string($path) || $path === '' || ! is_dir($path) || ! is_writable($path)) {
            return null;
        }

        $real = (string) realpath($path);

        if (config('processing.memory_tmp_trusted')) {
            return $real;
        }

        return $this->isMemoryFilesystem($real) ? $real : null;
    }

    private function isMemoryFilesystem(string $path): bool
    {
        $mounts = @file('/proc/mounts', FILE_IGNORE_NEW_LINES);

        if ($mounts === false) {
            return false;
        }

        $best = null;
        $type = null;

        foreach ($mounts as $line) {
            $fields = explode(' ', $line);

            if (count($fields) < 3) {
                continue;
            }

            $mount = str_replace('\\040', ' ', $fields[1]);

            if (($path === $mount || str_starts_with($path, rtrim($mount, '/').'/')) && ($best === null || strlen($mount) > strlen($best))) {
                $best = $mount;
                $type = $fields[2];
            }
        }

        return in_array($type, ['tmpfs', 'ramfs'], true);
    }

    private function wipe(string $dir): void
    {
        foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            is_dir($file) ? $this->wipe($file) : @unlink($file);
        }

        @rmdir($dir);
    }
}
