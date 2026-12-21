<?php
/*
 * Vai trò chính:
 * File Ticket thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện thông tin vé đã qua kiểm tra quy tắc ghế và giá. */
final class Ticket
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(
        public readonly string $flightCode,
        public readonly string $passengerCode,
        public readonly string $ticketClass,
        public readonly string $seat,
        public readonly string $price,
        public readonly string $bookingCode = ""
    ) {
    }
}
