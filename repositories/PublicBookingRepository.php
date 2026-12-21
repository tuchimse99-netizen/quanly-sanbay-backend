<?php
/*
 * Vai trò chính:
 * File PublicBookingRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Truy vấn yêu cầu đặt vé và lưu các bước xác nhận trong MySQL. */
final class PublicBookingRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findRequests(): array
    {
        $statement = $this->connection->query(
            "SELECT r.id, r.ma_yeu_cau,
                    COALESCE(r.ma_nhom_yeu_cau, r.ma_yeu_cau) AS ma_nhom_yeu_cau,
                    r.ma_chuyenbay, r.ho_ten, r.cccd_passport,
                    r.quoc_tich, r.so_dien_thoai, r.email, r.hang_ve, r.gia_ve, r.ghe_uu_tien,
                    r.ngay_sinh, r.gioi_tinh, r.loai_giay_to,
                    r.phuong_thuc_thanh_toan, r.trang_thai_thanh_toan,
                    r.noi_dung_chuyen_khoan, r.nguon_xac_nhan_thanh_toan,
                    r.trang_thai, r.ve_maybay_id, r.ngay_tao,
                    f.diem_di, f.diem_den, f.gio_khoihanh
             FROM yeu_cau_dat_ve r
             LEFT JOIN chuyenbay f ON f.ma_chuyenbay = r.ma_chuyenbay
             ORDER BY (r.trang_thai = 'Cho xac nhan') DESC, r.ngay_tao DESC
             LIMIT 200"
        );

        $requests = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($requests as &$request) {
            $request["gia_ve"] = (float) $request["gia_ve"];
        }
        unset($request);

        return $requests;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function findFlightForSeatMap(string $flightCode): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT f.gio_khoihanh, f.trang_thai, a.so_ghe
             FROM chuyenbay f
             LEFT JOIN may_bay a ON a.id = f.may_bay_id
             WHERE f.ma_chuyenbay = :code"
        );
        $statement->execute([":code" => $flightCode]);
        $flight = $statement->fetch(PDO::FETCH_ASSOC);

        return $flight === false ? null : $flight;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findReservations(string $flightCode): array
    {
        $statement = $this->connection->prepare(
            "SELECT so_ghe, trang_thai
             FROM ve_maybay
             WHERE ma_chuyenbay = :code AND trang_thai <> 'Da huy'
             ORDER BY so_ghe"
        );
        $statement->execute([":code" => $flightCode]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    public function findAvailableFlights(): array
    {
        $statement = $this->connection->query(
            "SELECT f.ma_chuyenbay, f.hang_hang_khong, f.diem_di, f.diem_den,
                    f.gio_khoihanh, f.gio_hacanh, f.ma_cong, f.trang_thai AS trang_thai_lich,
                    a.dong_may_bay,
                    COALESCE(a.so_ghe, 0) AS suc_chua,
                    COALESCE(a.so_ghe, 0) AS so_ghe_may_bay,
                    COUNT(t.id) AS so_ve_da_dat
             FROM chuyenbay f
             LEFT JOIN may_bay a ON a.id = f.may_bay_id
             LEFT JOIN ve_maybay t
               ON t.ma_chuyenbay = f.ma_chuyenbay AND t.trang_thai <> 'Da huy'
             WHERE f.gio_khoihanh > NOW() AND f.trang_thai <> 'Huy'
             GROUP BY f.id, f.ma_chuyenbay, f.hang_hang_khong, f.diem_di, f.diem_den,
                      f.gio_khoihanh, f.gio_hacanh, f.ma_cong, f.trang_thai, a.dong_may_bay, a.so_ghe
             HAVING COUNT(t.id) < COALESCE(a.so_ghe, 0)
             ORDER BY f.gio_khoihanh"
        );
        $flights = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($flights as &$flight) {
            $flight["suc_chua"] = (int) $flight["suc_chua"];
            $flight["so_ve_da_dat"] = (int) $flight["so_ve_da_dat"];
            $flight += SeatPricing::flightFareDetails($flight);
        }
        unset($flight);

        return $flights;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function findFlightForBooking(string $flightCode, bool $lock): ?array
    {
        $lockClause = $lock ? " FOR UPDATE" : "";
        $statement = $this->connection->prepare(
            "SELECT f.ma_chuyenbay, f.gio_khoihanh, f.trang_thai, a.so_ghe AS suc_chua
             FROM chuyenbay f
             LEFT JOIN may_bay a ON a.id = f.may_bay_id
             WHERE f.ma_chuyenbay = :code{$lockClause}"
        );
        $statement->execute([":code" => $flightCode]);
        $flight = $statement->fetch(PDO::FETCH_ASSOC);

        return $flight === false ? null : $flight;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findOccupiedSeatsForUpdate(string $flightCode): array
    {
        $statement = $this->connection->prepare(
            "SELECT so_ghe FROM ve_maybay
             WHERE ma_chuyenbay = :flight AND trang_thai <> 'Da huy' FOR UPDATE"
        );
        $statement->execute([":flight" => $flightCode]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function requestGroupCodeExists(string $groupCode): bool
    {
        $statement = $this->connection->prepare(
            "SELECT 1 FROM yeu_cau_dat_ve WHERE ma_nhom_yeu_cau = :code LIMIT 1"
        );
        $statement->execute([":code" => $groupCode]);

        return (bool) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function createRequest(
        PublicBookingRequest $request,
        string $groupCode,
        string $paymentMethod,
        string $paymentStatus,
        ?string $paymentMemo,
        ?string $paymentSource,
        int $fare,
        ?int $customerAccountId = null
    ): string {
        $statement = $this->connection->prepare(
            "INSERT INTO yeu_cau_dat_ve
                (ma_yeu_cau, ma_nhom_yeu_cau, ma_chuyenbay, id_tai_khoan_khach_hang, ho_ten, cccd_passport, quoc_tich,
                 so_dien_thoai, email, hang_ve, ghe_uu_tien, ngay_sinh, gioi_tinh,
                 loai_giay_to, gia_ve, phuong_thuc_thanh_toan, trang_thai_thanh_toan,
                 noi_dung_chuyen_khoan, nguon_xac_nhan_thanh_toan)
             VALUES
                (:ma_yeu_cau, :ma_nhom_yeu_cau, :ma_chuyenbay, :customer_account_id, :ho_ten, :cccd_passport, :quoc_tich,
                 :so_dien_thoai, :email, :hang_ve, :ghe_uu_tien, :ngay_sinh, :gioi_tinh,
                 :loai_giay_to, :gia_ve, :phuong_thuc_thanh_toan, :trang_thai_thanh_toan,
                 :noi_dung_chuyen_khoan, :nguon_xac_nhan_thanh_toan)"
        );
        $statement->execute([
            ":ma_yeu_cau" => "TMP-" . bin2hex(random_bytes(8)),
            ":ma_nhom_yeu_cau" => $groupCode,
            ":ma_chuyenbay" => $request->flightCode,
            ":customer_account_id" => $customerAccountId,
            ":ho_ten" => $request->name,
            ":cccd_passport" => $request->identity,
            ":quoc_tich" => $request->nationality,
            ":so_dien_thoai" => $request->phone,
            ":email" => $request->email,
            ":hang_ve" => $request->ticketClass,
            ":ghe_uu_tien" => $request->preferredSeat,
            ":ngay_sinh" => $request->dateOfBirth,
            ":gioi_tinh" => $request->gender,
            ":loai_giay_to" => $request->documentType,
            ":gia_ve" => $fare,
            ":phuong_thuc_thanh_toan" => $paymentMethod,
            ":trang_thai_thanh_toan" => $paymentStatus,
            ":noi_dung_chuyen_khoan" => $paymentMemo,
            ":nguon_xac_nhan_thanh_toan" => $paymentSource,
        ]);
        $id = (int) $this->connection->lastInsertId();
        $code = "REQ" . str_pad((string) $id, 7, "0", STR_PAD_LEFT);
        $update = $this->connection->prepare(
            "UPDATE yeu_cau_dat_ve SET ma_yeu_cau = :code WHERE id = :id"
        );
        $update->execute([":code" => $code, ":id" => $id]);

        return $code;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function saveCustomerPassengerProfile(int $accountId, array $passenger): void
    {
        $existing = $this->connection->prepare(
            "SELECT id
             FROM ho_so_hanh_khach
             WHERE id_tai_khoan_khach_hang = :account_id
             ORDER BY id
             LIMIT 1"
        );
        $existing->execute([":account_id" => $accountId]);
        $profileId = $existing->fetchColumn();
        $values = [
            ":account_id" => $accountId,
            ":ho_ten" => $passenger["name"],
            ":identity" => $passenger["identity"],
            ":nationality" => $passenger["nationality"],
            ":date_of_birth" => $passenger["date_of_birth"],
            ":gender" => $passenger["gender"],
            ":document_type" => $passenger["document_type"],
        ];
        if ($profileId !== false) {
            $statement = $this->connection->prepare(
                "UPDATE ho_so_hanh_khach
                 SET ho_ten = :ho_ten,
                     cccd_passport = :identity,
                     quoc_tich = :nationality,
                     ngay_sinh = :date_of_birth,
                     gioi_tinh = :gender,
                     loai_giay_to = :document_type
                 WHERE id = :profile_id AND id_tai_khoan_khach_hang = :account_id"
            );
            $values[":profile_id"] = (int) $profileId;
            $statement->execute($values);
            return;
        }

        $statement = $this->connection->prepare(
            "INSERT INTO ho_so_hanh_khach
                (id_tai_khoan_khach_hang, ho_ten, cccd_passport, quoc_tich,
                 ngay_sinh, gioi_tinh, loai_giay_to)
             VALUES
                (:account_id, :ho_ten, :identity, :nationality,
                 :date_of_birth, :gender, :document_type)
             ON DUPLICATE KEY UPDATE
                ho_ten = VALUES(ho_ten),
                quoc_tich = VALUES(quoc_tich),
                ngay_sinh = VALUES(ngay_sinh),
                gioi_tinh = VALUES(gioi_tinh),
                loai_giay_to = VALUES(loai_giay_to)"
        );
        $statement->execute($values);
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findCustomerPassengerProfiles(int $accountId): array
    {
        $statement = $this->connection->prepare(
            "SELECT id, ho_ten, cccd_passport, quoc_tich,
                    DATE_FORMAT(ngay_sinh, '%Y-%m-%d') AS ngay_sinh,
                    gioi_tinh, loai_giay_to
             FROM ho_so_hanh_khach
             WHERE id_tai_khoan_khach_hang = :account_id
             ORDER BY id"
        );
        $statement->execute([":account_id" => $accountId]);
        $profiles = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($profiles as &$profile) {
            $profile["id"] = (int) $profile["id"];
        }
        unset($profile);

        return $profiles;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findGroupRequestsForUpdate(string $groupCode): array
    {
        $statement = $this->connection->prepare(
            "SELECT * FROM yeu_cau_dat_ve
             WHERE ma_nhom_yeu_cau = :code
             ORDER BY id
             FOR UPDATE"
        );
        $statement->execute([":code" => $groupCode]);

        $requests = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($requests as &$request) {
            $request["gia_ve"] = (float) $request["gia_ve"];
        }
        unset($request);

        return $requests;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findRequestForUpdate(int $id): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT * FROM yeu_cau_dat_ve WHERE id = :id FOR UPDATE"
        );
        $statement->execute([":id" => $id]);
        $request = $statement->fetch(PDO::FETCH_ASSOC);

        return $request === false ? null : $request;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function rejectRequest(int $id): void
    {
        $statement = $this->connection->prepare(
            "UPDATE yeu_cau_dat_ve SET trang_thai = 'Tu choi' WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function rejectGroup(string $groupCode): void
    {
        $statement = $this->connection->prepare(
            "UPDATE yeu_cau_dat_ve
             SET trang_thai = 'Tu choi'
             WHERE ma_nhom_yeu_cau = :code AND trang_thai = 'Cho xac nhan'"
        );
        $statement->execute([":code" => $groupCode]);
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findPassengerByIdentityForUpdate(string $identity): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT ma_hk, trang_thai FROM hanhkhach
             WHERE cccd_passport = :identity FOR UPDATE"
        );
        $statement->execute([":identity" => $identity]);
        $passenger = $statement->fetch(PDO::FETCH_ASSOC);

        return $passenger === false ? null : $passenger;
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function createPassengerFromRequest(Passenger $passenger): string
    {
        $statement = $this->connection->prepare(
            "INSERT INTO hanhkhach
                (ma_hk, ho_ten, cccd_passport, quoc_tich, so_dien_thoai, email,
                 ngay_sinh, gioi_tinh, loai_giay_to, trang_thai)
             VALUES
                (:code, :name, :identity, :nationality, :phone, :email,
                 :date_of_birth, :gender, :document_type, 'Active')"
        );
        $statement->execute([
            ":code" => "NEW-" . bin2hex(random_bytes(8)),
            ":name" => $passenger->name,
            ":identity" => $passenger->identity,
            ":nationality" => $passenger->nationality,
            ":phone" => $passenger->phone,
            ":email" => $passenger->email,
            ":date_of_birth" => $passenger->dateOfBirth,
            ":gender" => $passenger->gender,
            ":document_type" => $passenger->documentType,
        ]);
        $id = (int) $this->connection->lastInsertId();
        $code = "HK" . str_pad((string) $id, 2, "0", STR_PAD_LEFT);
        $update = $this->connection->prepare(
            "UPDATE hanhkhach SET ma_hk = :code WHERE id = :id"
        );
        $update->execute([":code" => $code, ":id" => $id]);

        return $code;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đặt vé và yêu cầu của khách hàng.
    public function updatePassengerFromBooking(Passenger $passenger): void
    {
        $statement = $this->connection->prepare(
            "UPDATE hanhkhach
             SET ho_ten = :name, quoc_tich = :nationality,
                 so_dien_thoai = COALESCE(:phone, so_dien_thoai),
                 email = COALESCE(:email, email),
                 ngay_sinh = :date_of_birth, gioi_tinh = :gender,
                 loai_giay_to = :document_type
             WHERE cccd_passport = :identity"
        );
        $statement->execute([
            ":name" => $passenger->name,
            ":nationality" => $passenger->nationality,
            ":phone" => $passenger->phone,
            ":email" => $passenger->email,
            ":date_of_birth" => $passenger->dateOfBirth,
            ":gender" => $passenger->gender,
            ":document_type" => $passenger->documentType,
            ":identity" => $passenger->identity,
        ]);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function ticketCodeExists(string $code): bool
    {
        $statement = $this->connection->prepare(
            "SELECT 1 FROM ve_maybay WHERE ma_dat_cho = :code LIMIT 1"
        );
        $statement->execute([":code" => $code]);

        return (bool) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function createTicket(Ticket $ticket): array
    {
        $statement = $this->connection->prepare(
            "INSERT INTO ve_maybay
                (ma_ve, ma_chuyenbay, ma_hk, hang_ve, so_ghe, gia_ve, ma_dat_cho, ngay_dat, trang_thai)
             VALUES
                (:ma_ve, :ma_chuyenbay, :ma_hk, :hang_ve, :so_ghe, :gia_ve, :ma_dat_cho, NOW(), 'Da dat')"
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
        $code = "TKT" . str_pad((string) $id, 7, "0", STR_PAD_LEFT);
        $update = $this->connection->prepare(
            "UPDATE ve_maybay SET ma_ve = :code WHERE id = :id"
        );
        $update->execute([":code" => $code, ":id" => $id]);

        return ["id" => $id, "ma_ve" => $code, "ma_dat_cho" => $ticket->bookingCode];
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function recordPayment(int $ticketId, string $method, string $price, string $source): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO thanh_toan
                (ve_maybay_id, phuong_thuc, so_tien, trang_thai, nguon_xac_nhan, ngay_thanh_toan)
             VALUES (:ticket_id, :method, :amount, 'Da thanh toan', :source, NOW())"
        );
        $statement->execute([
            ":ticket_id" => $ticketId,
            ":method" => $method,
            ":amount" => $price,
            ":source" => $source,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function recordPendingPayment(int $ticketId, string $method, string $price): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO thanh_toan
                (ve_maybay_id, phuong_thuc, so_tien, trang_thai, nguon_xac_nhan, ngay_thanh_toan)
             VALUES (:ticket_id, :method, :amount, 'Cho xac nhan', NULL, NULL)"
        );
        $statement->execute([
            ":ticket_id" => $ticketId,
            ":method" => $method,
            ":amount" => $price,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function confirmRequest(
        int $requestId,
        int $ticketId,
        bool $paymentConfirmed,
        bool $paymentPending = false
    ): bool
    {
        $statement = $this->connection->prepare(
            "UPDATE yeu_cau_dat_ve
             SET trang_thai = 'Da xac nhan', ve_maybay_id = :ticket_id,
                 trang_thai_thanh_toan = CASE
                     WHEN :payment_confirmed_status = 1 THEN 'Da thanh toan'
                     WHEN :payment_pending_status = 1 THEN 'Cho xac nhan'
                     ELSE 'Chua thanh toan'
                 END,
                 nguon_xac_nhan_thanh_toan = CASE
                     WHEN :payment_confirmed_source = 1 THEN COALESCE(nguon_xac_nhan_thanh_toan, 'Nhan vien')
                     ELSE nguon_xac_nhan_thanh_toan
                 END
             WHERE id = :id AND trang_thai = 'Cho xac nhan'"
        );
        $statement->execute([
            ":ticket_id" => $ticketId,
            ":payment_confirmed_status" => $paymentConfirmed ? 1 : 0,
            ":payment_pending_status" => $paymentPending ? 1 : 0,
            ":payment_confirmed_source" => $paymentConfirmed ? 1 : 0,
            ":id" => $requestId,
        ]);

        return $statement->rowCount() === 1;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function countActiveTickets(string $flightCode): int
    {
        $statement = $this->connection->prepare(
            "SELECT COUNT(*) FROM ve_maybay
             WHERE ma_chuyenbay = :flight AND trang_thai <> 'Da huy'"
        );
        $statement->execute([":flight" => $flightCode]);

        return (int) $statement->fetchColumn();
    }
}
