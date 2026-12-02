<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();

require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../repositories/CustomerAccountRepository.php";
require_once __DIR__ . "/../controllers/CustomerAuthController.php";

(new CustomerAuthController(new Database()))->handle(
    $_SERVER["REQUEST_METHOD"],
    (string) ($_GET["action"] ?? "")
);
