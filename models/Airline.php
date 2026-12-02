<?php
declare(strict_types=1);

/** Đại diện dữ liệu một hãng hàng không đã được kiểm tra. */
final class Airline
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly ?string $logo
    ) {
    }
}
