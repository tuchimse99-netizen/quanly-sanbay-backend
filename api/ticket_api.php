<?php
/*
 * Vai trò chính:
 * File ticket_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

// Điểm tiếp nhận yêu cầu về vé/check-in; người dùng phải có phiên đăng nhập hợp lệ.
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireUser();

// Controller kiểm tra chuyến bay, hành khách, ghế và trạng thái vé trước khi ghi MySQL.
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../config/SeatPricing.php";
require_once __DIR__ . "/../models/Passenger.php";
require_once __DIR__ . "/../models/Ticket.php";
require_once __DIR__ . "/../repositories/TicketRepository.php";
require_once __DIR__ . "/../controllers/TicketController.php";

$controller = new TicketController(new Database());
// Chuyển GET (xem danh sách) hoặc POST (thêm/sửa/check-in/hủy/xóa) cho Controller.
$controller->handle($_SERVER["REQUEST_METHOD"]);
