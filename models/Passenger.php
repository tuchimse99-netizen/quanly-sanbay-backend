<?php
/*
 * Vai trò chính:
 * File Passenger thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện hồ sơ hành khách sau khi Controller xác thực dữ liệu. */
final class Passenger
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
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
