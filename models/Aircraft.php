<?php
declare(strict_types=1);

/** Đại diện thông tin máy bay dùng khi đăng ký hoặc cập nhật. */
final class Aircraft
{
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
