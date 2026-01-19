<?php
require_once __DIR__ . "/../config/Database.php";
require_once __DIR__ . "/../utils/SecurityUtils.php";

class OrderService
{
  private $conn;

  public function __construct()
  {
    $db = new Database();
    $this->conn = $db->getConnection();
    $this->createOrdersTable();
    $this->createOrderItemsTable();
  }

  private function createOrdersTable()
  {
    $sql = "CREATE TABLE IF NOT EXISTS orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            sub_total DECIMAL(10, 2) NOT NULL,
            gst DECIMAL(10, 2) NOT NULL,
            total DECIMAL(10, 2) NOT NULL,
            shipping_address TEXT NOT NULL,
            payment_method VARCHAR(50) NOT NULL,
            status VARCHAR(50) DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if ($this->conn->query($sql) === FALSE) {
      die("Error creating orders table: " . $this->conn->error);
    }
  }

  private function createOrderItemsTable()
  {
    $sql = "CREATE TABLE IF NOT EXISTS order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            product_id INT NOT NULL,
            quantity INT NOT NULL,
            price DECIMAL(10, 2) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if ($this->conn->query($sql) === FALSE) {
      die("Error creating order_items table: " . $this->conn->error);
    }
  }

  public function createOrderFromCart($userId, $shippingAddress, $paymentMethod)
  {
    // Validate user ID
    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    // Sanitize and validate shipping address
    $shippingAddress = SecurityUtils::sanitizeInput($shippingAddress);
    if (!SecurityUtils::validateLength($shippingAddress, 10, 500)) {
      return ["error" => "Shipping address must be between 10 and 500 characters"];
    }

    // Sanitize and validate payment method
    $paymentMethod = SecurityUtils::sanitizeInput($paymentMethod);
    $validPaymentMethods = ['Credit Card', 'PayPal', 'Bank Transfer', 'Cash on Delivery'];
    if (!in_array($paymentMethod, $validPaymentMethods)) {
      return ["error" => "Invalid payment method"];
    }

    // Start transaction
    $this->conn->begin_transaction();

    try {
      // 1. Get cart items with product verification
      $stmt = $this->conn->prepare("SELECT c.product_id, c.quantity, p.price, p.name 
                                    FROM cart c 
                                    JOIN products p ON c.product_id = p.id 
                                    WHERE c.user_id = ?");
      $stmt->bind_param("i", $userId);
      $stmt->execute();
      $result = $stmt->get_result();

      $cartItems = [];
      $subtotal = 0;

      while ($row = $result->fetch_assoc()) {
        // Validate quantity and price
        if ($row['quantity'] <= 0 || $row['price'] < 0) {
          throw new Exception("Invalid cart data");
        }
        
        $cartItems[] = $row;
        $subtotal += $row['price'] * $row['quantity'];
      }

      if (empty($cartItems)) {
        $this->conn->rollback();
        return ["error" => "Cart is empty"];
      }

      // Validate total amount (prevent manipulation)
      if ($subtotal < 0 || $subtotal > 999999.99) {
        throw new Exception("Invalid order total");
      }
      $gst = round($subtotal * 0.1, 2); // 10% GST
      $total = round($subtotal + $gst, 2);

      // 2. Create order
      $stmt = $this->conn->prepare("INSERT INTO orders (user_id, shipping_address, payment_method, sub_total, gst, total) VALUES (?, ?, ?, ?, ?, ?)");
      $stmt->bind_param("issddd", $userId, $shippingAddress, $paymentMethod, $subtotal, $gst, $total);
      
      if (!$stmt->execute()) {
        throw new Exception("Failed to create order");
      }
      
      $orderId = $this->conn->insert_id;

      // 3. Insert order items
      $stmt = $this->conn->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
      
      foreach ($cartItems as $item) {
        $stmt->bind_param("iiid", $orderId, $item['product_id'], $item['quantity'], $item['price']);
        
        if (!$stmt->execute()) {
          throw new Exception("Failed to create order items");
        }
      }

      // 4. Clear cart
      $stmt = $this->conn->prepare("DELETE FROM cart WHERE user_id = ?");
      $stmt->bind_param("i", $userId);
      
      if (!$stmt->execute()) {
        throw new Exception("Failed to clear cart");
      }

      // Commit transaction
      $this->conn->commit();

      return [
        "message" => "Order created successfully",
        "order_id" => $orderId,
        "total" => $total
      ];

    } catch (Exception $e) {
      // Rollback on error
      $this->conn->rollback();
      error_log("Order creation error: " . $e->getMessage());
      return ["error" => "Failed to create order"];
    }
  }

  public function getAllOrders($userId)
  {
    // Validate user ID
    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    // Check if user is admin
    if (!$this->isAdmin($userId)) {
      return ["error" => "Forbidden"];
    }

    $stmt = $this->conn->prepare("SELECT o.*, u.name as user_name, u.email as user_email 
                                  FROM orders o 
                                  JOIN users u ON o.user_id = u.id 
                                  ORDER BY o.created_at DESC");
    $stmt->execute();
    $result = $stmt->get_result();

    $orders = [];
    while ($row = $result->fetch_assoc()) {
      $row['items'] = $this->getOrderItems($row['id']);
      $orders[] = $row;
    }
    
    return $orders;
  }

  public function getOrderById($orderId, $userId)
  {
    // Validate inputs
    if (!is_numeric($orderId) || $orderId <= 0) {
      return ["error" => "Invalid order ID"];
    }

    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    // Check if user is admin
    $isAdmin = $this->isAdmin($userId);

    // Admin can view any order, regular users only their own
    if ($isAdmin) {
      $stmt = $this->conn->prepare("SELECT * FROM orders WHERE id = ?");
      $stmt->bind_param("i", $orderId);
    } else {
      $stmt = $this->conn->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
      $stmt->bind_param("ii", $orderId, $userId);
    }

    $stmt->execute();
    $orderResult = $stmt->get_result();
    $order = $orderResult->fetch_assoc();

    if (!$order) {
      return ["error" => "Order not found"];
    }

    // Get order items
    $order['items'] = $this->getOrderItems($orderId);
    
    return $order;
  }

  public function getOrdersByUser($userId)
  {
    // Validate user ID
    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    $stmt = $this->conn->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $orders = [];
    while ($row = $result->fetch_assoc()) {
      $row['items'] = $this->getOrderItems($row['id']);
      $orders[] = $row;
    }
    
    return $orders;
  }

  private function getOrderItems($orderId)
  {
    $stmt = $this->conn->prepare("SELECT oi.*, p.name 
                                  FROM order_items oi 
                                  JOIN products p ON oi.product_id = p.id 
                                  WHERE order_id = ?");
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $result = $stmt->get_result();

    $items = [];
    while ($row = $result->fetch_assoc()) {
      $items[] = $row;
    }
    
    return $items;
  }

  public function updateOrderStatus($orderId, $status, $userId)
  {
    // Validate inputs
    if (!is_numeric($orderId) || $orderId <= 0) {
      return ["error" => "Invalid order ID"];
    }

    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    // Only admin can update order status
    if (!$this->isAdmin($userId)) {
      return ["error" => "Unauthorized"];
    }

    // Sanitize and validate status
    $status = SecurityUtils::sanitizeInput($status);
    $validStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
    
    if (!in_array($status, $validStatuses)) {
      return ["error" => "Invalid status"];
    }

    // Verify order exists
    $checkStmt = $this->conn->prepare("SELECT id FROM orders WHERE id = ?");
    $checkStmt->bind_param("i", $orderId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows === 0) {
      return ["error" => "Order not found"];
    }

    $stmt = $this->conn->prepare("UPDATE orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->bind_param("si", $status, $orderId);
    
    if ($stmt->execute()) {
      return ["message" => "Order status updated successfully"];
    } else {
      return ["error" => "Failed to update order status"];
    }
  }

  private function isAdmin($userId)
  {
    $stmt = $this->conn->prepare("SELECT is_admin FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    return $user && $user['is_admin'];
  }
}