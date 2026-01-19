<?php
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../config/EmailSender.php";
require_once __DIR__ . "/../utils/SecurityUtils.php";

class UserService
{
  private $conn;
  private $emailSender;

  public function __construct()
  {
    $db = new Database();
    $this->conn = $db->getConnection();
    $this->emailSender = new EmailSender();
    $this->createUsersTable();
  }

  private function createUsersTable()
  {
    $sql = "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            verified BOOLEAN DEFAULT FALSE,
            verification_code CHAR(6) DEFAULT NULL,
            verification_code_expires DATETIME DEFAULT NULL,
            2fa_secret CHAR(6) DEFAULT NULL,
            2fa_expires DATETIME DEFAULT NULL,
            2fa_enabled BOOLEAN DEFAULT TRUE,
            is_admin BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if ($this->conn->query($sql) === FALSE) {
      die("Error creating users table: " . $this->conn->error);
    }
  }


  public function register($name, $email, $password)
  {
    // Sanitize and validate inputs
    $name = SecurityUtils::sanitizeInput($name);
    $email = SecurityUtils::sanitizeInput($email);

    // Validate email format
    if (!SecurityUtils::validateEmail($email)) {
      return ["error" => "Invalid email format"];
    }

    // Validate name length
    if (!SecurityUtils::validateLength($name, 2, 100)) {
      return ["error" => "Name must be between 2 and 100 characters"];
    }

    // Validate password length
    if (!SecurityUtils::validateLength($password, 6, 255)) {
      return ["error" => "Password must be at least 6 characters"];
    }

    // Check if email exists
    $stmt = $this->conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
      return ["error" => "Email already registered"];
    }

    $stmt->close();

