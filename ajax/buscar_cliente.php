<?php
session_start();
require_once '../config.php';

header('Content-Type: application/json');

// Verificar sesión
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo json_encode([]);
    exit();
}

$documento = $_GET['documento'] ?? '';

try {
    if (strlen($documento) >= 2) {
        $stmt = $conn->prepare("SELECT * FROM clientes WHERE documentocliente LIKE ? OR nombrecliente LIKE ? LIMIT 10");
        $searchTerm = "%$documento%";
        $stmt->execute([$searchTerm, $searchTerm]);
        $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode($clientes);
    } else {
        echo json_encode([]);
    }
} catch (PDOException $e) {
    echo json_encode([]);
}
?>