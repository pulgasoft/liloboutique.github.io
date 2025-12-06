<?php
session_start();
require_once 'config.php';

$error = '';
$success = '';
$usuario_valor = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $usuario = trim($_POST['usuario']);
    $contraseña = $_POST['contraseña'];
    $usuario_valor = htmlspecialchars($usuario);
    
    try {
        $stmt = $conn->prepare("SELECT * FROM usuarios WHERE usuario = :usuario");
        $stmt->bindParam(':usuario', $usuario);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Verificar contraseña (en producción usar password_verify con hash)
            if ($contraseña === $user['contraseña']) {
                $_SESSION['user_id'] = $user['Idusuario'];
                $_SESSION['user_name'] = $user['nombresusuario'];
                $_SESSION['logged_in'] = true;
                $_SESSION['usuario'] = $user['usuario'];
                
                // Éxito - se mostrará modal de bienvenida
                $success = true;
            } else {
                $error = "¡Ups! Contraseña incorrecta. Intenta nuevamente.";
            }
        } else {
            $error = "Usuario no encontrado. Verifica tus credenciales.";
        }
    } catch (PDOException $e) {
        $error = "Error en el sistema. Por favor, intenta más tarde.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - LiloBoutique</title>
    
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&family=Playfair+Display:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Estilos personalizados -->
    <link rel="stylesheet" href="estilo.css">
    
    <style>
        :root {
            --login-bg: linear-gradient(135deg, rgba(255, 107, 139, 0.05) 0%, rgba(78, 205, 196, 0.05) 100%);
        }
        
        body {
            background: var(--login-bg);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
        }
        
        .login-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
        }
        
        /* Fondo animado para login */
        .login-bg-animation {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            overflow: hidden;
        }
        
        .login-emoji {
            position: absolute;
            font-size: 1.5rem;
            opacity: 0.2;
            animation: floatLogin 20s infinite linear;
        }
        
        @keyframes floatLogin {
            0% {
                transform: translateY(100vh) rotate(0deg);
                opacity: 0;
            }
            10% {
                opacity: 0.2;
            }
            90% {
                opacity: 0.2;
            }
            100% {
                transform: translateY(-100px) rotate(360deg);
                opacity: 0;
            }
        }
        
        /* Card de login más compacta */
        .login-card-compact {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            padding: 30px;
            width: 100%;
            max-width: 400px;
            border-top: 5px solid var(--primary-color);
            border-left: 1px solid rgba(255, 107, 139, 0.1);
            border-right: 1px solid rgba(78, 205, 196, 0.1);
            animation: cardAppear 0.6s ease-out;
        }
        
        @keyframes cardAppear {
            from {
                opacity: 0;
                transform: translateY(30px) scale(0.95);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        
        /* Logo más pequeño */
        .login-logo-compact {
            text-align: center;
            margin-bottom: 25px;
        }
        
        .login-logo-compact img {
            max-width: 100px;
            height: auto;
            margin-bottom: 15px;
            animation: logoBounce 2s infinite alternate;
        }
        
        @keyframes logoBounce {
            0% {
                transform: translateY(0);
            }
            100% {
                transform: translateY(-5px);
            }
        }
        
        .login-title-compact {
            color: var(--dark-color);
            font-family: var(--font-heading);
            font-weight: 700;
            font-size: 1.8rem;
            text-align: center;
            margin-bottom: 25px;
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        
        /* Inputs con animaciones */
        .input-group-animated {
            margin-bottom: 20px;
            position: relative;
        }
        
        .input-group-animated .input-group-text {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            border: none;
            color: white;
            border-radius: 10px 0 0 10px;
            transition: all 0.3s;
        }
        
        .input-group-animated .form-control {
            border: 2px solid #e0e0e0;
            border-left: none;
            border-radius: 0 10px 10px 0;
            padding: 12px 15px;
            transition: all 0.3s;
            background: rgba(255, 255, 255, 0.9);
        }
        
        .input-group-animated .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(255, 107, 139, 0.1);
            background: white;
        }
        
        .input-group-animated:focus-within .input-group-text {
            transform: scale(1.05);
            box-shadow: 0 5px 15px rgba(255, 107, 139, 0.2);
        }
        
        /* Botón mostrar/ocultar contraseña */
        .password-toggle {
            background: transparent;
            border: none;
            color: #666;
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 10;
            cursor: pointer;
            transition: color 0.3s;
        }
        
        .password-toggle:hover {
            color: var(--primary-color);
        }
        
        /* Botón de login */
        .btn-login-compact {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            border: none;
            color: white;
            padding: 12px;
            border-radius: 10px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
        }
        
        .btn-login-compact:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(255, 107, 139, 0.3);
        }
        
        .btn-login-compact:active {
            transform: translateY(0);
        }
        
        .btn-login-compact::after {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.3), transparent);
            transform: rotate(45deg);
            transition: all 0.5s;
            opacity: 0;
        }
        
        .btn-login-compact:hover::after {
            opacity: 1;
            transform: rotate(45deg) translate(50%, 50%);
        }
        
        /* Mensajes de error */
        .alert-error-custom {
            background: linear-gradient(45deg, #ff6b8b22, #ff475722);
            border: none;
            border-radius: 10px;
            color: #ff4757;
            border-left: 4px solid #ff4757;
            animation: shake 0.5s ease-in-out;
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-10px); }
            75% { transform: translateX(10px); }
        }
        
        /* Footer compacto */
        .login-footer-compact {
            text-align: center;
            margin-top: 25px;
            color: #666;
            font-size: 0.9rem;
        }
        
        .login-footer-compact a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s;
        }
        
        .login-footer-compact a:hover {
            color: var(--secondary-color);
            text-decoration: underline;
        }
        
        /* Modal de bienvenida */
        .welcome-modal .modal-content {
            border-radius: 20px;
            border: none;
            overflow: hidden;
        }
        
        .welcome-modal .modal-header {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            border: none;
            padding: 20px 30px;
        }
        
        .welcome-modal .modal-body {
            padding: 30px;
            text-align: center;
        }
        
        .welcome-icon {
            font-size: 4rem;
            color: var(--primary-color);
            margin-bottom: 20px;
            animation: welcomeIcon 2s infinite;
        }
        
        @keyframes welcomeIcon {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }
        
        .welcome-text {
            font-family: var(--font-heading);
            font-size: 1.8rem;
            color: var(--dark-color);
            margin-bottom: 20px;
        }
        
        .user-name-highlight {
            color: var(--primary-color);
            font-weight: 700;
        }
        
        .redirect-countdown {
            font-size: 1rem;
            color: #666;
            margin-top: 20px;
        }
        
        .progress-bar-custom {
            height: 6px;
            border-radius: 3px;
            background: #e0e0e0;
            margin-top: 10px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            width: 0%;
            border-radius: 3px;
            transition: width 1s linear;
        }
        
        /* Footer principal */
        .main-footer {
            background: var(--dark-color);
            color: white;
            padding: 15px 0;
            text-align: center;
            font-size: 0.85rem;
        }
        
        .footer-content {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
        }
        
        .footer-brand {
            font-family: var(--font-heading);
            font-weight: 600;
            color: var(--accent-color);
        }
        
        .developer-info {
            color: #aaa;
        }
        
        .developer-info a {
            color: var(--accent-color);
            text-decoration: none;
        }
        
        .developer-info a:hover {
            text-decoration: underline;
        }
        
        /* Responsive */
        @media (max-width: 576px) {
            .login-card-compact {
                padding: 25px 20px;
                margin: 10px;
            }
            
            .login-title-compact {
                font-size: 1.6rem;
            }
            
            .login-logo-compact img {
                max-width: 80px;
            }
            
            .welcome-modal .modal-body {
                padding: 20px;
            }
            
            .welcome-text {
                font-size: 1.5rem;
            }
        }
        
        @media (max-height: 600px) {
            .login-wrapper {
                align-items: flex-start;
                padding-top: 40px;
            }
            
            .login-card-compact {
                margin-top: 20px;
            }
        }
    </style>
