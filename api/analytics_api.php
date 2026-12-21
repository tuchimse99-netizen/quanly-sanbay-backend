<?php
/*
 * Vai trò chính:
 * File analytics_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

// Báo cáo chỉ dành cho chủ sân bay; kiểm tra ở PHP để nhân viên không thể gọi thẳng URL.
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireRole("Administrator");

// Nạp kết nối MySQL, các câu truy vấn báo cáo và lớp tiếp nhận yêu cầu HTTP.
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../repositories/AnalyticsRepository.php";
require_once __DIR__ . "/../controllers/AnalyticsController.php";

// AnalyticsController lấy số liệu từ lớp truy vấn AnalyticsRepository và trả JSON.
$controller = new AnalyticsController(new Database());
$controller->handle($_SERVER["REQUEST_METHOD"]);
