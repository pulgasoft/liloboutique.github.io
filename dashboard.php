<?php
session_start();
require_once 'config.php';

// Verificar si el usuario está logueado
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

// Mapeo de días en español
$dias_espanol = [
    'Mon' => 'Lun',
    'Tue' => 'Mar',
    'Wed' => 'Mié',
    'Thu' => 'Jue',
    'Fri' => 'Vie',
    'Sat' => 'Sáb',
    'Sun' => 'Dom'
];

// Mapeo de meses en español
$meses_espanol = [
    'Jan' => 'Ene',
    'Feb' => 'Feb',
    'Mar' => 'Mar',
    'Apr' => 'Abr',
    'May' => 'May',
    'Jun' => 'Jun',
    'Jul' => 'Jul',
    'Aug' => 'Ago',
    'Sep' => 'Sep',
    'Oct' => 'Oct',
    'Nov' => 'Nov',
    'Dec' => 'Dic'
];

// Obtener datos en tiempo real
try {
    // Total ventas del día
    $today = date('Y-m-d');
    $stmt = $conn->prepare("SELECT SUM(totalfactura) as total_dia FROM factura WHERE DATE(fechafacturacion) = ?");
    $stmt->execute([$today]);
    $ventas_dia = $stmt->fetch(PDO::FETCH_ASSOC)['total_dia'] ?? 0;
    
    // Total clientes registrados
    $stmt = $conn->prepare("SELECT COUNT(*) as total_clientes FROM clientes");
    $stmt->execute();
    $total_clientes = $stmt->fetch(PDO::FETCH_ASSOC)['total_clientes'] ?? 0;
    
    // Total créditos aprobados (ventas a crédito)
    $stmt = $conn->prepare("SELECT COUNT(*) as total_creditos FROM factura WHERE tipoventa = 'CREDITO'");
    $stmt->execute();
    $total_creditos = $stmt->fetch(PDO::FETCH_ASSOC)['total_creditos'] ?? 0;
    
    // Suma de saldos pendientes
    $stmt = $conn->prepare("SELECT SUM(saldopendiente) as total_saldos FROM factura WHERE saldopendiente > 0");
    $stmt->execute();
    $total_saldos = $stmt->fetch(PDO::FETCH_ASSOC)['total_saldos'] ?? 0;
    
    // Ventas del día anterior para comparación
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $stmt = $conn->prepare("SELECT SUM(totalfactura) as total_ayer FROM factura WHERE DATE(fechafacturacion) = ?");
    $stmt->execute([$yesterday]);
    $ventas_ayer = $stmt->fetch(PDO::FETCH_ASSOC)['total_ayer'] ?? 0;
    
    // Calcular porcentaje de cambio
    $cambio_porcentaje = $ventas_ayer > 0 ? (($ventas_dia - $ventas_ayer) / $ventas_ayer * 100) : 100;
    
    // Datos para gráfico de ventas por día (últimos 7 días)
    $ventas_por_dia = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $dia_ingles = date('D', strtotime($date));
        $dia_espanol = $dias_espanol[$dia_ingles] ?? $dia_ingles;
        
        $stmt = $conn->prepare("SELECT SUM(totalfactura) as total FROM factura WHERE DATE(fechafacturacion) = ?");
        $stmt->execute([$date]);
        $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        $ventas_por_dia[] = [
            'dia' => $dia_espanol,
            'total' => $total
        ];
    }
    
    // Datos para gráfico de ventas por semana (últimas 4 semanas)
    $ventas_por_semana = [];
    for ($i = 3; $i >= 0; $i--) {
        $start_date = date('Y-m-d', strtotime("-$i weeks"));
        $end_date = date('Y-m-d', strtotime("-$i weeks +6 days"));
        $stmt = $conn->prepare("SELECT SUM(totalfactura) as total FROM factura WHERE DATE(fechafacturacion) BETWEEN ? AND ?");
        $stmt->execute([$start_date, $end_date]);
        $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        $ventas_por_semana[] = [
            'semana' => 'Sem ' . (date('W', strtotime($start_date))),
            'total' => $total
        ];
    }
    
    // Datos para gráfico de ventas por mes (últimos 6 meses)
    $ventas_por_mes = [];
    for ($i = 5; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $mes_ingles = date('M', strtotime($month));
        $mes_espanol = $meses_espanol[$mes_ingles] ?? $mes_ingles;
        
        $start_date = date('Y-m-01', strtotime($month));
        $end_date = date('Y-m-t', strtotime($month));
        $stmt = $conn->prepare("SELECT SUM(totalfactura) as total FROM factura WHERE DATE(fechafacturacion) BETWEEN ? AND ?");
        $stmt->execute([$start_date, $end_date]);
        $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        $ventas_por_mes[] = [
            'mes' => $mes_espanol,
            'total' => $total
        ];
    }
    
    // Obtener contador de ventas pendientes para badge
    $stmt = $conn->prepare("SELECT COUNT(*) as pendientes FROM factura WHERE saldopendiente > 0");
    $stmt->execute();
    $ventas_pendientes = $stmt->fetch(PDO::FETCH_ASSOC)['pendientes'] ?? 0;
    
} catch (PDOException $e) {
    $error = "Error al cargar datos: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - LiloBoutique</title>
    
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&family=Playfair+Display:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- Estilos personalizados -->
    <link rel="stylesheet" href="estilo.css">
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
            <a href="dashboard.php" class="menu-btn active">
                <i class="fas fa-home menu-icon"></i>
                <span class="menu-text">Inicio</span>
            </a>
            
            <a href="venta.php" class="menu-btn">
                <i class="fas fa-shopping-cart menu-icon"></i>
                <span class="menu-text">Venta</span>
                <?php if($ventas_pendientes > 0): ?>
                <span class="menu-badge"><?php echo $ventas_pendientes; ?></span>
                <?php endif; ?>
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
                <a href="dashboard.php" class="menu-btn-mobile active">
                    <i class="fas fa-home menu-icon"></i>
                    <span>Inicio</span>
                </a>
                
                <a href="venta.php" class="menu-btn-mobile">
                    <i class="fas fa-shopping-cart menu-icon"></i>
                    <span>Venta</span>
                    <?php if($ventas_pendientes > 0): ?>
                    <span class="badge bg-accent ms-auto"><?php echo $ventas_pendientes; ?></span>
                    <?php endif; ?>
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
    <main class="main-content">
        <div class="container">
            <!-- Estadísticas en tiempo real -->
            <div class="stats-container">
                <div class="stat-card animate-in">
                    <div class="stat-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-value">$<?php echo number_format($ventas_dia, 0, ',', '.'); ?></div>
                    <div class="stat-label">Ventas del Día</div>
                    <div class="stat-change <?php echo $cambio_porcentaje >= 0 ? 'positive' : 'negative'; ?>">
                        <i class="fas fa-arrow-<?php echo $cambio_porcentaje >= 0 ? 'up' : 'down'; ?>"></i>
                        <?php echo abs(round($cambio_porcentaje, 1)); ?>% vs ayer
                    </div>
                </div>
                
                <div class="stat-card animate-in" style="animation-delay: 0.1s;">
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-value"><?php echo $total_clientes; ?></div>
                    <div class="stat-label">Clientes Registrados</div>
                    <div class="stat-change positive">
                        <i class="fas fa-user-plus"></i>
                        Total
                    </div>
                </div>
                
                <div class="stat-card animate-in" style="animation-delay: 0.2s;">
                    <div class="stat-icon">
                        <i class="fas fa-credit-card"></i>
                    </div>
                    <div class="stat-value"><?php echo $total_creditos; ?></div>
                    <div class="stat-label">Créditos Aprobados</div>
                    <div class="stat-change">
                        <i class="fas fa-file-contract"></i>
                        Activos
                    </div>
                </div>
                
                <div class="stat-card animate-in" style="animation-delay: 0.3s;">
                    <div class="stat-icon">
                        <i class="fas fa-balance-scale"></i>
                    </div>
                    <div class="stat-value">$<?php echo number_format($total_saldos, 0, ',', '.'); ?></div>
                    <div class="stat-label">Saldos Pendientes</div>
                    <div class="stat-change negative">
                        <i class="fas fa-clock"></i>
                        Por cobrar
                    </div>
                </div>
            </div>
            
            <!-- Acciones rápidas -->
            <div class="quick-actions">
                <a href="venta.php" class="quick-btn animate-in" style="animation-delay: 0.4s;">
                    <div class="quick-btn-content">
                        <div class="quick-btn-text">Nueva Venta</div>
                        <div class="quick-btn-desc">Crear nueva factura de venta</div>
                    </div>
                    <i class="fas fa-cash-register quick-btn-icon"></i>
                </a>
                
                <a href="abonos.php" class="quick-btn animate-in" style="animation-delay: 0.5s;">
                    <div class="quick-btn-content">
                        <div class="quick-btn-text">Registrar Abono</div>
                        <div class="quick-btn-desc">Registrar pago de crédito</div>
                    </div>
                    <i class="fas fa-hand-holding-usd quick-btn-icon"></i>
                </a>
            </div>
            
            <!-- Gráficos -->
            <div class="charts-container">
                <div class="chart-card animate-in" style="animation-delay: 0.6s;">
                    <div class="chart-header">
                        <div class="chart-title">Ventas por Día</div>
                        <div class="chart-period">Últimos 7 días</div>
                    </div>
                    <canvas id="dailyChart" class="chart-canvas"></canvas>
                </div>
                
                <div class="chart-card animate-in" style="animation-delay: 0.7s;">
                    <div class="chart-header">
                        <div class="chart-title">Ventas por Semana</div>
                        <div class="chart-period">Últimas 4 semanas</div>
                    </div>
                    <canvas id="weeklyChart" class="chart-canvas"></canvas>
                </div>
                
                <div class="chart-card animate-in" style="animation-delay: 0.8s;">
                    <div class="chart-header">
                        <div class="chart-title">Ventas por Mes</div>
                        <div class="chart-period">Últimos 6 meses</div>
                    </div>
                    <canvas id="monthlyChart" class="chart-canvas"></canvas>
                </div>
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
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Datos para gráficos desde PHP
        const dailyData = <?php echo json_encode($ventas_por_dia); ?>;
        const weeklyData = <?php echo json_encode($ventas_por_semana); ?>;
        const monthlyData = <?php echo json_encode($ventas_por_mes); ?>;
        
        // Formatear números como pesos colombianos
        const formatCOP = (value) => {
            return '$' + parseInt(value).toLocaleString('es-CO');
        };
        
        // Colores para gráficos
        const chartColors = {
            primary: '#ff6b8b',
            secondary: '#4ecdc4',
            accent: '#ffd166',
            success: '#06d6a0',
            light: '#f8f9fa',
            dark: '#2a2d43'
        };
        
        // Configuración común para gráficos
        const chartOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    backgroundColor: 'rgba(42, 45, 67, 0.95)',
                    titleFont: {
                        family: "'Montserrat', sans-serif",
                        size: 12
                    },
                    bodyFont: {
                        family: "'Montserrat', sans-serif",
                        size: 13
                    },
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            return `Ventas: ${formatCOP(context.raw)}`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0,0,0,0.05)',
                        drawBorder: false
                    },
                    ticks: {
                        callback: function(value) {
                            return formatCOP(value);
                        },
                        font: {
                            family: "'Montserrat', sans-serif"
                        }
                    }
                },
                x: {
                    grid: {
                        display: false
                    },
                    ticks: {
                        font: {
                            family: "'Montserrat', sans-serif"
                        }
                    }
                }
            }
        };
        
        // Gráfico de ventas por día
        const dailyCtx = document.getElementById('dailyChart').getContext('2d');
        new Chart(dailyCtx, {
            type: 'bar',
            data: {
                labels: dailyData.map(item => item.dia),
                datasets: [{
                    data: dailyData.map(item => item.total),
                    backgroundColor: dailyData.map((item, index) => 
                        index === dailyData.length - 1 ? chartColors.success : chartColors.primary
                    ),
                    borderColor: chartColors.dark,
                    borderWidth: 1,
                    borderRadius: 10,
                    borderSkipped: false,
                }]
            },
            options: {
                ...chartOptions,
                scales: {
                    ...chartOptions.scales,
                    y: {
                        ...chartOptions.scales.y,
                        title: {
                            display: true,
                            text: 'Pesos Colombianos (COP)',
                            font: {
                                family: "'Montserrat', sans-serif",
                                size: 11
                            }
                        }
                    }
                }
            }
        });
        
        // Gráfico de ventas por semana
        const weeklyCtx = document.getElementById('weeklyChart').getContext('2d');
        new Chart(weeklyCtx, {
            type: 'line',
            data: {
                labels: weeklyData.map(item => item.semana),
                datasets: [{
                    data: weeklyData.map(item => item.total),
                    backgroundColor: 'rgba(78, 205, 196, 0.1)',
                    borderColor: chartColors.secondary,
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: chartColors.secondary,
                    pointBorderColor: 'white',
                    pointBorderWidth: 2,
                    pointRadius: 6,
                    pointHoverRadius: 10
                }]
            },
            options: {
                ...chartOptions,
                scales: {
                    ...chartOptions.scales,
                    y: {
                        ...chartOptions.scales.y,
                        title: {
                            display: true,
                            text: 'Pesos Colombianos (COP)',
                            font: {
                                family: "'Montserrat', sans-serif",
                                size: 11
                            }
                        }
                    }
                }
            }
        });
        
        // Gráfico de ventas por mes
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        new Chart(monthlyCtx, {
            type: 'doughnut',
            data: {
                labels: monthlyData.map(item => item.mes),
                datasets: [{
                    data: monthlyData.map(item => item.total),
                    backgroundColor: [
                        chartColors.primary,
                        chartColors.secondary,
                        chartColors.accent,
                        chartColors.success,
                        '#ff9a8b',
                        '#6a89cc'
                    ],
                    borderColor: 'white',
                    borderWidth: 3,
                    hoverOffset: 20
                }]
            },
            options: {
                ...chartOptions,
                plugins: {
                    ...chartOptions.plugins,
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            font: {
                                family: "'Montserrat', sans-serif",
                                size: 11
                            },
                            usePointStyle: true,
                            pointStyle: 'circle'
                        }
                    },
                    tooltip: {
                        ...chartOptions.plugins.tooltip,
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.raw || 0;
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((value / total) * 100);
                                return `${label}: ${formatCOP(value)} (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });
        
        // Función para animar contadores
        function animateCounter(selector, newValue, isCurrency) {
            const element = document.querySelector(selector);
            if (!element) return;
            
            const currentText = element.textContent;
            const currentValue = parseInt(currentText.replace(/[^0-9]/g, '')) || 0;
            const duration = 1000;
            const startTime = Date.now();
            
            function updateCounter() {
                const elapsed = Date.now() - startTime;
                const progress = Math.min(elapsed / duration, 1);
                const current = Math.floor(currentValue + (newValue - currentValue) * progress);
                
                if (isCurrency) {
                    element.textContent = '$' + current.toLocaleString('es-CO');
                } else {
                    element.textContent = current.toLocaleString('es-CO');
                }
                
                if (progress < 1) {
                    requestAnimationFrame(updateCounter);
                }
            }
            
            requestAnimationFrame(updateCounter);
        }
        
        // Animar números de las tarjetas al cargar
        document.querySelectorAll('.stat-value').forEach((el, index) => {
            // Solo las tarjetas 1 y 4 (ventas del día y saldos pendientes) son monetarias
            const isCurrency = index === 0 || index === 3;
            const currentText = el.textContent;
            const finalValue = parseInt(currentText.replace(/[^0-9]/g, '')) || 0;
            
            if (finalValue > 0) {
                // Iniciar desde $0 y animar hasta el valor final
                if (isCurrency) {
                    el.textContent = '$0';
                } else {
                    el.textContent = '0';
                }
                
                setTimeout(() => {
                    animateCounter(`.stat-card:nth-child(${index + 1}) .stat-value`, finalValue, isCurrency);
                }, index * 200);
            }
        });
        
        // Actualizar datos en tiempo real
        function updateDashboardData() {
            fetch('ajax/dashboard_data.php')
                .then(response => response.json())
                .then(data => {
                    if (!data.error) {
                        // Actualizar valores de las tarjetas
                        const elements = [
                            { selector: '.stat-card:nth-child(1) .stat-value', value: data.ventas_dia, isCurrency: true },
                            { selector: '.stat-card:nth-child(2) .stat-value', value: data.total_clientes, isCurrency: false },
                            { selector: '.stat-card:nth-child(3) .stat-value', value: data.total_creditos, isCurrency: false },
                            { selector: '.stat-card:nth-child(4) .stat-value', value: data.total_saldos, isCurrency: true }
                        ];
                        
                        elements.forEach(item => {
                            const element = document.querySelector(item.selector);
                            if (element) {
                                if (item.isCurrency) {
                                    element.textContent = '$' + parseInt(item.value).toLocaleString('es-CO');
                                } else {
                                    element.textContent = parseInt(item.value).toLocaleString('es-CO');
                                }
                            }
                        });
                        
                        // Actualizar badge de ventas pendientes si existe
                        if (data.ventas_pendientes > 0) {
                            const badge = document.querySelector('.menu-badge');
                            if (badge) {
                                badge.textContent = data.ventas_pendientes;
                            }
                        }
                    }
                })
                .catch(error => console.error('Error:', error));
        }
        
        // Actualizar cada 30 segundos
        setInterval(updateDashboardData, 30000);
        
        // Efecto de aparición para elementos
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };
        
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('animate-in');
                }
            });
        }, observerOptions);
        
        // Observar elementos para animaciones
        document.querySelectorAll('.stat-card, .chart-card, .quick-btn').forEach(el => {
            observer.observe(el);
        });
        
        // Resaltar elemento activo en menú
        const currentPage = window.location.pathname.split('/').pop();
        document.querySelectorAll('.menu-btn, .menu-btn-mobile').forEach(btn => {
            const href = btn.getAttribute('href');
            if (href === currentPage || (currentPage === '' && href === 'dashboard.php')) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
        
        // Cerrar menú móvil al hacer clic en un enlace
        document.querySelectorAll('.menu-btn-mobile').forEach(btn => {
            btn.addEventListener('click', () => {
                const navbarMenu = document.getElementById('navbarMenu');
                if (navbarMenu.classList.contains('show')) {
                    const bsCollapse = new bootstrap.Collapse(navbarMenu);
                    bsCollapse.hide();
                }
            });
        });
    </script>
</body>
</html>