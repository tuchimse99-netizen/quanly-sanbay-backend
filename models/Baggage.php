<?php
declare(strict_types=1);

/** Đại diện bản ghi hành lý gắn với một vé máy bay. */
final class Baggage
{
    public function __construct(
        public readonly ?int $ticketId,
        public readonly string $type,
        public readonly float $weight,
        public readonly string $status,
        public readonly ?string $note
    ) {
    }
}
