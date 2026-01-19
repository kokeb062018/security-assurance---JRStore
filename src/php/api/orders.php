<?php
require_once __DIR__ . "/../utils/SecurityUtils.php";
SecurityUtils::configureSecureSession();
session_start();

require_once __DIR__ . "/../services/OrderService.php";

class OrderController
{
  private $orderService;

  public function __construct()
  {
    $this->orderService = new OrderService();
    SecurityUtils::setSecurityHeaders();
  }

  public function handleRequest()
  {
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? null;

    // Validate action parameter
    if ($action && !SecurityUtils::validateAction($action)) {
      $this->sendResponse(['error' => 'Invalid action'], 400);
      return;
    }

    switch ($method) {
      case 'POST':
        // Validate CSRF token for POST requests
        if (!$this->validateCSRF()) {
          $this->sendResponse(['error' => 'Invalid CSRF token'], 403);
          return;
        }

        if ($action === 'create') {
          $this->createOrder();
        } elseif ($action === 'update') {
          $this->updateOrderStatus();
        } else {
          $this->sendResponse(['error' => 'Invalid action for POST'], 400);
        }
        break;

      case 'GET':
        if ($action === 'list') {
          $this->getOrdersByUser();
        } elseif ($action === 'get') {
          $this->getOrderById();
        } elseif ($action === 'all') {
          $this->getAllOrders();
        } else {
          $this->sendResponse(['error' => 'Invalid action for GET'], 400);
        }
        break;

      default:
        $this->sendResponse(['error' => 'Method not allowed'], 405);
    }
  }

  private function validateCSRF()
  {
    $input = json_decode(file_get_contents("php://input"), true);
    $token = $input['csrf_token'] ?? '';
    
    return SecurityUtils::validateCSRFToken($token);
  }

  private function createOrder()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    $input = json_decode(file_get_contents("php://input"), true);
    
    if (!isset($input['shipping_address'], $input['payment_method'])) {
      $this->sendResponse(['error' => 'Missing required fields'], 400);
      return;
    }

    // Sanitize inputs
    $shippingAddress = SecurityUtils::sanitizeInput($input['shipping_address']);
    $paymentMethod = SecurityUtils::sanitizeInput($input['payment_method']);

    $result = $this->orderService->createOrderFromCart($userId, $shippingAddress, $paymentMethod);

    if (isset($result['error'])) {
      $this->sendResponse($result, 400);
    } else {
      $this->sendResponse($result, 201);
    }
  }

  private function updateOrderStatus()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    $input = json_decode(file_get_contents("php://input"), true);
    
    if (!isset($input['order_id'], $input['status'])) {
      $this->sendResponse(['error' => 'Missing required fields'], 400);
      return;
    }

    // Validate and sanitize inputs
    $orderId = filter_var($input['order_id'], FILTER_VALIDATE_INT);
    $status = SecurityUtils::sanitizeInput($input['status']);

    if ($orderId === false) {
      $this->sendResponse(['error' => 'Invalid order ID'], 400);
      return;
    }

    $result = $this->orderService->updateOrderStatus($orderId, $status, $userId);

    if (isset($result['error'])) {
      $statusCode = ($result['error'] === 'Unauthorized') ? 403 : 400;
      $this->sendResponse($result, $statusCode);
    } else {
      $this->sendResponse($result, 200);
    }
  }

  private function getAllOrders()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    $result = $this->orderService->getAllOrders($userId);

    if (isset($result['error'])) {
      $statusCode = ($result['error'] === 'Forbidden') ? 403 : 400;
      $this->sendResponse($result, $statusCode);
    } else {
      $this->sendResponse($result, 200);
    }
  }

  private function getOrderById()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    if (!isset($_GET['id'])) {
      $this->sendResponse(['error' => 'Missing order ID'], 400);
      return;
    }

    $orderId = filter_var($_GET['id'], FILTER_VALIDATE_INT);

    if ($orderId === false) {
      $this->sendResponse(['error' => 'Invalid order ID'], 400);
      return;
    }

    $result = $this->orderService->getOrderById($orderId, $userId);

    if (isset($result['error'])) {
      $this->sendResponse($result, 404);
    } else {
      $this->sendResponse($result, 200);
    }
  }

  private function getOrdersByUser()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    $result = $this->orderService->getOrdersByUser($userId);

    if (isset($result['error'])) {
      $this->sendResponse($result, 400);
    } else {
      $this->sendResponse($result, 200);
    }
  }

  private function sendResponse($data, $statusCode = 200)
  {
    header('Content-Type: application/json');
    http_response_code($statusCode);
    
    // Sanitize response data before sending
    $sanitizedData = SecurityUtils::sanitizeResponseData($data);
    echo json_encode($sanitizedData, JSON_NUMERIC_CHECK);
  }
}

$controller = new OrderController();
$controller->handleRequest();