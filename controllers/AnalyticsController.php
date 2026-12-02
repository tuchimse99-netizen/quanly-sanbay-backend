<?php
declare(strict_types=1);

/**
 * Nhận yêu cầu xem báo cáo, lấy dữ liệu thống kê và gửi kết quả cho giao diện.
 */
class AnalyticsController
{
    private Database $database;

    public function __construct(Database $database)
    {
        // Nhận kết nối MySQL được tạo ở điểm tiếp nhận yêu cầu.
        $this->database = $database;
    }

    /** Báo cáo chỉ đọc nên endpoint chỉ cho phép phương thức GET. */
    public function handle(string $method): void
    {
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }

        if ($method !== "GET") {
            header("Allow: GET, OPTIONS");
            $this->respond("error", "Phương thức không được hỗ trợ.", 405);
            return;
        }

        try {
            // Lớp truy vấn tính dữ liệu theo ngày/giờ; Controller trả kết quả dạng JSON.
            $repository = new AnalyticsRepository($this->database->getConnection());
            $this->respond("success", "", 200, $repository->getReport());
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $this->respond("error", "Không thể tải báo cáo và thống kê sân bay.", 500);
        }
    }

    private function respond(string $status, string $message, int $httpStatus, ?array $data = null): void
    {
        // Giữ phản hồi có status, message tùy chọn và data tùy chọn.
        http_response_code($httpStatus);
        $response = ["status" => $status];
        if ($message !== "") {
            $response["message"] = $message;
        }
        if ($data !== null) {
            $response["data"] = $data;
        }
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
    }
}
