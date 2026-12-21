<?php
/*
 * Vai trò chính:
 * File chatbot_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireUser();

require_once __DIR__ . "/../controllers/CopilotChatController.php";

$controller = new CopilotChatController();
$controller->handle($_SERVER["REQUEST_METHOD"]);
