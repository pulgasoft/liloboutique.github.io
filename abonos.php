<?php
session_start();
require_once 'config.php';

// Verificar si el usuario está logueado
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

// Variables para búsqueda y filtros
$busqueda = $_GET['busqueda'] ?? '';
$filtro = $_GET['filtro'] ?? 'todos'; // todos, pendientes, cancelados

// Obtener facturas con saldo pendiente
try {
    $sql = "SELECT f.*, 
                   COALESCE(SUM(a.cantidadabono), 0) as total_abonado,
                   (f.totalfactura - COALESCE(SUM(a.cantidadabono), 0)) as saldo_actual
            FROM factura f
            LEFT JOIN abono a ON f.idfactura = a.idfactura
            WHERE f.tipoventa = 'CREDITO' ";
    
    $params = [];
    
    // Aplicar filtro por estado
    if ($filtro === 'pendientes') {
        $sql .= " AND f.saldopendiente > 0 ";
    } elseif ($filtro === 'cancelados') {
        $sql .= " AND f.saldopendiente = 0 ";
    }
    
    // Aplicar búsqueda
    if (!empty($busqueda)) {
        $sql .= " AND (f.documentocliente LIKE ? OR f.nombrecliente LIKE ? OR f.numfactura LIKE ?) ";
        $searchTerm = "%$busqueda%";
        $params = array_fill(0, 3, $searchTerm);
    }
    
    $sql .= " GROUP BY f.idfactura 
              ORDER BY f.fechafacturacion DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $facturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    $error = "Error al cargar facturas: " . $e->getMessage();
    $facturas = [];
}

// Procesar nuevo abono
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['guardar_abono'])) {
    try {
        $conn->beginTransaction();
        
        $idfactura = $_POST['idfactura'];
        $cantidadabono = $_POST['cantidadabono'];
        $efectivo = $_POST['efectivo'] ?? 0;
        $cambio = $_POST['cambio'] ?? 0;
        
        // Obtener datos de la factura
        $stmt = $conn->prepare("SELECT * FROM factura WHERE idfactura = ?");
        $stmt->execute([$idfactura]);
        $factura = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$factura) {
            throw new Exception("Factura no encontrada");
        }
        
        // Obtener total abonado anterior
        $stmt = $conn->prepare("SELECT SUM(cantidadabono) as total_abonado FROM abono WHERE idfactura = ?");
        $stmt->execute([$idfactura]);
        $abonos_anteriores = $stmt->fetch(PDO::FETCH_ASSOC);
        $total_abonado = $abonos_anteriores['total_abonado'] ?? 0;
        
        // Calcular saldos
        $saldoinicial = $factura['totalfactura'] - $total_abonado;
        $saldofinal = $saldoinicial - $cantidadabono;
        
        if ($saldofinal < 0) {
            throw new Exception("El abono no puede ser mayor al saldo pendiente");
        }
        
        // Insertar abono
        $stmt = $conn->prepare("INSERT INTO abono (idfactura, numfactura, documentocliente, saldoinicial, cantidadabono, saldofinal) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $idfactura,
            $factura['numfactura'],
            $factura['documentocliente'],
            $saldoinicial,
            $cantidadabono,
            $saldofinal
        ]);
        $idabono = $conn->lastInsertId();
        
        // Actualizar saldo pendiente en factura
        $nuevo_saldo = max(0, $factura['saldopendiente'] - $cantidadabono);
        $estado = $nuevo_saldo == 0 ? 'CANCELADO' : 'PENDIENTE';
        
        $stmt = $conn->prepare("UPDATE factura SET saldopendiente = ? WHERE idfactura = ?");
        $stmt->execute([$nuevo_saldo, $idfactura]);
        
        $conn->commit();
        
        // Datos para el modal de éxito
        $abono_data = [
            'id' => $idabono,
            'factura_numero' => $factura['numfactura'],
            'fecha' => date('Y-m-d H:i:s'),
            'cliente' => $factura['nombrecliente'],
            'documento' => $factura['documentocliente'],
            'saldo_inicial' => $saldoinicial,
            'abono' => $cantidadabono,
            'cambio' => $cambio,
            'saldo_final' => $saldofinal,
            'estado' => $estado
        ];
        
        $abono_exitoso = true;
        
    } catch (Exception $e) {
        $conn->rollBack();
        $error_abono = "Error al registrar abono: " . $e->getMessage();
    }
}

