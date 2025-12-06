<?php
session_start();
require_once '../config.php';

header('Content-Type: application/json');

// Verificar sesión
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo json_encode(['error' => 'No autorizado']);
    exit();
}

try {
    // Obtener datos en tiempo real
    $today = date('Y-m-d');
    
    // Total ventas del día
    $stmt = $conn->prepare("SELECT SUM(totalfactura) as total_dia FROM factura WHERE DATE(fechafacturacion) = ?");
    $stmt->execute([$today]);
    $ventas_dia = $stmt->fetch(PDO::FETCH_ASSOC)['total_dia'] ?? 0;
    
    // Total clientes registrados
    $stmt = $conn->prepare("SELECT COUNT(*) as total_clientes FROM clientes");
    $stmt->execute();
    $total_clientes = $stmt->fetch(PDO::FETCH_ASSOC)['total_clientes'] ?? 0;
    
    // Total créditos aprobados
    $stmt = $conn->prepare("SELECT COUNT(*) as total_creditos FROM factura WHERE tipoventa = 'CREDITO'");
    $stmt->execute();
    $total_creditos = $stmt->fetch(PDO::FETCH_ASSOC)['total_creditos'] ?? 0;
    
    // Suma de saldos pendientes
    $stmt = $conn->prepare("SELECT SUM(saldopendiente) as total_saldos FROM factura WHERE saldopendiente > 0");
    $stmt->execute();
    $total_saldos = $stmt->fetch(PDO::FETCH_ASSOC)['total_saldos'] ?? 0;
    
    // Contador de ventas pendientes
    $stmt = $conn->prepare("SELECT COUNT(*) as pendientes FROM factura WHERE saldopendiente > 0");
    $stmt->execute();
    $ventas_pendientes = $stmt->fetch(PDO::FETCH_ASSOC)['pendientes'] ?? 0;
    
    echo json_encode([
        'ventas_dia' => $ventas_dia,
        'total_clientes' => $total_clientes,
        'total_creditos' => $total_creditos,
        'total_saldos' => $total_saldos,
        'ventas_pendientes' => $ventas_pendientes
    ]);
    
} catch (PDOException $e) {
    echo json_encode(['error' => 'Error al cargar datos']);
}
?>