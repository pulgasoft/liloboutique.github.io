<?php
// config.php
$host = 'bybs7thlp1xdyxk6knms-mysql.services.clever-cloud.com';
$dbname = 'bybs7thlp1xdyxk6knms';
$username = 'u7cfidyk2ws8oxbe';
$password = 'ZtwWlNYKS6SsmUdK5q21';

try {
    $conn = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
    );
} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}
?>