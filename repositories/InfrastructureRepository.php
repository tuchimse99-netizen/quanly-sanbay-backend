<?php
/*
 * Vai trò chính:
 * File InfrastructureRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Lưu cổng, đường băng và thống kê chuyến bay đang sử dụng chúng. */
final class InfrastructureRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findAll(): array
    {
        $gateQuery = $this->connection->query(
            "SELECT g.id, g.ma_cong, g.ten_cong, g.trang_thai,
                    COUNT(f.id) AS flight_count,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COALESCE(SUM(CASE WHEN f.gio_khoihanh >= NOW() AND f.trang_thai <> 'Huy' THEN 1 ELSE 0 END), 0) AS upcoming_flight_count
             FROM cong_sanbay g
             LEFT JOIN chuyenbay f ON f.ma_cong = g.ma_cong
             GROUP BY g.id, g.ma_cong, g.ten_cong, g.trang_thai
             ORDER BY g.ma_cong"
        );
        $runwayQuery = $this->connection->query(
            "SELECT r.id, r.ma_duong_bang, r.ten_duong_bang, r.trang_thai,
                    COUNT(f.id) AS flight_count,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COALESCE(SUM(CASE WHEN f.gio_khoihanh >= NOW() AND f.trang_thai <> 'Huy' THEN 1 ELSE 0 END), 0) AS upcoming_flight_count
             FROM duong_bang r
             LEFT JOIN chuyenbay f ON f.ma_duong_bang = r.ma_duong_bang
             GROUP BY r.id, r.ma_duong_bang, r.ten_duong_bang, r.trang_thai
             ORDER BY r.ma_duong_bang"
        );
        $gates = $this->normalizeCounts($gateQuery->fetchAll(PDO::FETCH_ASSOC));
        $runways = $this->normalizeCounts($runwayQuery->fetchAll(PDO::FETCH_ASSOC));

        return ["gates" => $gates, "runways" => $runways];
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findGate(int $id): ?array
    {
        return $this->findById("cong_sanbay", "ma_cong", $id);
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findRunway(int $id): ?array
    {
        return $this->findById("duong_bang", "ma_duong_bang", $id);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function gateFlightCounts(string $code): array
    {
        return $this->flightCounts("ma_cong", $code);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function runwayFlightCounts(string $code): array
    {
        return $this->flightCounts("ma_duong_bang", $code);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function updateGate(int $id, AirportResource $resource): void
    {
        $statement = $this->connection->prepare(
            "UPDATE cong_sanbay
             SET ma_cong = :code, ten_cong = :name, trang_thai = :status
             WHERE id = :id"
        );
        $statement->execute([
            ":code" => $resource->code,
            ":name" => $resource->name,
            ":status" => $resource->status,
            ":id" => $id,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function createGate(AirportResource $resource): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO cong_sanbay (ma_cong, ten_cong, trang_thai)
             VALUES (:code, :name, :status)"
        );
        $statement->execute([
            ":code" => $resource->code,
            ":name" => $resource->name,
            ":status" => $resource->status,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function deleteGate(int $id): void
    {
        $this->deleteById("cong_sanbay", $id);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function updateRunway(int $id, AirportResource $resource): void
    {
        $statement = $this->connection->prepare(
            "UPDATE duong_bang
             SET ma_duong_bang = :code, ten_duong_bang = :name, trang_thai = :status
             WHERE id = :id"
        );
        $statement->execute([
            ":code" => $resource->code,
            ":name" => $resource->name,
            ":status" => $resource->status,
            ":id" => $id,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function createRunway(AirportResource $resource): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO duong_bang (ma_duong_bang, ten_duong_bang, trang_thai)
             VALUES (:code, :name, :status)"
        );
        $statement->execute([
            ":code" => $resource->code,
            ":name" => $resource->name,
            ":status" => $resource->status,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function deleteRunway(int $id): void
    {
        $this->deleteById("duong_bang", $id);
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    private function findById(string $table, string $codeColumn, int $id): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT {$codeColumn} FROM {$table} WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);

        return $record === false ? null : $record;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    private function flightCounts(string $codeColumn, string $code): array
    {
        $statement = $this->connection->prepare(
            "SELECT COUNT(*) AS flight_count,
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    COALESCE(SUM(CASE WHEN gio_khoihanh >= NOW() AND trang_thai <> 'Huy' THEN 1 ELSE 0 END), 0) AS upcoming_flight_count
             FROM chuyenbay WHERE {$codeColumn} = :code"
        );
        $statement->execute([":code" => $code]);
        $counts = $statement->fetch(PDO::FETCH_ASSOC);
        $counts["flight_count"] = (int) $counts["flight_count"];
        $counts["upcoming_flight_count"] = (int) $counts["upcoming_flight_count"];

        return $counts;
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    private function deleteById(string $table, int $id): void
    {
        $statement = $this->connection->prepare("DELETE FROM {$table} WHERE id = :id");
        $statement->execute([":id" => $id]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function normalizeCounts(array $items): array
    {
        foreach ($items as &$item) {
            $item["flight_count"] = (int) $item["flight_count"];
            $item["upcoming_flight_count"] = (int) $item["upcoming_flight_count"];
        }
        unset($item);

        return $items;
    }
}