// Obtener historial de abonos por factura
if (isset($_GET['historial'])) {
    try {
        $idfactura = $_GET['historial'];
        
        $stmt = $conn->prepare("SELECT a.*, f.nombrecliente, f.documentocliente 
                                FROM abono a 
                                JOIN factura f ON a.idfactura = f.idfactura 
                                WHERE a.idfactura = ? 
                                ORDER BY a.fecharegistro DESC");
        $stmt->execute([$idfactura]);
        $historial_abonos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        $error_historial = "Error al cargar historial: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Abonos - LiloBoutique</title>
    
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&family=Playfair+Display:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    
    <!-- Estilos personalizados -->
    <link rel="stylesheet" href="estilo.css">
    
    <style>
        /* Estilos específicos para abonos */
        .abonos-container {
            background: linear-gradient(135deg, rgba(255, 107, 139, 0.03) 0%, rgba(78, 205, 196, 0.03) 100%);
            min-height: calc(100vh - 180px);
            padding: 30px 20px;
        }
        
        /* Encabezado */
        .abonos-header {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            border-left: 5px solid var(--accent-color);
        }
        
        .abonos-title {
            font-family: var(--font-heading);
            font-size: 1.8rem;
            color: var(--dark-color);
            margin-bottom: 10px;
        }
        
        /* Buscador y filtros */
        .search-container {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .search-box {
            position: relative;
        }
        
        .search-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--primary-color);
        }
        
        .search-input {
            width: 100%;
            padding: 12px 15px 12px 45px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        
        .search-input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(255, 107, 139, 0.1);
            outline: none;
        }
        
        .filter-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 15px;
        }
        
        .filter-btn {
            padding: 8px 20px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            background: white;
            color: #666;
            font-weight: 500;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .filter-btn:hover {
            border-color: var(--primary-color);
            color: var(--primary-color);
        }
        
        .filter-btn.active {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            border-color: transparent;
            color: white;
        }
        
        /* Tabla de facturas */
        .table-container {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            overflow-x: auto;
        }
        
        .facturas-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .facturas-table th {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            white-space: nowrap;
        }
        
        .facturas-table td {
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
            vertical-align: middle;
        }
        
        .facturas-table tr:hover {
            background: #f8f9fa;
        }
        
        .facturas-table tr.cancelada {
            background: rgba(6, 214, 160, 0.1);
        }
        
        .factura-number {
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .cliente-info {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        
        .cliente-name {
            font-weight: 500;
        }
        
        .cliente-doc {
            font-size: 0.9rem;
            color: #666;
        }
        
        .saldo-info {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .saldo-total {
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .saldo-abonado {
            color: var(--success-color);
            font-size: 0.9rem;
        }
        
        .saldo-pendiente {
            color: var(--primary-color);
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        .estado-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .estado-pendiente {
            background: rgba(255, 107, 139, 0.1);
            color: var(--primary-color);
        }
        
        .estado-cancelado {
            background: rgba(6, 214, 160, 0.1);
            color: var(--success-color);
        }
        
        /* Botones de acción */
        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .btn-action {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }
        
        .btn-abonar {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
        }
        
        .btn-abonar:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 107, 139, 0.3);
            color: white;
        }
        
        .btn-historial {
            background: var(--accent-color);
            color: var(--dark-color);
        }
        
        .btn-historial:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 209, 102, 0.3);
            color: var(--dark-color);
        }
        
        .btn-pdf {
            background: var(--dark-color);
            color: white;
        }
        
        .btn-pdf:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(42, 45, 67, 0.3);
            color: white;
        }
        
        /* Modal de abono */
        .modal-abono .modal-content {
            border-radius: 20px;
            border: none;
            overflow: hidden;
        }
        
        .modal-abono .modal-header {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            border: none;
            padding: 20px 30px;
        }
        
        .modal-abono .modal-body {
            padding: 30px;
        }
        
        .abono-info {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .info-row:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .info-label {
            color: #666;
            font-weight: 500;
        }
        
        .info-value {
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .abono-form {
            margin-top: 20px;
        }
        
        .form-group-abono {
            margin-bottom: 20px;
        }
        
        .abono-input {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1.2rem;
            font-weight: 600;
            text-align: center;
            transition: all 0.3s ease;
            font-family: 'Montserrat', monospace;
        }
        
        .abono-input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(255, 107, 139, 0.1);
            outline: none;
        }
        
        .saldo-calculator {
            background: linear-gradient(45deg, #f8f9fa, #e9ecef);
            border-radius: 15px;
            padding: 20px;
            margin-top: 20px;
        }
        
        .saldo-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px dashed #ccc;
        }
        
        .saldo-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .saldo-total-item {
            font-weight: 700;
            font-size: 1.2rem;
            color: var(--dark-color);
        }
        
        /* Modal de historial */
        .modal-historial .modal-content {
            border-radius: 20px;
            border: none;
            overflow: hidden;
            max-height: 80vh;
        }
        
        .modal-historial .modal-header {
            background: linear-gradient(45deg, var(--accent-color), #ffde8a);
            color: var(--dark-color);
            border: none;
            padding: 20px 30px;
        }
        
        .modal-historial .modal-body {
            padding: 30px;
            overflow-y: auto;
        }
        
        .historial-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .historial-table th {
            background: var(--light-color);
            color: var(--dark-color);
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
        }
        
        .historial-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .historial-table tr:hover {
            background: #f8f9fa;
        }
        
        /* Modal de éxito */
        .modal-exito-abono .modal-content {
            border-radius: 20px;
            border: none;
            overflow: hidden;
            animation: modalAppear 0.5s ease-out;
        }
        
        .modal-exito-abono .success-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(45deg, var(--success-color), #45f7c7);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: white;
            font-size: 2.5rem;
            animation: successIconPulse 2s infinite;
        }
        
        .modal-exito-abono .abono-info-exito {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .modal-exito-abono .abono-numero-exito {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark-color);
            margin-bottom: 10px;
            text-align: center;
        }
        
        .modal-exito-abono .abono-cliente-exito {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            color: #666;
        }
        
        .modal-exito-abono .abono-cliente-exito strong {
            color: var(--dark-color);
        }
        
        .modal-exito-abono .action-buttons-exito {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 20px;
        }
        
        /* Efecto de confeti */
        .confetti {
            position: fixed;
            width: 10px;
            height: 10px;
            background: var(--primary-color);
            opacity: 0;
            z-index: 9999;
            pointer-events: none;
            border-radius: 50%;
        }
        
        @keyframes confettiFall {
            0% {
                transform: translateY(-100px) rotate(0deg);
                opacity: 1;
            }
            100% {
                transform: translateY(100vh) rotate(360deg);
                opacity: 0;
            }
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .filter-buttons {
                flex-direction: column;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .facturas-table th,
            .facturas-table td {
                padding: 10px 5px;
                font-size: 0.9rem;
            }
            
            .modal-exito-abono .action-buttons-exito {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-lilo">
        <div class="container">
            <!-- Logo y nombre -->
            <a class="navbar-brand-custom" href="dashboard.php">
                <img src="img/logo.png" alt="LiloBoutique" class="navbar-logo">
                LiloBoutique
            </a>
            
            <!-- Botón hamburguesa para móviles -->
            <button class="navbar-toggler-custom d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMenu" aria-controls="navbarMenu" aria-expanded="false" aria-label="Toggle navigation">
                <div class="hamburger-icon"></div>
            </button>
            
            <!-- Info usuario -->
            <div class="user-welcome ms-auto d-none d-lg-flex">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($_SESSION['user_name'], 0, 1)); ?>
                </div>
                <div>
                    Bienvenido, <strong><?php echo htmlspecialchars($_SESSION['user_name']); ?></strong>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Menu de navegación responsive -->
    <div class="container">
        <!-- Menu Desktop -->
        <div class="nav-menu nav-menu-desktop justify-content-center">
            <a href="dashboard.php" class="menu-btn">
                <i class="fas fa-home menu-icon"></i>
                <span class="menu-text">Inicio</span>
            </a>
            
            <a href="venta.php" class="menu-btn">
                <i class="fas fa-shopping-cart menu-icon"></i>
                <span class="menu-text">Venta</span>
            </a>
            
            <a href="clientes.php" class="menu-btn">
                <i class="fas fa-users menu-icon"></i>
                <span class="menu-text">Clientes</span>
            </a>
            
            <a href="abonos.php" class="menu-btn active">
                <i class="fas fa-hand-holding-usd menu-icon"></i>
                <span class="menu-text">Abonos</span>
            </a>
            
            <a href="configuracion.php" class="menu-btn">
                <i class="fas fa-cog menu-icon"></i>
                <span class="menu-text">Configuración</span>
            </a>
            
            <a href="logout.php" class="btn-logout-special">
                <i class="fas fa-sign-out-alt menu-icon"></i>
                <span class="menu-text">Salir</span>
            </a>
        </div>
        
        <!-- Menu Mobile (colapsable) -->
        <div class="collapse navbar-collapse d-lg-none" id="navbarMenu">
            <div class="nav-menu-mobile">
                <a href="dashboard.php" class="menu-btn-mobile">
                    <i class="fas fa-home menu-icon"></i>
                    <span>Inicio</span>
                </a>
                
                <a href="venta.php" class="menu-btn-mobile">
                    <i class="fas fa-shopping-cart menu-icon"></i>
                    <span>Venta</span>
                </a>
                
                <a href="clientes.php" class="menu-btn-mobile">
                    <i class="fas fa-users menu-icon"></i>
                    <span>Clientes</span>
                </a>
                
                <a href="abonos.php" class="menu-btn-mobile active">
                    <i class="fas fa-hand-holding-usd menu-icon"></i>
                    <span>Abonos</span>
                </a>
                
                <a href="configuracion.php" class="menu-btn-mobile">
                    <i class="fas fa-cog menu-icon"></i>
                    <span>Configuración</span>
                </a>
                
                <a href="logout.php" class="menu-btn-mobile" style="background: rgba(255, 107, 139, 0.2);">
                    <i class="fas fa-sign-out-alt menu-icon"></i>
                    <span>Cerrar Sesión</span>
                </a>
                
                <!-- Info usuario en móvil -->
                <div class="user-welcome-mobile mt-3 p-3 rounded" style="background: rgba(255,255,255,0.1);">
                    <div class="d-flex align-items-center">
                        <div class="user-avatar me-3">
                            <?php echo strtoupper(substr($_SESSION['user_name'], 0, 1)); ?>
                        </div>
                        <div>
                            <div style="font-size: 0.9rem; color: #aaa;">Bienvenido</div>
                            <div style="font-weight: 600;"><?php echo htmlspecialchars($_SESSION['user_name']); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Contenido principal -->
    <main class="abonos-container">
        <div class="container">
            <?php if (isset($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_abono)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo $error_abono; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Encabezado -->
            <div class="abonos-header">
                <h2 class="abonos-title">Gestión de Abonos</h2>
                <p class="text-muted mb-0">Administra los abonos de las facturas a crédito</p>
            </div>
            
            <!-- Buscador y filtros -->
            <div class="search-container">
                <form method="GET" action="" class="search-box">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" 
                           class="search-input" 
                           name="busqueda" 
                           value="<?php echo htmlspecialchars($busqueda); ?>"
                           placeholder="Buscar por documento, nombre o número de factura...">
                </form>
                
                <div class="filter-buttons">
                    <a href="?busqueda=<?php echo urlencode($busqueda); ?>&filtro=todos" 
                       class="filter-btn <?php echo $filtro == 'todos' ? 'active' : ''; ?>">
                        <i class="fas fa-list me-1"></i> Todos
                    </a>
                    <a href="?busqueda=<?php echo urlencode($busqueda); ?>&filtro=pendientes" 
                       class="filter-btn <?php echo $filtro == 'pendientes' ? 'active' : ''; ?>">
                        <i class="fas fa-clock me-1"></i> Pendientes
                    </a>
                    <a href="?busqueda=<?php echo urlencode($busqueda); ?>&filtro=cancelados" 
                       class="filter-btn <?php echo $filtro == 'cancelados' ? 'active' : ''; ?>">
                        <i class="fas fa-check-circle me-1"></i> Cancelados
                    </a>
                </div>
            </div>
            
            <!-- Tabla de facturas -->
            <div class="table-container">
                <h3 class="section-title mb-4">Facturas a Crédito</h3>
                
                <?php if (empty($facturas)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-file-invoice-dollar fa-3x text-muted mb-3"></i>
                        <h4 class="text-muted">No se encontraron facturas</h4>
                        <p class="text-muted"><?php echo empty($busqueda) ? 'No hay facturas a crédito registradas' : 'No se encontraron resultados para "' . htmlspecialchars($busqueda) . '"'; ?></p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="facturas-table">
                            <thead>
                                <tr>
                                    <th>Factura</th>
                                    <th>Cliente</th>
                                    <th>Fecha</th>
                                    <th>Total Factura</th>
                                    <th>Abonado</th>
                                    <th>Saldo Pendiente</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($facturas as $factura): 
                                    $saldo_actual = $factura['saldo_actual'];
                                    $estado = $saldo_actual == 0 ? 'CANCELADO' : 'PENDIENTE';
                                    $clase_fila = $estado == 'CANCELADO' ? 'cancelada' : '';
                                ?>
                                <tr class="<?php echo $clase_fila; ?>">
                                    <td>
                                        <div class="factura-number"><?php echo $factura['numfactura']; ?></div>
                                    </td>
                                    <td>
                                        <div class="cliente-info">
                                            <div class="cliente-name"><?php echo htmlspecialchars($factura['nombrecliente']); ?></div>
                                            <div class="cliente-doc"><?php echo $factura['documentocliente']; ?></div>
                                        </div>
                                    </td>
                                    <td><?php echo date('d/m/Y', strtotime($factura['fechafacturacion'])); ?></td>
                                    <td>
                                        <div class="saldo-info">
                                            <div class="saldo-total">$<?php echo number_format($factura['totalfactura'], 0, ',', '.'); ?></div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="saldo-abonado">$<?php echo number_format($factura['total_abonado'], 0, ',', '.'); ?></div>
                                    </td>
                                    <td>
                                        <div class="saldo-pendiente">$<?php echo number_format($saldo_actual, 0, ',', '.'); ?></div>
                                    </td>
                                    <td>
                                        <span class="estado-badge estado-<?php echo strtolower($estado); ?>">
                                            <?php echo $estado; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <?php if ($estado == 'PENDIENTE'): ?>
                                            <button type="button" 
                                                    class="btn-action btn-abonar" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#modalAbono"
                                                    data-factura-id="<?php echo $factura['idfactura']; ?>"
                                                    data-factura-num="<?php echo $factura['numfactura']; ?>"
                                                    data-cliente-nombre="<?php echo htmlspecialchars($factura['nombrecliente']); ?>"
                                                    data-cliente-doc="<?php echo $factura['documentocliente']; ?>"
                                                    data-saldo-total="<?php echo $factura['totalfactura']; ?>"
                                                    data-saldo-abonado="<?php echo $factura['total_abonado']; ?>"
                                                    data-saldo-pendiente="<?php echo $saldo_actual; ?>">
                                                <i class="fas fa-hand-holding-usd"></i> Abonar
                                            </button>
                                            <?php endif; ?>
                                            
                                            <button type="button" 
                                                    class="btn-action btn-historial" 
                                                    onclick="window.location.href='?historial=<?php echo $factura['idfactura']; ?>'"
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#modalHistorial">
                                                <i class="fas fa-history"></i> Historial
                                            </button>
                                            
                                            <button type="button" 
                                                    class="btn-action btn-pdf" 
                                                    onclick="generarPDF(<?php echo $factura['idfactura']; ?>)">
                                                <i class="fas fa-file-pdf"></i> PDF
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    
    <!-- Footer delgado -->
    <footer class="dashboard-footer">
        <div class="container">
            <div class="footer-slim">
                <div class="footer-brand">LiloBoutique © <?php echo date('Y'); ?></div>
                <div class="footer-developer">
                    Desarrollado por <a href="https://wa.me/573246222557" target="_blank">Dairo Lozano</a>
                    <i class="fab fa-whatsapp whatsapp-icon"></i>
                </div>
            </div>
        </div>
    </footer>
    
    <!-- Modal para nuevo abono -->
    <div class="modal fade modal-abono" id="modalAbono" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-hand-holding-usd me-2"></i>Registrar Abono</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="formAbono" method="POST" action="">
                    <div class="modal-body">
                        <div class="abono-info">
                            <div class="info-row">
                                <span class="info-label">Factura:</span>
                                <span class="info-value" id="modalFacturaNumero"></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Cliente:</span>
                                <span class="info-value" id="modalClienteNombre"></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Documento:</span>
                                <span class="info-value" id="modalClienteDocumento"></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Total Factura:</span>
                                <span class="info-value" id="modalTotalFactura"></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Ya Abonado:</span>
                                <span class="info-value" id="modalYaAbonado"></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Saldo Pendiente:</span>
                                <span class="info-value" id="modalSaldoPendiente"></span>
                            </div>
                        </div>
                        
                        <div class="abono-form">
                            <div class="form-group-abono">
                                <label class="form-label-custom">Abono a Realizar *</label>
                                <input type="number" 
                                       class="abono-input" 
                                       id="cantidadabono" 
                                       name="cantidadabono" 
                                       required 
                                       min="1"
                                       placeholder="0">
                            </div>
                            
                            <div class="saldo-calculator">
                                <div class="saldo-item">
                                    <span>Saldo Inicial:</span>
                                    <span id="saldoInicial">$0</span>
                                </div>
                                <div class="saldo-item">
                                    <span>Abono:</span>
                                    <span id="abonoCalculo">$0</span>
                                </div>
                                <div class="saldo-item saldo-total-item">
                                    <span>Nuevo Saldo:</span>
                                    <span id="nuevoSaldo">$0</span>
                                </div>
                            </div>
                            
                            <div class="form-group-abono" id="efectivoAbonoContainer" style="display: none;">
                                <label class="form-label-custom">Efectivo Recibido</label>
                                <input type="number" 
                                       class="abono-input" 
                                       id="efectivoAbono" 
                                       name="efectivo"
                                       min="0"
                                       step="100"
                                       placeholder="0">
                            </div>
                            
                            <div class="saldo-calculator" id="cambioAbonoContainer" style="display: none;">
                                <div class="saldo-item">
                                    <span>Cambio:</span>
                                    <span id="cambioAbono">$0</span>
                                    <input type="hidden" name="cambio" id="inputCambioAbono" value="0">
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary" name="guardar_abono" value="1">Registrar Abono</button>
                    </div>
                    <input type="hidden" name="idfactura" id="inputIdFactura" value="">
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal de historial -->
    <?php if (isset($historial_abonos)): ?>
    <div class="modal fade modal-historial" id="modalHistorial" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-history me-2"></i>Historial de Abonos</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if (empty($historial_abonos)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-history fa-3x text-muted mb-3"></i>
                            <h4 class="text-muted">No hay abonos registrados</h4>
                            <p class="text-muted">Esta factura aún no tiene abonos registrados</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="historial-table">
                                <thead>
                                    <tr>
                                        <th># Abono</th>
                                        <th>Fecha</th>
                                        <th>Saldo Inicial</th>
                                        <th>Abono</th>
                                        <th>Saldo Final</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($historial_abonos as $abono): ?>
                                    <tr>
                                        <td>AB-<?php echo str_pad($abono['idabono'], 4, '0', STR_PAD_LEFT); ?></td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($abono['fecharegistro'])); ?></td>
                                        <td>$<?php echo number_format($abono['saldoinicial'], 0, ',', '.'); ?></td>
                                        <td>$<?php echo number_format($abono['cantidadabono'], 0, ',', '.'); ?></td>
                                        <td>$<?php echo number_format($abono['saldofinal'], 0, ',', '.'); ?></td>
                                        <td>
                                            <button type="button" 
                                                    class="btn-action btn-pdf btn-sm" 
                                                    onclick="generarTicketAbono(<?php echo $abono['idabono']; ?>)">
                                                <i class="fas fa-print"></i> Ticket
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
<!-- Modal de éxito -->
<?php if (isset($abono_exitoso) && $abono_exitoso): ?>
<div class="modal fade modal-exito-abono show" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" style="display: block; background: rgba(0,0,0,0.5);">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(45deg, var(--success-color), #45f7c7);">
                <h5 class="modal-title text-white"><i class="fas fa-check-circle me-2"></i>Abono Registrado</h5>
                <!-- Botón para cerrar y recargar sin POST -->
                <button type="button" class="btn-close btn-close-white" onclick="redirigirSinPOST()"></button>
            </div>
            <div class="modal-body text-center">
                <div class="success-icon">
                    <i class="fas fa-check"></i>
                </div>
                
                <h4 class="mb-3">¡Abono Registrado Correctamente!</h4>
                
                <div class="abono-info-exito">
                    <div class="abono-numero-exito">
                        <strong><?php echo $abono_data['factura_numero']; ?></strong>
                    </div>
                    <div class="abono-cliente-exito">
                        <span>Cliente:</span>
                        <strong><?php echo htmlspecialchars($abono_data['cliente']); ?></strong>
                    </div>
                    <div class="abono-cliente-exito">
                        <span>Saldo Inicial:</span>
                        <strong>$<?php echo number_format($abono_data['saldo_inicial'], 0, ',', '.'); ?></strong>
                    </div>
                    <div class="abono-cliente-exito">
                        <span>Abono:</span>
                        <strong>$<?php echo number_format($abono_data['abono'], 0, ',', '.'); ?></strong>
                    </div>
                    <div class="abono-cliente-exito">
                        <span>Nuevo Saldo:</span>
                        <strong>$<?php echo number_format($abono_data['saldo_final'], 0, ',', '.'); ?></strong>
                    </div>
                    <div class="abono-cliente-exito">
                        <span>Estado:</span>
                        <strong><?php echo $abono_data['estado']; ?></strong>
                    </div>
                </div>
                
                <div class="action-buttons-exito">
                    <!-- Botón para imprimir ticket y cerrar -->
                    <button type="button" class="btn btn-outline-primary me-2" id="btnImprimirAbono">
                        <i class="fas fa-print me-1"></i> Imprimir Ticket
                    </button>
                    <!-- Botón para solo cerrar y actualizar -->
                    <button type="button" class="btn btn-secondary" onclick="redirigirSinPOST()">
                        <i class="fas fa-times me-1"></i> Cerrar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Función para redirigir sin datos POST (previene reenvío)
function redirigirSinPOST() {
    window.location.href = 'abonos.php';
}

// Modificar la función de imprimir ticket para que cierre después
async function generarTicketAbonoHTML(abonoData) {
    // ... código existente para generar el ticket ...
    
    try {
        const canvas = await html2canvas(ticketElement, {
            scale: 2,
            backgroundColor: '#ffffff',
            logging: false
        });
        
        const link = document.createElement('a');
        link.download = `abono-${abonoData.factura_numero}-${Date.now()}.png`;
        link.href = canvas.toDataURL('image/png');
        link.click();
        
        // Cerrar el modal y redirigir después de un breve delay
        setTimeout(() => {
            redirigirSinPOST();
        }, 500); // 0.5 segundos de delay para que se complete la descarga
        
    } catch (error) {
        console.error('Error generando ticket:', error);
        alert('Error generando el ticket');
    } finally {
        document.body.removeChild(ticketElement);
    }
}

// Configurar botón de imprimir
document.getElementById('btnImprimirAbono').addEventListener('click', function() {
    generarTicketAbonoHTML(<?php echo json_encode($abono_data); ?>);
});

// Crear efecto confeti
crearConfeti();
</script>
<?php endif; ?>
 
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- DataTables -->
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    
    <!-- html2canvas para generar PNG -->
    <script src="https://html2canvas.hertzen.com/dist/html2canvas.min.js"></script>
    
    <!-- jsPDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    
    <script>
        // Formatear números como pesos colombianos
        const formatCOP = (value) => {
            return '$' + parseInt(value || 0).toLocaleString('es-CO');
        };
        
        // Variables para el modal de abono
        let saldoPendienteActual = 0;
        let saldoInicialActual = 0;
        
        // Configurar modal de abono
        document.addEventListener('DOMContentLoaded', function() {
            const modalAbono = document.getElementById('modalAbono');
            if (modalAbono) {
                modalAbono.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    
                    // Obtener datos del botón
                    const facturaId = button.getAttribute('data-factura-id');
                    const facturaNum = button.getAttribute('data-factura-num');
                    const clienteNombre = button.getAttribute('data-cliente-nombre');
                    const clienteDoc = button.getAttribute('data-cliente-doc');
                    const saldoTotal = parseFloat(button.getAttribute('data-saldo-total'));
                    const saldoAbonado = parseFloat(button.getAttribute('data-saldo-abonado'));
                    const saldoPendiente = parseFloat(button.getAttribute('data-saldo-pendiente'));
                    
                    // Actualizar valores en el modal
                    document.getElementById('modalFacturaNumero').textContent = facturaNum;
                    document.getElementById('modalClienteNombre').textContent = clienteNombre;
                    document.getElementById('modalClienteDocumento').textContent = clienteDoc;
                    document.getElementById('modalTotalFactura').textContent = formatCOP(saldoTotal);
                    document.getElementById('modalYaAbonado').textContent = formatCOP(saldoAbonado);
                    document.getElementById('modalSaldoPendiente').textContent = formatCOP(saldoPendiente);
                    
                    // Guardar valores para cálculos
                    saldoPendienteActual = saldoPendiente;
                    saldoInicialActual = saldoPendiente;
                    
                    // Actualizar saldo inicial
                    document.getElementById('saldoInicial').textContent = formatCOP(saldoPendiente);
                    document.getElementById('nuevoSaldo').textContent = formatCOP(saldoPendiente);
                    
                    // Setear valor del abono
                    document.getElementById('cantidadabono').value = '';
                    document.getElementById('abonoCalculo').textContent = formatCOP(0);
                    
                    // Limpiar efectivo y cambio
                    document.getElementById('efectivoAbono').value = '';
                    document.getElementById('cambioAbono').textContent = formatCOP(0);
                    document.getElementById('inputCambioAbono').value = 0;
                    
                    // Ocultar campos de efectivo inicialmente
                    document.getElementById('efectivoAbonoContainer').style.display = 'none';
                    document.getElementById('cambioAbonoContainer').style.display = 'none';
                    
                    // Setear ID de factura en el formulario
                    document.getElementById('inputIdFactura').value = facturaId;
                });
            }
            
            // Calcular nuevo saldo cuando se cambia el abono
            document.getElementById('cantidadabono').addEventListener('input', function() {
                const abono = parseFloat(this.value) || 0;
                const nuevoSaldo = saldoPendienteActual - abono;
                
                document.getElementById('abonoCalculo').textContent = formatCOP(abono);
                document.getElementById('nuevoSaldo').textContent = formatCOP(Math.max(0, nuevoSaldo));
                
                // Mostrar/ocultar campos de efectivo si el abono es menor al saldo
                if (abono > 0 && abono < saldoPendienteActual) {
                    document.getElementById('efectivoAbonoContainer').style.display = 'block';
                    document.getElementById('cambioAbonoContainer').style.display = 'block';
                    document.getElementById('efectivoAbono').required = true;
                } else {
                    document.getElementById('efectivoAbonoContainer').style.display = 'none';
                    document.getElementById('cambioAbonoContainer').style.display = 'none';
                    document.getElementById('efectivoAbono').required = false;
                    document.getElementById('efectivoAbono').value = '';
                    document.getElementById('cambioAbono').textContent = formatCOP(0);
                    document.getElementById('inputCambioAbono').value = 0;
                }
            });
            
            // Calcular cambio
            document.getElementById('efectivoAbono').addEventListener('input', function() {
                const efectivo = parseFloat(this.value) || 0;
                const abono = parseFloat(document.getElementById('cantidadabono').value) || 0;
                const cambio = efectivo - abono;
                
                if (cambio >= 0) {
                    document.getElementById('cambioAbono').textContent = formatCOP(cambio);
                    document.getElementById('inputCambioAbono').value = cambio;
                } else {
                    document.getElementById('cambioAbono').textContent = formatCOP(0);
                    document.getElementById('inputCambioAbono').value = 0;
                }
            });
            
            // Validar formulario de abono
            document.getElementById('formAbono').addEventListener('submit', function(e) {
                const abono = parseFloat(document.getElementById('cantidadabono').value) || 0;
                
                if (abono <= 0) {
                    e.preventDefault();
                    alert('El abono debe ser mayor a 0');
                    return;
                }
                
                if (abono > saldoPendienteActual) {
                    e.preventDefault();
                    alert('El abono no puede ser mayor al saldo pendiente');
                    return;
                }
                
                const efectivo = parseFloat(document.getElementById('efectivoAbono').value) || 0;
                if (document.getElementById('efectivoAbonoContainer').style.display === 'block' && efectivo < abono) {
                    e.preventDefault();
                    alert('El efectivo recibido debe ser mayor o igual al abono');
                    return;
                }
            });
            
            <?php if (isset($abono_exitoso) && $abono_exitoso): ?>
            // Configurar botón de imprimir ticket en modal de éxito
            document.getElementById('btnImprimirAbono').addEventListener('click', function() {
                generarTicketAbonoDesdeModal(<?php echo json_encode($abono_data); ?>);
            });
            
            // Crear efecto confeti
            crearConfeti();
            <?php endif; ?>
            
            // Mostrar modal de historial si está en la URL
            <?php if (isset($_GET['historial'])): ?>
            const modalHistorial = new bootstrap.Modal(document.getElementById('modalHistorial'));
            modalHistorial.show();
            <?php endif; ?>
        });
        
        // Función para crear efecto confeti
        function crearConfeti() {
            const colors = ['#ff6b8b', '#4ecdc4', '#ffd166', '#06d6a0'];
            
            for (let i = 0; i < 30; i++) {
                const confetti = document.createElement('div');
                confetti.className = 'confetti';
                confetti.style.left = Math.random() * 100 + 'vw';
                confetti.style.background = colors[Math.floor(Math.random() * colors.length)];
                confetti.style.width = (5 + Math.random() * 10) + 'px';
                confetti.style.height = (5 + Math.random() * 10) + 'px';
                confetti.style.borderRadius = '50%';
                confetti.style.animation = `confettiFall ${1 + Math.random() * 2}s ease-in forwards`;
                confetti.style.animationDelay = Math.random() * 0.5 + 's';
                
                document.body.appendChild(confetti);
                
                // Remover después de la animación
                setTimeout(() => {
                    confetti.remove();
                }, 3000);
            }
        }
        
        // Función para generar PDF del historial
        function generarPDF(idfactura) {
            // Crear ventana emergente para el PDF
            const ventana = window.open(`ajax/generar_pdf_abonos.php?idfactura=${idfactura}`, '_blank');
            if (!ventana) {
                alert('Por favor permite ventanas emergentes para generar el PDF');
            }
        }
        
        // Función para generar ticket de abono individual
        async function generarTicketAbono(idabono) {
            try {
                const response = await fetch(`ajax/get_abono_data.php?idabono=${idabono}`);
                const abonoData = await response.json();
                
                if (abonoData.error) {
                    alert(abonoData.error);
                    return;
                }
                
                generarTicketAbonoHTML(abonoData);
                
            } catch (error) {
                console.error('Error:', error);
                alert('Error al generar el ticket');
            }
        }
        
        // Función para generar ticket desde modal de éxito
        async function generarTicketAbonoDesdeModal(abonoData) {
            generarTicketAbonoHTML(abonoData);
        }
        
        // Función para generar HTML del ticket y convertirlo a PNG
        async function generarTicketAbonoHTML(abonoData) {
            const ticketElement = document.createElement('div');
            ticketElement.style.padding = '20px';
            ticketElement.style.fontFamily = "'Courier New', monospace";
            ticketElement.style.backgroundColor = 'white';
            ticketElement.style.maxWidth = '300px';
            ticketElement.style.margin = '0 auto';
            
            // Formatear fecha
            const fecha = new Date(abonoData.fecha);
            const fechaFormateada = fecha.toLocaleDateString('es-CO') + ' ' + fecha.toLocaleTimeString('es-CO');
            
            ticketElement.innerHTML = `
                <div style="text-align: center; margin-bottom: 20px;">
                    <h4 style="margin: 0; font-size: 18px;">LILOBOUTIQUE</h4>
                    <p style="margin: 5px 0; font-size: 14px;">Comprobante de Abono</p>
                    <p style="margin: 5px 0; font-size: 12px; color: #666;">---</p>
                </div>
                <div style="margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Factura:</span>
                        <span>${abonoData.factura_numero}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Cliente:</span>
                        <span>${abonoData.cliente}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Documento:</span>
                        <span>${abonoData.documento}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Fecha:</span>
                        <span>${fechaFormateada}</span>
                    </div>
                    <div style="border-top: 1px dashed #666; margin: 10px 0;"></div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Saldo Inicial:</span>
                        <span>$${parseInt(abonoData.saldo_inicial).toLocaleString('es-CO')}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Abono:</span>
                        <span>$${parseInt(abonoData.abono).toLocaleString('es-CO')}</span>
                    </div>
                    ${abonoData.cambio > 0 ? `
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Cambio:</span>
                        <span>$${parseInt(abonoData.cambio).toLocaleString('es-CO')}</span>
                    </div>
                    ` : ''}
                    <div style="border-top: 1px dashed #666; margin: 10px 0;"></div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 16px; font-weight: bold;">
                        <span>Nuevo Saldo:</span>
                        <span>$${parseInt(abonoData.saldo_final).toLocaleString('es-CO')}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Estado:</span>
                        <span>${abonoData.estado}</span>
                    </div>
                    <div style="border-top: 1px dashed #666; margin: 10px 0;"></div>
                    <div style="text-align: center; margin-top: 20px;">
                        <p style="margin: 5px 0; font-size: 14px;">¡Gracias por su pago!</p>
                        <p style="margin: 5px 0; font-size: 14px;">Vuelva pronto a LiloBoutique</p>
                        <p style="margin: 5px 0; font-size: 12px; color: #666;">${new Date().toLocaleDateString('es-CO')}</p>
                    </div>
                </div>
            `;
            
            document.body.appendChild(ticketElement);
            
            try {
                const canvas = await html2canvas(ticketElement, {
                    scale: 2,
                    backgroundColor: '#ffffff',
                    logging: false
                });
                
                const link = document.createElement('a');
                link.download = `abono-${abonoData.factura_numero}-${Date.now()}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
                
                // Mostrar mensaje de éxito
                alert('Ticket generado exitosamente');
                
            } catch (error) {
                console.error('Error generando ticket:', error);
                alert('Error generando el ticket');
            } finally {
                document.body.removeChild(ticketElement);
            }
        }
    </script>
</body>
</html>