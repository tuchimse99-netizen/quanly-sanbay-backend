<?php
/*
 * Vai trò chính:
 * File Account thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện tài khoản dùng trong đăng nhập và cập nhật hồ sơ. */
final class Account
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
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
