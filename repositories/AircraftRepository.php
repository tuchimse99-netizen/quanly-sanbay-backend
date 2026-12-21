<?php
/*
 * Vai trò chính:
 * File AircraftRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Truy vấn và lưu dữ liệu máy bay cùng các liên kết chuyến bay. */
final class AircraftRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findAll(): array
    {
        $statement = $this->connection->query(
            "SELECT a.id, a.ma_dang_ky, a.so_serial, a.hang_san_xuat, a.dong_may_bay,
                    a.hang_hang_khong, a.so_ghe, a.nam_san_xuat,
                    CASE
                        WHEN EXISTS (
                            SELECT 1 FROM chuyenbay active_flight
                            WHERE active_flight.may_bay_id = a.id
                              AND active_flight.trang_thai <> 'Huy'
                              AND active_flight.gio_khoihanh <= NOW()
                              AND active_flight.gio_hacanh > NOW()
                        ) THEN 'Dang bay'
                        WHEN a.trang_thai = 'Dang bay' THEN 'San sang'
                        WHEN a.trang_thai IN ('Bao duong', 'Sua chua') THEN 'Bao tri'
                        ELSE a.trang_thai
                    END AS trang_thai,
                    CASE
                        WHEN a.trang_thai = 'Dang bay' THEN 'San sang'
                        WHEN a.trang_thai IN ('Bao duong', 'Sua chua') THEN 'Bao tri'
                        ELSE a.trang_thai
                    END AS trang_thai_ghi_nhan,
                    a.ghi_chu, COUNT(f.id) AS flight_count
             FROM may_bay a
             LEFT JOIN chuyenbay f ON f.may_bay_id = a.id
             GROUP BY a.id, a.ma_dang_ky, a.so_serial, a.hang_san_xuat, a.dong_may_bay,
                      a.hang_hang_khong, a.so_ghe, a.nam_san_xuat, a.trang_thai, a.ghi_chu
             ORDER BY a.id DESC"
        );
        $aircraft = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($aircraft as &$item) {
            $item["id"] = (int) $item["id"];
            $item["so_ghe"] = (int) $item["so_ghe"];
            $item["nam_san_xuat"] = $item["nam_san_xuat"] === null
                ? null
                : (int) $item["nam_san_xuat"];
            $item["flight_count"] = (int) $item["flight_count"];
        }
        unset($item);

        return $aircraft;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function countFlights(int $id): int
    {
        $statement = $this->connection->prepare(
            "SELECT COUNT(*) FROM chuyenbay WHERE may_bay_id = :id"
        );
        $statement->execute([":id" => $id]);

        return (int) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function delete(int $id): int
    {
        $statement = $this->connection->prepare("DELETE FROM may_bay WHERE id = :id");
        $statement->execute([":id" => $id]);

        return $statement->rowCount();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function create(Aircraft $aircraft): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO may_bay
                (ma_dang_ky, so_serial, hang_san_xuat, dong_may_bay, hang_hang_khong,
                 so_ghe, nam_san_xuat, trang_thai, ghi_chu)
             VALUES
                (:ma_dang_ky, :so_serial, :hang_san_xuat, :dong_may_bay, :hang_hang_khong,
                 :so_ghe, :nam_san_xuat, :trang_thai, :ghi_chu)"
        );
        $statement->execute($this->parameters($aircraft));
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function update(int $id, Aircraft $aircraft): int
    {
        $values = $this->parameters($aircraft);
        $values[":id"] = $id;
        $statement = $this->connection->prepare(
            "UPDATE may_bay
             SET ma_dang_ky = :ma_dang_ky, so_serial = :so_serial,
                 hang_san_xuat = :hang_san_xuat, dong_may_bay = :dong_may_bay,
                 hang_hang_khong = :hang_hang_khong, so_ghe = :so_ghe,
                 nam_san_xuat = :nam_san_xuat, trang_thai = :trang_thai, ghi_chu = :ghi_chu
             WHERE id = :id"
        );
        $statement->execute($values);

        return $statement->rowCount();
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function parameters(Aircraft $aircraft): array
    {
        return [
            ":ma_dang_ky" => $aircraft->registration,
            ":so_serial" => $aircraft->serial,
            ":hang_san_xuat" => $aircraft->manufacturer,
            ":dong_may_bay" => $aircraft->model,
            ":hang_hang_khong" => $aircraft->operator,
            ":so_ghe" => $aircraft->seats,
            ":nam_san_xuat" => $aircraft->year,
            ":trang_thai" => $aircraft->status,
            ":ghi_chu" => $aircraft->notes,
        ];
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function exists(int $id): bool
    {
        $statement = $this->connection->prepare("SELECT id FROM may_bay WHERE id = :id");
        $statement->execute([":id" => $id]);

        return (bool) $statement->fetchColumn();
    }
}
