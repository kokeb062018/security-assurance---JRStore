<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../utils/SecurityUtils.php';

class CartService
{
  private $conn;

  public function __construct()
  {
    $db = new Database();
    $this->conn = $db->getConnection();
    $this->createCartTable();
  }

  private function createCartTable()
  {
    $sql = "CREATE TABLE IF NOT EXISTS cart (
              id INT AUTO_INCREMENT PRIMARY KEY,
              user_id INT NOT NULL,
              product_id INT NOT NULL,
              quantity INT NOT NULL DEFAULT 1,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
              FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if ($this->conn->query($sql) === FALSE) {
      die('Error creating cart table: ' . $this->conn->error);
    }
  }

  public function addProduct($userId, $productId, $quantity = 1)
  {
    // Validate inputs
    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    if (!is_numeric($productId) || $productId <= 0) {
      return ["error" => "Invalid product ID"];
    }

    if (!is_numeric($quantity) || $quantity <= 0 || $quantity > 100) {
      return ["error" => "Quantity must be between 1 and 100"];
    }

    // Verify product exists
    $checkProduct = $this->conn->prepare("SELECT id FROM products WHERE id = ?");
    $checkProduct->bind_param("i", $productId);
    $checkProduct->execute();
    $productResult = $checkProduct->get_result();
    
    if ($productResult->num_rows === 0) {
      return ["error" => "Product not found"];
    }

    // Check if product already exists in user's cart
    $stmt = $this->conn->prepare("SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ?");
    $stmt->bind_param("ii", $userId, $productId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
      // Update quantity if product exists
      $row = $result->fetch_assoc();
      $newQuantity = $row['quantity'] + $quantity;

      // Validate total quantity doesn't exceed limit
      if ($newQuantity > 100) {
        return ["error" => "Maximum quantity per product is 100"];
      }

      $update = $this->conn->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
      $update->bind_param("ii", $newQuantity, $row['id']);
      
      if ($update->execute()) {
        return ["message" => "Cart updated successfully"];
      } else {
        return ["error" => "Failed to update cart"];
      }
    } else {
      // Insert new product for this user
      $insert = $this->conn->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)");
      $insert->bind_param("iii", $userId, $productId, $quantity);
      
      if ($insert->execute()) {
        return ["message" => "Product added to cart"];
      } else {
        return ["error" => "Failed to add product to cart"];
      }
    }
  }

  public function getCart($userId)
  {
    // Validate user ID
    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    $sql = "SELECT c.id, c.product_id, c.quantity, p.name, p.category, p.price, p.image 
            FROM cart c 
            INNER JOIN products p ON c.product_id = p.id
            WHERE c.user_id = ? ORDER BY c.created_at DESC";
    
    $stmt = $this->conn->prepare($sql);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $cartItems = [];
    if ($result->num_rows > 0) {
      while ($row = $result->fetch_assoc()) {
        $row['id'] = (int) $row['id'];
        $row['product_id'] = (int) $row['product_id'];
        $row['quantity'] = (int) $row['quantity'];
        $row['price'] = (float) $row['price'];
        $cartItems[] = $row;
      }
    }
    return $cartItems;
  }

  public function removeProduct($userId, $cartId)
  {
    // Validate inputs
    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    if (!is_numeric($cartId) || $cartId <= 0) {
      return ["error" => "Invalid cart item ID"];
    }

    // Verify the cart item belongs to the user (prevent unauthorized deletion)
    $checkStmt = $this->conn->prepare("SELECT id FROM cart WHERE id = ? AND user_id = ?");
    $checkStmt->bind_param("ii", $cartId, $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows === 0) {
      return ["error" => "Cart item not found or unauthorized"];
    }

    $stmt = $this->conn->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $cartId, $userId);
    
    if ($stmt->execute()) {
      return ["message" => "Product removed from cart"];
    } else {
      return ["error" => "Failed to remove product"];
    }
  }

  public function clearCart($userId)
  {
    // Validate user ID
    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    $stmt = $this->conn->prepare("DELETE FROM cart WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    
    if ($stmt->execute()) {
      return ["message" => "Cart cleared successfully"];
    } else {
      return ["error" => "Failed to clear cart"];
    }
  }

  public function updateQuantity($userId, $cartId, $quantity)
  {
    // Validate inputs
    if (!is_numeric($userId) || $userId <= 0) {
      return ["error" => "Invalid user ID"];
    }

    if (!is_numeric($cartId) || $cartId <= 0) {
      return ["error" => "Invalid cart item ID"];
    }

    if (!is_numeric($quantity) || $quantity <= 0 || $quantity > 100) {
      return ["error" => "Quantity must be between 1 and 100"];
    }

    // Verify the cart item belongs to the user
    $checkStmt = $this->conn->prepare("SELECT id FROM cart WHERE id = ? AND user_id = ?");
    $checkStmt->bind_param("ii", $cartId, $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows === 0) {
      return ["error" => "Cart item not found or unauthorized"];
    }

    $stmt = $this->conn->prepare("UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param("iii", $quantity, $cartId, $userId);
    
    if ($stmt->execute()) {
      return ["message" => "Quantity updated successfully"];
    } else {
      return ["error" => "Failed to update quantity"];
    }
  }
}