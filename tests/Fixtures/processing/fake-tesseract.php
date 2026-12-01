<?php

// Faux Tesseract pour les tests (décision T6) : lit l'image sur l'entrée standard, comme le vrai
// (« tesseract stdin stdout »), et renvoie un texte reconnaissable. Aucun fichier n'est écrit.
$image = stream_get_contents(STDIN);

if ($image === false || $image === '' || ($argv[1] ?? '') !== 'stdin' || ($argv[2] ?? '') !== 'stdout') {
    fwrite(STDERR, "usage : tesseract stdin stdout\n");
    exit(1);
}

echo "Releve bancaire SGBCI\nSolde final au 31/03/2026 : 1 250 000 FCFA\n";
