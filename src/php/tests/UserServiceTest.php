<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../services/UserService.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/EmailSender.php';
require_once __DIR__ . '/../utils/SecurityUtils.php';

class UserServiceTest extends TestCase
{
    private $userService;
    private $testEmail;
    private $testName;
    private $testPassword;

    protected function setUp(): void
    {
        $this->userService = new UserService();
        $this->testEmail = 'test_' . time() . '@example.com';
        $this->testName = 'Test User';
        $this->testPassword = 'password123';
        
        $this->cleanupTestUsers();
    }

    protected function tearDown(): void
    {
        $this->cleanupTestUsers();
    }

    private function cleanupTestUsers()
    {
        $db = new Database();
        $conn = $db->getConnection();
        $conn->query("DELETE FROM users WHERE email LIKE 'test_%@example.com'");
    }

    public function testRegisterSuccess()
    {
        $result = $this->userService->register(
            $this->testName,
            $this->testEmail,
            $this->testPassword
        );

        $this->assertArrayHasKey('message', $result);
        $this->assertArrayHasKey('requires_verification', $result);
        $this->assertTrue($result['requires_verification']);
    }

    public function testRegisterWithInvalidEmail()
    {
        $result = $this->userService->register(
            $this->testName,
            'invalid-email',
            $this->testPassword
        );

        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Invalid email format', $result['error']);
    }

    public function testRegisterWithShortName()
    {
        $result = $this->userService->register(
            'A',
            $this->testEmail,
            $this->testPassword
        );

        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Name must be between 2 and 100 characters', $result['error']);
    }

    public function testRegisterWithShortPassword()
    {
        $result = $this->userService->register(
            $this->testName,
            $this->testEmail,
            '12345'
        );

        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Password must be at least 6 characters', $result['error']);
    }

    public function testRegisterDuplicateEmail()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $result = $this->userService->register($this->testName, $this->testEmail, $this->testPassword);

        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Email already registered', $result['error']);
    }

    public function testLoginWithUnverifiedEmail()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $result = $this->userService->login($this->testEmail, $this->testPassword);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
        $this->assertArrayHasKey('requires_verification', $result);
    }

    public function testLoginWithInvalidCredentials()
    {
        $result = $this->userService->login('nonexistent@example.com', 'wrongpassword');

        $this->assertNull($result);
    }

    public function testVerifyEmailWithValidCode()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $db = new Database();
        $conn = $db->getConnection();
        $stmt = $conn->prepare("SELECT verification_code FROM users WHERE email = ?");
        $stmt->bind_param("s", $this->testEmail);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $code = $user['verification_code'];
        
        $result = $this->userService->verifyEmail($this->testEmail, $code);

        $this->assertArrayHasKey('message', $result);
        $this->assertStringContainsString('verified successfully', $result['message']);
    }

    public function testVerifyEmailWithInvalidCode()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $result = $this->userService->verifyEmail($this->testEmail, '000000');

        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Invalid verification code', $result['error']);
    }

    public function testVerifyEmailWithExpiredCode()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $db = new Database();
        $conn = $db->getConnection();
        $expiredTime = date('Y-m-d H:i:s', strtotime('-1 hour'));
        $conn->query("UPDATE users SET verification_code_expires = '$expiredTime' WHERE email = '$this->testEmail'");
        
        $stmt = $conn->prepare("SELECT verification_code FROM users WHERE email = ?");
        $stmt->bind_param("s", $this->testEmail);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $code = $user['verification_code'];
        
        $result = $this->userService->verifyEmail($this->testEmail, $code);

        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Verification code has expired', $result['error']);
    }

    public function testResendVerificationCode()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $result = $this->userService->resendVerificationCode($this->testEmail);

        $this->assertArrayHasKey('message', $result);
        $this->assertEquals('Verification code resent successfully', $result['message']);
    }

    public function testLoginSuccessWithout2FA()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $db = new Database();
        $conn = $db->getConnection();
        $conn->query("UPDATE users SET verified = TRUE, 2fa_enabled = FALSE WHERE email = '$this->testEmail'");
        
        $result = $this->userService->login($this->testEmail, $this->testPassword);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result);
        $this->assertArrayHasKey('email', $result);
        $this->assertEquals($this->testEmail, $result['email']);
    }

    public function testLoginWith2FAEnabled()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $db = new Database();
        $conn = $db->getConnection();
        $conn->query("UPDATE users SET verified = TRUE WHERE email = '$this->testEmail'");
        
        $result = $this->userService->login($this->testEmail, $this->testPassword);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('requires_2fa', $result);
        $this->assertTrue($result['requires_2fa']);
        $this->assertArrayHasKey('user_id', $result);
    }

    public function testVerify2FAWithValidCode()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $db = new Database();
        $conn = $db->getConnection();
        $conn->query("UPDATE users SET verified = TRUE WHERE email = '$this->testEmail'");
        
        $loginResult = $this->userService->login($this->testEmail, $this->testPassword);
        $userId = $loginResult['user_id'];
        
        $stmt = $conn->prepare("SELECT 2fa_secret FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $code = $user['2fa_secret'];
        
        $result = $this->userService->verify2FA($userId, $code);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('id', $result);
        $this->assertEquals($userId, $result['id']);
    }

    public function testVerify2FAWithInvalidCode()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $db = new Database();
        $conn = $db->getConnection();
        $conn->query("UPDATE users SET verified = TRUE WHERE email = '$this->testEmail'");
        
        $loginResult = $this->userService->login($this->testEmail, $this->testPassword);
        $userId = $loginResult['user_id'];
        
        $result = $this->userService->verify2FA($userId, '000000');

        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Invalid 2FA code', $result['error']);
    }

    public function testGetUserById()
    {
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        
        $db = new Database();
        $conn = $db->getConnection();
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $this->testEmail);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $userId = $user['id'];
        
        $result = $this->userService->getUserById($userId);

        $this->assertIsArray($result);
        $this->assertEquals($userId, $result['id']);
        $this->assertEquals($this->testEmail, $result['email']);
    }

    public function testGetUserByIdNonExistent()
    {
        $result = $this->userService->getUserById(999999);

        $this->assertNull($result);
    }
}