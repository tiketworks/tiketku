<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/Auth.php';

$database = new Database();
$db       = $database->getConnection();

$controllerName = $_GET['controller'] ?? 'event';
$actionName     = $_GET['action']     ?? 'index';

switch ($controllerName) {
    case 'auth':
        require_once __DIR__ . '/../controllers/AuthController.php';
        $controller = new AuthController($db);
        break;
    case 'event':
        require_once __DIR__ . '/../controllers/EventController.php';
        $controller = new EventController($db);
        break;
    case 'ticket':
        require_once __DIR__ . '/../controllers/TicketController.php';
        $controller = new TicketController($db);
        break;
    case 'payment':
        require_once __DIR__ . '/../controllers/PaymentController.php';
        $controller = new PaymentController($db);
        break;
    case 'user':
        require_once __DIR__ . '/../controllers/UserController.php';
        $controller = new UserController($db);
        break;
    case 'report':
        require_once __DIR__ . '/../controllers/ReportController.php';
        $controller = new ReportController($db);
        break;
    default:
        require_once __DIR__ . '/../controllers/EventController.php';
        $controller = new EventController($db);
}

if (is_callable([$controller, $actionName]) && strpos($actionName, '__') !== 0) {
    $controller->{$actionName}();
} else {
    http_response_code(404);
    $content = '<div style="text-align:center;padding:60px 0;"><h1>404</h1><p>Page not found.</p>'
             . '<a href="?controller=event&action=index" class="btn-primary">Back to Home</a></div>';
    require __DIR__ . '/../views/layouts/main.php';
}
?>