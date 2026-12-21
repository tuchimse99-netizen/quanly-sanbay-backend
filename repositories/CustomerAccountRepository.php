<?php
/*
 * Vai trò chính:
 * File CustomerAccountRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

final class CustomerAccountRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findByIdentifier(string $identifier): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT id, email, mat_khau_ma_hoa AS password_hash,
                    ho_ten AS full_name, so_dien_thoai AS phone,
                    trang_thai AS is_active
             FROM tai_khoan_khach_hang
             WHERE email = :email OR so_dien_thoai = :phone
             LIMIT 1"
        );
        $statement->execute([":email" => $identifier, ":phone" => $identifier]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);

        return $account === false ? null : $account;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findById(int $id): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT id, email, ho_ten AS full_name,
                    so_dien_thoai AS phone, trang_thai AS is_active
             FROM tai_khoan_khach_hang WHERE id = :id LIMIT 1"
        );
        $statement->execute([":id" => $id]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);

        return $account === false ? null : $account;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function countAdminAccounts(): int
    {
        return (int) $this->connection->query("SELECT COUNT(*) FROM tai_khoan_khach_hang")->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findAdminSummaries(string $search): array
    {
        $where = "";
        $parameters = [];
        if ($search !== "") {
            $where = "WHERE ho_ten LIKE :name_search
                        OR email LIKE :email_search
                        OR so_dien_thoai LIKE :phone_search";
            $query = "%" . $search . "%";
            $parameters = [
                ":name_search" => $query,
                ":email_search" => $query,
                ":phone_search" => $query,
            ];
        }

        $statement = $this->connection->prepare(
            "SELECT id, email, ho_ten AS full_name,
                    so_dien_thoai AS phone, trang_thai AS is_active,
                    ngay_tao AS created_at
             FROM tai_khoan_khach_hang
             $where
             ORDER BY id DESC
             LIMIT 101"
        );
        $statement->execute($parameters);
        $accounts = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($accounts as &$account) {
            $account = [
                "id" => (int) $account["id"],
                "full_name" => (string) $account["full_name"],
                "masked_email" => self::maskEmail((string) $account["email"]),
                "masked_phone" => self::maskPhone((string) $account["phone"]),
                "is_active" => (bool) $account["is_active"],
                "created_at" => (string) $account["created_at"],
            ];
        }
        unset($account);

        return $accounts;
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    public function findAdminDetailsById(int $id): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT id, email, ho_ten AS full_name,
                    so_dien_thoai AS phone, trang_thai AS is_active,
                    ngay_tao AS created_at
             FROM tai_khoan_khach_hang
             WHERE id = :id
             LIMIT 1"
        );
        $statement->execute([":id" => $id]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);
        if ($account === false) {
            return null;
        }

        return [
            "id" => (int) $account["id"],
            "email" => (string) $account["email"],
            "full_name" => (string) $account["full_name"],
            "phone" => (string) $account["phone"],
            "is_active" => (bool) $account["is_active"],
            "created_at" => (string) $account["created_at"],
        ];
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function setActiveStatus(int $id, bool $isActive): void
    {
        $statement = $this->connection->prepare(
            "UPDATE tai_khoan_khach_hang SET trang_thai = :is_active WHERE id = :id"
        );
        $statement->execute([
            ":is_active" => $isActive ? 1 : 0,
            ":id" => $id,
        ]);
    }

    // Ghi chú nghiệp vụ: Kiểm tra quyền truy cập và vai trò người dùng trước khi thực hiện nghiệp vụ.
    public function logAdminAccess(
        int $actorUserId,
        ?int $customerAccountId,
        string $action,
        ?bool $oldStatus = null,
        ?bool $newStatus = null
    ): void {
        $statement = $this->connection->prepare(
            "INSERT INTO nhat_ky_truy_cap_tai_khoan_khach_hang
                (id_tai_khoan_thuc_hien, id_tai_khoan_khach_hang,
                 hanh_dong, trang_thai_cu, trang_thai_moi)
             VALUES
                (:actor_user_id, :customer_account_id,
                 :action, :old_is_active, :new_is_active)"
        );
        $statement->execute([
            ":actor_user_id" => $actorUserId,
            ":customer_account_id" => $customerAccountId,
            ":action" => $action,
            ":old_is_active" => $oldStatus === null ? null : ($oldStatus ? 1 : 0),
            ":new_is_active" => $newStatus === null ? null : ($newStatus ? 1 : 0),
        ]);
    }

    // Ghi chú nghiệp vụ: Kiểm tra quyền truy cập và vai trò người dùng trước khi thực hiện nghiệp vụ.
    public function findRecentAdminAccessLogs(int $customerAccountId): array
    {
        $statement = $this->connection->prepare(
            "SELECT log.id, account.username, log.hanh_dong,
                    log.trang_thai_cu, log.trang_thai_moi, log.ngay_tao
             FROM nhat_ky_truy_cap_tai_khoan_khach_hang AS log
             JOIN taikhoan AS account
               ON account.id = log.id_tai_khoan_thuc_hien
             WHERE log.id_tai_khoan_khach_hang = :customer_account_id
             ORDER BY log.id DESC
             LIMIT 10"
        );
        $statement->execute([":customer_account_id" => $customerAccountId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function createAccount(
        string $email,
        string $passwordHash,
        string $fullName,
        string $phone
    ): int {
        $statement = $this->connection->prepare(
            "INSERT INTO tai_khoan_khach_hang
                (email, mat_khau_ma_hoa, ho_ten, so_dien_thoai)
             VALUES (:email, :password_hash, :full_name, :phone)"
        );
        $statement->execute([
            ":email" => $email,
            ":password_hash" => $passwordHash,
            ":full_name" => $fullName,
            ":phone" => $phone,
        ]);
        $accountId = (int) $this->connection->lastInsertId();

        return $accountId;
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findPassengerProfiles(int $accountId): array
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

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function savePassengerProfile(int $accountId, array $profile): void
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
        if ($profileId !== false) {
            $this->updatePassengerProfile($accountId, (int) $profileId, $profile);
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
        $statement->execute([
            ":account_id" => $accountId,
            ":ho_ten" => $profile["ho_ten"],
            ":identity" => $profile["cccd_passport"],
            ":nationality" => $profile["quoc_tich"],
            ":date_of_birth" => $profile["ngay_sinh"],
            ":gender" => $profile["gioi_tinh"],
            ":document_type" => $profile["loai_giay_to"],
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function updatePassengerProfile(int $accountId, int $profileId, array $profile): bool
    {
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
        $statement->execute([
            ":ho_ten" => $profile["ho_ten"],
            ":identity" => $profile["cccd_passport"],
            ":nationality" => $profile["quoc_tich"],
            ":date_of_birth" => $profile["ngay_sinh"],
            ":gender" => $profile["gioi_tinh"],
            ":document_type" => $profile["loai_giay_to"],
            ":profile_id" => $profileId,
            ":account_id" => $accountId,
        ]);
        if ($statement->rowCount() > 0) {
            return true;
        }

        $exists = $this->connection->prepare(
            "SELECT 1
             FROM ho_so_hanh_khach
             WHERE id = :profile_id AND id_tai_khoan_khach_hang = :account_id
             LIMIT 1"
        );
        $exists->execute([
            ":profile_id" => $profileId,
            ":account_id" => $accountId,
        ]);

        return $exists->fetchColumn() !== false;
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    private static function maskEmail(string $email): string
    {
        $parts = explode("@", $email, 2);
        if (count($parts) !== 2) {
            return "•••";
        }
        $localPart = $parts[0];
        $visibleCharacter = mb_substr($localPart, 0, 1, "UTF-8");

        return $visibleCharacter . "•••@" . $parts[1];
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private static function maskPhone(string $phone): string
    {
        if (mb_strlen($phone, "UTF-8") <= 4) {
            return str_repeat("•", mb_strlen($phone, "UTF-8"));
        }

        return mb_substr($phone, 0, 2, "UTF-8")
            . str_repeat("•", mb_strlen($phone, "UTF-8") - 4)
            . mb_substr($phone, -2, null, "UTF-8");
    }
}
