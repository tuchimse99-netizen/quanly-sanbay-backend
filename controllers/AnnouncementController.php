<?php
/*
 * Vai trò chính:
 * File AnnouncementController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/**
 * Xử lý thông báo sân bay và điều phối nội bộ theo vai trò người gửi/nhận.
 */
class AnnouncementController
{
    private Database $database;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(Database $database)
    {
        // Nhận database connection để controller chỉ điều phối request và nghiệp vụ.
        $this->database = $database;
    }

    /** Đọc thông báo phù hợp vai trò hoặc tạo thông báo/điều phối mới. */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method): void
    {
        // OPTIONS là bước kiểm tra trước của trình duyệt khi gọi API từ giao diện khác địa chỉ.
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }

        // Danh tính và vai trò chỉ lấy từ phiên phía máy chủ, không tin dữ liệu client gửi.
        $userId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
        $role = $this->canonicalRole((string) ($_SESSION["role"] ?? ""));
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if (!$userId || $role === null) {
            $this->respond("error", "Vui lòng đăng nhập bằng tài khoản chủ sân bay hoặc nhân viên.", 401);
            return;
        }

        try {
            $db = $this->database->getConnection();
            $repository = new AnnouncementRepository($db);
            if ($method === "GET") {
                $data = $repository->findForUser($userId, $role);
                $this->respond("success", "", 200, [
                    "messages" => $data["messages"],
                    "flights" => $data["flights"],
                    "current_user" => [
                        "id" => $userId,
                        "name" => (string) ($_SESSION["full_name"] ?? $_SESSION["username"] ?? "Người dùng"),
                        "role" => $role,
                    ],
                ]);
                return;
            }

            if ($method !== "POST") {
                header("Allow: GET, POST, OPTIONS");
                $this->respond("error", "Phương thức không được hỗ trợ.", 405);
                return;
            }

            $data = json_decode(file_get_contents("php://input"));
            if (!is_object($data)) {
                $this->respond("error", "Dữ liệu gửi lên không hợp lệ.", 400);
                return;
            }

            // "announcement" là thông báo chung; "dispatch" là trao đổi riêng giữa hai vai trò.
            $type = $data->loai ?? null;
            if (!is_string($type) || !in_array($type, ["announcement", "dispatch"], true)) {
                $this->respond("error", "Loại nội dung không hợp lệ.", 400);
                return;
            }

            // Chỉ chủ sân bay được phát thông báo chung; cả hai vai trò có thể điều phối nội bộ.
            // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
            if ($type === "announcement" && $role !== "Administrator") {
                $this->respond("error", "Chỉ chủ sân bay được phát thông báo chung.", 403);
                return;
            }

            $title = $this->requiredText($data, "tieu_de", "tiêu đề", 255);
            $content = $this->requiredText($data, "noi_dung", "nội dung", 5000);
            $flightCode = $this->optionalText($data, "ma_chuyenbay", 50);
            // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
            if ($flightCode !== null && !$repository->flightExists($flightCode)) {
                $this->respond("error", "Không tìm thấy chuyến bay được liên kết.", 400);
                return;
            }

            // Xác định người nhận cố định theo vai trò, không cho client tự chọn để vượt quyền.
            $recipientRole = "All";
            if ($type === "dispatch") {
                $recipientRole = $role === "Administrator" ? "Nhân viên" : "Administrator";
            }

            $announcement = new Announcement(
                $title,
                $content,
                $type,
                $userId,
                (string) ($_SESSION["full_name"] ?? $_SESSION["username"] ?? "Người dùng"),
                $role,
                $recipientRole,
                $flightCode
            );
            $messageId = $repository->create($announcement);

            $this->respond("success", $type === "announcement" ? "Đã phát thông báo chung." : "Đã gửi điều phối nội bộ.", 201, [
                "id" => $messageId,
            ]);
        } catch (PDOException $exception) {
            error_log((string) $exception);
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý thông báo.", 500);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý thông báo.", 500);
        }
    }

    // Ghi chú nghiệp vụ: Kiểm tra quyền truy cập và vai trò người dùng trước khi thực hiện nghiệp vụ.
    private function canonicalRole(string $role): ?string
    {
        // Chấp nhận giá trị role cũ/mới nhưng chỉ trả về hai vai trò chuẩn của hệ thống.
        // Chấp nhận cách viết khác nhau nhưng chỉ dùng hai tên vai trò thống nhất trong ứng dụng.
        $normalized = mb_strtolower(trim($role), "UTF-8");
        if (in_array($normalized, ["administrator", "admin", "chủ", "chu", "chủ sân bay", "chu san bay"], true)) {
            return "Administrator";
        }
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if (in_array($normalized, ["nhân viên", "nhan vien", "employee", "staff"], true)) {
            return "Nhân viên";
        }
        return null;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function requiredText(object $data, string $field, string $label, int $maxLength): string
    {
        // Kiểm tra tiêu đề/nội dung bắt buộc và chiều dài tối đa.
        if (!isset($data->$field) || !is_string($data->$field)) {
            $this->respond("error", "Vui lòng nhập " . $label . ".", 400);
            return "";
        }
        $value = trim($data->$field);
        if ($value === "" || mb_strlen($value, "UTF-8") > $maxLength) {
            $this->respond("error", $label . " không hợp lệ hoặc vượt quá giới hạn.", 400);
            return "";
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function optionalText(object $data, string $field, int $maxLength): ?string
    {
        // Mã chuyến bay có thể bỏ trống; nếu có thì phải là chuỗi trong giới hạn.
        if (!property_exists($data, $field) || $data->$field === null || $data->$field === "") {
            return null;
        }
        if (!is_string($data->$field)) {
            $this->respond("error", "Mã chuyến bay không hợp lệ.", 400);
            return null;
        }
        $value = trim($data->$field);
        if ($value === "") {
            return null;
        }
        if (mb_strlen($value, "UTF-8") > $maxLength) {
            $this->respond("error", "Mã chuyến bay không hợp lệ.", 400);
            return null;
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, int $httpStatus, ?array $data = null): void
    {
        // Kết thúc request bằng phản hồi JSON thống nhất.
        http_response_code($httpStatus);
        $response = ["status" => $status];
        if ($message !== "") {
            $response["message"] = $message;
        }
        if ($data !== null) {
            $response["data"] = $data;
        }
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
