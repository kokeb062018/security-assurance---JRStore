<?php
require_once __DIR__ . "/../utils/SecurityUtils.php";
SecurityUtils::configureSecureSession();
session_start();

require_once __DIR__ . "/../services/UserService.php";

class UserController
{
  private $userService;
  private $maxLoginAttempts = 5;
  private $lockoutTime = 900; // 15 minutes in seconds

  public function __construct()
  {
    $this->userService = new UserService();
    SecurityUtils::setSecurityHeaders();
  }

  public function handleRequest()
  {
    $method = $_SERVER['REQUEST_METHOD'];
    $path = $_GET['action'] ?? '';

    // Validate action parameter
    if ($path !== '' && !SecurityUtils::validateAction($path)) {
      $this->sendResponse(["error" => "Invalid action"], 400);
      return;
    }

    switch ($method) {
      case 'POST':
        // Validate CSRF token for all POST requests
        if (!$this->validateCSRF()) {
          $this->sendResponse(["error" => "Invalid CSRF token"], 403);
          return;
        }

        if ($path === 'register') {
          $this->register();
        } elseif ($path === 'login') {
          $this->login();
        } elseif ($path === 'logout') {
          $this->logout();
        } elseif ($path === 'verify-email') {
          $this->verifyEmail();
        } elseif ($path === 'resend-verification') {
          $this->resendVerification();
        } elseif ($path === 'verify-2fa') {
          $this->verify2FA();
        } elseif ($path === 'resend-2fa') {
          $this->resend2FA();
        } else {
          $this->sendResponse(["error" => "Invalid action"], 400);
        }
        break;

      case 'GET':
        if ($path === 'me') {
          $this->getMe();
        } elseif ($path === 'all') {
          $this->sendResponse($this->userService->getAllUsers(), 200);
        } elseif ($path === 'get-csrf-token') {
          $this->getCSRFToken();
        } else {
          $this->sendResponse(["error" => "Invalid action"], 400);
        }
        break;

      default:
        $this->sendResponse(["error" => "Method not supported"], 405);
        break;
    }
  }

  private function validateCSRF()
  {
    $input = json_decode(file_get_contents("php://input"), true);
    $token = $input['csrf_token'] ?? '';

    return SecurityUtils::validateCSRFToken($token);
  }

  private function getCSRFToken()
  {
    $token = SecurityUtils::generateCSRFToken();
    $this->sendResponse(["csrf_token" => $token], 200);
  }

  private function register()
  {
    $input = json_decode(file_get_contents("php://input"), true);

    if (!isset($input['name'], $input['email'], $input['password'])) {
      $this->sendResponse(["error" => "Missing fields"], 400);
      return;
    }

    // Sanitize inputs (service also sanitizes)
    $name = SecurityUtils::sanitizeInput($input['name']);
    $email = SecurityUtils::sanitizeInput($input['email']);
    $password = $input['password']; // Don't sanitize password

    $result = $this->userService->register($name, $email, $password);
    $this->sendResponse($result, isset($result["error"]) ? 400 : 201);
  }

  private function verifyEmail()
  {
    $input = json_decode(file_get_contents("php://input"), true);

    if (!isset($input['email'], $input['code'])) {
      $this->sendResponse(["error" => "Missing fields"], 400);
      return;
    }

    $email = SecurityUtils::sanitizeInput($input['email']);
    $code = SecurityUtils::sanitizeInput($input['code']);

    $result = $this->userService->verifyEmail($email, $code);
    $this->sendResponse($result, isset($result["error"]) ? 400 : 200);
  }

  private function resendVerification()
  {
    $input = json_decode(file_get_contents("php://input"), true);

    if (!isset($input['email'])) {
      $this->sendResponse(["error" => "Missing email"], 400);
      return;
    }

    $email = SecurityUtils::sanitizeInput($input['email']);

    $result = $this->userService->resendVerificationCode($email);
    $this->sendResponse($result, isset($result["error"]) ? 400 : 200);
  }

