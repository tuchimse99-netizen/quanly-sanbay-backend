<?php
/*
 * Vai trò chính:
 * File DashboardController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/**
 * Nhận yêu cầu xem tổng quan, lấy dữ liệu và định dạng phản hồi cho giao diện.
 */
class DashboardController
{
    private Database $database;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(Database $database)
    {
        // Nhận kết nối MySQL đã tạo sẵn để có thể dùng lại trong quá trình xử lý.
        $this->database = $database;
    }

    /** Chỉ chấp nhận GET và trả các chỉ số tổng quan của sân bay. */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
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
            // Lớp truy vấn dữ liệu gom các câu SQL; Controller nhận yêu cầu và trả kết quả.
            $repository = new DashboardRepository($this->database->getConnection());
            $this->respond("success", "", 200, $repository->getOverview());
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $this->respond("error", "Không thể tải dữ liệu tổng quan sân bay.", 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, int $httpStatus, ?array $data = null): void
    {
        // JSON thống nhất gồm trạng thái, thông báo tùy chọn và dữ liệu tùy chọn.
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
