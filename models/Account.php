<?php
declare(strict_types=1);

/** Đại diện tài khoản dùng trong đăng nhập và cập nhật hồ sơ. */
final class Account
{
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $fullName,
        public readonly ?string $email,
        public readonly string $role,
        public readonly bool $active
    ) {
    }
}
