<?php
require_once __DIR__ . '/../utils/SecurityUtils.php';
SecurityUtils::configureSecureSession();
session_start();

require_once __DIR__ . '/../services/CartService.php';

class CartController
{
  private $cartService;

  public function __construct()
  {
    $this->cartService = new CartService();
    SecurityUtils::setSecurityHeaders();
  }

  public function handleRequest()
  {
    $method = $_SERVER['REQUEST_METHOD'];

    switch ($method) {
      case 'GET':
        $this->getCart();
        break;

      case 'POST':
        // Validate CSRF token for POST requests
        if (!$this->validateCSRF()) {
          $this->sendResponse(['error' => 'Invalid CSRF token'], 403);
          return;
        }
        $this->addProduct();
        break;

      case 'PUT':
        // Validate CSRF token for PUT requests
        if (!$this->validateCSRF()) {
          $this->sendResponse(['error' => 'Invalid CSRF token'], 403);
          return;
        }
        $this->updateQuantity();
        break;

      case 'DELETE':
        // Validate CSRF token for DELETE requests
        if (!$this->validateCSRF()) {
          $this->sendResponse(['error' => 'Invalid CSRF token'], 403);
          return;
        }
        $this->deleteProduct();
        break;

      default:
        $this->sendResponse(['error' => 'Method not supported'], 405);
        break;
    }
  }

  private function validateCSRF()
  {
    // For DELETE with query params, check headers
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
      $headers = getallheaders();
      $token = $headers['X-CSRF-Token'] ?? '';
      return SecurityUtils::validateCSRFToken($token);
    }

    // For POST and PUT, check request body
    $input = json_decode(file_get_contents("php://input"), true);
    $token = $input['csrf_token'] ?? '';
    
    return SecurityUtils::validateCSRFToken($token);
  }

  private function getCart()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    $cart = $this->cartService->getCart($userId);
    
    if (isset($cart['error'])) {
      $this->sendResponse($cart, 400);
    } else {
      $this->sendResponse($cart, 200);
    }
  }

  private function addProduct()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    $input = json_decode(file_get_contents("php://input"), true);
    
    if (!isset($input['product_id'], $input['quantity'])) {
      $this->sendResponse(['error' => 'Missing required fields'], 400);
      return;
    }

    // Sanitize and validate inputs
    $productId = filter_var($input['product_id'], FILTER_VALIDATE_INT);
    $quantity = filter_var($input['quantity'], FILTER_VALIDATE_INT);

    if ($productId === false || $quantity === false) {
      $this->sendResponse(['error' => 'Invalid input data'], 400);
      return;
    }

    $result = $this->cartService->addProduct($userId, $productId, $quantity);

    if (isset($result['error'])) {
      $this->sendResponse($result, 400);
    } else {
      $this->sendResponse($result, 201);
    }
  }

  private function updateQuantity()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    $input = json_decode(file_get_contents("php://input"), true);
    
    if (!isset($input['cart_id'], $input['quantity'])) {
      $this->sendResponse(['error' => 'Missing required fields'], 400);
      return;
    }

    // Sanitize and validate inputs
    $cartId = filter_var($input['cart_id'], FILTER_VALIDATE_INT);
    $quantity = filter_var($input['quantity'], FILTER_VALIDATE_INT);

    if ($cartId === false || $quantity === false) {
      $this->sendResponse(['error' => 'Invalid input data'], 400);
      return;
    }

    $result = $this->cartService->updateQuantity($userId, $cartId, $quantity);

    if (isset($result['error'])) {
      $this->sendResponse($result, 400);
    } else {
      $this->sendResponse($result, 200);
    }
  }

  private function deleteProduct()
  {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
      $this->sendResponse(['error' => 'Not authenticated'], 401);
      return;
    }

    if (isset($_GET['id'])) {
      // Delete a specific product
      $cartId = filter_var($_GET['id'], FILTER_VALIDATE_INT);
      
      if ($cartId === false) {
        $this->sendResponse(['error' => 'Invalid cart item ID'], 400);
        return;
      }

      $result = $this->cartService->removeProduct($userId, $cartId);

      if (isset($result['error'])) {
        $this->sendResponse($result, 400);
      } else {
        $this->sendResponse($result, 200);
      }
    } else {
      // Clear the entire cart
      $result = $this->cartService->clearCart($userId);

      if (isset($result['error'])) {
        $this->sendResponse($result, 400);
      } else {
        $this->sendResponse($result, 200);
      }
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

// Handle request
$controller = new CartController();
$controller->handleRequest();