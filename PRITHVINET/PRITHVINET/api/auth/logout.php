<?php
session_start();
require_once __DIR__ . '/../config/db.php';
corsHeaders();

$_SESSION = [];
session_destroy();
jsonResponse(['success' => true, 'message' => 'Logged out successfully']);
