<?php
/*
 * Vai trò chính:
 * File AnalyticsRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/**
 * Chuẩn bị số liệu báo cáo chuyến bay và hành khách lũy kế theo ngày/giờ.
 */
class AnalyticsRepository
{
    private PDO $connection;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(PDO $connection)
    {
        // Tập trung các phép tính và câu truy vấn; controller đảm nhiệm nhận yêu cầu web.
        $this->connection = $connection;
    }

    /**
     * Trả số liệu lũy kế đến hôm nay, dữ liệu theo ngày và phân bố 24 giờ hôm nay.
     */
    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function getReport(): array
    {
        // Tính lũy kế mọi chuyến đến hết hôm nay; CASE đếm các chuyến theo trạng thái.
        // COALESCE đổi giá trị rỗng thành 0 khi chưa có chuyến nào trong khoảng thời gian.
        $metricsQuery = $this->connection->query(
            "SELECT COUNT(*) AS total_flights,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COALESCE(SUM(CASE WHEN trang_thai = 'Hoan' THEN 1 ELSE 0 END), 0) AS delayed_flights,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COALESCE(SUM(CASE WHEN trang_thai = 'Huy' THEN 1 ELSE 0 END), 0) AS cancelled_flights
             FROM chuyenbay
             WHERE gio_khoihanh < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"
        );
        $flightMetrics = $metricsQuery->fetch(PDO::FETCH_ASSOC);
        $totalFlights = (int) $flightMetrics["total_flights"];
        $delayedFlights = (int) $flightMetrics["delayed_flights"];
        $cancelledFlights = (int) $flightMetrics["cancelled_flights"];
        // Tỷ lệ hoãn chỉ tính trên các chuyến không bị hủy, vì chuyến hủy không được khai thác.
        $operatedFlights = $totalFlights - $cancelledFlights;

        // Đếm hồ sơ hành khách trong hệ thống; đây không phải số khách đã đi trong kỳ.
        $passengerQuery = $this->connection->query(
            "SELECT COUNT(*) AS total_passengers,
                    COALESCE(SUM(CASE WHEN trang_thai = 'Active' THEN 1 ELSE 0 END), 0) AS active_passengers
             FROM hanhkhach"
        );
        $passengerMetrics = $passengerQuery->fetch(PDO::FETCH_ASSOC);

        // Đếm toàn bộ vé/check-in và tính doanh thu lũy kế từ vé đã thanh toán, check-in.
        $ticketMetricsQuery = $this->connection->query(
            "SELECT
                (SELECT COUNT(*) FROM ve_maybay) AS total_tickets,
                (SELECT COUNT(*) FROM ve_maybay
                 WHERE trang_thai = 'Da check-in'
                   AND gio_checkin IS NOT NULL) AS total_checkins,
                (SELECT COALESCE(SUM(t.gia_ve), 0)
                 FROM ve_maybay t
                 WHERE t.trang_thai = 'Da check-in'
                   AND t.gio_checkin IS NOT NULL
                   AND EXISTS (
                       SELECT 1 FROM thanh_toan pay
                       WHERE pay.ve_maybay_id = t.id
                         AND pay.trang_thai = 'Da thanh toan'
                   )) AS checked_in_ticket_revenue"
        );
        $ticketMetrics = $ticketMetricsQuery->fetch(PDO::FETCH_ASSOC);

        $calendarQuery = $this->connection->query(
            "SELECT COALESCE(MIN(DATE(gio_khoihanh)), CURDATE()) AS first_report_date,
                    CURDATE() AS report_today
             FROM chuyenbay
             WHERE gio_khoihanh < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"
        );
        $calendar = $calendarQuery->fetch(PDO::FETCH_ASSOC);
        $firstReportDate = new DateTimeImmutable((string) $calendar["first_report_date"]);
        $reportToday = new DateTimeImmutable((string) $calendar["report_today"]);

        // LEFT JOIN giữ lại cả chuyến không có vé; vé đã hủy không được tính là hành khách.
        $dailyQuery = $this->connection->query(
            "SELECT DATE(f.gio_khoihanh) AS report_date,
                    COUNT(DISTINCT f.id) AS total_flights,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COUNT(DISTINCT CASE WHEN f.trang_thai = 'Dung gio' THEN f.id END) AS on_time_flights,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COUNT(DISTINCT CASE WHEN f.trang_thai = 'Hoan' THEN f.id END) AS delayed_flights,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COUNT(DISTINCT CASE WHEN f.trang_thai = 'Huy' THEN f.id END) AS cancelled_flights,
                    COUNT(t.id) AS passenger_count
             FROM chuyenbay f
             LEFT JOIN ve_maybay t
               ON t.ma_chuyenbay = f.ma_chuyenbay AND t.trang_thai <> 'Da huy'
             WHERE f.gio_khoihanh < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
             GROUP BY DATE(f.gio_khoihanh)
             ORDER BY report_date"
        );
        $dailyRows = $dailyQuery->fetchAll(PDO::FETCH_ASSOC);
        // Lập chỉ mục theo ngày để tra nhanh dữ liệu lúc bổ sung những ngày trống.
        $dailyByDate = [];
        foreach ($dailyRows as $row) {
            $dailyByDate[$row["report_date"]] = $row;
        }

        // Bổ sung các ngày không có dữ liệu từ chuyến bay đầu tiên đến hôm nay.
        $dailyFlights = [];
        for ($date = $firstReportDate; $date <= $reportToday; $date = $date->modify("+1 day")) {
            $dateKey = $date->format("Y-m-d");
            $row = $dailyByDate[$dateKey] ?? null;
            $dailyFlights[] = [
                "date" => $dateKey,
                "total_flights" => (int) ($row["total_flights"] ?? 0),
                "on_time_flights" => (int) ($row["on_time_flights"] ?? 0),
                "delayed_flights" => (int) ($row["delayed_flights"] ?? 0),
                "cancelled_flights" => (int) ($row["cancelled_flights"] ?? 0),
                "passenger_count" => (int) ($row["passenger_count"] ?? 0),
            ];
        }

        // GROUP BY HOUR gom các chuyến theo từng giờ khởi hành trong hôm nay.
        $hourlyQuery = $this->connection->query(
            "SELECT HOUR(gio_khoihanh) AS report_hour,
                    COUNT(*) AS total_flights,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COALESCE(SUM(CASE WHEN trang_thai = 'Dung gio' THEN 1 ELSE 0 END), 0) AS on_time_flights,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COALESCE(SUM(CASE WHEN trang_thai = 'Hoan' THEN 1 ELSE 0 END), 0) AS delayed_flights,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COALESCE(SUM(CASE WHEN trang_thai = 'Huy' THEN 1 ELSE 0 END), 0) AS cancelled_flights
             FROM chuyenbay
             WHERE gio_khoihanh >= CURDATE() AND gio_khoihanh < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
             GROUP BY HOUR(gio_khoihanh)
             ORDER BY report_hour"
        );
        $hourlyRows = $hourlyQuery->fetchAll(PDO::FETCH_ASSOC);
        // Lập chỉ mục theo số giờ (0-23), giúp tạo đầy đủ các cột biểu đồ.
        $hourlyByHour = [];
        foreach ($hourlyRows as $row) {
            $hourlyByHour[(int) $row["report_hour"]] = $row;
        }

        // Bổ sung các giờ chưa có chuyến bay để biểu đồ có đủ khung giờ trong ngày.
        $hourlyFlights = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $row = $hourlyByHour[$hour] ?? null;
            $hourlyFlights[] = [
                "hour" => $hour,
                "total_flights" => (int) ($row["total_flights"] ?? 0),
                "on_time_flights" => (int) ($row["on_time_flights"] ?? 0),
                "delayed_flights" => (int) ($row["delayed_flights"] ?? 0),
                "cancelled_flights" => (int) ($row["cancelled_flights"] ?? 0),
            ];
        }

        // Gói số liệu lũy kế cùng dãy ngày và 24 giờ cho trang báo cáo.
        return [
            "metrics" => [
                "total_flights" => $totalFlights,
                "delayed_flights" => $delayedFlights,
                "cancelled_flights" => $cancelledFlights,
                "delay_rate" => $operatedFlights > 0 ? round($delayedFlights / $operatedFlights * 100, 1) : 0,
                "total_passengers" => (int) $passengerMetrics["total_passengers"],
                "active_passengers" => (int) $passengerMetrics["active_passengers"],
                "total_tickets" => (int) $ticketMetrics["total_tickets"],
                "total_checkins" => (int) $ticketMetrics["total_checkins"],
                "checked_in_ticket_revenue" => (float) $ticketMetrics["checked_in_ticket_revenue"],
            ],
            "daily_flights" => $dailyFlights,
            "hourly_flights" => $hourlyFlights,
        ];
    }
}
