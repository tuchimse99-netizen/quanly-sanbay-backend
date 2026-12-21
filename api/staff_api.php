<?php
/*
 * Vai trò chính:
 * File staff_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

declare(strict_types=1);

require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireRole("Administrator");

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../models/StaffMember.php";
require_once __DIR__ . "/../repositories/StaffRepository.php";
require_once __DIR__ . "/../controllers/StaffController.php";

$controller = new StaffController(new Database());
$controller->handle($_SERVER["REQUEST_METHOD"]);
