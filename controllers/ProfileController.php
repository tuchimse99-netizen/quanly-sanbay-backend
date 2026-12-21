<?php
/*
 * Vai trò chính:
 * File ProfileController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/** Đọc và cập nhật hồ sơ của tài khoản đang đăng nhập. */
final class ProfileController
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private Database $database)
    {
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method, array $user): never
    {
        try {
            $repository = new AccountRepository($this->database->getConnection());
            if ($method === "GET") {
                $profile = $repository->findById((int) $user["id"]);
                if ($profile === null) {
                    ApiAccess::respond("Không tìm thấy hồ sơ tài khoản.", 404);
                }

                $profileData = [
                    "id" => $profile->id,
                    "username" => $profile->username,
                    "email" => $profile->email,
                    "full_name" => $profile->fullName,
                    "role" => ApiAccess::canonicalRole($profile->role) ?? "",
                ];
                echo json_encode(["status" => "success", "data" => $profileData], JSON_UNESCAPED_UNICODE);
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
            $fullName = trim((string) ($data["full_name"] ?? ""));
            $email = trim((string) ($data["email"] ?? ""));
            if ($fullName === "" || mb_strlen($fullName, "UTF-8") > 100) {
                ApiAccess::respond("Họ và tên không hợp lệ.", 422);
            }
            if ($email !== "" && (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                ApiAccess::respond("Email hồ sơ không hợp lệ.", 422);
            }

            $profile = $repository->findById((int) $user["id"]);
            if ($profile === null) {
                ApiAccess::respond("Không tìm thấy hồ sơ tài khoản.", 404);
            }
            $updatedProfile = new Account(
                $profile->id,
                $profile->username,
                $fullName,
                $email === "" ? null : $email,
                $profile->role,
                $profile->active
            );
            $repository->updateProfile($updatedProfile);
            $_SESSION["full_name"] = $fullName;
            echo json_encode(["status" => "success", "message" => "Đã cập nhật hồ sơ."], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Throwable $exception) {
            error_log((string) $exception);
            ApiAccess::respond("Không thể xử lý hồ sơ tài khoản.", 500);
        }
    }
}
