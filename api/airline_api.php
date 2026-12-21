<?php
/*
 * Vai trò chính:
 * File airline_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

declare(strict_types=1);

require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireUser();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    ApiAccess::requireRole("Administrator");
}

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../models/Airline.php";
require_once __DIR__ . "/../repositories/AirlineRepository.php";
require_once __DIR__ . "/../controllers/AirlineController.php";

$controller = new AirlineController(new Database());
$controller->handle($_SERVER["REQUEST_METHOD"]);
