<?php
/*
 * Vai trò chính:
 * File PasswordController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/** Xác thực yêu cầu đổi mật khẩu của tài khoản hiện tại. */
final class PasswordController
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private Database $database)
    {
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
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
        // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
        if ($currentPassword === "" || $newPasswordLength < 10 || strlen($newPassword) > 72) {
            ApiAccess::respond("Mật khẩu mới phải có ít nhất 10 ký tự và tối đa 72 byte.", 422);
        }

        try {
            $repository = new AccountRepository($this->database->getConnection());
            $storedPassword = $repository->findPassword((int) $user["id"]);
            // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
            if ($storedPassword === null) {
                ApiAccess::respond("Không tìm thấy tài khoản.", 404);
            }
            $valid = password_verify($currentPassword, $storedPassword)
                || hash_equals($storedPassword, $currentPassword);
            if (!$valid) {
                ApiAccess::respond("Mật khẩu hiện tại không chính xác.", 422);
            }
            // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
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