  private function login()
  {
    $input = json_decode(file_get_contents("php://input"), true);

    if (!isset($input['email'], $input['password'])) {
      $this->sendResponse(["error" => "Missing fields"], 400);
      return;
    }

    $email = SecurityUtils::sanitizeInput($input['email']);
    $password = $input['password']; // Don't sanitize password

    if ($this->isAccountLocked($email)) {
      $remainingTime = $this->getRemainingLockoutTime($email);
      $this->sendResponse([
        "error" => "Account temporarily locked due to too many failed login attempts",
        "retry_after_seconds" => $remainingTime,
        "retry_after_minutes" => ceil($remainingTime / 60)
      ], 429);
      return;
    }

    $result = $this->userService->login($email, $password);

    if ($result === null) {
      $attempts = $this->incrementLoginAttempts($email);
      $remainingAttempts = $this->maxLoginAttempts - $attempts;

      if ($remainingAttempts <= 0) {
        $this->sendResponse([
          "error" => "Account locked due to too many failed login attempts",
          "retry_after_minutes" => ceil($this->lockoutTime / 60)
        ], 429);
      } else {
        $this->sendResponse([
          "error" => "Invalid credentials",
          "remaining_attempts" => $remainingAttempts
        ], 401);
      }
      return;
    }

    if (isset($result['error'])) {
      if (isset($result['requires_verification'])) {
        $this->sendResponse($result, 403);
      } else {
        $this->sendResponse($result, 400);
      }
      return;
    }

    if (isset($result['requires_2fa'])) {
      $_SESSION['pending_2fa_user_id'] = $result['user_id'];
      $_SESSION['pending_2fa_email'] = $result['email'];
      $this->sendResponse($result, 200);
      return;
    }

    $this->resetLoginAttempts($email);

    // Regenerate session ID and CSRF token after successful login
    SecurityUtils::regenerateSessionId();
    unset($_SESSION['csrf_token']); // Force new CSRF token generation

    $_SESSION['user_id'] = $result['id'];
    $_SESSION['user_name'] = SecurityUtils::sanitizeInput($result['name']);
    $_SESSION['user_email'] = SecurityUtils::sanitizeInput($result['email']);
    $_SESSION['is_admin'] = $result['is_admin'];

    $this->sendResponse([
      "message" => "Login successful",
      "user" => $result
    ], 200);
  }

  private function verify2FA()
  {
    $input = json_decode(file_get_contents("php://input"), true);

    if (!isset($input['code'])) {
      $this->sendResponse(["error" => "Missing 2FA code"], 400);
      return;
    }

    $userId = $_SESSION['pending_2fa_user_id'] ?? null;

    if (!$userId) {
      $this->sendResponse(["error" => "No pending 2FA verification"], 400);
      return;
    }

    $code = SecurityUtils::sanitizeInput($input['code']);

    $user = $this->userService->verify2FA($userId, $code);

    if (isset($user['error'])) {
      $this->sendResponse($user, 401);
      return;
    }

    $email = $_SESSION['pending_2fa_email'] ?? $user['email'];
    $this->resetLoginAttempts($email);

    // Regenerate session ID and CSRF token
    SecurityUtils::regenerateSessionId();
    unset($_SESSION['csrf_token']); // Force new CSRF token generation

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_name'] = SecurityUtils::sanitizeInput($user['name']);
    $_SESSION['user_email'] = SecurityUtils::sanitizeInput($user['email']);
    $_SESSION['is_admin'] = $user['is_admin'];

    unset($_SESSION['pending_2fa_user_id']);
    unset($_SESSION['pending_2fa_email']);

    $this->sendResponse([
      "message" => "2FA verification successful",
      "user" => $user
    ], 200);
  }

  private function resend2FA()
  {
    $userId = $_SESSION['pending_2fa_user_id'] ?? null;

    if (!$userId) {
      $this->sendResponse(["error" => "No pending 2FA verification"], 400);
      return;
    }

    $result = $this->userService->resend2FACode($userId);
    $this->sendResponse($result, isset($result["error"]) ? 400 : 200);
  }

  private function isAccountLocked($email)
  {
    $key = 'login_attempts_' . md5($email);

    if (!isset($_SESSION[$key])) {
      return false;
    }

    $data = $_SESSION[$key];
    $attempts = $data['count'] ?? 0;
    $firstAttemptTime = $data['first_attempt'] ?? time();

    if (time() - $firstAttemptTime >= $this->lockoutTime) {
      unset($_SESSION[$key]);
      return false;
    }

    return $attempts >= $this->maxLoginAttempts;
  }

  private function getRemainingLockoutTime($email)
  {
    $key = 'login_attempts_' . md5($email);

    if (!isset($_SESSION[$key])) {
      return 0;
    }

    $data = $_SESSION[$key];
    $firstAttemptTime = $data['first_attempt'] ?? time();
    $elapsed = time() - $firstAttemptTime;
    $remaining = $this->lockoutTime - $elapsed;

    return max(0, $remaining);
  }

  private function incrementLoginAttempts($email)
  {
    $key = 'login_attempts_' . md5($email);

    if (!isset($_SESSION[$key])) {
      $_SESSION[$key] = [
        'count' => 0,
        'first_attempt' => time()
      ];
    }

    $_SESSION[$key]['count']++;

    return $_SESSION[$key]['count'];
  }

  private function resetLoginAttempts($email)
  {
    $key = 'login_attempts_' . md5($email);
    unset($_SESSION[$key]);
  }

  private function logout()
  {
    session_destroy();
    $this->sendResponse(["message" => "Logged out successfully"], 200);
  }

  private function getMe()
  {
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
      $this->sendResponse(["error" => "Not authenticated"], 401);
      return;
    }

    $user = $this->userService->getUserById($userId);
    if ($user) {
      $this->sendResponse($user, 200);
    } else {
      $this->sendResponse(["error" => "User not found"], 404);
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

$controller = new UserController();
$controller->handleRequest();