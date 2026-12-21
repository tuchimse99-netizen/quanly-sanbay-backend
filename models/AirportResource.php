<?php
/*
 * Vai trò chính:
 * File AirportResource thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện cổng hoặc đường băng trong danh mục hạ tầng sân bay. */
final class AirportResource
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $status
    ) {
    }
}
