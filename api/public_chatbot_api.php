<?php
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
require_once __DIR__ . "/../config/PublicApiRateLimiter.php";

require_once __DIR__ . "/../controllers/CopilotChatController.php";

$controller = new CopilotChatController();
$controller->handle($_SERVER["REQUEST_METHOD"], true);
