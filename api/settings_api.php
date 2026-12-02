<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireRole("Administrator");

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../repositories/SettingsRepository.php";
require_once __DIR__ . "/../controllers/SettingsController.php";

(new SettingsController(new Database()))->handle($_SERVER["REQUEST_METHOD"]);
