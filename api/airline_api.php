<?php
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
