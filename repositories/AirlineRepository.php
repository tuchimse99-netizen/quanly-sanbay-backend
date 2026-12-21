<?php
/*
 * Vai trò chính:
 * File AirlineRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

final class AirlineRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    /** Đọc danh sách hãng cùng số chuyến đang liên kết để API trả về cho giao diện. */
    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findAll(): array
    {
        $statement = $this->connection->query(
            "SELECT a.id, a.ma_hang, a.ten_hang, a.logo, COUNT(f.id) AS flight_count
             FROM hang_hang_khong a
             LEFT JOIN chuyenbay f ON f.ma_hang = a.ma_hang
             GROUP BY a.id, a.ma_hang, a.ten_hang, a.logo
             ORDER BY a.ten_hang, a.ma_hang"
        );
        $airlines = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($airlines as &$airline) {
            $airline["id"] = (int) $airline["id"];
            $airline["flight_count"] = (int) $airline["flight_count"];
        }
        unset($airline);

        return $airlines;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findCodeById(int $id): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT ma_hang FROM hang_hang_khong WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
        $code = $statement->fetchColumn();

        return $code === false ? null : (string) $code;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function countFlightsByCode(string $code): int
    {
        $statement = $this->connection->prepare(
            "SELECT COUNT(*) FROM chuyenbay WHERE ma_hang = :ma_hang"
        );
        $statement->execute([":ma_hang" => $code]);

        return (int) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function deleteById(int $id): void
    {
        $statement = $this->connection->prepare(
            "DELETE FROM hang_hang_khong WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function create(Airline $airline): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO hang_hang_khong (ma_hang, ten_hang, logo)
             VALUES (:ma_hang, :ten_hang, :logo)"
        );
        $statement->execute([
            ":ma_hang" => $airline->code,
            ":ten_hang" => $airline->name,
            ":logo" => $airline->logo,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function update(int $id, Airline $airline, bool $logoProvided): int
    {
        $logoUpdate = $logoProvided ? ", logo = :logo" : "";
        $parameters = [
            ":ma_hang" => $airline->code,
            ":ten_hang" => $airline->name,
            ":id" => $id,
        ];
        if ($logoProvided) {
            $parameters[":logo"] = $airline->logo;
        }

        $statement = $this->connection->prepare(
            "UPDATE hang_hang_khong
             SET ma_hang = :ma_hang, ten_hang = :ten_hang{$logoUpdate}
             WHERE id = :id"
        );
        $statement->execute($parameters);

        return $statement->rowCount();
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function exists(int $id): bool
    {
        $statement = $this->connection->prepare(
            "SELECT id FROM hang_hang_khong WHERE id = :id"
        );
        $statement->execute([":id" => $id]);

        return (bool) $statement->fetchColumn();
    }
}
