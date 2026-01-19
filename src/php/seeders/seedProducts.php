<?php
require_once __DIR__ . '/../services/ProductService.php';

$productService = new ProductService();

// Products data
$products = [
  [
    "name" => "Wireless Headphones",
    "category" => "Electronics",
    "price" => 89.99,
    "image" => "https://m.media-amazon.com/images/I/51aXvjzcukL._AC_SL1500_.jpg",
    "description" => "Over-ear Bluetooth headphones with noise cancellation."
  ],
  [
    "name" => "Smartphone",
    "category" => "Electronics",
    "price" => 599.00,
    "image" => "https://m.media-amazon.com/images/I/71QkWOSDkmL._AC_SL1500_.jpg",
    "description" => "Latest model with 128GB storage and AMOLED display."
  ],
  [
    "name" => "Gaming Mouse",
    "category" => "Electronics",
    "price" => 49.50,
    "image" => "https://m.media-amazon.com/images/I/61-jAartdjL.__AC_SX300_SY300_QL70_FMwebp_.jpg",
    "description" => "Ergonomic RGB gaming mouse with 6 programmable buttons."
  ],
  [
    "name" => "Blender",
    "category" => "Home",
    "price" => 79.90,
    "image" => "https://m.media-amazon.com/images/I/71iD5RyhuaL._AC_UY218_.jpg",
    "description" => "High-speed blender with glass jar, ideal for smoothies."
  ],
  [
    "name" => "Vacuum Cleaner",
    "category" => "Home",
    "price" => 150.00,
    "image" => "https://m.media-amazon.com/images/I/61zQ715mzxL._AC_UY218_.jpg",
    "description" => "Bagless vacuum cleaner with HEPA filter."
  ],
  [
    "name" => "Coffee Maker",
    "category" => "Home",
    "price" => 99.99,
    "image" => "https://m.media-amazon.com/images/I/71lXNChJJPL._AC_UL320_.jpg",
    "description" => "Automatic drip coffee machine with timer."
  ],
  [
    "name" => "Notebook",
    "category" => "Stationery",
    "price" => 4.50,
    "image" => "https://m.media-amazon.com/images/I/71gpdT3i-TL.__AC_SX300_SY300_QL70_FMwebp_.jpg",
    "description" => "A4 notebook, 200 pages, spiral binding."
  ],
  [
    "name" => "Ballpoint Pens (Pack of 10)",
    "category" => "Stationery",
    "price" => 6.99,
    "image" => "https://m.media-amazon.com/images/I/8146wRIGCES._AC_UL320_.jpg",
    "description" => "Blue ink ballpoint pens with smooth writing."
  ],
  [
    "name" => "Highlighters (Set of 5)",
    "category" => "Stationery",
    "price" => 7.25,
    "image" => "https://m.media-amazon.com/images/I/819A1zDb-VL._AC_UL320_.jpg",
    "description" => "Assorted colors, chisel tip highlighters."
  ]
];

// Insert products
foreach ($products as $product) {
  $id = $productService->createProduct(
    $product['name'],
    $product['category'],
    $product['price'],
    $product['image'],
    $product['description']
  );
  echo "Inserted product: {$product['name']} (ID: $id)" . PHP_EOL;
}