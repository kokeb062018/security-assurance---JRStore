<?php

class EnvLoader
{
  private static $instance = null;
  private $variables = [];
  private $loaded = false;

  private function __construct()
  {
    $this->loadEnvironment();
  }

  private function __clone()
  {
  }

  public function __wakeup()
  {
    throw new Exception("Cannot unserialize singleton");
  }

  public static function getInstance()
  {
    if (self::$instance === null) {
      self::$instance = new self();
    }
    return self::$instance;
  }

  private function loadEnvironment()
  {
    if ($this->loaded) {
      return true;
    }

    $envFile = __DIR__ . '/Environment.php';

    if (!file_exists($envFile)) {
      throw new Exception("Environment.php file not found in: {$envFile}");
    }

    // Define constant to allow access to Environment.php
    define('ENV_LOADER_ACCESS', true);

    // Load the file and get the returned array
    $envVariables = require $envFile;

    if (!is_array($envVariables)) {
      throw new Exception("Environment.php must return an array of variables");
    }

    // Store variables as immutable (by not providing a setter)
    $this->variables = $envVariables;
    $this->loaded = true;

    return true;
  }

  public static function get($key, $default = null)
  {
    $instance = self::getInstance();
    return $instance->variables[$key] ?? $default;
  }

  public static function has($key)
  {
    $instance = self::getInstance();
    return isset($instance->variables[$key]);
  }

  public static function all()
  {
    $instance = self::getInstance();
    return $instance->variables;
  }
  public static function isLoaded()
  {
    $instance = self::getInstance();
    return $instance->loaded;
  }
}
?>