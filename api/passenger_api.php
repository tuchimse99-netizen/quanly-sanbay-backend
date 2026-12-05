<?php
// Điểm giao tiếp để React yêu cầu dữ liệu PHP; người dùng cần đăng nhập mới được dùng.
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
$user = ApiAccess::requireUser();
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    ApiAccess::requireRole("Administrator");
}

// Controller đọc, thêm, sửa hoặc xóa hồ sơ và bảo vệ liên kết tới vé.
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../models/Passenger.php";
require_once __DIR__ . "/../repositories/PassengerRepository.php";
require_once __DIR__ . "/../controllers/PassengerController.php";

$controller = new PassengerController(new Database());
// Chuyển yêu cầu GET/POST hiện tại cho Controller xử lý.
$controller->handle($_SERVER["REQUEST_METHOD"], $user["role"]);
