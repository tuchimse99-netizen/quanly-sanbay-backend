<?php
/*
 * Vai trò chính:
 * File BaggageRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Đọc và cập nhật hành lý cùng vé liên kết trong cơ sở dữ liệu. */
final class BaggageRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findAll(): array
    {
        $statement = $this->connection->query(
            "SELECT b.id, b.ma_hanh_ly, b.ve_maybay_id, b.loai, b.trong_luong,
                    b.trang_thai, b.ghi_chu, b.ngay_tao, b.ngay_cap_nhat,
                    t.ma_ve, t.ma_dat_cho, t.ma_chuyenbay, t.ma_hk, t.hang_ve,
                    t.so_ghe, t.trang_thai AS trang_thai_ve, p.ho_ten,
                    f.diem_di, f.diem_den, f.gio_khoihanh
             FROM hanh_ly b
             INNER JOIN ve_maybay t ON t.id = b.ve_maybay_id
             INNER JOIN hanhkhach p ON p.ma_hk = t.ma_hk
             INNER JOIN chuyenbay f ON f.ma_chuyenbay = t.ma_chuyenbay
             ORDER BY b.id DESC"
        );
        $items = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$item) {
            $item["id"] = (int) $item["id"];
            $item["ve_maybay_id"] = (int) $item["ve_maybay_id"];
            $item["trong_luong"] = (float) $item["trong_luong"];
        }
        unset($item);

        return $items;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function completeLoadedForFlights(array $flightCodes): void
    {
        $flightCodes = array_values(array_unique(array_filter(
            $flightCodes,
            static fn ($code): bool => is_string($code) && $code !== ""
        )));
        // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
        if ($flightCodes === []) {
            return;
        }

        $placeholders = [];
        $parameters = [];
        foreach ($flightCodes as $index => $flightCode) {
            $placeholder = ":flight_" . $index;
            $placeholders[] = $placeholder;
            $parameters[$placeholder] = $flightCode;
        }
        $statement = $this->connection->prepare(
            "UPDATE hanh_ly b
             INNER JOIN ve_maybay t ON t.id = b.ve_maybay_id
             SET b.trang_thai = 'Da hoan thanh chuyen bay'
             WHERE b.trang_thai = 'Da len may bay'
               AND t.ma_chuyenbay IN (" . implode(", ", $placeholders) . ")"
        );
        $statement->execute($parameters);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function deleteUnreceived(int $id): bool
    {
        $statement = $this->connection->prepare(
            "DELETE FROM hanh_ly WHERE id = :id AND trang_thai = 'Chua tiep nhan'"
        );
        $statement->execute([":id" => $id]);

        return $statement->rowCount() === 1;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function findTicketForUpdate(int $ticketId): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT id, trang_thai, hang_ve FROM ve_maybay WHERE id = :id LIMIT 1 FOR UPDATE"
        );
        $statement->execute([":id" => $ticketId]);
        $ticket = $statement->fetch(PDO::FETCH_ASSOC);

        return $ticket === false ? null : $ticket;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findBaggageForUpdate(int $id): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT id, ve_maybay_id, loai, trong_luong, trang_thai, ghi_chu
             FROM hanh_ly WHERE id = :id LIMIT 1 FOR UPDATE"
        );
        $statement->execute([":id" => $id]);
        $baggage = $statement->fetch(PDO::FETCH_ASSOC);

        if ($baggage === false) {
            return null;
        }

        $baggage["ve_maybay_id"] = (int) $baggage["ve_maybay_id"];
        $baggage["trong_luong"] = (float) $baggage["trong_luong"];

        return $baggage;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function findBaggageTicketId(int $id): ?int
    {
        $statement = $this->connection->prepare(
            "SELECT ve_maybay_id FROM hanh_ly WHERE id = :id LIMIT 1"
        );
        $statement->execute([":id" => $id]);
        $ticketId = $statement->fetchColumn();

        return $ticketId === false ? null : (int) $ticketId;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function checkedBaggageWeight(int $ticketId, ?int $excludedBaggageId = null): float
    {
        $sql = "SELECT trong_luong FROM hanh_ly
                WHERE ve_maybay_id = :ticket_id AND loai = 'Ky gui'";
        $parameters = [":ticket_id" => $ticketId];
        if ($excludedBaggageId !== null) {
            $sql .= " AND id <> :excluded_id";
            $parameters[":excluded_id"] = $excludedBaggageId;
        }
        $statement = $this->connection->prepare($sql . " FOR UPDATE");
        $statement->execute($parameters);

        $total = 0.0;
        while (($weight = $statement->fetchColumn()) !== false) {
            $total += (float) $weight;
        }

        return $total;
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function create(Baggage $baggage): array
    {
        $temporaryCode = "TMP-" . bin2hex(random_bytes(6));
        $statement = $this->connection->prepare(
            "INSERT INTO hanh_ly
                (ma_hanh_ly, ve_maybay_id, loai, trong_luong, trang_thai, ghi_chu)
             VALUES (:code, :ticket_id, :type, :weight, 'Chua tiep nhan', :note)"
        );
        $statement->execute([
            ":code" => $temporaryCode,
            ":ticket_id" => $baggage->ticketId,
            ":type" => $baggage->type,
            ":weight" => $baggage->weight,
            ":note" => $baggage->note,
        ]);

        $id = (int) $this->connection->lastInsertId();
        $code = "HL" . str_pad((string) $id, 8, "0", STR_PAD_LEFT);
        $updateCode = $this->connection->prepare(
            "UPDATE hanh_ly SET ma_hanh_ly = :code WHERE id = :id"
        );
        $updateCode->execute([":code" => $code, ":id" => $id]);

        return ["id" => $id, "ma_hanh_ly" => $code];
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findStatus(int $id): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT trang_thai FROM hanh_ly WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
        $status = $statement->fetchColumn();

        return $status === false ? null : (string) $status;
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function update(int $id, string $expectedStatus, Baggage $baggage): bool
    {
        $statement = $this->connection->prepare(
            "UPDATE hanh_ly
             SET loai = :type, trong_luong = :weight, trang_thai = :status, ghi_chu = :note
             WHERE id = :id AND trang_thai = :expected_status"
        );
        $statement->execute([
            ":type" => $baggage->type,
            ":weight" => $baggage->weight,
            ":status" => $baggage->status,
            ":note" => $baggage->note,
            ":id" => $id,
            ":expected_status" => $expectedStatus,
        ]);

        return $statement->rowCount() === 1 || $this->findStatus($id) === $expectedStatus;
    }
}
