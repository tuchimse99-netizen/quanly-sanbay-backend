<?php
/*
 * Vai trò chính:
 * File InfrastructureController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/**
 * Xem, thêm, sửa, xóa cổng/đường băng và bảo vệ các lịch bay đang sử dụng hạ tầng.
 */
class InfrastructureController
{
    private Database $database;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(Database $database)
    {
        // Kết nối được truyền từ điểm vào API, giúp controller tập trung vào nghiệp vụ.
        $this->database = $database;
    }

    /** GET đọc hạ tầng; POST thực hiện thao tác được nêu trong trường action. */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method): void
    {
        // OPTIONS chỉ xác nhận trình duyệt được phép gọi API; không thay đổi dữ liệu.
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }

        try {
            $repository = new InfrastructureRepository($this->database->getConnection());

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

            // Chỉ nhận các trạng thái đã định nghĩa để giao diện và database dùng cùng giá trị.
            $action = $data->action ?? "";
            $gateStatuses = ["San sang", "Dang su dung", "Bao tri"];
            $runwayStatuses = ["San sang", "Bao tri"];

            if (in_array($action, ["create_gate", "update_gate"], true)) {
                // Không đổi mã/xếp bảo trì cổng nếu việc đó làm ảnh hưởng lịch bay hiện có.
                $id = $action === "update_gate" ? $this->infrastructureId($data) : null;
                $code = $this->infrastructureText($data, "ma_cong", 20);
                $name = $this->infrastructureText($data, "ten_cong", 50);
                $status = $data->trang_thai ?? null;
                if (!is_string($status) || !in_array($status, $gateStatuses, true)) {
                    $this->respond("error", "Trạng thái cổng không hợp lệ.", null, 400);
                }
                $gateModel = new AirportResource($code, $name, $status);

                if ($id !== null) {
                    $current = $repository->findGate($id);
                    if (!$current) {
                        $this->respond("error", "Không tìm thấy cổng cần cập nhật.", null, 404);
                    }
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    if ($current["ma_cong"] !== $code && $repository->gateFlightCounts($current["ma_cong"])["flight_count"] > 0) {
                        $this->respond("error", "Không thể đổi mã cổng đang được lịch chuyến bay tham chiếu.", null, 409);
                    }
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    if ($status === "Bao tri" && $current["ma_cong"] === $code && $repository->gateFlightCounts($code)["upcoming_flight_count"] > 0) {
                        $this->respond("error", "Không thể chuyển sang bảo trì khi còn chuyến bay sắp sử dụng cổng này.", null, 409);
                    }
                    $repository->updateGate($id, $gateModel);
                    $this->respond("success", "Cập nhật cổng thành công.");
                }

                $repository->createGate($gateModel);
                $this->respond("success", "Thêm cổng thành công.");
            }

            if ($action === "delete_gate") {
                // Không xóa cổng đang được chuyến bay tham chiếu.
                $id = $this->infrastructureId($data);
                $gate = $repository->findGate($id);
                if (!$gate) {
                    $this->respond("error", "Không tìm thấy cổng cần xóa.", null, 404);
                }
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if ($repository->gateFlightCounts($gate["ma_cong"])["flight_count"] > 0) {
                    $this->respond("error", "Cổng đang được chuyến bay tham chiếu. Hãy đổi hoặc bỏ cổng trên các chuyến bay trước khi xóa.", null, 409);
                }
                $repository->deleteGate($id);
                $this->respond("success", "Xóa cổng thành công.");
            }

            if (in_array($action, ["create_runway", "update_runway"], true)) {
                // Đường băng đang có chuyến sắp dùng không thể chuyển sang bảo trì.
                $id = $action === "update_runway" ? $this->infrastructureId($data) : null;
                $code = $this->infrastructureText($data, "ma_duong_bang", 20);
                $name = $this->infrastructureText($data, "ten_duong_bang", 100);
                $status = $data->trang_thai ?? null;
                if (!is_string($status) || !in_array($status, $runwayStatuses, true)) {
                    $this->respond("error", "Trạng thái đường băng không hợp lệ.", null, 400);
                }
                $runwayModel = new AirportResource($code, $name, $status);

                if ($id !== null) {
                    $current = $repository->findRunway($id);
                    if (!$current) {
                        $this->respond("error", "Không tìm thấy đường băng cần cập nhật.", null, 404);
                    }
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    if ($status === "Bao tri" && $repository->runwayFlightCounts($current["ma_duong_bang"])["upcoming_flight_count"] > 0) {
                        $this->respond("error", "Không thể chuyển sang bảo trì khi còn chuyến bay sắp sử dụng đường băng này.", null, 409);
                    }
                    $repository->updateRunway($id, $runwayModel);
                    $this->respond("success", "Cập nhật đường băng thành công.");
                }

                $repository->createRunway($runwayModel);
                $this->respond("success", "Thêm đường băng thành công.");
            }

            if ($action === "delete_runway") {
                // Bảo toàn liên kết lịch bay bằng cách từ chối xóa đường băng đang được dùng.
                $id = $this->infrastructureId($data);
                $runway = $repository->findRunway($id);
                if (!$runway) {
                    $this->respond("error", "Không tìm thấy đường băng cần xóa.", null, 404);
                }
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if ($repository->runwayFlightCounts($runway["ma_duong_bang"])["flight_count"] > 0) {
                    $this->respond("error", "Đường băng đang được chuyến bay tham chiếu. Hãy đổi hoặc bỏ đường băng trên các chuyến bay trước khi xóa.", null, 409);
                }
                $repository->deleteRunway($id);
                $this->respond("success", "Xóa đường băng thành công.");
            }

            $this->respond("error", "Thao tác không hợp lệ.", null, 400);
        } catch (PDOException $exception) {
            // Lỗi SQL thường gặp là mã hạ tầng trùng; ghi log để tra cứu và trả thông báo dễ hiểu.
            error_log((string) $exception);
            if ($exception->getCode() === "23000") {
                $this->respond("error", "Mã cổng hoặc đường băng đã tồn tại. " . $exception->getMessage(), null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý hạ tầng. " . $exception->getMessage(), null, 500);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý hạ tầng. " . $exception->getMessage(), null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function infrastructureText(object $data, string $field, int $maxLength): string
    {
        // Dùng chung kiểm tra cho mã/tên: phải là chữ, không rỗng và không vượt giới hạn cột.
        if (!isset($data->$field) || !is_string($data->$field)) {
            $this->respond("error", "Thiếu hoặc sai dữ liệu trường " . $field . ".", null, 400);
        }
        $value = trim($data->$field);
        if ($value === "" || mb_strlen($value, "UTF-8") > $maxLength) {
            $this->respond("error", "Dữ liệu trường " . $field . " không hợp lệ.", null, 400);
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function infrastructureId(object $data): int
    {
        // Chỉ nhận ID nguyên dương để tránh cập nhật/xóa nhầm bản ghi.
        $id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            $this->respond("error", "ID hạ tầng không hợp lệ.", null, 400);
        }
        return $id;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, ?array $data = null, int $httpStatus = 200): void
    {
        // Chuẩn hóa JSON response và kết thúc để không chạy thêm nhánh xử lý.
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
