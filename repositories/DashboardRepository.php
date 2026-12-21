<?php
/*
 * Vai trò chính:
 * File DashboardRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/**
 * Gom các truy vấn thống kê phục vụ màn hình Tổng quan sân bay.
 */
class DashboardRepository
{
    private PDO $connection;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(PDO $connection)
    {
        // Lớp này tập trung đọc dữ liệu từ MySQL; controller sẽ nhận kết quả để trả cho giao diện.
        $this->connection = $connection;
    }

    /**
     * Tính số liệu chuyến bay, hành khách, hạ tầng, vé và lịch bay sắp tới.
     */
    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function getOverview(): array
    {
        // Mỗi câu SELECT COUNT đếm số dòng phù hợp; ép kết quả về số nguyên cho frontend.
        $metrics = [];
        $metrics["total_flights"] = (int) $this->connection->query("SELECT COUNT(*) FROM chuyenbay")->fetchColumn();
        $metrics["flights_today"] = (int) $this->connection->query("SELECT COUNT(*) FROM chuyenbay WHERE DATE(gio_khoihanh) = CURDATE()")->fetchColumn();
        $metrics["upcoming_flights"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM chuyenbay WHERE gio_khoihanh >= NOW() AND trang_thai <> 'Huy'"
        )->fetchColumn();
        $metrics["today_delayed_flights"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM chuyenbay WHERE DATE(gio_khoihanh) = CURDATE() AND trang_thai = 'Hoan'"
        )->fetchColumn();
        $metrics["today_cancelled_flights"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM chuyenbay WHERE DATE(gio_khoihanh) = CURDATE() AND trang_thai = 'Huy'"
        )->fetchColumn();
        $metrics["flights_in_air"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM chuyenbay
             WHERE trang_thai <> 'Huy' AND gio_khoihanh <= NOW() AND gio_hacanh > NOW()"
        )->fetchColumn();
        $metrics["flights_arrived"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM chuyenbay
             WHERE trang_thai <> 'Huy' AND gio_hacanh <= NOW()"
        )->fetchColumn();
        $metrics["total_passengers"] = (int) $this->connection->query("SELECT COUNT(*) FROM hanhkhach")->fetchColumn();
        $metrics["active_passengers"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM hanhkhach WHERE trang_thai = 'Active'"
        )->fetchColumn();
        $metrics["operational_gates"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM cong_sanbay WHERE trang_thai IN ('San sang', 'Dang su dung')"
        )->fetchColumn();
        $metrics["total_gates"] = (int) $this->connection->query("SELECT COUNT(*) FROM cong_sanbay")->fetchColumn();
        $metrics["ready_runways"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM duong_bang WHERE trang_thai = 'San sang'"
        )->fetchColumn();
        $metrics["total_runways"] = (int) $this->connection->query("SELECT COUNT(*) FROM duong_bang")->fetchColumn();
        $metrics["tickets_today"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM ve_maybay WHERE DATE(ngay_dat) = CURDATE()"
        )->fetchColumn();
        $metrics["checkins_today"] = (int) $this->connection->query(
            "SELECT COUNT(*) FROM ve_maybay WHERE DATE(gio_checkin) = CURDATE() AND trang_thai = 'Da check-in'"
        )->fetchColumn();

        // Lấy tối đa 8 chuyến chưa khởi hành; chuyến gần giờ nhất được hiển thị đầu tiên.
        $flightQuery = $this->connection->query(
            "SELECT f.id, f.ma_chuyenbay, f.hang_hang_khong, f.diem_di, f.diem_den,
                    f.gio_khoihanh, f.gio_hacanh, f.ma_cong, f.ma_duong_bang, f.may_bay_id,
                    f.trang_thai, a.ma_dang_ky, a.dong_may_bay
             FROM chuyenbay f
             LEFT JOIN may_bay a ON a.id = f.may_bay_id
             WHERE f.gio_khoihanh >= NOW() AND f.trang_thai <> 'Huy'
             ORDER BY f.gio_khoihanh ASC
             LIMIT 8"
        );

        // Trả hai nhóm dữ liệu: các chỉ số dạng số và danh sách chuyến sắp khởi hành.
        return [
            "metrics" => $metrics,
            "upcoming_flights" => $flightQuery->fetchAll(PDO::FETCH_ASSOC),
        ];
    }
}
