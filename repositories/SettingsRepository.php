<?php
declare(strict_types=1);

/** Đọc và lưu các thiết lập chung của sân bay. */
final class SettingsRepository
{
    public function __construct(private PDO $connection)
    {
    }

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

    public function saveValue(string $key, string $value): void
    {
        $statement = $this->connection->prepare(
            "INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        );
        $statement->execute([":key" => $key, ":value" => $value]);
    }
}
