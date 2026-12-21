<?php
/*
 * Vai trò chính:
 * File FlightController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/**
 * Xử lý xem, thêm, sửa, xóa lịch bay và kiểm tra cổng/đường băng trước khi lưu.
 */
class FlightController
{
    private Database $database;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(Database $database)
    {
        // Model Flight dùng kết nối MySQL này để đọc và ghi chuyến bay.
        $this->database = $database;
    }

    /** Đọc danh sách hoặc kiểm tra dữ liệu để thêm, sửa, xóa chuyến bay. */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method): void
    {
        // OPTIONS là yêu cầu kiểm tra trước của trình duyệt, không đọc hay thay đổi lịch bay.
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }

        if ($method !== "GET" && $method !== "POST") {
            header("Allow: GET, POST, OPTIONS");
            $this->respond("error", "Phương thức không được hỗ trợ.", null, 405);
        }

        $db = null;
        try {
            $db = $this->database->getConnection();
            $repository = new FlightRepository($db);
            $flight = new Flight($db);

            if ($method === "GET") {
                // Đồng bộ hành lý khi lịch chuyến bay xác định là đã đến nơi.
                $stmt = $flight->readAll();
                $flights = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $arrivedFlightCodes = [];
                foreach ($flights as &$record) {
                    $record["id"] = (int) $record["id"];
                    $record["may_bay_id"] = $record["may_bay_id"] === null ? null : (int) $record["may_bay_id"];
                    $record["so_ghe_may_bay"] = $record["so_ghe_may_bay"] === null ? null : (int) $record["so_ghe_may_bay"];
                    if (is_string($record["ten_hang_lien_ket"] ?? null) && $record["ten_hang_lien_ket"] !== "") {
                        $record["hang_hang_khong"] = $record["ten_hang_lien_ket"];
                    }
                    unset($record["ten_hang_lien_ket"]);
                    $record["trang_thai_lich"] = $record["trang_thai"];
                    $record["trang_thai"] = $this->effectiveFlightStatus($record);
                    $record += SeatPricing::flightFareDetails($record);
                    if ($record["trang_thai"] === "Da den") {
                        $arrivedFlightCodes[] = (string) $record["ma_chuyenbay"];
                    }
                }
                unset($record);
                $this->completeArrivedBaggage($db, $arrivedFlightCodes);
                $this->respond("success", "", $flights);
            }

            $data = json_decode(file_get_contents("php://input"));
            // POST gửi một đối tượng JSON; action cho biết người dùng muốn thêm, sửa hay xóa.
            if (!is_object($data)) {
                $this->respond("error", "Dữ liệu gửi lên không hợp lệ.", null, 400);
            }

            $action = $data->action ?? "";
            if ($action === "delete") {
                // Giữ lịch sử vé: từ chối xóa chuyến bay còn vé liên kết.
                $flight->id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if (!$flight->id || $flight->id < 1) {
                    $this->respond("error", "Không tìm thấy hoặc không thể xóa chuyến bay.", null, 404);
                }
                // Tìm mã chuyến bay để kiểm tra các vé đang liên kết trước khi xóa.
                $flightCode = $repository->findCodeById($flight->id);
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if ($flightCode === null) {
                    $this->respond("error", "Không tìm thấy chuyến bay cần xóa.", null, 404);
                }
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if ($repository->countTicketsByCode($flightCode) > 0) {
                    $this->respond("error", "Không thể xóa chuyến bay đang có vé liên kết vì hệ thống giữ lịch sử vé, check-in và thanh toán. Hãy sửa chuyến bay và chuyển trạng thái sang Hủy.", null, 409);
                }
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if (!$flight->delete()) {
                    $this->respond("error", "Không thể xóa chuyến bay.", null, 409);
                }
                $this->respond("success", "Xóa chuyến bay thành công.");
            }

            if ($action !== "create" && $action !== "update") {
                $this->respond("error", "Thao tác không hợp lệ.", null, 400);
            }

            // Chặn dữ liệu thiếu/sai kiểu/vượt chiều dài trước khi dùng trong nghiệp vụ.
            $requiredFields = [
                "ma_chuyenbay" => 50,
                "ma_hang" => 20,
                "diem_di" => 100,
                "diem_den" => 100,
                "gio_khoihanh" => 19,
                "gio_hacanh" => 19,
                "trang_thai" => 50,
            ];
            foreach ($requiredFields as $field => $maxLength) {
                if (!isset($data->$field) || !is_string($data->$field) || trim($data->$field) === "") {
                    $this->respond("error", "Thiếu hoặc sai dữ liệu trường " . $field . ".", null, 400);
                }
                if (mb_strlen($data->$field, "UTF-8") > $maxLength) {
                    $this->respond("error", "Dữ liệu trường " . $field . " vượt quá giới hạn.", null, 400);
                }
            }

            // Trạng thái và thời gian phải nằm trong các giá trị hợp lệ của lịch bay.
            $allowedStatuses = ["Dung gio", "Hoan", "Huy"];
            if (!in_array($data->trang_thai, $allowedStatuses, true)) {
                $this->respond("error", "Trạng thái chuyến bay không hợp lệ.", null, 400);
            }

            if (!$this->isValidDateTime($data->gio_khoihanh) || !$this->isValidDateTime($data->gio_hacanh)) {
                $this->respond("error", "Định dạng ngày giờ không hợp lệ.", null, 400);
            }
            // Chuyển chuỗi ngày giờ thành đối tượng để so sánh giờ đến với giờ đi.
            $departure = new DateTime($data->gio_khoihanh);
            $arrival = new DateTime($data->gio_hacanh);
            if ($arrival <= $departure) {
                $this->respond("error", "Giờ hạ cánh phải hợp lệ và sau giờ khởi hành.", null, 400);
            }

            $airlineCode = trim($data->ma_hang);
            $airlineName = $repository->findAirlineName($airlineCode);
            if ($airlineName === null) {
                $this->respond("error", "Hãng hàng không được chọn không tồn tại. Hãy chọn hãng trong danh sách.", null, 400);
            }

            $gate = $data->ma_cong ?? null;
            if ($gate !== null && (!is_string($gate) || mb_strlen($gate, "UTF-8") > 20)) {
                $this->respond("error", "Mã cổng không hợp lệ.", null, 400);
            }
            $runwayProvided = property_exists($data, "ma_duong_bang");
            $runway = $runwayProvided ? $data->ma_duong_bang : null;
            if ($runway !== null && (!is_string($runway) || mb_strlen($runway, "UTF-8") > 20)) {
                $this->respond("error", "Mã đường băng không hợp lệ.", null, 400);
            }

            // Khi sửa, đọc bản ghi hiện tại để giữ nguyên đường băng nếu client không gửi trường đó.
            $flightId = null;
            $existingFlight = null;
            if ($action === "update") {
                // Giữ lại phân công đường băng hiện có nếu giao diện không gửi trường này.
                $flightId = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if (!$flightId || $flightId < 1) {
                    $this->respond("error", "Mã chuyến bay cần cập nhật không hợp lệ.", null, 400);
                }
                $existingFlight = $repository->findForUpdate($flightId);
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if (!$existingFlight) {
                    $this->respond("error", "Không tìm thấy chuyến bay cần cập nhật.", null, 404);
                }
                if (!$runwayProvided) {
                    $runway = $existingFlight["ma_duong_bang"];
                }
            }

            // Không cho chọn tài nguyên không tồn tại hoặc đang bảo trì;
            // ngoại lệ là giữ nguyên phân công cũ của chuyến đang sửa.
            if ($gate !== null && trim($gate) !== "") {
                $gateStatus = $repository->findGateStatus(trim($gate));
                if ($gateStatus === null) {
                    $this->respond("error", "Cổng được chọn không tồn tại. Hãy chọn cổng trong danh sách hạ tầng.", null, 400);
                }
                $keepingMaintenanceGate = $action === "update" && $existingFlight["ma_cong"] === trim($gate);
                if ($gateStatus === "Bao tri" && !$keepingMaintenanceGate) {
                    $this->respond("error", "Không thể gán chuyến bay vào cổng đang bảo trì.", null, 409);
                }
            }

            if ($runway !== null && trim($runway) !== "") {
                $runwayCode = trim($runway);
                $runwayStatus = $repository->findRunwayStatus($runwayCode);
                if ($runwayStatus === null) {
                    $this->respond("error", "Đường băng được chọn không tồn tại. Hãy chọn đường băng trong danh sách hạ tầng.", null, 400);
                }
                $keepingMaintenanceRunway = $action === "update" && $existingFlight["ma_duong_bang"] === $runwayCode;
                if ($runwayStatus === "Bao tri" && !$keepingMaintenanceRunway) {
                    $this->respond("error", "Không thể gán chuyến bay vào đường băng đang bảo trì.", null, 409);
                }
            }

            $aircraftId = null;
            if (isset($data->may_bay_id) && $data->may_bay_id !== "") {
                $aircraftId = filter_var($data->may_bay_id, FILTER_VALIDATE_INT);
                if (!$aircraftId || $aircraftId < 1) {
                    $this->respond("error", "Máy bay được chọn không hợp lệ.", null, 400);
                }

                $aircraftStatus = $repository->findAircraftStatus($aircraftId);
                if ($aircraftStatus === null) {
                    $this->respond("error", "Không tìm thấy máy bay được chọn.", null, 400);
                }

                $keepingAircraft = $action === "update"
                    && (int) ($existingFlight["may_bay_id"] ?? 0) === $aircraftId;
                if ($aircraftStatus !== "San sang" && !$keepingAircraft) {
                    $this->respond("error", "Chỉ có thể phân công máy bay đang sẵn sàng.", null, 409);
                }

                if ($repository->hasAircraftOverlap(
                    $aircraftId,
                    $data->gio_khoihanh,
                    $data->gio_hacanh,
                    $action === "update" ? $flightId : 0
                )) {
                    $this->respond("error", "Máy bay đã được phân công cho một chuyến bay trùng thời gian.", null, 409);
                }
            }

            // Chuyển dữ liệu đã xác thực vào model và gọi đúng thao tác thêm hoặc cập nhật.
            $flight->ma_chuyenbay = trim($data->ma_chuyenbay);
            $flight->ma_hang = $airlineCode;
            $flight->hang_hang_khong = $airlineName;
            $flight->may_bay_id = $aircraftId;
            $flight->diem_di = trim($data->diem_di);
            $flight->diem_den = trim($data->diem_den);
            $flight->gio_khoihanh = $data->gio_khoihanh;
            $flight->gio_hacanh = $data->gio_hacanh;
            $flight->ma_cong = $gate === null || trim($gate) === "" ? null : trim($gate);
            $flight->ma_duong_bang = $runway === null || trim($runway) === "" ? null : trim($runway);
            $flight->trang_thai = $data->trang_thai;

            $db->beginTransaction();
            if ($action === "create") {
                $saved = $flight->create();
                $message = "Thêm chuyến bay thành công.";
            } else {
                $flight->id = $flightId;
                $saved = $flight->update();
                $message = "Cập nhật chuyến bay thành công.";
            }

            if (!$saved) {
                $db->rollBack();
                $this->respond("error", "Không thể lưu chuyến bay.", null, 500);
            }
            // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
            if ($this->effectiveFlightStatus([
                "trang_thai" => $flight->trang_thai,
                "gio_khoihanh" => $flight->gio_khoihanh,
                "gio_hacanh" => $flight->gio_hacanh,
            ]) === "Da den") {
                $this->completeArrivedBaggage($db, [$flight->ma_chuyenbay]);
            }
            $db->commit();
            $this->respond("success", $message);
        } catch (PDOException $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            // PDOException là lỗi truy vấn MySQL; mã lỗi riêng giúp trả lời trùng mã/liên kết rõ ràng.
            error_log((string) $exception);
            $mysqlErrorCode = $exception->errorInfo[1] ?? null;
            if ($exception->getCode() === "23000" && $mysqlErrorCode === 1451) {
                $this->respond("error", "Không thể xóa chuyến bay đang được vé hoặc hạ tầng tham chiếu.", null, 409);
            }
            if ($exception->getCode() === "23000" && $mysqlErrorCode === 1062) {
                $this->respond("error", "Mã chuyến bay đã tồn tại.", null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý chuyến bay.", null, 500);
        } catch (Throwable $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý chuyến bay.", null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function isValidDateTime(string $value): bool
    {
        // Yêu cầu đúng định dạng YYYY-MM-DD HH:MM:SS; không chấp nhận ngày PHP tự sửa lại.
        $date = DateTime::createFromFormat("!Y-m-d H:i:s", $value);
        $errors = DateTime::getLastErrors();

        return $date !== false
            && ($errors === false || ($errors["warning_count"] === 0 && $errors["error_count"] === 0))
            && $date->format("Y-m-d H:i:s") === $value;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    private function effectiveFlightStatus(array $flight): string
    {
        // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
        if ($flight["trang_thai"] === "Huy") {
            return "Huy";
        }

        $timeZone = new DateTimeZone("Asia/Ho_Chi_Minh");
        $now = new DateTimeImmutable("now", $timeZone);
        $departure = new DateTimeImmutable((string) $flight["gio_khoihanh"], $timeZone);
        $arrival = new DateTimeImmutable((string) $flight["gio_hacanh"], $timeZone);
        if ($now >= $arrival) {
            return "Da den";
        }
        if ($now >= $departure) {
            return "Dang bay";
        }

        return (string) $flight["trang_thai"];
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    private function completeArrivedBaggage(PDO $db, array $flightCodes): void
    {
        try {
            (new BaggageRepository($db))->completeLoadedForFlights($flightCodes);
        } catch (PDOException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            $driverErrorCode = (int) ($exception->errorInfo[1] ?? 0);
            if (in_array($driverErrorCode, [1265, 1366], true)) {
                $this->respond(
                    "error",
                    "Không thể đồng bộ hành lý vì cơ sở dữ liệu chưa áp dụng migration 20261205_baggage_flight_completion_status.sql. Hãy cập nhật enum hanh_ly.trang_thai.",
                    null,
                    500
                );
            }
            $this->respond(
                "error",
                "Không thể đồng bộ hành lý. Kiểm tra các cột hanh_ly.ve_maybay_id, ve_maybay.id và ve_maybay.ma_chuyenbay.",
                null,
                500
            );
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, ?array $data = null, int $httpStatus = 200): void
    {
        // Dùng chung cấu trúc JSON để frontend phân biệt lỗi validation, conflict và thành công.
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
