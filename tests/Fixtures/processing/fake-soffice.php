<?php

// Faux LibreOffice pour les tests (décision T6) : vérifie qu'il travaille dans le dossier fourni
// (dossier en mémoire vive) et y dépose « document.pdf », copie du PDF indiqué par GED_FAKE_PDF.
$outdir = null;
$source = end($argv);

foreach ($argv as $i => $arg) {
    if ($arg === '--outdir') {
        $outdir = $argv[$i + 1] ?? null;
    }
}

if ($outdir === null || ! is_file($outdir.DIRECTORY_SEPARATOR.$source) || ! in_array('--headless', $argv, true)) {
    fwrite(STDERR, "appel inattendu\n");
    exit(1);
}

copy((string) getenv('GED_FAKE_PDF'), $outdir.DIRECTORY_SEPARATOR.'document.pdf');
