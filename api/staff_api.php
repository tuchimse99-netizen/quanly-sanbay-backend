<?php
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
