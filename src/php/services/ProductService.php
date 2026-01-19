<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../utils/SecurityUtils.php';

class ProductService
{
  private $conn;

  public function __construct()
  {
    $db = new Database();
    $this->conn = $db->getConnection();
    $this->createProductsTable();
  }

  private function createProductsTable()
  {
    $sql = "CREATE TABLE IF NOT EXISTS products (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            category VARCHAR(50) NOT NULL,
            price DECIMAL(10, 2) NOT NULL,
            image VARCHAR(255) NOT NULL,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";

    if ($this->conn->query($sql) === FALSE) {
      die("Error creating products table: " . $this->conn->error);
    }
  }

  public function getAllProducts()
  {
    $sql = "SELECT * FROM products ORDER BY created_at DESC";
    $result = $this->conn->query($sql);

    $products = [];
    if ($result->num_rows > 0) {
      while ($row = $result->fetch_assoc()) {
        // Convert numeric fields to proper types
        $row['id'] = (int) $row['id'];
        $row['price'] = (float) $row['price'];
        $products[] = $row;
      }
    }
    return $products;
  }

  public function getProductById($productId)
  {
    // Validate product ID
    if (!is_numeric($productId) || $productId <= 0) {
      return ["error" => "Invalid product ID"];
    }

    $stmt = $this->conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
      return ["error" => "Product not found"];
    }

    $product = $result->fetch_assoc();
    $product['id'] = (int) $product['id'];
    $product['price'] = (float) $product['price'];
    
    return $product;
  }

  public function createProduct($name, $category, $price, $image, $description = null)
  {
    // Sanitize and validate inputs
    $name = SecurityUtils::sanitizeInput($name);
    $category = SecurityUtils::sanitizeInput($category);
    $image = SecurityUtils::sanitizeInput($image);
    $description = $description ? SecurityUtils::sanitizeInput($description) : null;

    // Validate name length
    if (!SecurityUtils::validateLength($name, 2, 100)) {
      return ["error" => "Product name must be between 2 and 100 characters"];
    }

    // Validate category
    $validCategories = ['Electronics', 'Home', 'Stationery'];
    if (!in_array($category, $validCategories)) {
      return ["error" => "Invalid category"];
    }

    // Validate price
    if (!is_numeric($price) || $price <= 0 || $price > 999999.99) {
      return ["error" => "Price must be between 0.01 and 999999.99"];
    }

    // Validate image URL
    if (!filter_var($image, FILTER_VALIDATE_URL)) {
      return ["error" => "Invalid image URL"];
    }

    // Validate description length if provided
    if ($description && !SecurityUtils::validateLength($description, 0, 1000)) {
      return ["error" => "Description must not exceed 1000 characters"];
    }

    // Insert product
    $stmt = $this->conn->prepare(
      "INSERT INTO products (name, category, price, image, description) VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->bind_param("ssdss", $name, $category, $price, $image, $description);

    if ($stmt->execute()) {
      return [
        "message" => "Product created successfully",
        "id" => $this->conn->insert_id
      ];
    } else {
      error_log("Error creating product: " . $stmt->error);
      return ["error" => "Failed to create product"];
    }
  }

  public function updateProduct($productId, $name, $category, $price, $image, $description = null)
  {
    // Validate product ID
    if (!is_numeric($productId) || $productId <= 0) {
      return ["error" => "Invalid product ID"];
    }

    // Check if product exists
    $checkStmt = $this->conn->prepare("SELECT id FROM products WHERE id = ?");
    $checkStmt->bind_param("i", $productId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows === 0) {
      return ["error" => "Product not found"];
    }

    // Sanitize and validate inputs
    $name = SecurityUtils::sanitizeInput($name);
    $category = SecurityUtils::sanitizeInput($category);
    $image = SecurityUtils::sanitizeInput($image);
    $description = $description ? SecurityUtils::sanitizeInput($description) : null;

    // Validate name length
    if (!SecurityUtils::validateLength($name, 2, 100)) {
      return ["error" => "Product name must be between 2 and 100 characters"];
    }

    // Validate category
    $validCategories = ['Electronics', 'Home', 'Stationery'];
    if (!in_array($category, $validCategories)) {
      return ["error" => "Invalid category"];
    }

    // Validate price
    if (!is_numeric($price) || $price <= 0 || $price > 999999.99) {
      return ["error" => "Price must be between 0.01 and 999999.99"];
    }

    // Validate image URL
    if (!filter_var($image, FILTER_VALIDATE_URL)) {
      return ["error" => "Invalid image URL"];
    }

    // Validate description length if provided
    if ($description && !SecurityUtils::validateLength($description, 0, 1000)) {
      return ["error" => "Description must not exceed 1000 characters"];
    }

    // Update product
    $stmt = $this->conn->prepare(
      "UPDATE products SET name = ?, category = ?, price = ?, image = ?, description = ? WHERE id = ?"
    );
    $stmt->bind_param("ssdssi", $name, $category, $price, $image, $description, $productId);

    if ($stmt->execute()) {
      return ["message" => "Product updated successfully"];
    } else {
      error_log("Error updating product: " . $stmt->error);
      return ["error" => "Failed to update product"];
    }
  }

  public function deleteProduct($productId)
  {
    // Validate product ID
    if (!is_numeric($productId) || $productId <= 0) {
      return ["error" => "Invalid product ID"];
    }

    // Check if product exists
    $checkStmt = $this->conn->prepare("SELECT id FROM products WHERE id = ?");
    $checkStmt->bind_param("i", $productId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows === 0) {
      return ["error" => "Product not found"];
    }

    // Check if product is in any cart or order
    $cartCheck = $this->conn->prepare("SELECT id FROM cart WHERE product_id = ? LIMIT 1");
    $cartCheck->bind_param("i", $productId);
    $cartCheck->execute();
    $cartResult = $cartCheck->get_result();

    if ($cartResult->num_rows > 0) {
      return ["error" => "Cannot delete product: it's in customer carts"];
    }

    // Delete product
    $stmt = $this->conn->prepare("DELETE FROM products WHERE id = ?");
    $stmt->bind_param("i", $productId);

    if ($stmt->execute()) {
      return ["message" => "Product deleted successfully"];
    } else {
      error_log("Error deleting product: " . $stmt->error);
      return ["error" => "Failed to delete product"];
    }
  }
}