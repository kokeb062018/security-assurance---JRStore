<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../services/UserService.php';
require_once __DIR__ . '/../services/ProductService.php';
require_once __DIR__ . '/../services/CartService.php';
require_once __DIR__ . '/../services/OrderService.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../utils/SecurityUtils.php';

class UserToOrderIntegrationTest extends TestCase
{
    private $userService;
    private $productService;
    private $cartService;
    private $orderService;
    private $testEmail;
    private $testName;
    private $testPassword;
    private $userId;
    private $productIds = [];

    protected function setUp(): void
    {
        $this->userService = new UserService();
        $this->productService = new ProductService();
        $this->cartService = new CartService();
        $this->orderService = new OrderService();
        
        $this->testEmail = 'integration_test_' . time() . '@example.com';
        $this->testName = 'Integration Test User';
        $this->testPassword = 'password123';
        
        $this->cleanupTestData();
    }

    protected function tearDown(): void
    {
        $this->cleanupTestData();
    }

    private function cleanupTestData()
    {
        $db = new Database();
        $conn = $db->getConnection();
        
        $conn->query("DELETE FROM order_items WHERE order_id IN (SELECT id FROM orders WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'integration_test_%@example.com'))");
        $conn->query("DELETE FROM orders WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'integration_test_%@example.com')");
        $conn->query("DELETE FROM cart WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'integration_test_%@example.com')");
        $conn->query("DELETE FROM products WHERE name LIKE 'Test Product%'");
        $conn->query("DELETE FROM users WHERE email LIKE 'integration_test_%@example.com'");
    }

    private function getUserIdByEmail($email)
    {
        $db = new Database();
        $conn = $db->getConnection();
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        return $user ? $user['id'] : null;
    }

    private function verifyUserEmail()
    {
        $db = new Database();
        $conn = $db->getConnection();
        $stmt = $conn->prepare("SELECT verification_code FROM users WHERE email = ?");
        $stmt->bind_param("s", $this->testEmail);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        if ($user && $user['verification_code']) {
            return $this->userService->verifyEmail($this->testEmail, $user['verification_code']);
        }
        return null;
    }

    private function disable2FA()
    {
        $db = new Database();
        $conn = $db->getConnection();
        $conn->query("UPDATE users SET 2fa_enabled = FALSE WHERE email = '$this->testEmail'");
    }

