<?php
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
require_once __DIR__ . "/../config/PublicApiRateLimiter.php";

$manage = isset($_GET["manage"]) && $_GET["manage"] === "1";
if ($manage) {
    ApiAccess::requireUser();
}

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../config/SeatPricing.php";
require_once __DIR__ . "/../models/Passenger.php";
require_once __DIR__ . "/../models/PublicBookingRequest.php";
require_once __DIR__ . "/../models/Ticket.php";
require_once __DIR__ . "/../repositories/PublicBookingRepository.php";
require_once __DIR__ . "/../controllers/PublicBookingController.php";

$controller = new PublicBookingController(new Database());
$controller->handle($_SERVER["REQUEST_METHOD"], $manage);
