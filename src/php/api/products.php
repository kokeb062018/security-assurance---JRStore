<?php
require_once __DIR__ . '/../utils/SecurityUtils.php';
SecurityUtils::configureSecureSession();
session_start();

require_once __DIR__ . '/../services/ProductService.php';

class ProductController
{
  private $productService;

  public function __construct()
  {
    $this->productService = new ProductService();
    SecurityUtils::setSecurityHeaders();
  }

  public function handleRequest()
  {
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? null;

    // Validate action parameter if present
    if ($action && !SecurityUtils::validateAction($action)) {
      $this->sendResponse(['error' => 'Invalid action'], 400);
      return;
    }

    switch ($method) {
      case 'GET':
        if ($action === 'get' && isset($_GET['id'])) {
          $this->getProductById();
        } else {
          $this->getAllProducts();
        }
        break;

      case 'POST':
        // Validate CSRF token for POST requests
        if (!$this->validateCSRF()) {
          $this->sendResponse(['error' => 'Invalid CSRF token'], 403);
          return;
        }

        // Check admin authorization
        if (!$this->isAdmin()) {
          $this->sendResponse(['error' => 'Unauthorized'], 403);
          return;
        }

        $this->createProduct();
        break;

      case 'PUT':
        // Validate CSRF token for PUT requests
        if (!$this->validateCSRF()) {
          $this->sendResponse(['error' => 'Invalid CSRF token'], 403);
          return;
        }

        // Check admin authorization
        if (!$this->isAdmin()) {
          $this->sendResponse(['error' => 'Unauthorized'], 403);
          return;
        }

        $this->updateProduct();
        break;

      case 'DELETE':
        // Validate CSRF token for DELETE requests
        if (!$this->validateCSRF()) {
          $this->sendResponse(['error' => 'Invalid CSRF token'], 403);
          return;
        }

        // Check admin authorization
        if (!$this->isAdmin()) {
          $this->sendResponse(['error' => 'Unauthorized'], 403);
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

  private function isAdmin()
  {
    return isset($_SESSION['is_admin']) && $_SESSION['is_admin'] === 1;
  }

  private function getAllProducts()
  {
    $products = $this->productService->getAllProducts();
    $this->sendResponse($products, 200);
  }

  private function getProductById()
  {
    $productId = filter_var($_GET['id'], FILTER_VALIDATE_INT);

    if ($productId === false) {
      $this->sendResponse(['error' => 'Invalid product ID'], 400);
      return;
    }

    $result = $this->productService->getProductById($productId);

    if (isset($result['error'])) {
      $this->sendResponse($result, 404);
    } else {
      $this->sendResponse($result, 200);
    }
  }

  private function createProduct()
  {
    $input = json_decode(file_get_contents("php://input"), true);

    if ($input === null) {
      $this->sendResponse(['error' => 'Invalid JSON'], 400);
      return;
    }

    if (!isset($input['name'], $input['category'], $input['price'], $input['image'])) {
      $this->sendResponse(['error' => 'Missing required fields'], 400);
      return;
    }

    // Validate price format
    $price = filter_var($input['price'], FILTER_VALIDATE_FLOAT);
    if ($price === false) {
      $this->sendResponse(['error' => 'Invalid price format'], 400);
      return;
    }

    $result = $this->productService->createProduct(
      $input['name'],
      $input['category'],
      $price,
      $input['image'],
      $input['description'] ?? null
    );

    if (isset($result['error'])) {
      $this->sendResponse($result, 400);
    } else {
      $this->sendResponse($result, 201);
    }
  }

  private function updateProduct()
  {
    $input = json_decode(file_get_contents("php://input"), true);

    if ($input === null) {
      $this->sendResponse(['error' => 'Invalid JSON'], 400);
      return;
    }

    if (!isset($input['id'], $input['name'], $input['category'], $input['price'], $input['image'])) {
      $this->sendResponse(['error' => 'Missing required fields'], 400);
      return;
    }

    // Validate ID and price format
    $productId = filter_var($input['id'], FILTER_VALIDATE_INT);
    $price = filter_var($input['price'], FILTER_VALIDATE_FLOAT);

    if ($productId === false || $price === false) {
      $this->sendResponse(['error' => 'Invalid data format'], 400);
      return;
    }

    $result = $this->productService->updateProduct(
      $productId,
      $input['name'],
      $input['category'],
      $price,
      $input['image'],
      $input['description'] ?? null
    );

    if (isset($result['error'])) {
      $this->sendResponse($result, 400);
    } else {
      $this->sendResponse($result, 200);
    }
  }

  private function deleteProduct()
  {
    if (!isset($_GET['id'])) {
      $this->sendResponse(['error' => 'Missing product ID'], 400);
      return;
    }

    $productId = filter_var($_GET['id'], FILTER_VALIDATE_INT);

    if ($productId === false) {
      $this->sendResponse(['error' => 'Invalid product ID'], 400);
      return;
    }

    $result = $this->productService->deleteProduct($productId);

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

$controller = new ProductController();
$controller->handleRequest();