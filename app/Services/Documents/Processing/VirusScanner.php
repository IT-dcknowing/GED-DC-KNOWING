<?php

namespace App\Services\Documents\Processing;

/**
 * Antivirus (décision T1) : analyse un contenu fourni en flux, sans fichier sur le disque.
 */
interface VirusScanner
{
    /**
     * @param  iterable<string>  $chunks  contenu en clair, morceau par morceau
     */
    public function scan(iterable $chunks): ScanResult;
}
