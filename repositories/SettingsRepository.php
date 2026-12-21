<?php
/*
 * Vai trò chính:
 * File SettingsRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Đọc và lưu các thiết lập chung của sân bay. */
final class SettingsRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findGeneral(): array
    {
        $statement = $this->connection->query(
            "SELECT setting_key, setting_value
             FROM settings WHERE setting_key IN ('store_name', 'admin_email')"
        );
        $settings = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $settings[$row["setting_key"]] = $row["setting_value"];
        }

        return $settings;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    public function saveValue(string $key, string $value): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        );
        $statement->execute([":key" => $key, ":value" => $value]);
    }
}
