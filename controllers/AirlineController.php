<?php
/*
 * Vai trò chính:
 * File AirlineController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

final class AirlineController
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private Database $database)
    {
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method): void
    {
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }

        $db = null;
        try {
            $db = $this->database->getConnection();
            $repository = new AirlineRepository($db);

            if ($method === "GET") {
                $this->respond("success", "", $repository->findAll());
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
            if (!in_array($action, ["create", "update", "delete"], true)) {
                $this->respond("error", "Thao tác hãng hàng không không hợp lệ.", null, 400);
            }

            $id = null;
            if ($action !== "create") {
                $id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
                if (!$id || $id < 1) {
                    $this->respond("error", "ID hãng hàng không không hợp lệ.", null, 400);
                }
            }

            if ($action === "delete") {
                $code = $repository->findCodeById($id);
                if ($code === null) {
                    $this->respond("error", "Không tìm thấy hãng hàng không.", null, 404);
                }
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if ($repository->countFlightsByCode($code) > 0) {
                    $this->respond("error", "Không thể xóa hãng đang được chuyến bay sử dụng.", null, 409);
                }
                $repository->deleteById($id);
                $this->respond("success", "Đã xóa hãng hàng không.");
            }

            $code = strtoupper($this->requiredText($data, "ma_hang", "mã hãng", 20));
            if (!preg_match("/^[A-Z0-9][A-Z0-9_-]{1,19}$/", $code)) {
                $this->respond("error", "Mã hãng chỉ gồm 2–20 chữ cái, chữ số, dấu gạch ngang hoặc gạch dưới.", null, 400);
            }
            $name = $this->requiredText($data, "ten_hang", "tên hãng", 100);
            $logoProvided = property_exists($data, "logo");
            $logo = $logoProvided ? $this->optionalImage($data, "logo", "logo") : null;
            $airline = new Airline($code, $name, $logo);

            if ($action === "create") {
                $repository->create($airline);
                $this->respond("success", "Đã thêm hãng hàng không.");
            }

            if ($repository->update($id, $airline, $logoProvided) === 0 && !$repository->exists($id)) {
                $this->respond("error", "Không tìm thấy hãng hàng không.", null, 404);
            }
            $this->respond("success", "Đã cập nhật hãng hàng không.");
        } catch (PDOException $exception) {
            error_log((string) $exception);
            if ($exception->getCode() === "23000") {
                $this->respond("error", "Mã hãng hàng không đã tồn tại hoặc hãng đang được tham chiếu.", null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý hãng hàng không.", null, 500);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý hãng hàng không.", null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function requiredText(object $data, string $field, string $label, int $maxLength): string
    {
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
    private function optionalImage(object $data, string $field, string $label): ?string
    {
        if (!property_exists($data, $field) || $data->$field === null || $data->$field === "") {
            return null;
        }
        if (!is_string($data->$field)) {
            $this->respond("error", $label . " không hợp lệ.", null, 400);
        }
        $image = trim($data->$field);
        if ($image === "") {
            return null;
        }
        if (
            strlen($image) > 3.5 * 1024 * 1024
            || !preg_match(
                "/\\Adata:image\\/(?:webp|png|jpe?g|gif);base64,([A-Za-z0-9+\\/]*={0,2})\\z/i",
                $image,
                $matches
            )
            || base64_decode($matches[1], true) === false
        ) {
            $this->respond("error", $label . " phải là ảnh hợp lệ và không vượt quá 3,5 MB.", null, 400);
        }
        return $image;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, ?array $data = null, int $httpStatus = 200): never
    {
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
