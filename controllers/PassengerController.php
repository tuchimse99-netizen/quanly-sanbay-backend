<?php
/*
 * Vai trò chính:
 * File PassengerController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/**
 * Xử lý đọc, thêm, sửa, xóa hồ sơ hành khách và kiểm tra liên kết vé.
 */
class PassengerController
{
    private Database $database;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(Database $database)
    {
        // Controller nhận cấu hình database dùng chung từ API entry point.
        $this->database = $database;
    }

    /** Chọn nhánh xử lý theo HTTP method và action gửi trong JSON. */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method, string $role): void
    {
        // OPTIONS là bước kiểm tra quyền gọi từ trình duyệt, không phải thao tác hồ sơ.
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }

        try {
            $repository = new PassengerRepository($this->database->getConnection());

            if ($method === "GET") {
                // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
                if ($role !== "Administrator" && (isset($_GET["id"]) || isset($_GET["detail"]))) {
                    $this->respond("error", "Bạn không có quyền xem chi tiết hồ sơ hành khách.", null, 403);
                }
                $passengers = $repository->findAll();
                // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
                if ($role !== "Administrator") {
                    foreach ($passengers as &$passenger) {
                        $identity = (string) $passenger["cccd_passport"];
                        $passenger["cccd_passport"] = $identity === ""
                            ? ""
                            : "•••••••" . mb_substr($identity, -4, null, "UTF-8");
                        $passenger["so_dien_thoai"] = null;
                        $passenger["email"] = null;
                        unset($passenger["anh_chan_dung"]);
                    }
                    unset($passenger);
                }
                $this->respond("success", "", $passengers);
            }

            if ($method !== "POST") {
                header("Allow: GET, POST, OPTIONS");
                $this->respond("error", "Phương thức không được hỗ trợ.", null, 405);
            }

            $data = json_decode(file_get_contents("php://input"));
            if (!is_object($data)) {
                $this->respond("error", "Dữ liệu gửi lên không hợp lệ.", null, 400);
            }

            $action = $data->action ?? "";
            // Chỉ cho phép ba thao tác đã được hỗ trợ: thêm, sửa hoặc xóa hồ sơ.
            if (!in_array($action, ["create", "update", "delete"], true)) {
                $this->respond("error", "Thao tác không hợp lệ.", null, 400);
            }

            $id = null;
            if ($action !== "create") {
                $id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
                if (!$id || $id < 1) {
                    $this->respond("error", "ID hành khách không hợp lệ.", null, 400);
                }
            }

            if ($action === "delete") {
                // Không xóa hồ sơ nếu vé còn tham chiếu để bảo toàn tính toàn vẹn dữ liệu.
                $passengerCode = $repository->findCodeById($id);
                if ($passengerCode === null) {
                    $this->respond("error", "Không tìm thấy hành khách cần xóa.", null, 404);
                }
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if ($repository->hasTickets($passengerCode)) {
                    $this->respond("error", "Không thể xóa hành khách đang có vé hoặc lịch sử chuyến bay", null, 409);
                }
                $repository->deleteById($id);
                $this->respond("success", "Xóa hành khách thành công.");
            }

            $name = $this->requiredText($data, "ho_ten", "họ và tên", 100);
            $identity = $this->requiredText($data, "cccd_passport", "CCCD/hộ chiếu", 30);
            $nationality = $this->requiredText($data, "quoc_tich", "quốc tịch", 80);
            $phone = $this->optionalText($data, "so_dien_thoai", "số điện thoại", 20);
            $email = $this->optionalText($data, "email", "email", 100);
            if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->respond("error", "Địa chỉ email không hợp lệ.", null, 400);
            }

            $status = $data->trang_thai ?? "Active";
            if (!is_string($status) || !in_array($status, ["Active", "Inactive"], true)) {
                $this->respond("error", "Trạng thái hành khách không hợp lệ.", null, 400);
            }
            $passengerModel = new Passenger($name, $identity, $nationality, $phone, $email, $status);

            if ($action === "create") {
                $repository->create($passengerModel);
                $this->respond("success", "Thêm hành khách thành công.");
            }

            // Cập nhật thông tin hồ sơ, không thay đổi mã HK để các vé đang liên kết vẫn đúng.
            if (!$repository->update($id, $passengerModel)) {
                $this->respond("error", "Không tìm thấy hành khách cần cập nhật.", null, 404);
            }
            $this->respond("success", "Cập nhật hành khách thành công.");
        } catch (PDOException $exception) {
            error_log((string) $exception);
            if ($exception->getCode() === "23000" && ($exception->errorInfo[1] ?? null) === 1451) {
                $this->respond("error", "Không thể xóa hành khách đang có vé hoặc lịch sử chuyến bay", null, 409);
            }
            if ($exception->getCode() === "23000") {
                $this->respond("error", "CCCD/hộ chiếu đã tồn tại hoặc hành khách đang được vé tham chiếu.", null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý hành khách.", null, 500);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý hành khách.", null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function requiredText(object $data, string $field, string $label, int $maxLength): string
    {
        // Kiểm tra trường bắt buộc, loại bỏ khoảng trắng thừa và giới hạn độ dài UTF-8.
        if (!isset($data->$field) || !is_string($data->$field)) {
            $this->respond("error", "Vui lòng nhập " . $label . ".", null, 400);
        }
        $value = trim($data->$field);
        if ($value === "" || mb_strlen($value, "UTF-8") > $maxLength) {
            $this->respond("error", $label . " không hợp lệ hoặc vượt quá giới hạn.", null, 400);
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function optionalText(object $data, string $field, string $label, int $maxLength): ?string
    {
        // Trường tùy chọn rỗng được chuẩn hóa thành NULL để lưu đúng vào database.
        if (!property_exists($data, $field) || $data->$field === null || $data->$field === "") {
            return null;
        }
        if (!is_string($data->$field)) {
            $this->respond("error", $label . " không hợp lệ.", null, 400);
        }
        $value = trim($data->$field);
        if ($value === "") {
            return null;
        }
        if (mb_strlen($value, "UTF-8") > $maxLength) {
            $this->respond("error", $label . " vượt quá giới hạn.", null, 400);
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, ?array $data = null, int $httpStatus = 200): void
    {
        // Trả JSON rồi dừng request để tránh chạy tiếp sang nhánh xử lý khác.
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
