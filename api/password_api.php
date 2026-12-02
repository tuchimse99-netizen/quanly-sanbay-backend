<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
$user = ApiAccess::requireUser();

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../repositories/AccountRepository.php";
require_once __DIR__ . "/../controllers/PasswordController.php";

(new PasswordController(new Database()))->handle($_SERVER["REQUEST_METHOD"], $user);
