<?php
session_start();
require_once '../config.php';

header('Content-Type: application/json');

// Verificar sesión
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo json_encode(['error' => 'No autorizado']);
    exit();
}

$idabono = $_GET['idabono'] ?? 0;

try {
    $stmt = $conn->prepare("SELECT a.*, f.numfactura, f.nombrecliente, f.documentocliente 
                           FROM abono a 
                           JOIN factura f ON a.idfactura = f.idfactura 
                           WHERE a.idabono = ?");
    $stmt->execute([$idabono]);
    $abono = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($abono) {
        // Determinar estado
        $estado = $abono['saldofinal'] == 0 ? 'CANCELADO' : 'PENDIENTE';
        
        echo json_encode([
            'id' => $abono['idabono'],
            'factura_numero' => $abono['numfactura'],
            'fecha' => $abono['fecharegistro'],
            'cliente' => $abono['nombrecliente'],
            'documento' => $abono['documentocliente'],
            'saldo_inicial' => $abono['saldoinicial'],
            'abono' => $abono['cantidadabono'],
            'saldo_final' => $abono['saldofinal'],
            'estado' => $estado,
            'cambio' => 0 // Los abonos no tienen cambio en la tabla
        ]);
    } else {
        echo json_encode(['error' => 'Abono no encontrado']);
    }
    
} catch (PDOException $e) {
    echo json_encode(['error' => 'Error al cargar datos del abono']);
}
?>