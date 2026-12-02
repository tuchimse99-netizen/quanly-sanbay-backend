<?php
declare(strict_types=1);

/** Đại diện hồ sơ nhân sự và tài khoản được liên kết. */
final class StaffMember
{
    public function __construct(
        public readonly string $name,
        public readonly string $position,
        public readonly string $shift,
        public readonly ?string $phone,
        public readonly string $status,
        public readonly ?int $accountId,
        public readonly ?string $photo
    ) {
    }
}
