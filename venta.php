<?php
session_start();
require_once 'config.php';

// Verificar si el usuario está logueado
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

// Obtener el próximo número de factura
try {
    $stmt = $conn->prepare("SELECT MAX(idfactura) as max_id FROM factura");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $next_factura_id = ($result['max_id'] ?? 0) + 1;
    $num_factura = "FAC-" . str_pad($next_factura_id, 6, '0', STR_PAD_LEFT);
    
} catch (PDOException $e) {
    $num_factura = "FAC-000001";
}

// Fecha actual
$fecha_actual = date('Y-m-d H:i:s');

// Variable para éxito
$venta_exitosa = false;
$factura_data = [];

// Procesar guardar factura
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['guardar_factura'])) {
    try {
        $conn->beginTransaction();
        
        // Datos del cliente
        $documentocliente = $_POST['documentocliente'];
        $nombrecliente = $_POST['nombrecliente'];
        $telefono = $_POST['telefono'] ?? '';
        $direccion = $_POST['direccion'] ?? '';
        $tipoventa = $_POST['tipoventa'];
        $totalfactura = $_POST['totalfactura'];
        $efectivo = $_POST['efectivo'] ?? 0;
        $cambio = $_POST['cambio'] ?? 0;
        
        // Verificar si el cliente existe
        $stmt = $conn->prepare("SELECT idcliente FROM clientes WHERE documentocliente = ?");
        $stmt->execute([$documentocliente]);
        
        if ($stmt->rowCount() == 0) {
            // Crear nuevo cliente
            $stmt = $conn->prepare("INSERT INTO clientes (documentocliente, nombrecliente, telefono, direccion) VALUES (?, ?, ?, ?)");
            $stmt->execute([$documentocliente, $nombrecliente, $telefono, $direccion]);
            $idcliente = $conn->lastInsertId();
        } else {
            $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
            $idcliente = $cliente['idcliente'];
        }
        
        // Calcular saldo pendiente
        $saldopendiente = ($tipoventa == 'CREDITO') ? $totalfactura : 0;
        
        // Insertar factura
        $stmt = $conn->prepare("INSERT INTO factura (numfactura, documentocliente, nombrecliente, telefono, direccion, tipoventa, totalfactura, saldopendiente) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$num_factura, $documentocliente, $nombrecliente, $telefono, $direccion, $tipoventa, $totalfactura, $saldopendiente]);
        $idfactura = $conn->lastInsertId();
        
        // Insertar detalles de la factura
        if (isset($_POST['detalles']) && is_array($_POST['detalles'])) {
            foreach ($_POST['detalles'] as $detalle) {
                $stmt = $conn->prepare("INSERT INTO detallefactura (idfactura, numfactura, documentocliente, cantidadproducto, detalleproducto, valorunitario, total) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $idfactura,
                    $num_factura,
                    $documentocliente,
                    $detalle['cantidad'],
                    $detalle['detalle'],
                    $detalle['valor'],
                    $detalle['total']
                ]);
            }
        }
        
        $conn->commit();
        
        // Obtener nuevo número de factura para la próxima venta
        $next_factura_id = $next_factura_id + 1;
        $new_num_factura = "FAC-" . str_pad($next_factura_id, 6, '0', STR_PAD_LEFT);
        
        // Datos para el modal de éxito
        $factura_data = [
            'id' => $idfactura,
            'numero' => $num_factura,
            'fecha' => $fecha_actual,
            'cliente' => $nombrecliente,
            'documento' => $documentocliente,
            'telefono' => $telefono,
            'tipo' => $tipoventa,
            'total' => $totalfactura,
            'efectivo' => $efectivo,
            'cambio' => $cambio,
            'detalles' => $_POST['detalles'] ?? [],
            'next_factura' => $new_num_factura
        ];
        
        $venta_exitosa = true;
        
        // Actualizar número de factura para mostrar
        $num_factura = $new_num_factura;
        
    } catch (PDOException $e) {
        $conn->rollBack();
        $error = "Error al guardar la factura: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva Venta - LiloBoutique</title>
    
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&family=Playfair+Display:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Estilos personalizados -->
    <link rel="stylesheet" href="estilo.css">
    
    <style>
        /* Estilos específicos para ventas */
        .venta-container {
            background: linear-gradient(135deg, rgba(255, 107, 139, 0.03) 0%, rgba(78, 205, 196, 0.03) 100%);
            min-height: calc(100vh - 180px);
            padding: 30px 20px;
        }
        
        /* Encabezado de factura */
        .factura-header {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            border-left: 5px solid var(--primary-color);
        }
        
        .factura-title {
            font-family: var(--font-heading);
            font-size: 1.8rem;
            color: var(--dark-color);
            margin-bottom: 10px;
        }
        
        .factura-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .factura-number {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1.2rem;
            transition: transform 0.3s ease;
        }
        
        .factura-date {
            color: #666;
            font-size: 1rem;
        }
        
        /* Formulario de cliente */
        .cliente-form {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .section-title {
            font-family: var(--font-heading);
            font-size: 1.5rem;
            color: var(--dark-color);
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--light-color);
        }
        
        .form-group-custom {
            margin-bottom: 20px;
        }
        
        .form-label-custom {
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 8px;
            display: block;
        }
        
        .form-input-custom {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        
        .form-input-custom:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(255, 107, 139, 0.1);
            background: white;
            outline: none;
        }
        
        .form-input-custom.numeric {
            text-align: right;
            font-family: 'Montserrat', monospace;
        }
        
        .form-select-custom {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f8f9fa;
            cursor: pointer;
        }
        
        .form-select-custom:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(255, 107, 139, 0.1);
            background: white;
            outline: none;
        }
        
        /* Buscador de clientes */
        .cliente-suggestions {
            position: absolute;
            background: white;
            border: 2px solid var(--primary-color);
            border-radius: 10px;
            width: 100%;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            display: none;
        }
        
        .cliente-suggestion {
            padding: 10px 15px;
            cursor: pointer;
            transition: background 0.2s ease;
        }
        
        .cliente-suggestion:hover {
            background: #f8f9fa;
        }
        
        .cliente-suggestion.active {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
        }
        
        /* Formulario de productos */
        .producto-form {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .producto-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .btn-add-product {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            border: none;
            color: white;
            padding: 12px 25px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .btn-add-product:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(255, 107, 139, 0.3);
        }
        
        /* Tabla de productos */
        .productos-table-container {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            overflow-x: auto;
        }
        
        .productos-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .productos-table th {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }
        
        .productos-table td {
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .productos-table tr:hover {
            background: #f8f9fa;
        }
        
        .btn-delete {
            background: #ff4757;
            color: white;
            border: none;
            border-radius: 5px;
            padding: 5px 10px;
            cursor: pointer;
            transition: background 0.3s ease;
        }
        
        .btn-delete:hover {
            background: #ff3742;
        }
        
        /* Resumen de factura */
        .resumen-factura {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .resumen-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .total-box {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 15px;
            padding: 20px;
            text-align: center;
        }
        
        .total-label {
            font-size: 1.2rem;
            color: #666;
            margin-bottom: 10px;
        }
        
        .total-value {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--dark-color);
            font-family: var(--font-heading);
        }
        
        .efectivo-input {
            text-align: center;
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .cambio-box {
            background: linear-gradient(45deg, var(--success-color), #45f7c7);
            color: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
        }
        
        .btn-generar-venta {
            background: linear-gradient(45deg, var(--success-color), #45f7c7);
            border: none;
            color: white;
            padding: 15px 30px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1.2rem;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .btn-generar-venta:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(6, 214, 160, 0.3);
        }
        
        /* Modal de confirmación */
        .modal-venta .modal-content {
            border-radius: 20px;
            border: none;
            overflow: hidden;
        }
        
        .modal-venta .modal-header {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            border: none;
            padding: 20px 30px;
        }
        
        .modal-venta .modal-body {
            padding: 30px;
        }
        
        .ticket-preview {
            background: white;
            border: 2px dashed #e0e0e0;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            font-family: 'Courier New', monospace;
        }
        
        .ticket-header {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .ticket-details {
            margin-bottom: 20px;
        }
        
        .ticket-line {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }
        
        .ticket-divider {
            border-top: 1px dashed #666;
            margin: 10px 0;
        }
        
        .ticket-total {
            font-weight: 700;
            font-size: 1.2rem;
        }
        
        /* Modal de éxito */
        .modal-exito .modal-content {
            border-radius: 20px;
            border: none;
            overflow: hidden;
            animation: modalAppear 0.5s ease-out;
        }
        
        @keyframes modalAppear {
            from {
                opacity: 0;
                transform: translateY(-30px) scale(0.95);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        
        .modal-exito .success-icon {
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
        
        @keyframes successIconPulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }
        
        .modal-exito .factura-info-exito {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .modal-exito .factura-numero-exito {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark-color);
            margin-bottom: 10px;
            text-align: center;
        }
        
        .modal-exito .factura-cliente-exito,
        .modal-exito .factura-total-exito,
        .modal-exito .factura-tipo-exito {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            color: #666;
        }
        
        .modal-exito .factura-cliente-exito strong,
        .modal-exito .factura-total-exito strong,
        .modal-exito .factura-tipo-exito strong {
            color: var(--dark-color);
        }
        
        .modal-exito .next-factura-exito {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            border-radius: 15px;
            padding: 15px;
            text-align: center;
            margin: 20px 0;
        }
        
        .modal-exito .next-label {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-bottom: 5px;
        }
        
        .modal-exito .next-number {
            font-size: 1.3rem;
            font-weight: 700;
        }
        
        .modal-exito .action-buttons-exito {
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
            .producto-grid {
                grid-template-columns: 1fr;
            }
            
            .resumen-grid {
                grid-template-columns: 1fr;
            }
            
            .factura-info {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .productos-table {
                font-size: 0.9rem;
            }
            
            .productos-table th,
            .productos-table td {
                padding: 10px 5px;
            }
            
            .modal-exito .action-buttons-exito {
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
                <img src="logo.png" alt="LiloBoutique" class="navbar-logo">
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
            
            <a href="venta.php" class="menu-btn active">
                <i class="fas fa-shopping-cart menu-icon"></i>
                <span class="menu-text">Venta</span>
            </a>
            
            <a href="clientes.php" class="menu-btn">
                <i class="fas fa-users menu-icon"></i>
                <span class="menu-text">Clientes</span>
            </a>
            
            <a href="abonos.php" class="menu-btn">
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
                
                <a href="venta.php" class="menu-btn-mobile active">
                    <i class="fas fa-shopping-cart menu-icon"></i>
                    <span>Venta</span>
                </a>
                
                <a href="clientes.php" class="menu-btn-mobile">
                    <i class="fas fa-users menu-icon"></i>
                    <span>Clientes</span>
                </a>
                
                <a href="abonos.php" class="menu-btn-mobile">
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
    <main class="venta-container">
        <div class="container">
            <?php if (isset($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <form id="formVenta" method="POST" action="">
                <!-- Encabezado de factura -->
                <div class="factura-header">
                    <h2 class="factura-title">Nueva Venta</h2>
                    <div class="factura-info">
                        <div>
                            <div class="factura-number"><?php echo $num_factura; ?></div>
                            <div class="factura-date">Fecha: <?php echo date('d/m/Y H:i:s'); ?></div>
                        </div>
                        <input type="hidden" name="numfactura" value="<?php echo $num_factura; ?>">
                    </div>
                </div>
                
                <!-- Datos del cliente -->
                <div class="cliente-form">
                    <h3 class="section-title">Datos del Cliente</h3>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group-custom">
                                <label class="form-label-custom">Documento *</label>
                                <input type="text" 
                                       class="form-input-custom numeric" 
                                       id="documentocliente" 
                                       name="documentocliente" 
                                       required 
                                       placeholder="Ej: 123456789"
                                       autocomplete="off">
                                <div class="cliente-suggestions" id="clienteSuggestions"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group-custom">
                                <label class="form-label-custom">Nombre Completo *</label>
                                <input type="text" 
                                       class="form-input-custom" 
                                       id="nombrecliente" 
                                       name="nombrecliente" 
                                       required 
                                       placeholder="Nombre del cliente">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group-custom">
                                <label class="form-label-custom">Teléfono</label>
                                <input type="text" 
                                       class="form-input-custom numeric" 
                                       id="telefono" 
                                       name="telefono" 
                                       placeholder="Ej: 3001234567">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group-custom">
                                <label class="form-label-custom">Dirección</label>
                                <input type="text" 
                                       class="form-input-custom" 
                                       id="direccion" 
                                       name="direccion" 
                                       placeholder="Dirección del cliente">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group-custom">
                                <label class="form-label-custom">Tipo de Venta *</label>
                                <select class="form-select-custom" id="tipoventa" name="tipoventa" required>
                                    <option value="">Seleccionar...</option>
                                    <option value="CONTADO">CONTADO</option>
                                    <option value="CREDITO">CRÉDITO</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Productos -->
                <div class="producto-form">
                    <h3 class="section-title">Agregar Productos</h3>
                    <div class="producto-grid">
                        <div class="form-group-custom">
                            <label class="form-label-custom">Cantidad</label>
                            <input type="number" 
                                   class="form-input-custom numeric" 
                                   id="cantidad" 
                                   min="1" 
                                   value="1"
                                   placeholder="Cantidad">
                        </div>
                        <div class="form-group-custom">
                            <label class="form-label-custom">Detalle del Producto</label>
                            <input type="text" 
                                   class="form-input-custom" 
                                   id="detalle" 
                                   placeholder="Nombre/Descripción del producto">
                        </div>
                        <div class="form-group-custom">
                            <label class="form-label-custom">Valor Unitario</label>
                            <input type="number" 
                                   class="form-input-custom numeric" 
                                   id="valorunitario" 
                                   min="0" 
                                   step="100"
                                   placeholder="Valor unitario">
                        </div>
                        <div class="form-group-custom">
                            <label class="form-label-custom">Total</label>
                            <input type="text" 
                                   class="form-input-custom numeric" 
                                   id="totalproducto" 
                                   readonly 
                                   placeholder="0">
                        </div>
                    </div>
                    <button type="button" class="btn-add-product" id="btnAgregarProducto">
                        <i class="fas fa-plus"></i> Agregar al Carrito
                    </button>
                </div>
                
                <!-- Tabla de productos -->
                <div class="productos-table-container">
                    <h3 class="section-title">Productos en el Carrito</h3>
                    <div class="table-responsive">
                        <table class="productos-table">
                            <thead>
                                <tr>
                                    <th>Cantidad</th>
                                    <th>Detalle</th>
                                    <th>Valor Unitario</th>
                                    <th>Total</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="tablaProductos">
                                <!-- Los productos se agregarán aquí dinámicamente -->
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center mt-3" id="mensajeCarritoVacio" style="display: none;">
                        <p class="text-muted">No hay productos en el carrito</p>
                    </div>
                </div>
                
                <!-- Resumen de factura -->
                <div class="resumen-factura">
                    <h3 class="section-title">Resumen de Factura</h3>
                    <div class="resumen-grid">
                        <div class="total-box">
                            <div class="total-label">Total Factura</div>
                            <div class="total-value" id="totalFactura">$0</div>
                            <input type="hidden" name="totalfactura" id="inputTotalFactura" value="0">
                        </div>
                        
                        <div id="efectivoContainer" style="display: none;">
                            <div class="total-box">
                                <div class="total-label">Efectivo Recibido</div>
                                <input type="number" 
                                       class="form-input-custom efectivo-input" 
                                       id="efectivo" 
                                       name="efectivo" 
                                       min="0" 
                                       step="100"
                                       placeholder="0">
                            </div>
                        </div>
                        
                        <div id="cambioContainer" style="display: none;">
                            <div class="cambio-box">
                                <div class="total-label">Cambio</div>
                                <div class="total-value" id="cambio">$0</div>
                                <input type="hidden" name="cambio" id="inputCambio" value="0">
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <button type="button" class="btn-generar-venta" id="btnGenerarVenta" disabled>
                            <i class="fas fa-receipt"></i> Generar Venta
                        </button>
                    </div>
                </div>
                
                <!-- Inputs ocultos para detalles -->
                <div id="detallesContainer"></div>
                <input type="hidden" name="guardar_factura" value="1">
            </form>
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
    
    <!-- Modal de confirmación -->
    <div class="modal fade modal-venta" id="modalConfirmacion" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Confirmar Venta</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="ticketPreview" class="ticket-preview">
                        <!-- Vista previa del ticket -->
                    </div>
                    <div class="text-center">
                        <button type="button" class="btn btn-primary btn-lg" id="btnImprimirTicket">
                            <i class="fas fa-print me-2"></i>Imprimir Ticket
                        </button>
                        <button type="button" class="btn btn-success btn-lg ms-2" id="btnFinalizarVenta">
                            <i class="fas fa-check me-2"></i>Finalizar Venta
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal de éxito -->
    <div class="modal fade modal-exito" id="modalExito" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(45deg, var(--success-color), #45f7c7);">
                    <h5 class="modal-title text-white"><i class="fas fa-check-circle me-2"></i>Venta Exitosa</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <div class="success-icon mb-4">
                        <i class="fas fa-check"></i>
                    </div>
                    
                    <h4 class="mb-3">¡Factura Registrada Correctamente!</h4>
                    
                    <div class="factura-info-exito mb-4">
                        <div class="factura-numero-exito">
                            <strong><?php echo $factura_data['numero'] ?? ''; ?></strong>
                        </div>
                        <div class="factura-cliente-exito">
                            Cliente: <strong><?php echo htmlspecialchars($factura_data['cliente'] ?? ''); ?></strong>
                        </div>
                        <div class="factura-total-exito">
                            Total: <strong>$<?php echo isset($factura_data['total']) ? number_format($factura_data['total'], 0, ',', '.') : '0'; ?></strong>
                        </div>
                        <div class="factura-tipo-exito">
                            Tipo: <strong><?php echo $factura_data['tipo'] ?? ''; ?></strong>
                        </div>
                    </div>
                    
                    <div class="next-factura-exito mb-4">
                        <div class="next-label">Próxima factura:</div>
                        <div class="next-number"><?php echo $factura_data['next_factura'] ?? ''; ?></div>
                    </div>
                    
                    <div class="action-buttons-exito">
                        <button type="button" class="btn btn-outline-primary me-2" id="btnImprimirExito">
                            <i class="fas fa-print me-1"></i> Imprimir Ticket
                        </button>
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">
                            <i class="fas fa-plus me-1"></i> Nueva Venta
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- html2canvas para generar PNG -->
    <script src="https://html2canvas.hertzen.com/dist/html2canvas.min.js"></script>
    
    <script>
        // Variables globales
        let productos = [];
        let totalFactura = 0;
        
        // Formatear números como pesos colombianos
        const formatCOP = (value) => {
            return '$' + parseInt(value || 0).toLocaleString('es-CO');
        };
        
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
        
        // Buscar cliente por documento
        async function buscarCliente(documento) {
            if (documento.length < 3) return;
            
            try {
                const response = await fetch(`ajax/buscar_cliente.php?documento=${documento}`);
                const clientes = await response.json();
                
                const suggestions = document.getElementById('clienteSuggestions');
                suggestions.innerHTML = '';
                
                if (clientes.length > 0) {
                    clientes.forEach(cliente => {
                        const div = document.createElement('div');
                        div.className = 'cliente-suggestion';
                        div.innerHTML = `
                            <div><strong>${cliente.documentocliente}</strong></div>
                            <div>${cliente.nombrecliente}</div>
                            <div class="small">${cliente.telefono || 'Sin teléfono'}</div>
                        `;
                        div.addEventListener('click', () => {
                            seleccionarCliente(cliente);
                            suggestions.style.display = 'none';
                        });
                        suggestions.appendChild(div);
                    });
                    suggestions.style.display = 'block';
                } else {
                    suggestions.style.display = 'none';
                }
            } catch (error) {
                console.error('Error buscando cliente:', error);
            }
        }
        
        // Seleccionar cliente desde sugerencias
        function seleccionarCliente(cliente) {
            document.getElementById('documentocliente').value = cliente.documentocliente;
            document.getElementById('nombrecliente').value = cliente.nombrecliente;
            document.getElementById('telefono').value = cliente.telefono || '';
            document.getElementById('direccion').value = cliente.direccion || '';
        }
        
        // Calcular total del producto
        function calcularTotalProducto() {
            const cantidad = parseInt(document.getElementById('cantidad').value) || 0;
            const valor = parseInt(document.getElementById('valorunitario').value) || 0;
            const total = cantidad * valor;
            document.getElementById('totalproducto').value = formatCOP(total);
            return total;
        }
        
        // Agregar producto al carrito
        function agregarProducto() {
            const cantidad = parseInt(document.getElementById('cantidad').value) || 0;
            const detalle = document.getElementById('detalle').value.trim();
            const valor = parseInt(document.getElementById('valorunitario').value) || 0;
            
            if (!detalle) {
                alert('Por favor ingresa el detalle del producto');
                return;
            }
            
            if (cantidad <= 0) {
                alert('La cantidad debe ser mayor a 0');
                return;
            }
            
            if (valor <= 0) {
                alert('El valor unitario debe ser mayor a 0');
                return;
            }
            
            const total = cantidad * valor;
            const producto = {
                id: Date.now(),
                cantidad: cantidad,
                detalle: detalle,
                valor: valor,
                total: total
            };
            
            productos.push(producto);
            actualizarTablaProductos();
            actualizarTotalFactura();
            
            // Limpiar formulario
            document.getElementById('cantidad').value = 1;
            document.getElementById('detalle').value = '';
            document.getElementById('valorunitario').value = '';
            document.getElementById('totalproducto').value = formatCOP(0);
            
            // Habilitar botón de generar venta si hay productos
            if (productos.length > 0) {
                document.getElementById('btnGenerarVenta').disabled = false;
            }
        }
        
        // Eliminar producto del carrito
        function eliminarProducto(id) {
            productos = productos.filter(p => p.id !== id);
            actualizarTablaProductos();
            actualizarTotalFactura();
            
            // Deshabilitar botón si no hay productos
            if (productos.length === 0) {
                document.getElementById('btnGenerarVenta').disabled = true;
            }
        }
        
        // Actualizar tabla de productos
        function actualizarTablaProductos() {
            const tbody = document.getElementById('tablaProductos');
            const mensajeVacio = document.getElementById('mensajeCarritoVacio');
            
            if (productos.length === 0) {
                tbody.innerHTML = '';
                mensajeVacio.style.display = 'block';
                return;
            }
            
            mensajeVacio.style.display = 'none';
            tbody.innerHTML = productos.map(producto => `
                <tr>
                    <td>${producto.cantidad}</td>
                    <td>${producto.detalle}</td>
                    <td>${formatCOP(producto.valor)}</td>
                    <td>${formatCOP(producto.total)}</td>
                    <td>
                        <button type="button" class="btn-delete" onclick="eliminarProducto(${producto.id})">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
            `).join('');
        }
        
        // Actualizar total de factura
        function actualizarTotalFactura() {
            totalFactura = productos.reduce((sum, producto) => sum + producto.total, 0);
            document.getElementById('totalFactura').textContent = formatCOP(totalFactura);
            document.getElementById('inputTotalFactura').value = totalFactura;
            
            // Actualizar cambio si hay efectivo
            const efectivo = parseInt(document.getElementById('efectivo').value) || 0;
            if (efectivo > 0) {
                calcularCambio();
            }
        }
        
        // Calcular cambio
        function calcularCambio() {
            const efectivo = parseInt(document.getElementById('efectivo').value) || 0;
            const cambio = efectivo - totalFactura;
            
            if (cambio >= 0) {
                document.getElementById('cambio').textContent = formatCOP(cambio);
                document.getElementById('inputCambio').value = cambio;
            } else {
                document.getElementById('cambio').textContent = formatCOP(0);
                document.getElementById('inputCambio').value = 0;
            }
        }
        
        // Mostrar/ocultar campos de efectivo según tipo de venta
        function toggleEfectivoFields() {
            const tipoVenta = document.getElementById('tipoventa').value;
            const efectivoContainer = document.getElementById('efectivoContainer');
            const cambioContainer = document.getElementById('cambioContainer');
            
            if (tipoVenta === 'CONTADO') {
                efectivoContainer.style.display = 'block';
                cambioContainer.style.display = 'block';
                document.getElementById('efectivo').required = true;
            } else {
                efectivoContainer.style.display = 'none';
                cambioContainer.style.display = 'none';
                document.getElementById('efectivo').required = false;
                document.getElementById('efectivo').value = '';
                document.getElementById('cambio').textContent = formatCOP(0);
                document.getElementById('inputCambio').value = 0;
            }
        }
        
        // Generar vista previa del ticket
        function generarTicketPreview() {
            const tipoVenta = document.getElementById('tipoventa').value;
            const efectivo = parseInt(document.getElementById('efectivo').value) || 0;
            const cambio = parseInt(document.getElementById('inputCambio').value) || 0;
            
            let ticketHTML = `
                <div class="ticket-header">
                    <h4>LiloBoutique</h4>
                    <p>Factura: ${document.querySelector('.factura-number').textContent}</p>
                    <p>Fecha: ${new Date().toLocaleDateString('es-CO')} ${new Date().toLocaleTimeString('es-CO')}</p>
                </div>
                <div class="ticket-details">
                    <div class="ticket-line">
                        <span>Cliente:</span>
                        <span>${document.getElementById('nombrecliente').value}</span>
                    </div>
                    <div class="ticket-line">
                        <span>Documento:</span>
                        <span>${document.getElementById('documentocliente').value}</span>
                    </div>
                    <div class="ticket-divider"></div>
            `;
            
            // Productos
            productos.forEach(producto => {
                ticketHTML += `
                    <div class="ticket-line">
                        <span>${producto.cantidad} x ${producto.detalle}</span>
                        <span>${formatCOP(producto.total)}</span>
                    </div>
                `;
            });
            
            ticketHTML += `
                <div class="ticket-divider"></div>
                <div class="ticket-line ticket-total">
                    <span>Total:</span>
                    <span>${formatCOP(totalFactura)}</span>
                </div>
            `;
            
            if (tipoVenta === 'CONTADO') {
                ticketHTML += `
                    <div class="ticket-line">
                        <span>Efectivo:</span>
                        <span>${formatCOP(efectivo)}</span>
                    </div>
                    <div class="ticket-line">
                        <span>Cambio:</span>
                        <span>${formatCOP(cambio)}</span>
                    </div>
                `;
            } else {
                ticketHTML += `
                    <div class="ticket-line">
                        <span>Tipo:</span>
                        <span>CRÉDITO</span>
                    </div>
                    <div class="ticket-line">
                        <span>Saldo Pendiente:</span>
                        <span>${formatCOP(totalFactura)}</span>
                    </div>
                `;
            }
            
            ticketHTML += `
                <div class="ticket-divider"></div>
                <div style="text-align: center; margin-top: 20px;">
                    <p>¡Gracias por su compra!</p>
                    <p>Vuelva pronto a LiloBoutique</p>
                </div>
            </div>`;
            
            document.getElementById('ticketPreview').innerHTML = ticketHTML;
        }
        
        // Generar PNG del ticket desde modal de confirmación
        async function generarTicketPNG() {
            const ticketElement = document.getElementById('ticketPreview');
            
            try {
                const canvas = await html2canvas(ticketElement, {
                    scale: 2,
                    backgroundColor: '#ffffff'
                });
                
                const link = document.createElement('a');
                link.download = `ticket-${document.querySelector('.factura-number').textContent}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
                
                return true;
            } catch (error) {
                console.error('Error generando ticket:', error);
                alert('Error generando el ticket');
                return false;
            }
        }
        
        // Generar ticket desde modal de éxito
        async function generarTicketDesdeModal() {
            const ticketData = <?php echo json_encode($factura_data); ?>;
            
            const ticketElement = document.createElement('div');
            ticketElement.style.padding = '20px';
            ticketElement.style.fontFamily = "'Courier New', monospace";
            ticketElement.style.backgroundColor = 'white';
            ticketElement.style.maxWidth = '300px';
            ticketElement.style.margin = '0 auto';
            
            // Formatear fecha
            const fecha = new Date(ticketData.fecha);
            const fechaFormateada = fecha.toLocaleDateString('es-CO') + ' ' + fecha.toLocaleTimeString('es-CO');
            
            ticketElement.innerHTML = `
                <div style="text-align: center; margin-bottom: 20px;">
                    <h4 style="margin: 0; font-size: 18px;">LILOBOUTIQUE</h4>
                    <p style="margin: 5px 0; font-size: 14px;">Factura: ${ticketData.numero}</p>
                    <p style="margin: 5px 0; font-size: 14px;">Fecha: ${fechaFormateada}</p>
                    <p style="margin: 5px 0; font-size: 12px; color: #666;">---</p>
                </div>
                <div style="margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Cliente:</span>
                        <span>${ticketData.cliente}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Documento:</span>
                        <span>${ticketData.documento}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Tipo:</span>
                        <span>${ticketData.tipo}</span>
                    </div>
                    <div style="border-top: 1px dashed #666; margin: 10px 0;"></div>
            `;
            
            // Agregar productos
            if (ticketData.detalles && Array.isArray(ticketData.detalles)) {
                ticketData.detalles.forEach(detalle => {
                    const totalProducto = detalle.cantidad * detalle.valor;
                    ticketElement.innerHTML += `
                        <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                            <span>${detalle.cantidad} x ${detalle.detalle}</span>
                            <span>$${parseInt(totalProducto).toLocaleString('es-CO')}</span>
                        </div>
                    `;
                });
            }
            
            ticketElement.innerHTML += `
                    <div style="border-top: 1px dashed #666; margin: 10px 0;"></div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 16px; font-weight: bold;">
                        <span>TOTAL:</span>
                        <span>$${parseInt(ticketData.total).toLocaleString('es-CO')}</span>
                    </div>
            `;
            
            if (ticketData.tipo === 'CONTADO') {
                ticketElement.innerHTML += `
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Efectivo:</span>
                        <span>$${parseInt(ticketData.efectivo).toLocaleString('es-CO')}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 14px;">
                        <span>Cambio:</span>
                        <span>$${parseInt(ticketData.cambio).toLocaleString('es-CO')}</span>
                    </div>
                `;
            }
            
            ticketElement.innerHTML += `
                    <div style="border-top: 1px dashed #666; margin: 10px 0;"></div>
                    <div style="text-align: center; margin-top: 20px;">
                        <p style="margin: 5px 0; font-size: 14px;">¡Gracias por su compra!</p>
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
                link.download = `ticket-${ticketData.numero}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
                
                // Mostrar mensaje de confirmación
                const btn = document.getElementById('btnImprimirExito');
                const originalText = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check me-1"></i> ¡Ticket Generado!';
                btn.classList.remove('btn-outline-primary');
                btn.classList.add('btn-success');
                
                setTimeout(() => {
                    btn.innerHTML = originalText;
                    btn.classList.remove('btn-success');
                    btn.classList.add('btn-outline-primary');
                }, 2000);
                
            } catch (error) {
                console.error('Error generando ticket:', error);
                alert('Error generando el ticket');
            } finally {
                document.body.removeChild(ticketElement);
            }
        }
        
        // Función para limpiar formulario después de venta exitosa
        function limpiarFormularioVenta() {
            // Limpiar datos del cliente
            document.getElementById('documentocliente').value = '';
            document.getElementById('nombrecliente').value = '';
            document.getElementById('telefono').value = '';
            document.getElementById('direccion').value = '';
            document.getElementById('tipoventa').selectedIndex = 0;
            document.getElementById('tipoventa').dispatchEvent(new Event('change'));
            
            // Limpiar productos
            productos = [];
            actualizarTablaProductos();
            actualizarTotalFactura();
            
            // Limpiar campos de producto
            document.getElementById('cantidad').value = 1;
            document.getElementById('detalle').value = '';
            document.getElementById('valorunitario').value = '';
            document.getElementById('totalproducto').value = formatCOP(0);
            
            // Limpiar efectivo
            document.getElementById('efectivo').value = '';
            document.getElementById('cambio').textContent = formatCOP(0);
            document.getElementById('inputCambio').value = 0;
            
            // Deshabilitar botón de generar venta
            document.getElementById('btnGenerarVenta').disabled = true;
            
            // Enfocar en documento del cliente
            setTimeout(() => {
                document.getElementById('documentocliente').focus();
            }, 500);
        }
        
        // Event Listeners
        document.addEventListener('DOMContentLoaded', function() {
            // Buscar cliente al escribir documento
            document.getElementById('documentocliente').addEventListener('input', function(e) {
                buscarCliente(e.target.value);
            });
            
            // Ocultar sugerencias al hacer clic fuera
            document.addEventListener('click', function(e) {
                if (!e.target.closest('#documentocliente') && !e.target.closest('#clienteSuggestions')) {
                    document.getElementById('clienteSuggestions').style.display = 'none';
                }
            });
            
            // Calcular total del producto en tiempo real
            document.getElementById('cantidad').addEventListener('input', calcularTotalProducto);
            document.getElementById('valorunitario').addEventListener('input', calcularTotalProducto);
            
            // Agregar producto al carrito
            document.getElementById('btnAgregarProducto').addEventListener('click', agregarProducto);
            
            // Permitir Enter para agregar producto
            document.getElementById('detalle').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    agregarProducto();
                }
            });
            
            document.getElementById('valorunitario').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    agregarProducto();
                }
            });
            
            // Toggle campos de efectivo
            document.getElementById('tipoventa').addEventListener('change', toggleEfectivoFields);
            
            // Calcular cambio en tiempo real
            document.getElementById('efectivo').addEventListener('input', calcularCambio);
            
            // Validar formulario antes de mostrar modal
            document.getElementById('btnGenerarVenta').addEventListener('click', function() {
                // Validar datos básicos
                if (!document.getElementById('documentocliente').value) {
                    alert('Por favor ingresa el documento del cliente');
                    return;
                }
                
                if (!document.getElementById('nombrecliente').value) {
                    alert('Por favor ingresa el nombre del cliente');
                    return;
                }
                
                if (!document.getElementById('tipoventa').value) {
                    alert('Por favor selecciona el tipo de venta');
                    return;
                }
                
                if (productos.length === 0) {
                    alert('Por favor agrega al menos un producto');
                    return;
                }
                
                // Validar efectivo para venta de contado
                const tipoVenta = document.getElementById('tipoventa').value;
                if (tipoVenta === 'CONTADO') {
                    const efectivo = parseInt(document.getElementById('efectivo').value) || 0;
                    if (efectivo < totalFactura) {
                        alert('El efectivo recibido es menor al total de la factura');
                        return;
                    }
                }
                
                // Generar vista previa y mostrar modal
                generarTicketPreview();
                const modal = new bootstrap.Modal(document.getElementById('modalConfirmacion'));
                modal.show();
            });
            
            // Imprimir ticket desde modal de confirmación
            document.getElementById('btnImprimirTicket').addEventListener('click', async function() {
                const success = await generarTicketPNG();
                if (success) {
                    const btn = this;
                    const originalText = btn.innerHTML;
                    btn.innerHTML = '<i class="fas fa-check me-2"></i>Ticket Generado';
                    btn.classList.remove('btn-primary');
                    btn.classList.add('btn-success');
                    
                    setTimeout(() => {
                        btn.innerHTML = originalText;
                        btn.classList.remove('btn-success');
                        btn.classList.add('btn-primary');
                    }, 2000);
                }
            });
            
            // Finalizar venta
            document.getElementById('btnFinalizarVenta').addEventListener('click', function() {
                // Agregar detalles al formulario
                const detallesContainer = document.getElementById('detallesContainer');
                detallesContainer.innerHTML = '';
                
                productos.forEach((producto, index) => {
                    detallesContainer.innerHTML += `
                        <input type="hidden" name="detalles[${index}][cantidad]" value="${producto.cantidad}">
                        <input type="hidden" name="detalles[${index}][detalle]" value="${producto.detalle}">
                        <input type="hidden" name="detalles[${index}][valor]" value="${producto.valor}">
                        <input type="hidden" name="detalles[${index}][total]" value="${producto.total}">
                    `;
                });
                
                // Enviar formulario
                document.getElementById('formVenta').submit();
            });
            
            // Mostrar modal de éxito si la venta fue exitosa
            <?php if ($venta_exitosa && !empty($factura_data)): ?>
            // Ocultar modal de confirmación si está abierto
            const modalConfirmacion = bootstrap.Modal.getInstance(document.getElementById('modalConfirmacion'));
            if (modalConfirmacion) {
                modalConfirmacion.hide();
            }
            
            // Mostrar modal de éxito
            const modalExito = new bootstrap.Modal(document.getElementById('modalExito'));
            modalExito.show();
            
            // Crear efecto confeti
            crearConfeti();
            
            // Configurar botón de imprimir en modal de éxito
            document.getElementById('btnImprimirExito').addEventListener('click', function() {
                generarTicketDesdeModal();
            });
            
            // Cuando se cierra el modal de éxito, limpiar formulario
            document.getElementById('modalExito').addEventListener('hidden.bs.modal', function () {
                limpiarFormularioVenta();
            });
            <?php endif; ?>
            
            // Inicializar
            toggleEfectivoFields();
        });
    </script>
</body>
</html>