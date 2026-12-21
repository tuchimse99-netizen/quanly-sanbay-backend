<?php
/*
 * Vai trò chính:
 * File flight_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

// Điểm vào nhận yêu cầu lịch chuyến bay; chỉ phiên đã đăng nhập mới được tiếp tục.
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireUser();

// GET cho phép đọc lịch; POST làm thay đổi dữ liệu nên chỉ chủ sân bay được phép.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    ApiAccess::requireRole("Administrator");
}

// Model làm việc với bảng chuyến bay; Controller xác thực dữ liệu và thực hiện nghiệp vụ.
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../config/SeatPricing.php";
require_once __DIR__ . "/../models/Flight.php";
require_once __DIR__ . "/../repositories/FlightRepository.php";
require_once __DIR__ . "/../repositories/BaggageRepository.php";
require_once __DIR__ . "/../controllers/FlightController.php";

// Chuyển yêu cầu HTTP cho Controller để đọc danh sách hoặc quản lý chuyến bay.
$controller = new FlightController(new Database());
$controller->handle($_SERVER["REQUEST_METHOD"]);
