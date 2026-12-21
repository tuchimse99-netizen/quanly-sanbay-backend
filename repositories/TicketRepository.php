<?php
/*
 * Vai trò chính:
 * File TicketRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Lưu vé, thanh toán và các thông tin liên quan đến đặt chỗ. */
final class TicketRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findSeats(string $flightCode): array
    {
        $statement = $this->connection->prepare(
            "SELECT so_ghe, hang_ve, trang_thai
             FROM ve_maybay
             WHERE ma_chuyenbay = :ma_chuyenbay
             ORDER BY so_ghe"
        );
        $statement->execute([":ma_chuyenbay" => $flightCode]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findAll(): array
    {
        $statement = $this->connection->query(
            "SELECT t.id, t.ma_ve, t.ma_dat_cho, t.ma_chuyenbay, t.ma_hk,
                    p.ho_ten, t.hang_ve, t.so_ghe, t.gia_ve, t.trang_thai, t.ngay_dat, t.gio_checkin,
                    CASE WHEN pay.phuong_thuc = 'QR mo phong' THEN 'Chuyen khoan QR'
                         ELSE pay.phuong_thuc END AS phuong_thuc_thanh_toan,
                    pay.trang_thai AS trang_thai_thanh_toan,
                    pay.nguon_xac_nhan AS nguon_xac_nhan_thanh_toan,
                    pay.ngay_thanh_toan,
                    f.diem_di, f.diem_den, f.gio_khoihanh, f.ma_cong
             FROM ve_maybay t
             INNER JOIN hanhkhach p ON p.ma_hk = t.ma_hk
             INNER JOIN chuyenbay f ON f.ma_chuyenbay = t.ma_chuyenbay
             LEFT JOIN thanh_toan pay ON pay.ve_maybay_id = t.id
             ORDER BY t.id DESC"
        );
        $tickets = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($tickets as &$ticket) {
            $ticket["id"] = (int) $ticket["id"];
            $ticket["gia_ve"] = (float) $ticket["gia_ve"];
            $ticket["phuong_thuc_thanh_toan"] = $ticket["phuong_thuc_thanh_toan"] === null
                ? null
                : (string) $ticket["phuong_thuc_thanh_toan"];
        }
        unset($ticket);

        return $tickets;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findForAction(int $id): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT t.id, t.ma_chuyenbay, t.ma_hk, t.hang_ve, t.so_ghe, t.trang_thai, t.gia_ve,
                    pay.id AS payment_id, pay.so_tien AS payment_amount,
                    pay.phuong_thuc AS payment_method, pay.trang_thai AS payment_status,
                    f.gio_khoihanh, f.trang_thai AS flight_status
             FROM ve_maybay t
             INNER JOIN chuyenbay f ON f.ma_chuyenbay = t.ma_chuyenbay
             LEFT JOIN thanh_toan pay ON pay.ve_maybay_id = t.id
             WHERE t.id = :id"
        );
        $statement->execute([":id" => $id]);
        $ticket = $statement->fetch(PDO::FETCH_ASSOC);

        return $ticket === false ? null : $ticket;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function checkIn(int $id): bool
    {
        $statement = $this->connection->prepare(
            "UPDATE ve_maybay
             SET trang_thai = 'Da check-in', gio_checkin = NOW()
             WHERE id = :id AND trang_thai = 'Da dat'"
        );
        $statement->execute([":id" => $id]);

        return $statement->rowCount() === 1;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function cancel(int $id): bool
    {
        $statement = $this->connection->prepare(
            "UPDATE ve_maybay SET trang_thai = 'Da huy'
             WHERE id = :id AND trang_thai = 'Da dat'"
        );
        $statement->execute([":id" => $id]);

        return $statement->rowCount() === 1;
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function deleteBooked(int $id): bool
    {
        $statement = $this->connection->prepare(
            "DELETE FROM ve_maybay WHERE id = :id AND trang_thai = 'Da dat'"
        );
        $statement->execute([":id" => $id]);

        return $statement->rowCount() === 1;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function findFlight(string $flightCode): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT gio_khoihanh, trang_thai, trang_thai AS trang_thai_lich
             FROM chuyenbay WHERE ma_chuyenbay = :ma_chuyenbay"
        );
        $statement->execute([":ma_chuyenbay" => $flightCode]);
        $flight = $statement->fetch(PDO::FETCH_ASSOC);

        return $flight === false ? null : $flight;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function lockFlight(string $flightCode): bool
    {
        $statement = $this->connection->prepare(
            "SELECT id FROM chuyenbay WHERE ma_chuyenbay = :ma_chuyenbay FOR UPDATE"
        );
        $statement->execute([":ma_chuyenbay" => $flightCode]);

        return (bool) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findCapacity(string $flightCode): mixed
    {
        $statement = $this->connection->prepare(
            "SELECT a.so_ghe FROM chuyenbay f
             LEFT JOIN may_bay a ON a.id = f.may_bay_id
             WHERE f.ma_chuyenbay = :ma_chuyenbay"
        );
        $statement->execute([":ma_chuyenbay" => $flightCode]);
        $capacity = $statement->fetchColumn();

        return $capacity === false ? null : $capacity;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findPassengerStatus(string $passengerCode): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT trang_thai FROM hanhkhach WHERE ma_hk = :ma_hk"
        );
        $statement->execute([":ma_hk" => $passengerCode]);
        $status = $statement->fetchColumn();

        return $status === false ? null : (string) $status;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function findReservedSeats(string $flightCode, int $excludedTicketId): array
    {
        $statement = $this->connection->prepare(
            "SELECT so_ghe FROM ve_maybay
             WHERE ma_chuyenbay = :ma_chuyenbay AND trang_thai <> 'Da huy' AND id <> :id"
        );
        $statement->execute([":ma_chuyenbay" => $flightCode, ":id" => $excludedTicketId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function countActiveTickets(string $flightCode): int
    {
        $statement = $this->connection->prepare(
            "SELECT COUNT(*) FROM ve_maybay
             WHERE ma_chuyenbay = :ma_chuyenbay AND trang_thai <> 'Da huy'"
        );
        $statement->execute([":ma_chuyenbay" => $flightCode]);

        return (int) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function createPassenger(Passenger $passenger): string
    {
        $temporaryCode = "NEW-" . bin2hex(random_bytes(8));
        $statement = $this->connection->prepare(
            "INSERT INTO hanhkhach
                (ma_hk, ho_ten, cccd_passport, quoc_tich, so_dien_thoai, email, trang_thai)
             VALUES
                (:ma_hk, :ho_ten, :cccd_passport, :quoc_tich, :so_dien_thoai, :email, 'Active')"
        );
        $statement->execute([
            ":ma_hk" => $temporaryCode,
            ":ho_ten" => $passenger->name,
            ":cccd_passport" => $passenger->identity,
            ":quoc_tich" => $passenger->nationality,
            ":so_dien_thoai" => $passenger->phone,
            ":email" => $passenger->email,
        ]);
        $id = (int) $this->connection->lastInsertId();
        $code = "HK" . str_pad((string) $id, 2, "0", STR_PAD_LEFT);
        $update = $this->connection->prepare(
            "UPDATE hanhkhach SET ma_hk = :ma_hk WHERE id = :id"
        );
        $update->execute([":ma_hk" => $code, ":id" => $id]);

        return $code;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function createTicket(Ticket $ticket): array
    {
        $statement = $this->connection->prepare(
            "INSERT INTO ve_maybay
                (ma_ve, ma_chuyenbay, ma_hk, hang_ve, so_ghe, gia_ve, ma_dat_cho, ngay_dat, trang_thai)
             VALUES (:ma_ve, :ma_chuyenbay, :ma_hk, :hang_ve, :so_ghe, :gia_ve, :ma_dat_cho, NOW(), 'Da dat')"
        );
        $statement->execute([
            ":ma_ve" => "TMP" . bin2hex(random_bytes(6)),
            ":ma_chuyenbay" => $ticket->flightCode,
            ":ma_hk" => $ticket->passengerCode,
            ":hang_ve" => $ticket->ticketClass,
            ":so_ghe" => $ticket->seat,
            ":gia_ve" => $ticket->price,
            ":ma_dat_cho" => $ticket->bookingCode,
        ]);
        $id = (int) $this->connection->lastInsertId();
        $ticketCode = "TKT" . str_pad((string) $id, 7, "0", STR_PAD_LEFT);
        $update = $this->connection->prepare(
            "UPDATE ve_maybay SET ma_ve = :ma_ve WHERE id = :id"
        );
        $update->execute([":ma_ve" => $ticketCode, ":id" => $id]);

        return ["id" => $id, "ma_ve" => $ticketCode, "ma_dat_cho" => $ticket->bookingCode];
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function recordPayment(int $ticketId, string $method, string $price, string $source): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO thanh_toan
                (ve_maybay_id, phuong_thuc, so_tien, trang_thai, nguon_xac_nhan, ngay_thanh_toan)
             VALUES (:ve_maybay_id, :phuong_thuc, :so_tien, 'Da thanh toan', :source, NOW())"
        );
        $statement->execute([
            ":ve_maybay_id" => $ticketId,
            ":phuong_thuc" => $method,
            ":so_tien" => $price,
            ":source" => $source,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function confirmPayment(int $ticketId, string $source): bool
    {
        $statement = $this->connection->prepare(
            "UPDATE thanh_toan
             SET trang_thai = 'Da thanh toan', nguon_xac_nhan = :source, ngay_thanh_toan = NOW()
             WHERE ve_maybay_id = :ticket_id AND trang_thai = 'Cho xac nhan'"
        );
        $statement->execute([":ticket_id" => $ticketId, ":source" => $source]);

        return $statement->rowCount() === 1;
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function updateBooked(int $id, Ticket $ticket): int
    {
        $statement = $this->connection->prepare(
            "UPDATE ve_maybay
             SET ma_chuyenbay = :ma_chuyenbay, ma_hk = :ma_hk, hang_ve = :hang_ve,
                 so_ghe = :so_ghe, gia_ve = :gia_ve
             WHERE id = :id AND trang_thai = 'Da dat'"
        );
        $statement->execute([
            ":ma_chuyenbay" => $ticket->flightCode,
            ":ma_hk" => $ticket->passengerCode,
            ":hang_ve" => $ticket->ticketClass,
            ":so_ghe" => $ticket->seat,
            ":gia_ve" => $ticket->price,
            ":id" => $id,
        ]);

        return $statement->rowCount();
    }
}
