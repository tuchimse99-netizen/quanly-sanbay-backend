<?php
/*
 * Vai trò chính:
 * File announcement_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

// Khởi động phiên dùng để nhận diện tài khoản đang đăng nhập.
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();

// Controller kiểm tra vai trò, lọc nội dung được xem và xử lý gửi thông báo/điều phối.
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../models/Announcement.php";
require_once __DIR__ . "/../repositories/AnnouncementRepository.php";
require_once __DIR__ . "/../controllers/AnnouncementController.php";

$controller = new AnnouncementController(new Database());
ApiAccess::requireUser();
// Chuyển yêu cầu GET (đọc) hoặc POST (gửi) sang lớp xử lý nghiệp vụ.
$controller->handle($_SERVER["REQUEST_METHOD"]);
