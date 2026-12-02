<?php
declare(strict_types=1);

/** Đại diện thông báo hoặc tin điều phối đã xác định người gửi và người nhận. */
final class Announcement
{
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
