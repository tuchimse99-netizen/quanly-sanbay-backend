<?php
/*
 * Vai trò chính:
 * File dashboard_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

// API tổng quan: yêu cầu phiên đăng nhập trước khi chuyển request tới controller.
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
// Chỉ tài khoản đã đăng nhập mới được xem số liệu tổng quan.
ApiAccess::requireUser();

// Database mở kết nối; lớp DashboardRepository truy vấn dữ liệu; DashboardController
// nhận yêu cầu và tạo phản hồi cho giao diện.
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../repositories/DashboardRepository.php";
require_once __DIR__ . "/../controllers/DashboardController.php";

// Chuyển loại yêu cầu HTTP cho Controller xử lý rồi trả dữ liệu JSON về frontend.
$controller = new DashboardController(new Database());
$controller->handle($_SERVER["REQUEST_METHOD"]);
