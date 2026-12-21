<?php
/*
 * Vai trò chính:
 * File Announcement thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện thông báo hoặc tin điều phối đã xác định người gửi và người nhận. */
final class Announcement
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(
        public readonly string $title,
        public readonly string $content,
        public readonly string $type,
        public readonly int $senderId,
        public readonly string $senderName,
        public readonly string $senderRole,
        public readonly string $recipientRole,
        public readonly ?string $flightCode
    ) {
    }
}