</head>
<body>
    <!-- Fondo animado -->
    <div class="login-bg-animation" id="loginEmojiBg"></div>
    
    <!-- Contenido principal -->
    <div class="login-wrapper">
        <div class="login-card-compact">
            <div class="login-logo-compact">
                <img src="img/logo.png" alt="LiloBoutique">
                <h2 class="login-title-compact">LiloBoutique</h2>
                <p style="color: #666; font-size: 0.9rem; margin-bottom: 0;">Tu estilo, nuestra pasión</p>
            </div>
            
            <?php if ($error && !$success): ?>
                <div class="alert alert-error-custom alert-dismissible fade show d-flex align-items-center" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <div><?php echo $error; ?></div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="loginForm">
                <div class="input-group-animated">
                    <span class="input-group-text">
                        <i class="fas fa-user"></i>
                    </span>
                    <input type="text" 
                           class="form-control" 
                           name="usuario" 
                           placeholder="Usuario" 
                           required
                           value="<?php echo $usuario_valor; ?>"
                           autocomplete="username">
                    <div class="input-focus-effect"></div>
                </div>
                
                <div class="input-group-animated" style="position: relative;">
                    <span class="input-group-text">
                        <i class="fas fa-lock"></i>
                    </span>
                    <input type="password" 
                           class="form-control" 
                           id="passwordInput"
                           name="contraseña" 
                           placeholder="Contraseña" 
                           required
                           autocomplete="current-password">
                    <button type="button" 
                            class="password-toggle" 
                            id="togglePassword">
                        <i class="fas fa-eye" id="toggleIcon"></i>
                    </button>
                </div>
                
                <button type="submit" class="btn btn-login-compact mb-3" id="submitBtn">
                    <i class="fas fa-sign-in-alt me-2"></i>Ingresar al Sistema
                </button>
                
                <div class="login-footer-compact">
                    <p class="mb-2">¿Problemas para acceder? 
                        <a href="#" data-bs-toggle="modal" data-bs-target="#contactModal">
                            Contactar soporte
                        </a>
                    </p>
                    <p class="small text-muted">
                        <i class="fas fa-shield-alt me-1"></i>
                        Sistema seguro - Solo personal autorizado
                    </p>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Footer principal -->
    <footer class="main-footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-brand">LiloBoutique © <?php echo date('Y'); ?></div>
                <div class="developer-info">
                    Desarrollado por <a href="https://wa.me/573246222557" target="_blank">Dairo Lozano</a> 
                    <i class="fab fa-whatsapp ms-1" style="color: #25D366;"></i>
                </div>
            </div>
        </div>
    </footer>
    
    <!-- Modal de contacto -->
    <div class="modal fade" id="contactModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(45deg, var(--primary-color), var(--secondary-color)); color: white;">
                    <h5 class="modal-title"><i class="fas fa-headset me-2"></i>Soporte Técnico</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Para asistencia técnica o problemas de acceso:</p>
                    <div class="contact-info p-3 rounded" style="background: #f8f9fa;">
                        <p class="mb-2"><i class="fas fa-user me-2" style="color: var(--primary-color);"></i> <strong>Dairo Lozano</strong></p>
                        <p class="mb-2"><i class="fab fa-whatsapp me-2" style="color: #25D366;"></i> <strong>WhatsApp:</strong> +57 324 622 2557</p>
                        <p class="mb-0"><i class="fas fa-envelope me-2" style="color: var(--secondary-color);"></i> <strong>Correo:</strong> soporte@liloboutique.com</p>
                    </div>
                    <p class="mt-3 small text-muted">Horario de atención: Lunes a Viernes 8:00 AM - 6:00 PM</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal de bienvenida (se muestra si login es exitoso) -->
    <?php if ($success && isset($_SESSION['user_name'])): ?>
    <div class="modal welcome-modal show" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" style="display: block; background: rgba(0,0,0,0.5);">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-sparkles me-2"></i>¡Bienvenido a LiloBoutique!</h5>
                </div>
                <div class="modal-body">
                    <div class="welcome-icon">
                        <i class="fas fa-heart"></i>
                    </div>
                    <div class="welcome-text">
                        Hola <span class="user-name-highlight"><?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    </div>
                    <p>Es un placer tenerte de vuelta en nuestro sistema de gestión.</p>
                    <p class="redirect-countdown">Redireccionando al dashboard en <span id="countdown">10</span> segundos...</p>
                    
                    <div class="progress-bar-custom">
                        <div class="progress-fill" id="progressFill"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Crear emoticonos animados en el fondo del login
        function createLoginEmojis() {
            const emojis = ['👗', '👠', '👕', '👖', '🧥', '👜', '👒', '👟', '🥿', '👡', '🎽', '🩳', '🧦', '👙', '🩱', '🧤', '🎩', '💍', '💄', '👛'];
            const bg = document.getElementById('loginEmojiBg');
            
            for (let i = 0; i < 25; i++) {
                const emoji = document.createElement('div');
                emoji.className = 'login-emoji';
                emoji.textContent = emojis[Math.floor(Math.random() * emojis.length)];
                
                // Posición aleatoria
                emoji.style.left = Math.random() * 100 + 'vw';
                emoji.style.animationDelay = Math.random() * 20 + 's';
                emoji.style.animationDuration = (15 + Math.random() * 15) + 's';
                emoji.style.fontSize = (1 + Math.random() * 1.5) + 'rem';
                
                bg.appendChild(emoji);
            }
        }
        
        // Mostrar/ocultar contraseña
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('passwordInput');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        });
        
        // Animación en inputs al enfocar
        document.querySelectorAll('.form-control').forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('input-focused');
            });
            
            input.addEventListener('blur', function() {
                if (this.value === '') {
                    this.parentElement.classList.remove('input-focused');
                }
            });
        });
        
        // Efecto de carga en botón de submit
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Verificando...';
            submitBtn.disabled = true;
        });
        
        // Redirección y cuenta regresiva si login fue exitoso
        <?php if ($success): ?>
        document.addEventListener('DOMContentLoaded', function() {
            let countdown = 10;
            const countdownElement = document.getElementById('countdown');
            const progressFill = document.getElementById('progressFill');
            let progress = 0;
            
            const interval = setInterval(function() {
                countdown--;
                countdownElement.textContent = countdown;
                
                progress += 10;
                progressFill.style.width = progress + '%';
                
                if (countdown <= 0) {
                    clearInterval(interval);
                    window.location.href = 'dashboard.php';
                }
            }, 1000);
        });
        <?php endif; ?>
        
        // Inicializar cuando la página cargue
        document.addEventListener('DOMContentLoaded', function() {
            createLoginEmojis();
            
            // Efecto de aparición para inputs
            setTimeout(() => {
                document.querySelectorAll('.input-group-animated').forEach((el, index) => {
                    setTimeout(() => {
                        el.style.opacity = '1';
                        el.style.transform = 'translateY(0)';
                    }, index * 200);
                });
            }, 300);
            
            // Prevenir envío de formulario vacío
            document.getElementById('loginForm').addEventListener('submit', function(e) {
                const usuario = document.querySelector('input[name="usuario"]');
                const password = document.getElementById('passwordInput');
                
                if (!usuario.value.trim() || !password.value.trim()) {
                    e.preventDefault();
                    if (!usuario.value.trim()) {
                        usuario.focus();
                    } else {
                        password.focus();
                    }
                }
            });
        });
    </script>
</body>
</html>