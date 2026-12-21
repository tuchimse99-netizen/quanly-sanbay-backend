<?php
/*
 * Vai trò chính:
 * File Airline thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện dữ liệu một hãng hàng không đã được kiểm tra. */
final class Airline
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly ?string $logo
    ) {
    }
}
