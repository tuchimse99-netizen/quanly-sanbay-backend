<?php
declare(strict_types=1);

/** Xác thực yêu cầu đổi mật khẩu của tài khoản hiện tại. */
final class PasswordController
{
    public function __construct(private Database $database)
    {
    }

    public function handle(string $method, array $user): never
    {
        if ($method !== "POST") {
            header("Allow: POST, OPTIONS");
            ApiAccess::respond("Phương thức không được hỗ trợ.", 405);
        }

        $data = json_decode((string) file_get_contents("php://input"), true);
        if (!is_array($data)) {
            ApiAccess::respond("Dữ liệu gửi lên không hợp lệ.", 400);
        }
        $currentPassword = (string) ($data["current_password"] ?? "");
        $newPassword = (string) ($data["new_password"] ?? "");
        $newPasswordLength = function_exists("mb_strlen")
            ? mb_strlen($newPassword, "UTF-8")
            : strlen($newPassword);
        if ($currentPassword === "" || $newPasswordLength < 10 || strlen($newPassword) > 72) {
            ApiAccess::respond("Mật khẩu mới phải có ít nhất 10 ký tự và tối đa 72 byte.", 422);
        }

        try {
            $repository = new AccountRepository($this->database->getConnection());
            $storedPassword = $repository->findPassword((int) $user["id"]);
            if ($storedPassword === null) {
                ApiAccess::respond("Không tìm thấy tài khoản.", 404);
            }
            $valid = password_verify($currentPassword, $storedPassword)
                || hash_equals($storedPassword, $currentPassword);
            if (!$valid) {
                ApiAccess::respond("Mật khẩu hiện tại không chính xác.", 422);
            }
            if (password_verify($newPassword, $storedPassword) || hash_equals($storedPassword, $newPassword)) {
                ApiAccess::respond("Mật khẩu mới phải khác mật khẩu hiện tại.", 422);
            }

            $repository->updatePassword((int) $user["id"], password_hash($newPassword, PASSWORD_DEFAULT));
            echo json_encode(["status" => "success", "message" => "Đã đổi mật khẩu."], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Throwable $exception) {
            error_log((string) $exception);
            ApiAccess::respond("Không thể đổi mật khẩu.", 500);
        }
    }
}
