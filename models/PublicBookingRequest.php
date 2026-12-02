<?php
declare(strict_types=1);

/** Đại diện yêu cầu đặt vé do khách gửi trên website. */
final class PublicBookingRequest
{
    public function __construct(
        public readonly string $flightCode,
        public readonly string $name,
        public readonly string $identity,
        public readonly string $nationality,
        public readonly ?string $phone,
        public readonly ?string $email,
        public readonly string $ticketClass,
        public readonly string $preferredSeat,
        public readonly ?string $dateOfBirth = null,
        public readonly ?string $gender = null,
        public readonly ?string $documentType = null
    ) {
    }
}
