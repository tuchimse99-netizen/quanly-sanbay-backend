<?php
/*
 * Vai trò chính:
 * File SeatPricing thuộc phần config của hệ thống quản lý sân bay.
 * Cung cấp cấu hình dùng chung cho hệ thống.
 * Quản lý kết nối, quyền truy cập hoặc tham số vận hành.
 */

declare(strict_types=1);

final class SeatPricing
{
    public const MAX_CAPACITY = 65535;
    private const CONFIGURED_SEAT_CAPACITY = 247;
    private const CONFIGURED_BUSINESS_SEATS = 30;
    private const CONFIGURED_PREMIUM_ECONOMY_SEATS = 161;
    public const PRICES = [
        "Pho thong" => 1500000,
        "Pho thong dac biet" => 2200000,
        "Thuong gia" => 4500000,
    ];

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public static function effectiveCapacity(mixed $capacity): int
    {
        return $capacity === null
            ? self::MAX_CAPACITY
            : max(0, min(self::MAX_CAPACITY, (int) $capacity));
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public static function indexForSeat(string $seat, int $capacity): ?int
    {
        if (!preg_match('/^0*([1-9][0-9]*)([A-J])$/i', trim($seat), $parts)) {
            return null;
        }
        $row = (int) $parts[1];
        $column = ord(strtoupper($parts[2])) - ord("A");
        if ($row < 1 || $column < 0 || $column >= 10) {
            return null;
        }

        if ($capacity === self::CONFIGURED_SEAT_CAPACITY) {
            if ($row <= 5 && $column < 6) {
                $index = ($row - 1) * 6 + $column;
            } elseif ($row <= 28 && $row > 5 && $column < 7) {
                $index = self::CONFIGURED_BUSINESS_SEATS + ($row - 6) * 7 + $column;
            } elseif ($row <= 36 && $row > 28 && $column < 7) {
                $index = self::CONFIGURED_BUSINESS_SEATS
                    + self::CONFIGURED_PREMIUM_ECONOMY_SEATS
                    + ($row - 29) * 7
                    + $column;
            } else {
                return null;
            }
        } else {
            $index = (($row - 1) * 10) + $column;
        }

        return $index < $capacity ? $index : null;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public static function classForSeat(string $seat, int $capacity): ?string
    {
        $index = self::indexForSeat($seat, $capacity);
        if ($index === null) {
            return null;
        }

        $businessSeats = $capacity === self::CONFIGURED_SEAT_CAPACITY
            ? self::CONFIGURED_BUSINESS_SEATS
            : min($capacity, max(1, (int) round(
                $capacity * self::CONFIGURED_BUSINESS_SEATS / self::CONFIGURED_SEAT_CAPACITY
            )));
        $premiumEconomySeats = $capacity === self::CONFIGURED_SEAT_CAPACITY
            ? self::CONFIGURED_PREMIUM_ECONOMY_SEATS
            : min(
                $capacity - $businessSeats,
                $capacity > 1
                    ? max(1, (int) round(
                        $capacity * self::CONFIGURED_PREMIUM_ECONOMY_SEATS / self::CONFIGURED_SEAT_CAPACITY
                    ))
                    : 0
            );

        if ($index < $businessSeats) {
            return "Thuong gia";
        }
        if ($index < $businessSeats + $premiumEconomySeats) {
            return "Pho thong dac biet";
        }
        return "Pho thong";
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public static function priceForClass(string $ticketClass): ?int
    {
        return self::PRICES[$ticketClass] ?? null;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public static function isLastMinuteDiscount(
        string $flightStatus,
        string $departureAt,
        ?DateTimeImmutable $now = null
    ): bool {
        // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
        if (!in_array($flightStatus, ["Dung gio", "Hoan"], true)) {
            return false;
        }

        $secondsUntilDeparture = self::secondsUntilDeparture($departureAt, $now);

        return $secondsUntilDeparture > 1800 && $secondsUntilDeparture <= 7200;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đặt vé và yêu cầu của khách hàng.
    public static function isBookingOpen(
        string $flightStatus,
        string $departureAt,
        ?DateTimeImmutable $now = null
    ): bool {
        return $flightStatus !== "Huy" && self::secondsUntilDeparture($departureAt, $now) > 1800;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public static function priceForFlightClass(
        array $flight,
        string $ticketClass,
        ?DateTimeImmutable $now = null
    ): ?int
    {
        $price = self::priceForClass($ticketClass);
        if ($price === null) {
            return null;
        }

        $status = (string) ($flight["trang_thai_lich"] ?? $flight["trang_thai"] ?? "");
        $departureAt = (string) ($flight["gio_khoihanh"] ?? "");

        return self::isLastMinuteDiscount($status, $departureAt, $now)
            ? (int) round($price * 0.8, 0, PHP_ROUND_HALF_UP)
            : $price;
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    public static function flightFareDetails(array $flight): array
    {
        $discountedPrices = [];
        foreach (self::PRICES as $ticketClass => $price) {
            $discountedPrices[$ticketClass] = (int) round($price * 0.8, 0, PHP_ROUND_HALF_UP);
        }

        $status = (string) ($flight["trang_thai_lich"] ?? $flight["trang_thai"] ?? "");
        $departureAt = (string) ($flight["gio_khoihanh"] ?? "");

        return [
            "is_booking_open" => self::isBookingOpen($status, $departureAt),
            "is_last_minute_discount" => self::isLastMinuteDiscount($status, $departureAt),
            "discount_percent" => 20,
            "original_prices" => self::PRICES,
            "discounted_prices" => $discountedPrices,
        ];
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private static function secondsUntilDeparture(string $departureAt, ?DateTimeImmutable $now): int
    {
        $timezone = new DateTimeZone("Asia/Ho_Chi_Minh");
        $departure = new DateTimeImmutable($departureAt, $timezone);
        $currentTime = ($now ?? new DateTimeImmutable("now", $timezone))->setTimezone($timezone);

        return $departure->getTimestamp() - $currentTime->getTimestamp();
    }
}
