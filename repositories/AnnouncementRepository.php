<?php
/*
 * Vai trò chính:
 * File AnnouncementRepository thuộc phần repositories của hệ thống quản lý sân bay.
 * Thực hiện truy vấn và thao tác dữ liệu sân bay.
 * Cung cấp dữ liệu cho lớp điều phối nghiệp vụ.
 */

declare(strict_types=1);

/** Truy vấn thông báo theo vai trò và lưu thông báo mới. */
final class AnnouncementRepository
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private PDO $connection)
    {
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function findForUser(int $userId, string $role): array
    {
        $messageQuery = $this->connection->prepare(
            "SELECT id, tieu_de, noi_dung, loai, nguoi_gui_id, nguoi_gui, vai_tro_gui,
                    vai_tro_nhan, ma_chuyenbay, thoi_gian
             FROM thong_bao
             WHERE vai_tro_nhan IN (:recipient, 'All') OR nguoi_gui_id = :sender
             ORDER BY thoi_gian DESC, id DESC
             LIMIT 100"
        );
        $messageQuery->execute([":recipient" => $role, ":sender" => $userId]);
        $messages = $messageQuery->fetchAll(PDO::FETCH_ASSOC);
        foreach ($messages as &$message) {
            $message["id"] = (int) $message["id"];
            $message["nguoi_gui_id"] = $message["nguoi_gui_id"] === null
                ? null
                : (int) $message["nguoi_gui_id"];
        }
        unset($message);

        $flightQuery = $this->connection->query(
            "SELECT ma_chuyenbay, hang_hang_khong, diem_di, diem_den, gio_khoihanh, trang_thai
             FROM chuyenbay
             ORDER BY gio_khoihanh DESC
             LIMIT 100"
        );

        return [
            "messages" => $messages,
            "flights" => $flightQuery->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    public function flightExists(string $flightCode): bool
    {
        $statement = $this->connection->prepare(
            "SELECT id FROM chuyenbay WHERE ma_chuyenbay = :code"
        );
        $statement->execute([":code" => $flightCode]);

        return (bool) $statement->fetchColumn();
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function create(Announcement $announcement): int {
        $statement = $this->connection->prepare(
            "INSERT INTO thong_bao
                (tieu_de, noi_dung, loai, nguoi_gui_id, nguoi_gui, vai_tro_gui, vai_tro_nhan, ma_chuyenbay)
             VALUES
                (:title, :content, :type, :sender_id, :sender_name, :sender_role, :recipient_role, :flight_code)"
        );
        $statement->execute([
            ":title" => $announcement->title,
            ":content" => $announcement->content,
            ":type" => $announcement->type,
            ":sender_id" => $announcement->senderId,
            ":sender_name" => $announcement->senderName,
            ":sender_role" => $announcement->senderRole,
            ":recipient_role" => $announcement->recipientRole,
            ":flight_code" => $announcement->flightCode,
        ]);

        return (int) $this->connection->lastInsertId();
    }
}
