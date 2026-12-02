<?php
declare(strict_types=1);

/** Đại diện hồ sơ hành khách sau khi Controller xác thực dữ liệu. */
final class Passenger
{
    public function __construct(
        public readonly string $name,
        public readonly string $identity,
        public readonly string $nationality,
        public readonly ?string $phone,
        public readonly ?string $email,
        public readonly string $status = "Active",
        public readonly ?string $dateOfBirth = null,
        public readonly ?string $gender = null,
        public readonly ?string $documentType = null
    ) {
    }
}
