<?php

namespace App\Services\Documents\Processing;

use Throwable;

/**
 * ClamAV par le démon clamd, commande INSTREAM (décision T1) : le contenu est envoyé en flux sur
 * le socket (morceaux préfixés par leur longueur), jamais écrit dans un fichier. Démon absent,
 * désactivé ou en erreur : résultat « non analysé » (le fichier sera réanalysé plus tard).
 */
class ClamAvScanner implements VirusScanner
{
    /** clamd refuse les morceaux trop gros : 64 Ko par envoi. */
    private const FRAME = 65536;

    public function scan(iterable $chunks): ScanResult
    {
        if (! config('processing.clamav.enabled')) {
            return ScanResult::unavailable('Antivirus désactivé.');
        }

        $timeout = (int) config('processing.clamav.timeout', 30);
        $socket = @stream_socket_client((string) config('processing.clamav.socket'), $errno, $error, $timeout);

        if ($socket === false) {
            return ScanResult::unavailable('Antivirus injoignable : '.$error);
        }

        try {
            stream_set_timeout($socket, $timeout);
            $this->send($socket, "zINSTREAM\0");

            foreach ($chunks as $chunk) {
                foreach (str_split($chunk, self::FRAME) as $frame) {
                    if ($frame !== '') {
                        $this->send($socket, self::frame($frame));
                    }
                }
            }

            $this->send($socket, pack('N', 0));

            return self::parse((string) stream_get_contents($socket));
        } catch (Throwable $e) {
            return ScanResult::unavailable($e->getMessage());
        } finally {
            fclose($socket);
        }
    }

    /** Morceau INSTREAM : longueur sur 4 octets (gros-boutiste) puis données. */
    public static function frame(string $data): string
    {
        return pack('N', strlen($data)).$data;
    }

    /** Réponse de clamd : « stream: OK », « stream: <signature> FOUND » ou une erreur. */
    public static function parse(string $response): ScanResult
    {
        $response = trim($response, "\0 \r\n");

        if (preg_match('/^stream: OK$/', $response)) {
            return ScanResult::clean();
        }

        if (preg_match('/^stream: (.+) FOUND$/', $response, $m)) {
            return ScanResult::infected($m[1]);
        }

        return ScanResult::unavailable('Réponse de l\'antivirus : '.($response === '' ? 'vide' : $response));
    }

    /**
     * @param  resource  $socket
     */
    private function send($socket, string $data): void
    {
        $written = 0;

        while ($written < strlen($data)) {
            $result = fwrite($socket, substr($data, $written));

            if ($result === false || $result === 0) {
                throw new \RuntimeException('Envoi à l\'antivirus interrompu.');
            }

            $written += $result;
        }
    }
}
