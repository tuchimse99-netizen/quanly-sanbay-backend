<?php
/*
 * Vai trò chính:
 * File infrastructure_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

// Điểm vào nhận yêu cầu xem và quản lý cổng/đường băng; cần có phiên đăng nhập.
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireUser();

// Cả hai vai trò được GET để tra cứu; POST thay đổi dữ liệu chỉ dành cho Chủ sân bay.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    ApiAccess::requireRole("Administrator");
}

// Controller kiểm tra hạ tầng có đang được chuyến bay sử dụng trước khi ghi hoặc xóa.
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../models/AirportResource.php";
require_once __DIR__ . "/../repositories/InfrastructureRepository.php";
require_once __DIR__ . "/../controllers/InfrastructureController.php";

$controller = new InfrastructureController(new Database());
// Chuyển phương thức HTTP (GET/POST) sang Controller.
$controller->handle($_SERVER["REQUEST_METHOD"]);