    // Generate verification code
    $verificationCode = SecurityUtils::generateNumericCode(6);
    $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));

    // Insert new user
    $hashedPassword = SecurityUtils::hashPassword($password);
    $stmt = $this->conn->prepare(
      "INSERT INTO users (name, email, password, verification_code, verification_code_expires) 
       VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->bind_param("sssss", $name, $email, $hashedPassword, $verificationCode, $expiresAt);

    if ($stmt->execute()) {
      try {
        $this->emailSender->sendRegistrationCode($email, $verificationCode);
        return [
          "message" => "User registered successfully. Please check your email for verification code.",
          "requires_verification" => true
        ];
      } catch (Exception $e) {
        return ["error" => "Error sending verification email"];
      }
    } else {
      return ["error" => "Error registering user"];
    }
  }

  public function verifyEmail($email, $code)
  {
    // Sanitize inputs
    $email = SecurityUtils::sanitizeInput($email);
    $code = SecurityUtils::sanitizeInput($code);

    // Validate code format
    if (!SecurityUtils::validateNumericCode($code, 6)) {
      return ["error" => "Invalid code format"];
    }

    $stmt = $this->conn->prepare(
      "SELECT id, verification_code, verification_code_expires 
       FROM users 
       WHERE email = ? AND verified = FALSE"
    );
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
      return ["error" => "User not found or already verified"];
    }

    if (strtotime($user['verification_code_expires']) < time()) {
      return ["error" => "Verification code has expired"];
    }

    if ($user['verification_code'] !== $code) {
      return ["error" => "Invalid verification code"];
    }

    $stmt = $this->conn->prepare(
      "UPDATE users 
       SET verified = TRUE, verification_code = NULL, verification_code_expires = NULL 
       WHERE id = ?"
    );
    $stmt->bind_param("i", $user['id']);
    
    if ($stmt->execute()) {
      return ["message" => "Email verified successfully. You can now login."];
    } else {
      return ["error" => "Error verifying email"];
    }
  }

  public function resendVerificationCode($email)
  {
    $email = SecurityUtils::sanitizeInput($email);

    if (!SecurityUtils::validateEmail($email)) {
      return ["error" => "Invalid email format"];
    }

    $stmt = $this->conn->prepare(
      "SELECT id, verified FROM users WHERE email = ?"
    );
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
      return ["error" => "User not found"];
    }

    if ($user['verified']) {
      return ["error" => "Email already verified"];
    }

    $verificationCode = SecurityUtils::generateNumericCode(6);
    $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));

    $stmt = $this->conn->prepare(
      "UPDATE users 
       SET verification_code = ?, verification_code_expires = ? 
       WHERE id = ?"
    );
    $stmt->bind_param("ssi", $verificationCode, $expiresAt, $user['id']);
    $stmt->execute();
    $stmt->close();

    try {
      $this->emailSender->sendRegistrationCode($email, $verificationCode);
      return ["message" => "Verification code resent successfully"];
    } catch (Exception $e) {
      return ["error" => "Error sending verification email"];
    }
  }

  public function login($email, $password)
  {
    $email = SecurityUtils::sanitizeInput($email);

    if (!SecurityUtils::validateEmail($email)) {
      return null;
    }

    $stmt = $this->conn->prepare(
      "SELECT id, name, email, password, verified, 2fa_enabled, is_admin, created_at 
       FROM users 
       WHERE email = ?"
    );
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user || !SecurityUtils::verifyPassword($password, $user["password"])) {
      return null;
    }

    if (!$user['verified']) {
      return [
        "error" => "Email not verified",
        "requires_verification" => true,
        "email" => $email
      ];
    }

    if ($user['2fa_enabled']) {
      $twoFACode = SecurityUtils::generateNumericCode(6);
      $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));

      $updateStmt = $this->conn->prepare(
        "UPDATE users SET 2fa_secret = ?, 2fa_expires = ? WHERE id = ?"
      );
      $updateStmt->bind_param("ssi", $twoFACode, $expiresAt, $user['id']);
      $updateStmt->execute();
      $updateStmt->close();

      try {
        $this->emailSender->sendTwoFactorCode($email, $twoFACode);
        
        unset($user["password"]);
        return [
          "requires_2fa" => true,
          "user_id" => $user['id'],
          "email" => $email,
          "message" => "2FA code sent to your email"
        ];
      } catch (Exception $e) {
        return ["error" => "Error sending 2FA code"];
      }
    }

    unset($user["password"]);
    return $user;
  }

  public function verify2FA($userId, $code)
  {
    // Validate code format
    $code = SecurityUtils::sanitizeInput($code);
    
    if (!SecurityUtils::validateNumericCode($code, 6)) {
      return ["error" => "Invalid code format"];
    }

    $stmt = $this->conn->prepare(
      "SELECT id, name, email, 2fa_secret, 2fa_expires, is_admin, created_at 
       FROM users 
       WHERE id = ?"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
      return ["error" => "User not found"];
    }

    if (!$user['2fa_expires'] || strtotime($user['2fa_expires']) < time()) {
      return ["error" => "2FA code has expired"];
    }

    if ($user['2fa_secret'] !== $code) {
      return ["error" => "Invalid 2FA code"];
    }

    $stmt = $this->conn->prepare(
      "UPDATE users SET 2fa_secret = NULL, 2fa_expires = NULL WHERE id = ?"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stmt->close();

    unset($user['2fa_secret'], $user['2fa_expires']);
    return $user;
  }

  public function resend2FACode($userId)
  {
    $stmt = $this->conn->prepare(
      "SELECT email, 2fa_enabled FROM users WHERE id = ?"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
      return ["error" => "User not found"];
    }

    if (!$user['2fa_enabled']) {
      return ["error" => "2FA is not enabled for this account"];
    }

    $twoFACode = SecurityUtils::generateNumericCode(6);
    $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));

    $stmt = $this->conn->prepare(
      "UPDATE users SET 2fa_secret = ?, 2fa_expires = ? WHERE id = ?"
    );
    $stmt->bind_param("ssi", $twoFACode, $expiresAt, $userId);
    $stmt->execute();
    $stmt->close();

    try {
      $this->emailSender->sendTwoFactorCode($user['email'], $twoFACode);
      return ["message" => "2FA code resent successfully"];
    } catch (Exception $e) {
      return ["error" => "Error sending 2FA code"];
    }
  }

  public function getUserById($id)
  {
    $stmt = $this->conn->prepare("SELECT id, name, email, verified, 2fa_enabled, is_admin, created_at FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
  }

  public function getAllUsers()
  {
    if (!isset($_SESSION['user_id'])) {
      return ["error" => "Unauthorized"];
    }

    if (!$this->isAdmin($_SESSION['user_id'])) {
      return ["error" => "Forbidden"];
    }

    $stmt = $this->conn->prepare("SELECT id, name, email, verified, 2fa_enabled, is_admin, created_at FROM users ORDER BY created_at DESC");
    $stmt->execute();
    $result = $stmt->get_result();

    $users = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $users;
  }

  private function isAdmin($userId)
  {
    $stmt = $this->conn->prepare("SELECT is_admin FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    return $user && $user['is_admin'];
  }
}