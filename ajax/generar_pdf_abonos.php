<?php
session_start();
require_once '../config.php';

// Verificar sesión
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('HTTP/1.0 403 Forbidden');
    exit();
}

$idfactura = $_GET['idfactura'] ?? 0;

try {
    // Obtener datos de la factura
    $stmt = $conn->prepare("SELECT * FROM factura WHERE idfactura = ?");
    $stmt->execute([$idfactura]);
    $factura = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$factura) {
        die("Factura no encontrada");
    }
    
    // Obtener historial de abonos
    $stmt = $conn->prepare("SELECT * FROM abono WHERE idfactura = ? ORDER BY fecharegistro ASC");
    $stmt->execute([$idfactura]);
    $abonos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calcular total abonado
    $total_abonado = 0;
    foreach ($abonos as $abono) {
        $total_abonado += $abono['cantidadabono'];
    }
    
    // Crear contenido HTML para el PDF
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Historial de Abonos - ' . $factura['numfactura'] . '</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            .header { text-align: center; margin-bottom: 30px; }
            .header h1 { color: #2a2d43; margin-bottom: 5px; }
            .header p { color: #666; }
            .info-box { 
                background: #f8f9fa; 
                padding: 15px; 
                border-radius: 10px; 
                margin-bottom: 20px;
                border-left: 5px solid #ff6b8b;
            }
            .info-row { 
                display: flex; 
                justify-content: space-between; 
                margin-bottom: 8px;
                padding-bottom: 8px;
                border-bottom: 1px solid #e0e0e0;
            }
            .info-row:last-child { border-bottom: none; }
            .info-label { color: #666; font-weight: 500; }
            .info-value { font-weight: 600; color: #2a2d43; }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-top: 20px;
            }
            th { 
                background: linear-gradient(45deg, #ff6b8b, #4ecdc4); 
                color: white; 
                padding: 12px; 
                text-align: left;
                font-weight: 600;
            }
            td { 
                padding: 12px; 
                border-bottom: 1px solid #e0e0e0;
            }
            tr:hover { background: #f8f9fa; }
            .total-row { font-weight: 700; background: #e9ecef; }
            .footer { 
                margin-top: 40px; 
                text-align: center; 
                color: #666; 
                font-size: 12px;
                border-top: 1px solid #e0e0e0;
                padding-top: 20px;
            }
            .badge { 
                padding: 4px 10px; 
                border-radius: 15px; 
                font-size: 12px; 
                font-weight: 600;
            }
            .badge-pendiente { background: #fff0f3; color: #ff6b8b; }
            .badge-cancelado { background: #e6f7f2; color: #06d6a0; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>LiloBoutique</h1>
            <p>Historial de Abonos</p>
        </div>
        
        <div class="info-box">
            <div class="info-row">
                <span class="info-label">Factura:</span>
                <span class="info-value">' . $factura['numfactura'] . '</span>
            </div>
            <div class="info-row">
                <span class="info-label">Cliente:</span>
                <span class="info-value">' . htmlspecialchars($factura['nombrecliente']) . '</span>
            </div>
            <div class="info-row">
                <span class="info-label">Documento:</span>
                <span class="info-value">' . $factura['documentocliente'] . '</span>
            </div>
            <div class="info-row">
                <span class="info-label">Total Factura:</span>
                <span class="info-value">$' . number_format($factura['totalfactura'], 0, ',', '.') . '</span>
            </div>
            <div class="info-row">
                <span class="info-label">Saldo Pendiente:</span>
                <span class="info-value">$' . number_format($factura['saldopendiente'], 0, ',', '.') . '</span>
            </div>
            <div class="info-row">
                <span class="info-label">Estado:</span>
                <span class="info-value">
                    <span class="badge badge-' . ($factura['saldopendiente'] == 0 ? 'cancelado' : 'pendiente') . '">
                        ' . ($factura['saldopendiente'] == 0 ? 'CANCELADO' : 'PENDIENTE') . '
                    </span>
                </span>
            </div>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Fecha</th>
                    <th>Saldo Inicial</th>
                    <th>Abono</th>
                    <th>Saldo Final</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>';
    
    $contador = 1;
    foreach ($abonos as $abono) {
        $estado_abono = $abono['saldofinal'] == 0 ? 'CANCELADO' : 'PENDIENTE';
        
        $html .= '
                <tr>
                    <td>' . $contador . '</td>
                    <td>' . date('d/m/Y H:i', strtotime($abono['fecharegistro'])) . '</td>
                    <td>$' . number_format($abono['saldoinicial'], 0, ',', '.') . '</td>
                    <td>$' . number_format($abono['cantidadabono'], 0, ',', '.') . '</td>
                    <td>$' . number_format($abono['saldofinal'], 0, ',', '.') . '</td>
                    <td>
                        <span class="badge badge-' . strtolower($estado_abono) . '">
                            ' . $estado_abono . '
                        </span>
                    </td>
                </tr>';
        $contador++;
    }
    
    if (empty($abonos)) {
        $html .= '
                <tr>
                    <td colspan="6" style="text-align: center; padding: 30px;">
                        No hay abonos registrados para esta factura
                    </td>
                </tr>';
    }
    
    $html .= '
            </tbody>
            <tfoot>
                <tr class="total-row">
                    <td colspan="3" style="text-align: right;"><strong>Total Abonado:</strong></td>
                    <td><strong>$' . number_format($total_abonado, 0, ',', '.') . '</strong></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
        
        <div class="footer">
            <p>Generado el ' . date('d/m/Y H:i:s') . '</p>
            <p>LiloBoutique © ' . date('Y') . ' - Sistema de Gestión</p>
            <p>Desarrollado por Dairo Lozano</p>
        </div>
    </body>
    </html>';
    
    // Configurar headers para descarga PDF
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="historial-abonos-' . $factura['numfactura'] . '.pdf"');
    
    // Usar una librería como mPDF o TCPDF para generar el PDF
    // Aquí se muestra el HTML, pero en producción deberías usar una librería PDF
    echo $html;
    
} catch (PDOException $e) {
    die("Error al generar PDF: " . $e->getMessage());
}
?>