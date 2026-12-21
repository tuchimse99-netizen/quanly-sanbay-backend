<?php
/*
 * Vai trò chính:
 * File Aircraft thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện thông tin máy bay dùng khi đăng ký hoặc cập nhật. */
final class Aircraft
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(
        public readonly string $registration,
        public readonly ?string $serial,
        public readonly string $manufacturer,
        public readonly string $model,
        public readonly string $operator,
        public readonly int $seats,
        public readonly ?int $year,
        public readonly string $status,
        public readonly ?string $notes
    ) {
    }
}
