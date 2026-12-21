<?php
/*
 * Vai trò chính:
 * File Baggage thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện bản ghi hành lý gắn với một vé máy bay. */
final class Baggage
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(
        public readonly ?int $ticketId,
        public readonly string $type,
        public readonly float $weight,
        public readonly string $status,
        public readonly ?string $note
    ) {
    }
}
