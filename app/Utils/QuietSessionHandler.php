<?php

namespace App\Utils;

use SessionHandlerInterface;

/**
 * PosInnova: saves nothing of its own. The session as it is stored at that moment is written back, which only
 * renews its time. One that was ended meanwhile (signed out) is not brought back. See Middleware\QuietBackgroundReads.
 */
class QuietSessionHandler implements SessionHandlerInterface
{
    public function __construct(protected SessionHandlerInterface $inner)
    {
    }

    public function open($path, $name): bool
    {
        return $this->inner->open($path, $name);
    }

    public function close(): bool
    {
        return $this->inner->close();
    }

    public function read($id): string|false
    {
        return $this->inner->read($id);
    }

    public function write($id, $data): bool
    {
        $stored = $this->inner->read($id);

        return $stored ? $this->inner->write($id, $stored) : true;
    }

    public function destroy($id): bool
    {
        return $this->inner->destroy($id);
    }

    public function gc($max): int|false
    {
        return $this->inner->gc($max);
    }
}
