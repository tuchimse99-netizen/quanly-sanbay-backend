<?php
declare(strict_types=1);

/** Đại diện thông tin vé đã qua kiểm tra quy tắc ghế và giá. */
final class Ticket
{
    public function __construct(
        public readonly string $flightCode,
        public readonly string $passengerCode,
        public readonly string $ticketClass,
        public readonly string $seat,
        public readonly string $price,
        public readonly string $bookingCode = ""
    ) {
    }
}
