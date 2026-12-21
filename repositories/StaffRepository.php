<?php
/*
 * Vai trò chính:
 * File StaffRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Truy vấn hồ sơ nhân sự và đồng bộ trạng thái tài khoản liên kết. */
final class StaffRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findAll(): array
    {
        $staffQuery = $this->connection->query(
            "SELECT s.id, s.ma_nv AS ma_nhanvien, s.ho_ten, s.chuc_vu, s.ca_truc,
                    s.anh_the, s.so_dien_thoai AS sdt, s.trang_thai, s.taikhoan_id,
                    a.username AS tai_khoan, a.fullname AS tai_khoan_ten
             FROM nhan_su s
             LEFT JOIN taikhoan a ON a.id = s.taikhoan_id
             ORDER BY s.id DESC"
        );
        $staff = $staffQuery->fetchAll(PDO::FETCH_ASSOC);
        foreach ($staff as &$member) {
            $member["id"] = (int) $member["id"];
            $member["taikhoan_id"] = $member["taikhoan_id"] === null
                ? null
                : (int) $member["taikhoan_id"];
        }
        unset($member);

        $accountsQuery = $this->connection->query(
            "SELECT id, username, fullname
             FROM taikhoan
             WHERE role = 'staff'
             ORDER BY fullname, username"
        );
        $accounts = $accountsQuery->fetchAll(PDO::FETCH_ASSOC);
        foreach ($accounts as &$account) {
            $account["id"] = (int) $account["id"];
        }
        unset($account);

        return ["staff" => $staff, "accounts" => $accounts];
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findLinkedAccountForUpdate(int $staffId): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT taikhoan_id FROM nhan_su WHERE id = :id FOR UPDATE"
        );
        $statement->execute([":id" => $staffId]);
        $staff = $statement->fetch(PDO::FETCH_ASSOC);

        return $staff === false ? null : $staff;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findForUpdate(int $staffId): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT taikhoan_id, anh_the FROM nhan_su WHERE id = :id FOR UPDATE"
        );
        $statement->execute([":id" => $staffId]);
        $staff = $statement->fetch(PDO::FETCH_ASSOC);

        return $staff === false ? null : $staff;
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function updateStatus(int $staffId, string $status): void
    {
        $statement = $this->connection->prepare(
            "UPDATE nhan_su SET trang_thai = :status WHERE id = :id"
        );
        $statement->execute([":status" => $status, ":id" => $staffId]);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function setAccountActive(int $accountId, bool $active): void
    {
        $statement = $this->connection->prepare(
            "UPDATE taikhoan SET is_active = :active WHERE id = :id"
        );
        $statement->execute([":active" => $active ? 1 : 0, ":id" => $accountId]);
    }

    // Ghi chú nghiệp vụ: Kiểm tra quyền truy cập và vai trò người dùng trước khi thực hiện nghiệp vụ.
    public function accountHasStaffRole(int $accountId): bool
    {
        $statement = $this->connection->prepare(
            "SELECT role FROM taikhoan WHERE id = :id LIMIT 1"
        );
        $statement->execute([":id" => $accountId]);

        return $statement->fetchColumn() === "staff";
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function accountLinkedToOtherStaff(int $accountId, ?int $staffId): bool
    {
        $statement = $this->connection->prepare(
            "SELECT id FROM nhan_su
             WHERE taikhoan_id = :account_id AND id <> :staff_id
             LIMIT 1"
        );
        $statement->execute([":account_id" => $accountId, ":staff_id" => $staffId ?? 0]);

        return (bool) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function updateStaff(int $id, StaffMember $staff): void {
        $statement = $this->connection->prepare(
            "UPDATE nhan_su
             SET ho_ten = :name, chuc_vu = :position, ca_truc = :shift,
                 so_dien_thoai = :phone, trang_thai = :status, taikhoan_id = :account_id,
                 anh_the = :photo
             WHERE id = :id"
        );
        $statement->execute([
            ":name" => $staff->name,
            ":position" => $staff->position,
            ":shift" => $staff->shift,
            ":phone" => $staff->phone,
            ":status" => $staff->status,
            ":account_id" => $staff->accountId,
            ":photo" => $staff->photo,
            ":id" => $id,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function createAccount(string $username, string $password, string $name, string $status): int
    {
        $statement = $this->connection->prepare(
            "INSERT INTO taikhoan (username, password, fullname, email, role, is_active)
             VALUES (:username, :password, :fullname, NULL, 'staff', :active)"
        );
        $statement->execute([
            ":username" => $username,
            ":password" => password_hash($password, PASSWORD_DEFAULT),
            ":fullname" => $name,
            ":active" => $status === "Active" ? 1 : 0,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function createStaff(StaffMember $staff): int {
        $statement = $this->connection->prepare(
            "INSERT INTO nhan_su
                (ma_nv, ho_ten, chuc_vu, ca_truc, so_dien_thoai, trang_thai, taikhoan_id, anh_the)
             VALUES (:code, :name, :position, :shift, :phone, :status, :account_id, :photo)"
        );
        $statement->execute([
            ":code" => "TMP-" . bin2hex(random_bytes(8)),
            ":name" => $staff->name,
            ":position" => $staff->position,
            ":shift" => $staff->shift,
            ":phone" => $staff->phone,
            ":status" => $staff->status,
            ":account_id" => $staff->accountId,
            ":photo" => $staff->photo,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function employeeCodeExists(string $code): bool
    {
        $statement = $this->connection->prepare(
            "SELECT 1 FROM nhan_su WHERE ma_nv = :code LIMIT 1"
        );
        $statement->execute([":code" => $code]);

        return (bool) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function updateEmployeeCode(int $id, string $code): void
    {
        $statement = $this->connection->prepare(
            "UPDATE nhan_su SET ma_nv = :code WHERE id = :id"
        );
        $statement->execute([":code" => $code, ":id" => $id]);
    }
}
