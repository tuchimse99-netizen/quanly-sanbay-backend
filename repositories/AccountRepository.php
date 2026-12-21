<?php
/*
 * Vai trò chính:
 * File AccountRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Lưu trữ và truy vấn tài khoản, hồ sơ cá nhân, mật khẩu. */
final class AccountRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findById(int $id): ?Account
    {
        $statement = $this->connection->prepare(
            "SELECT id, username, fullname, email, role, is_active
             FROM taikhoan WHERE id = :id LIMIT 1"
        );
        $statement->execute([":id" => $id]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);

        if ($account === false) {
            return null;
        }

        return new Account(
            (int) $account["id"],
            (string) $account["username"],
            (string) $account["fullname"],
            $account["email"] === null ? null : (string) $account["email"],
            (string) $account["role"],
            (int) $account["is_active"] === 1
        );
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đăng nhập, xác thực tài khoản hoặc đăng xuất.
    public function findForLogin(string $username): ?array
    {
        $statement = $this->connection->prepare(
            "SELECT id, username, password, fullname, email, role, is_active
             FROM taikhoan WHERE username = :username LIMIT 1"
        );
        $statement->execute([":username" => $username]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);

        return $account === false ? null : $account;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function hasActiveStaffRecord(int $accountId): bool
    {
        $statement = $this->connection->prepare(
            "SELECT trang_thai FROM nhan_su WHERE taikhoan_id = :account_id LIMIT 1"
        );
        $statement->execute([":account_id" => $accountId]);
        $status = $statement->fetchColumn();

        return $status === false || $status === "Active";
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function updateProfile(Account $account): void
    {
        $statement = $this->connection->prepare(
            "UPDATE taikhoan SET fullname = :fullname, email = :email WHERE id = :id"
        );
        $statement->execute([
            ":fullname" => $account->fullName,
            ":email" => $account->email,
            ":id" => $account->id,
        ]);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đăng nhập, xác thực tài khoản hoặc đăng xuất.
    public function findPassword(int $id): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT password FROM taikhoan WHERE id = :id LIMIT 1"
        );
        $statement->execute([":id" => $id]);
        $password = $statement->fetchColumn();

        return is_string($password) ? $password : null;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đăng nhập, xác thực tài khoản hoặc đăng xuất.
    public function updatePassword(int $id, string $passwordHash): void
    {
        $statement = $this->connection->prepare(
            "UPDATE taikhoan SET password = :password WHERE id = :id"
        );
        $statement->execute([":password" => $passwordHash, ":id" => $id]);
    }
}
