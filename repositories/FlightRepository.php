<?php
/*
 * Vai trò chính:
 * File FlightRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Truy vấn dữ liệu liên quan để kiểm tra lịch bay trước khi lưu. */
final class FlightRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findCodeById(int $id): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT ma_chuyenbay FROM chuyenbay WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
        $code = $statement->fetchColumn();

        return $code === false ? null : (string) $code;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function countTicketsByCode(string $flightCode): int
    {
        $statement = $this->connection->prepare(
            "SELECT COUNT(*) FROM ve_maybay WHERE ma_chuyenbay = :code"
        );
        $statement->execute([":code" => $flightCode]);

        return (int) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    public function findAirlineName(string $airlineCode): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT ten_hang FROM hang_hang_khong WHERE ma_hang = :ma_hang LIMIT 1"
        );
        $statement->execute([":ma_hang" => $airlineCode]);
        $name = $statement->fetchColumn();

        return is_string($name) ? $name : null;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findForUpdate(int $id): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT id, ma_cong, ma_duong_bang, may_bay_id FROM chuyenbay WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
        $flight = $statement->fetch(PDO::FETCH_ASSOC);

        return $flight === false ? null : $flight;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findGateStatus(string $gateCode): ?string
    {
        return $this->findResourceStatus("cong_sanbay", "ma_cong", $gateCode);
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findRunwayStatus(string $runwayCode): ?string
    {
        return $this->findResourceStatus("duong_bang", "ma_duong_bang", $runwayCode);
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    public function findAircraftStatus(int $aircraftId): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT trang_thai FROM may_bay WHERE id = :id"
        );
        $statement->execute([":id" => $aircraftId]);
        $status = $statement->fetchColumn();

        return $status === false ? null : (string) $status;
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    public function hasAircraftOverlap(
        int $aircraftId,
        string $departure,
        string $arrival,
        int $excludedFlightId
    ): bool {
        $statement = $this->connection->prepare(
            "SELECT ma_chuyenbay FROM chuyenbay
             WHERE may_bay_id = :may_bay_id AND trang_thai <> 'Huy'
               AND gio_khoihanh < :arrival AND gio_hacanh > :departure
               AND id <> :id
             LIMIT 1"
        );
        $statement->execute([
            ":may_bay_id" => $aircraftId,
            ":arrival" => $arrival,
            ":departure" => $departure,
            ":id" => $excludedFlightId,
        ]);

        return (bool) $statement->fetch(PDO::FETCH_ASSOC);
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    private function findResourceStatus(string $table, string $codeColumn, string $code): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT trang_thai FROM {$table} WHERE {$codeColumn} = :code"
        );
        $statement->execute([":code" => $code]);
        $status = $statement->fetchColumn();

        return $status === false ? null : (string) $status;
    }
}
