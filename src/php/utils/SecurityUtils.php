<?php
class SecurityUtils
{
  // Sanitize user input to prevent XSS attacks
  public static function sanitizeInput($input)
  {
    if (is_array($input)) {
      return array_map([self::class, 'sanitizeInput'], $input);
    }
    
    if (is_string($input)) {
      return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
    
    return $input;
  }

  //Validate email format
  public static function validateEmail($email)
  {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
  }

  //Validate that a string contains only numeric digits/
  public static function validateNumericCode($code, $length = 6)
  {
    return preg_match('/^\d{' . $length . '}$/', $code) === 1;
  }

  // Validate string length
  public static function validateLength($str, $min, $max)
  {
    $length = strlen($str);
    return $length >= $min && $length <= $max;
  }

  // Sanitize response data before sending to client
  public static function sanitizeResponseData($data)
  {
    if (is_array($data)) {
      return array_map([self::class, 'sanitizeResponseData'], $data);
    }
    
    if (is_string($data)) {
      return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    }
    
    return $data;
  }

  // Validate action parameter (alphanumeric and dashes only)
  public static function validateAction($action)
  {
    return preg_match('/^[a-z0-9\-]+$/i', $action) === 1;
  }

  // Set security-related HTTP headers
  public static function setSecurityHeaders()
  {
    // Prevent XSS attacks
    header("X-XSS-Protection: 1; mode=block");
    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: DENY");
    
    // Content Security Policy
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:;");
    
    // Prevent clickjacking
    header("Referrer-Policy: strict-origin-when-cross-origin");
  }

  // Configure secure session settings
  public static function configureSecureSession()
  {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', 1);
    ini_set('session.cookie_samesite', 'Strict');
  }

  // Generate a random numeric code of specified length
  public static function generateNumericCode($length = 6)
  {
    $min = pow(10, $length - 1);
    $max = pow(10, $length) - 1;
    return str_pad(rand($min, $max), $length, '0', STR_PAD_LEFT);
  }

  // Hash password securely
  public static function hashPassword($password)
  {
    return password_hash($password, PASSWORD_BCRYPT);
  }

  // Verify password against hash
  public static function verifyPassword($password, $hash)
  {
    return password_verify($password, $hash);
  }

  // Generate CSRF token and store in session
  public static function generateCSRFToken()
  {
    if (!isset($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
  }

  // Validate CSRF token from request
  public static function validateCSRFToken($token)
  {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
  }

  // Regenerate session ID to prevent fixation attacks
  public static function regenerateSessionId()
  {
    session_regenerate_id(true);
  }

  // Sanitize filenames to prevent directory traversal
  public static function sanitizeFilename($filename)
  {
    // Remove directory traversal characters
    $filename = str_replace(['..', '/', '\\'], '', $filename);
    
    // Remove special characters
    $filename = preg_replace('/[^a-zA-Z0-9\-\_\.]/', '', $filename);
    
    return $filename;
  }
}