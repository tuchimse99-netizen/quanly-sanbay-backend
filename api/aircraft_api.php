<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireUser();

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../models/Aircraft.php";
require_once __DIR__ . "/../repositories/AircraftRepository.php";
require_once __DIR__ . "/../controllers/AircraftController.php";

(new AircraftController(new Database()))->handle($_SERVER["REQUEST_METHOD"]);