    public function testCompleteUserJourney()
    {
        echo "\n=== STARTING COMPLETE USER JOURNEY TEST ===\n";

        // STEP 1: Register User
        echo "\n--- Step 1: User Registration ---\n";
        $registerResult = $this->userService->register(
            $this->testName,
            $this->testEmail,
            $this->testPassword
        );
        
        $this->assertArrayHasKey('message', $registerResult);
        $this->assertArrayHasKey('requires_verification', $registerResult);
        echo "✓ User registered successfully\n";
        echo "  Email: {$this->testEmail}\n";

        // STEP 2: Verify Email
        echo "\n--- Step 2: Email Verification ---\n";
        $verifyResult = $this->verifyUserEmail();
        $this->assertArrayHasKey('message', $verifyResult);
        $this->assertStringContainsString('verified successfully', $verifyResult['message']);
        echo "✓ Email verified successfully\n";

        // Get user ID
        $this->userId = $this->getUserIdByEmail($this->testEmail);
        $this->assertNotNull($this->userId);
        echo "  User ID: {$this->userId}\n";

        // Disable 2FA for testing
        $this->disable2FA();

        // STEP 3: Login
        echo "\n--- Step 3: User Login ---\n";
        $loginResult = $this->userService->login($this->testEmail, $this->testPassword);
        $this->assertIsArray($loginResult);
        $this->assertArrayHasKey('id', $loginResult);
        $this->assertEquals($this->userId, $loginResult['id']);
        echo "✓ User logged in successfully\n";
        echo "  User: {$loginResult['name']}\n";

        // STEP 4: Create Products
        echo "\n--- Step 4: Create Products ---\n";
        $products = [
            [
                'name' => 'Test Product 1 - Laptop',
                'category' => 'Electronics',
                'price' => 999.99,
                'image' => 'https://example.com/laptop.jpg',
                'description' => 'High-performance laptop for testing'
            ],
            [
                'name' => 'Test Product 2 - Mouse',
                'category' => 'Electronics',
                'price' => 29.99,
                'image' => 'https://example.com/mouse.jpg',
                'description' => 'Wireless mouse for testing'
            ],
            [
                'name' => 'Test Product 3 - Desk',
                'category' => 'Home',
                'price' => 299.99,
                'image' => 'https://example.com/desk.jpg',
                'description' => 'Ergonomic desk for testing'
            ]
        ];

        foreach ($products as $index => $product) {
            $result = $this->productService->createProduct(
                $product['name'],
                $product['category'],
                $product['price'],
                $product['image'],
                $product['description']
            );
            
            $this->assertArrayHasKey('message', $result);
            $this->assertArrayHasKey('id', $result);
            $this->productIds[] = $result['id'];
            echo "✓ Product created: {$product['name']} (ID: {$result['id']}, Price: \${$product['price']})\n";
        }

        // STEP 5: Verify Products
        echo "\n--- Step 5: Verify Products ---\n";
        $allProducts = $this->productService->getAllProducts();
        $this->assertGreaterThanOrEqual(3, count($allProducts));
        echo "✓ Total products in database: " . count($allProducts) . "\n";

        foreach ($this->productIds as $productId) {
            $product = $this->productService->getProductById($productId);
            $this->assertIsArray($product);
            $this->assertArrayHasKey('name', $product);
            echo "  - {$product['name']}: \${$product['price']}\n";
        }

        // STEP 6: Add Products to Cart
        echo "\n--- Step 6: Add Products to Cart ---\n";
        $cartItems = [
            ['product_id' => $this->productIds[0], 'quantity' => 1], // Laptop
            ['product_id' => $this->productIds[1], 'quantity' => 2], // Mouse x2
            ['product_id' => $this->productIds[2], 'quantity' => 1]  // Desk
        ];

        foreach ($cartItems as $item) {
            $result = $this->cartService->addProduct(
                $this->userId,
                $item['product_id'],
                $item['quantity']
            );
            
            $this->assertArrayHasKey('message', $result);
            $product = $this->productService->getProductById($item['product_id']);
            echo "✓ Added to cart: {$product['name']} x{$item['quantity']}\n";
        }

        // STEP 7: Verify Cart
        echo "\n--- Step 7: Verify Cart ---\n";
        $cart = $this->cartService->getCart($this->userId);
        $this->assertIsArray($cart);
        $this->assertCount(3, $cart);
        
        $cartTotal = 0;
        echo "Cart Contents:\n";
        foreach ($cart as $item) {
            $itemTotal = $item['price'] * $item['quantity'];
            $cartTotal += $itemTotal;
            echo "  - {$item['name']} x{$item['quantity']}: \${$item['price']} = \${$itemTotal}\n";
        }
        echo "Cart Subtotal: \${$cartTotal}\n";

        // STEP 8: Update Cart Quantity
        echo "\n--- Step 8: Update Cart Quantity ---\n";
        $firstCartItem = $cart[0];
        $updateResult = $this->cartService->updateQuantity(
            $this->userId,
            $firstCartItem['id'],
            3
        );
        $this->assertArrayHasKey('message', $updateResult);
        echo "✓ Updated {$firstCartItem['name']} quantity to 3\n";

        // Verify update
        $updatedCart = $this->cartService->getCart($this->userId);
        $updatedItem = array_filter($updatedCart, function($item) use ($firstCartItem) {
            return $item['id'] === $firstCartItem['id'];
        });
        $updatedItem = reset($updatedItem);
        $this->assertEquals(3, $updatedItem['quantity']);
        echo "✓ Quantity verified: {$updatedItem['quantity']}\n";

        // STEP 9: Calculate Expected Order Total
        echo "\n--- Step 9: Calculate Order Total ---\n";
        $finalCart = $this->cartService->getCart($this->userId);
        $subtotal = 0;
        foreach ($finalCart as $item) {
            $subtotal += $item['price'] * $item['quantity'];
        }
        $gst = round($subtotal * 0.1, 2);
        $expectedTotal = round($subtotal + $gst, 2);
        
        echo "Subtotal: \${$subtotal}\n";
        echo "GST (10%): \${$gst}\n";
        echo "Expected Total: \${$expectedTotal}\n";

        // STEP 10: Create Order
        echo "\n--- Step 10: Create Order ---\n";
        $shippingAddress = '123 Test Street, Test City, Test State 12345';
        $paymentMethod = 'Credit Card';
        
        $orderResult = $this->orderService->createOrderFromCart(
            $this->userId,
            $shippingAddress,
            $paymentMethod
        );
        
        $this->assertArrayHasKey('message', $orderResult);
        $this->assertArrayHasKey('order_id', $orderResult);
        $this->assertArrayHasKey('total', $orderResult);
        $this->assertEqualsWithDelta($expectedTotal, $orderResult['total'], 0.01);
        
        $orderId = $orderResult['order_id'];
        echo "✓ Order created successfully\n";
        echo "  Order ID: {$orderId}\n";
        echo "  Total: \${$orderResult['total']}\n";
        echo "  Shipping: {$shippingAddress}\n";
        echo "  Payment: {$paymentMethod}\n";

        // STEP 11: Verify Cart is Empty
        echo "\n--- Step 11: Verify Cart Cleared ---\n";
        $emptyCart = $this->cartService->getCart($this->userId);
        $this->assertIsArray($emptyCart);
        $this->assertCount(0, $emptyCart);
        echo "✓ Cart is empty after order creation\n";

        // STEP 12: Verify Order Details
        echo "\n--- Step 12: Verify Order Details ---\n";
        $order = $this->orderService->getOrderById($orderId, $this->userId);
        
        $this->assertIsArray($order);
        $this->assertArrayHasKey('items', $order);
        $this->assertCount(3, $order['items']);
        $this->assertEqualsWithDelta($subtotal, $order['sub_total'], 0.01);
        $this->assertEqualsWithDelta($gst, $order['gst'], 0.01);
        $this->assertEqualsWithDelta($expectedTotal, $order['total'], 0.01);
        $this->assertEquals('pending', $order['status']);
        
        echo "✓ Order verified\n";
        echo "  Status: {$order['status']}\n";
        echo "  Items: " . count($order['items']) . "\n";
        echo "  Subtotal: \${$order['sub_total']}\n";
        echo "  GST: \${$order['gst']}\n";
        echo "  Total: \${$order['total']}\n";
        
        echo "\nOrder Items:\n";
        foreach ($order['items'] as $item) {
            echo "  - {$item['name']} x{$item['quantity']}: \${$item['price']}\n";
        }

        // STEP 13: Get User Orders
        echo "\n--- Step 13: Get User Orders ---\n";
        $userOrders = $this->orderService->getOrdersByUser($this->userId);
        $this->assertIsArray($userOrders);
        $this->assertGreaterThanOrEqual(1, count($userOrders));
        echo "✓ User has " . count($userOrders) . " order(s)\n";

        // STEP 14: Verify Product Retrieval
        echo "\n--- Step 14: Verify Products Still Exist ---\n";
        foreach ($this->productIds as $productId) {
            $product = $this->productService->getProductById($productId);
            $this->assertIsArray($product);
            $this->assertArrayNotHasKey('error', $product);
            echo "✓ Product exists: {$product['name']}\n";
        }

        echo "\n=== USER JOURNEY TEST COMPLETED SUCCESSFULLY ===\n";
        echo "\nSummary:\n";
        echo "- User registered and verified: {$this->testEmail}\n";
        echo "- Products created: " . count($this->productIds) . "\n";
        echo "- Cart items added: " . count($cartItems) . "\n";
        echo "- Order created: #{$orderId}\n";
        echo "- Order total: \${$expectedTotal}\n";
        echo "- Cart cleared: Yes\n";
    }

