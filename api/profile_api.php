<?php
/*
 * Vai trò chính:
 * File profile_api thuộc phần api của hệ thống quản lý sân bay.
 * Tiếp nhận yêu cầu từ giao diện hoặc ứng dụng khách.
 * Định tuyến yêu cầu tới lớp xử lý và trả kết quả cho người gọi.
 */

declare(strict_types=1);

require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
$user = ApiAccess::requireUser();

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../models/Account.php";
require_once __DIR__ . "/../repositories/AccountRepository.php";
require_once __DIR__ . "/../controllers/ProfileController.php";

(new ProfileController(new Database()))->handle($_SERVER["REQUEST_METHOD"], $user);
