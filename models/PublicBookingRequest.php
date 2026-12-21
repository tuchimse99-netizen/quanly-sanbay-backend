<?php
/*
 * Vai trò chính:
 * File PublicBookingRequest thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

declare(strict_types=1);

/** Đại diện yêu cầu đặt vé do khách gửi trên website. */
final class PublicBookingRequest
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(
        public readonly string $flightCode,
        public readonly string $name,
        public readonly string $identity,
        public readonly string $nationality,
        public readonly ?string $phone,
        public readonly ?string $email,
        public readonly string $ticketClass,
        public readonly string $preferredSeat,
        public readonly ?string $dateOfBirth = null,
        public readonly ?string $gender = null,
        public readonly ?string $documentType = null
    ) {
    }
}
