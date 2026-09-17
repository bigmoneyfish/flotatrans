<?php
if (session_status() === PHP_SESSION_NONE) session_start();

if (!defined('BASE_URL')) define('BASE_URL', '/');
require_once __DIR__ . "/logs.php";

?>
