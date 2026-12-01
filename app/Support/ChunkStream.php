<?php

namespace App\Support;

use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Flux PSR-7 en lecture seule alimenté par un générateur de morceaux (contenu déchiffré d'un
 * document). Sert au ZIP en flux : rien n'est jamais écrit sur le disque, la mémoire reste bornée
 * à un bloc.
 */
final class ChunkStream implements StreamInterface
{
    private string $buffer = '';

    private int $position = 0;

    private bool $finished = false;

    /**
     * @param  \Generator<int, string>  $chunks
     */
    public function __construct(private ?\Generator $chunks) {}

    public function read(int $length): string
    {
        while (strlen($this->buffer) < $length && ! $this->finished) {
            $this->pull();
        }

        $out = substr($this->buffer, 0, $length);
        $this->buffer = (string) substr($this->buffer, strlen($out));
        $this->position += strlen($out);

        return $out;
    }

    public function eof(): bool
    {
        if ($this->buffer === '' && ! $this->finished) {
            $this->pull();
        }

        return $this->buffer === '' && $this->finished;
    }

    public function getContents(): string
    {
        $out = '';

        while (! $this->eof()) {
            $out .= $this->read(1048576);
        }

        return $out;
    }

    public function __toString(): string
    {
        return $this->getContents();
    }

    public function close(): void
    {
        $this->chunks = null;
        $this->finished = true;
        $this->buffer = '';
    }

    public function detach()
    {
        $this->close();

        return null;
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function tell(): int
    {
        return $this->position;
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('Flux non positionnable.');
    }

    public function rewind(): void
    {
        throw new RuntimeException('Flux non positionnable.');
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('Flux en lecture seule.');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function getMetadata(?string $key = null)
    {
        return $key === null ? [] : null;
    }

    private function pull(): void
    {
        if ($this->chunks === null || ! $this->chunks->valid()) {
            $this->finished = true;

            return;
        }

        $this->buffer .= $this->chunks->current();
        $this->chunks->next();
    }
}
