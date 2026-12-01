<?php

namespace App\Services\Documents\Processing;

/**
 * Résultat d'une analyse antivirus (décision T1).
 */
final class ScanResult
{
    public const CLEAN = 'sain';

    public const INFECTED = 'infecte';

    public const NOT_SCANNED = 'non_analyse';

    private function __construct(
        public readonly string $status,
        public readonly ?string $signature = null,
        public readonly ?string $error = null,
    ) {}

    public static function clean(): self
    {
        return new self(self::CLEAN);
    }

    public static function infected(string $signature): self
    {
        return new self(self::INFECTED, mb_substr($signature, 0, 120));
    }

    public static function unavailable(string $error): self
    {
        return new self(self::NOT_SCANNED, null, mb_substr($error, 0, 200));
    }

    public function isInfected(): bool
    {
        return $this->status === self::INFECTED;
    }
}
