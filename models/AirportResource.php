<?php
declare(strict_types=1);

/** Đại diện cổng hoặc đường băng trong danh mục hạ tầng sân bay. */
final class AirportResource
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $status
    ) {
    }
}
