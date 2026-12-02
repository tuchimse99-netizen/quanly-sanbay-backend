<?php
require_once __DIR__ . "/../config/ApiAccess.php";
ApiAccess::bootstrap();
ApiAccess::requireUser();

require_once __DIR__ . "/../controllers/CopilotChatController.php";

$controller = new CopilotChatController();
$controller->handle($_SERVER["REQUEST_METHOD"]);