    public function testInvalidOrderCreationEmptyCart()
    {
        echo "\n=== Testing Invalid Order Creation (Empty Cart) ===\n";
        
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        $this->verifyUserEmail();
        $this->userId = $this->getUserIdByEmail($this->testEmail);
        
        $result = $this->orderService->createOrderFromCart(
            $this->userId,
            '123 Test Street',
            'Credit Card'
        );
        
        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Cart is empty', $result['error']);
        echo "✓ Correctly prevented order creation with empty cart\n";
    }

    public function testCartPersistenceAcrossSessions()
    {
        echo "\n=== Testing Cart Persistence ===\n";
        
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        $this->verifyUserEmail();
        $this->userId = $this->getUserIdByEmail($this->testEmail);
        
        $productResult = $this->productService->createProduct(
            'Test Product - Keyboard',
            'Electronics',
            79.99,
            'https://example.com/keyboard.jpg',
            'Mechanical keyboard'
        );
        $productId = $productResult['id'];
        
        $this->cartService->addProduct($this->userId, $productId, 2);
        echo "✓ Added product to cart\n";
        
        $cart1 = $this->cartService->getCart($this->userId);
        $this->assertCount(1, $cart1);
        echo "✓ Cart has 1 item\n";
        
        $cart2 = $this->cartService->getCart($this->userId);
        $this->assertCount(1, $cart2);
        $this->assertEquals($cart1[0]['quantity'], $cart2[0]['quantity']);
        echo "✓ Cart persisted correctly\n";
    }

    public function testMultipleProductsInCart()
    {
        echo "\n=== Testing Multiple Products Management ===\n";
        
        $this->userService->register($this->testName, $this->testEmail, $this->testPassword);
        $this->verifyUserEmail();
        $this->userId = $this->getUserIdByEmail($this->testEmail);
        
        for ($i = 1; $i <= 5; $i++) {
            $productResult = $this->productService->createProduct(
                "Test Product {$i}",
                'Electronics',
                $i * 10.00,
                "https://example.com/product{$i}.jpg",
                "Test product {$i}"
            );
            $this->productIds[] = $productResult['id'];
            $this->cartService->addProduct($this->userId, $productResult['id'], $i);
        }
        
        $cart = $this->cartService->getCart($this->userId);
        $this->assertCount(5, $cart);
        echo "✓ Added 5 different products to cart\n";
        
        $total = 0;
        foreach ($cart as $item) {
            $total += $item['price'] * $item['quantity'];
        }
        echo "✓ Cart total: \${$total}\n";
        
        $removeResult = $this->cartService->removeProduct($this->userId, $cart[0]['id']);
        $this->assertArrayHasKey('message', $removeResult);
        
        $updatedCart = $this->cartService->getCart($this->userId);
        $this->assertCount(4, $updatedCart);
        echo "✓ Removed 1 product, cart now has 4 items\n";
    }
}