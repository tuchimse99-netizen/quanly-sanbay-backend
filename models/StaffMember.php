<?php
/*
 * Vai trò chính:
 * File StaffMember thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện hồ sơ nhân sự và tài khoản được liên kết. */
final class StaffMember
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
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
