<?php
declare(strict_types=1);

/** Kiểm tra dữ liệu cài đặt và quản lý giao dịch lưu cấu hình. */
final class SettingsController
{
    public function __construct(private Database $database)
    {
    }

    public function handle(string $method): never
    {
        $db = null;
        try {
            $db = $this->database->getConnection();
            $repository = new SettingsRepository($db);
            if ($method === "GET") {
                echo json_encode(["status" => "success", "data" => $repository->findGeneral()], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($method !== "POST") {
                header("Allow: GET, POST, OPTIONS");
                ApiAccess::respond("Phương thức không được hỗ trợ.", 405);
            }

            $data = json_decode((string) file_get_contents("php://input"), true);
            if (!is_array($data)) {
                ApiAccess::respond("Dữ liệu gửi lên không hợp lệ.", 400);
            }
            $storeName = trim((string) ($data["store_name"] ?? ""));
            $email = trim((string) ($data["admin_email"] ?? ""));
            if ($storeName === "" || mb_strlen($storeName, "UTF-8") > 100) {
                ApiAccess::respond("Tên sân bay không hợp lệ.", 422);
            }
            if ($email !== "" && (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                ApiAccess::respond("Email quản trị không hợp lệ.", 422);
            }

            $db->beginTransaction();
            $repository->saveValue("store_name", $storeName);
            $repository->saveValue("admin_email", $email);
            $db->commit();
            echo json_encode(["status" => "success", "message" => "Đã lưu cài đặt sân bay."], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Throwable $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            ApiAccess::respond("Không thể xử lý cài đặt sân bay.", 500);
        }
    }
}
