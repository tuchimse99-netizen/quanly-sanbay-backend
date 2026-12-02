<?php
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireUser();

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../models/Baggage.php";
require_once __DIR__ . "/../repositories/BaggageRepository.php";
require_once __DIR__ . "/../controllers/BaggageController.php";

$controller = new BaggageController(new Database());
$controller->handle($_SERVER["REQUEST_METHOD"]);
