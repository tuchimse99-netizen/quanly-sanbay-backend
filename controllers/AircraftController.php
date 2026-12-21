<?php
/*
 * Vai trò chính:
 * File AircraftController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/** Kiểm tra yêu cầu máy bay và điều phối thao tác qua repository. */
final class AircraftController
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private Database $database)
    {
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method): never
    {
        try {
            $repository = new AircraftRepository($this->database->getConnection());
            if ($method === "GET") {
                $this->respond("success", "", ["aircraft" => $repository->findAll()]);
            }
            if ($method !== "POST") {
                header("Allow: GET, POST, OPTIONS");
                $this->respond("error", "Phương thức không được hỗ trợ.", null, 405);
            }

            $data = json_decode((string) file_get_contents("php://input"));
            if (!is_object($data)) {
                $this->respond("error", "Dữ liệu gửi lên không hợp lệ.", null, 400);
            }
            ApiAccess::requireRole("Administrator");

            $action = $data->action ?? "";
            if (!in_array($action, ["create_aircraft", "update_aircraft", "delete_aircraft"], true)) {
                $this->respond("error", "Thao tác không hợp lệ.", null, 400);
            }
            $id = null;
            if ($action !== "create_aircraft") {
                $id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
                if (!$id || $id < 1) {
                    $this->respond("error", "ID máy bay không hợp lệ.", null, 400);
                }
            }

            if ($action === "delete_aircraft") {
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if ($repository->countFlights($id) > 0) {
                    $this->respond("error", "Không thể xóa máy bay đang được lịch bay tham chiếu.", null, 409);
                }
                if ($repository->delete($id) !== 1) {
                    $this->respond("error", "Không tìm thấy máy bay cần xóa.", null, 404);
                }
                $this->respond("success", "Đã xóa máy bay.");
            }

            $registration = strtoupper($this->requiredText($data, "ma_dang_ky", 20));
            $manufacturer = $this->requiredText($data, "hang_san_xuat", 80);
            $model = $this->requiredText($data, "dong_may_bay", 80);
            $operator = $this->requiredText($data, "hang_hang_khong", 100);
            $seats = filter_var($data->so_ghe ?? null, FILTER_VALIDATE_INT);
            if (!$seats || $seats < 1 || $seats > 65535) {
                $this->respond("error", "Sức chứa ghế phải từ 1 đến 65535.", null, 400);
            }

            $serial = $data->so_serial ?? null;
            if ($serial !== null && (!is_string($serial) || mb_strlen(trim($serial), "UTF-8") > 40)) {
                $this->respond("error", "Số serial không hợp lệ.", null, 400);
            }
            $serial = $serial === null || trim($serial) === "" ? null : trim($serial);

            $year = $data->nam_san_xuat ?? null;
            if ($year !== null && $year !== "" && (!filter_var($year, FILTER_VALIDATE_INT) || (int) $year < 1901 || (int) $year > 2155)) {
                $this->respond("error", "Năm sản xuất không hợp lệ.", null, 400);
            }
            $year = $year === null || $year === "" ? null : (int) $year;

            $status = $data->trang_thai ?? "San sang";
            if (!is_string($status) || !in_array($status, ["San sang", "Bao tri", "Ngung khai thac", "Da thanh ly"], true)) {
                $this->respond("error", "Trạng thái máy bay không hợp lệ.", null, 400);
            }
            $notes = $data->ghi_chu ?? null;
            if ($notes !== null && (!is_string($notes) || mb_strlen($notes, "UTF-8") > 1000)) {
                $this->respond("error", "Ghi chú vượt quá giới hạn.", null, 400);
            }

            $aircraft = new Aircraft(
                $registration,
                $serial,
                $manufacturer,
                $model,
                $operator,
                $seats,
                $year,
                $status,
                $notes
            );
            if ($action === "create_aircraft") {
                $repository->create($aircraft);
                $message = "Đã đăng ký máy bay.";
            } else {
                if ($repository->update($id, $aircraft) === 0 && !$repository->exists($id)) {
                    $this->respond("error", "Không tìm thấy máy bay cần cập nhật.", null, 404);
                }
                $message = "Đã cập nhật thông tin máy bay.";
            }
            $this->respond("success", $message);
        } catch (PDOException $exception) {
            error_log((string) $exception);
            $mysqlErrorCode = $exception->errorInfo[1] ?? null;
            if ($exception->getCode() === "23000" && $mysqlErrorCode === 1062) {
                $this->respond("error", "Mã đăng ký hoặc số serial đã tồn tại.", null, 409);
            }
            if ($exception->getCode() === "23000" && $mysqlErrorCode === 1451) {
                $this->respond("error", "Không thể xóa máy bay đang được dữ liệu khác tham chiếu.", null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý máy bay.", null, 500);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý máy bay.", null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function requiredText(object $data, string $field, int $maxLength): string
    {
        $value = $data->{$field} ?? null;
        if (!is_string($value) || trim($value) === "" || mb_strlen(trim($value), "UTF-8") > $maxLength) {
            $this->respond("error", "Dữ liệu trường " . $field . " không hợp lệ.", null, 400);
        }

        return trim($value);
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
