<?php
// ============================================
// CONFIGURACIÓN INICIAL
// ============================================
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Constantes de base de datos (ajusta según tu entorno)
define('DB_HOST', 'localhost');
define('DB_NAME', 'ollama2');
define('DB_USER', 'apiinteligenciaartificial2');
define('DB_PASS', 'TAME1234$');

// Configuración general
define('ITEMS_PER_PAGE', 25);
define('TIMEZONE', 'Europe/Madrid');
date_default_timezone_set(TIMEZONE);

// ============================================
// FUNCIONES DE CONEXIÓN Y UTILIDAD
// ============================================
function get_pdo(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function html_escape($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf($token) {
    return hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

// ============================================
// SISTEMA DE AUTENTICACIÓN MEJORADO
// ============================================
function is_logged_in(): bool {
    return isset($_SESSION['admin_user_id']);
}

function require_login() {
    if (!is_logged_in()) {
        header("Location: ?login=1");
        exit;
    }
}

// Manejo de login/logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: ?login=1");
    exit;
}

$login_error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'do_login') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    try {
        $pdo = get_pdo();
        // NOTA: En producción usa password_hash() y password_verify()
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$username, $password]);
        $user = $stmt->fetch();
        
        if ($user) {
            $_SESSION['admin_user_id'] = $user['id'];
            $_SESSION['admin_username'] = $user['username'];
            $_SESSION['admin_role'] = $user['role'] ?? 'admin'; // Asumiendo que tienes campo role
            header("Location: admin.php");
            exit;
        } else {
            $login_error = "Credenciales inválidas.";
        }
    } catch (Throwable $e) {
        $login_error = "Error: " . $e->getMessage();
    }
}

// Si no está logueado y se pide login, mostramos pantalla de login
if (!is_logged_in() && isset($_GET['login'])) {
    ?><!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <title>Ollama API Admin - Login</title>
        <link rel="stylesheet" href="admin.css">
    </head>
    <body class="login-page">
        <div class="login-wrapper">
            <div class="login-box">
                <h1>Ollama API Admin</h1>
                <?php if ($login_error): ?>
                    <div class="login-error"><?= html_escape($login_error) ?></div>
                <?php endif; ?>
                <form method="post">
                    <input type="hidden" name="action" value="do_login">
                    <label for="username">Usuario</label>
                    <input type="text" name="username" id="username" value="admin" required>
                    <label for="password">Contraseña</label>
                    <input type="password" name="password" id="password" value="admin123" required>
                    <button type="submit">Iniciar sesión</button>
                </form>
                <div class="hint">Usuario: admin / Contraseña: admin123</div>
            </div>
        </div>
    </body>
    </html><?php
    exit;
}

// Proteger el resto de páginas
require_login();

// ============================================
// MANEJO DE ACCIONES POST (CRUD)
// ============================================
$pdo = get_pdo();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verificar CSRF (excepto login que ya se manejó)
    if (!isset($_POST['csrf_token']) || !verify_csrf($_POST['csrf_token'])) {
        $error = 'Token CSRF inválido.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            switch ($action) {
                // ========== USUARIOS ==========
                case 'add_user':
                    $username = $_POST['username'] ?? '';
                    $password = $_POST['password'] ?? '';
                    $email    = $_POST['email'] ?? '';
                    $role     = $_POST['role'] ?? 'viewer';
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, role, is_active) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$username, $password, $email, $role, $is_active]);
                    $message = "Usuario añadido correctamente.";
                    break;
                    
                case 'update_user':
                    $id = (int)($_POST['id'] ?? 0);
                    $username = $_POST['username'] ?? '';
                    $password = $_POST['password'] ?? '';
                    $email    = $_POST['email'] ?? '';
                    $role     = $_POST['role'] ?? 'viewer';
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    $stmt = $pdo->prepare("UPDATE users SET username=?, password=?, email=?, role=?, is_active=? WHERE id=?");
                    $stmt->execute([$username, $password, $email, $role, $is_active, $id]);
                    $message = "Usuario actualizado.";
                    break;
                    
                case 'delete_user':
                    $id = (int)($_POST['id'] ?? 0);
                    $stmt = $pdo->prepare("DELETE FROM users WHERE id=?");
                    $stmt->execute([$id]);
                    $message = "Usuario eliminado.";
                    break;
                    
                // ========== PLANES ==========
                case 'add_plan':
                    $name = $_POST['name'] ?? '';
                    $description = $_POST['description'] ?? '';
                    $qph = (int)($_POST['queries_per_hour'] ?? 60);
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    $stmt = $pdo->prepare("INSERT INTO plans (name, description, queries_per_hour, is_active) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$name, $description, $qph, $is_active]);
                    $message = "Plan añadido.";
                    break;
                    
                case 'update_plan':
                    $id = (int)($_POST['id'] ?? 0);
                    $name = $_POST['name'] ?? '';
                    $description = $_POST['description'] ?? '';
                    $qph = (int)($_POST['queries_per_hour'] ?? 60);
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    $stmt = $pdo->prepare("UPDATE plans SET name=?, description=?, queries_per_hour=?, is_active=? WHERE id=?");
                    $stmt->execute([$name, $description, $qph, $is_active, $id]);
                    $message = "Plan actualizado.";
                    break;
                    
                case 'delete_plan':
                    $id = (int)($_POST['id'] ?? 0);
                    $stmt = $pdo->prepare("DELETE FROM plans WHERE id=?");
                    $stmt->execute([$id]);
                    $message = "Plan eliminado.";
                    break;
                    
                // ========== USER PLANS ==========
                case 'add_user_plan':
                    $user_id = (int)($_POST['user_id'] ?? 0);
                    $plan_id = (int)($_POST['plan_id'] ?? 0);
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    $stmt = $pdo->prepare("INSERT INTO user_plans (user_id, plan_id, is_active) VALUES (?, ?, ?)");
                    $stmt->execute([$user_id, $plan_id, $is_active]);
                    $message = "Asignación creada.";
                    break;
                    
                case 'update_user_plan':
                    $id = (int)($_POST['id'] ?? 0);
                    $user_id = (int)($_POST['user_id'] ?? 0);
                    $plan_id = (int)($_POST['plan_id'] ?? 0);
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    $stmt = $pdo->prepare("UPDATE user_plans SET user_id=?, plan_id=?, is_active=? WHERE id=?");
                    $stmt->execute([$user_id, $plan_id, $is_active, $id]);
                    $message = "Asignación actualizada.";
                    break;
                    
                case 'delete_user_plan':
                    $id = (int)($_POST['id'] ?? 0);
                    $stmt = $pdo->prepare("DELETE FROM user_plans WHERE id=?");
                    $stmt->execute([$id]);
                    $message = "Asignación eliminada.";
                    break;
                    
                // ========== API KEYS ==========
                case 'add_api_key':
                    $user_id = (int)($_POST['user_id'] ?? 0);
                    $description = $_POST['description'] ?? '';
                    $api_key = bin2hex(random_bytes(16));
                    $stmt = $pdo->prepare("INSERT INTO api_keys (user_id, api_key, description) VALUES (?, ?, ?)");
                    $stmt->execute([$user_id, $api_key, $description]);
                    $message = "API Key generada: " . substr($api_key, 0, 8) . "...";
                    break;
                    
                case 'update_api_key':
                    $id = (int)($_POST['id'] ?? 0);
                    $description = $_POST['description'] ?? '';
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    $stmt = $pdo->prepare("UPDATE api_keys SET description=?, is_active=? WHERE id=?");
                    $stmt->execute([$description, $is_active, $id]);
                    $message = "API Key actualizada.";
                    break;
                    
                case 'delete_api_key':
                    $id = (int)($_POST['id'] ?? 0);
                    $stmt = $pdo->prepare("DELETE FROM api_keys WHERE id=?");
                    $stmt->execute([$id]);
                    $message = "API Key eliminada.";
                    break;
                    
                // ========== ACTUALIZAR REQUEST ==========
                case 'update_request':
                    $id = (int)($_POST['id'] ?? 0);
                    $question = $_POST['question'] ?? '';
                    $answer   = $_POST['answer'] ?? '';
                    $model    = $_POST['model'] ?? '';
                    $stmt = $pdo->prepare("UPDATE api_requests SET question=?, answer=?, model=? WHERE id=?");
                    $stmt->execute([$question, $answer, $model, $id]);
                    $message = "Request actualizado.";
                    break;
                    
                case 'delete_request':
                    $id = (int)($_POST['id'] ?? 0);
                    $stmt = $pdo->prepare("DELETE FROM api_requests WHERE id=?");
                    $stmt->execute([$id]);
                    $message = "Request eliminado.";
                    break;
                    
                // ========== CONFIGURACIÓN (GUARDAR UMBRALES) ==========
                case 'save_settings':
                    $cpu_threshold = (int)($_POST['cpu_threshold'] ?? 80);
                    $ram_threshold = (int)($_POST['ram_threshold'] ?? 85);
                    $disk_threshold = (int)($_POST['disk_threshold'] ?? 90);
                    $gpu_temp_threshold = (int)($_POST['gpu_temp_threshold'] ?? 85);
                    
                    // Guardar en tabla system_settings (si no existe, la crearemos después)
                    $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                    $stmt->execute(['cpu_threshold', $cpu_threshold]);
                    $stmt->execute(['ram_threshold', $ram_threshold]);
                    $stmt->execute(['disk_threshold', $disk_threshold]);
                    $stmt->execute(['gpu_temp_threshold', $gpu_temp_threshold]);
                    
                    $message = "Configuración guardada.";
                    break;
                    
                default:
                    // No hacer nada
            }
        } catch (Throwable $e) {
            $error = "Error en la acción: " . $e->getMessage();
        }
    }
    // Redirigir para evitar reenvío del formulario
    $redirect = 'admin.php?section=' . urlencode($_POST['section'] ?? 'dashboard');
    if ($message) $redirect .= '&msg=' . urlencode($message);
    if ($error) $redirect .= '&err=' . urlencode($error);
    header("Location: $redirect");
    exit;
}

// ============================================
// RECOGER MENSAJES DE LA URL
// ============================================
if (isset($_GET['msg'])) $message = $_GET['msg'];
if (isset($_GET['err'])) $error = $_GET['err'];

// ============================================
// SECCIÓN ACTUAL
// ============================================
$section = $_GET['section'] ?? 'dashboard';
$allowed_sections = ['dashboard', 'users', 'plans', 'user_plans', 'api_keys', 'requests', 'monitor', 'analytics', 'alerts', 'settings'];
if (!in_array($section, $allowed_sections)) $section = 'dashboard';

// ============================================
// DATOS COMUNES PARA NAVEGACIÓN
// ============================================
$users = $pdo->query("SELECT id, username FROM users ORDER BY username")->fetchAll();
$plans = $pdo->query("SELECT id, name FROM plans ORDER BY name")->fetchAll();

// ============================================
// FUNCIONES AUXILIARES PARA EXPORTACIÓN CSV
// ============================================
function array_to_csv_download($array, $filename = "export.csv") {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $output = fopen('php://output', 'w');
    foreach ($array as $row) {
        fputcsv($output, $row);
    }
    fclose($output);
    exit;
}

// Si se solicita exportar CSV en analytics
if (isset($_GET['export_csv']) && $section === 'analytics') {
    $type = $_GET['type'] ?? 'requests';
    $from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
    $to   = $_GET['to'] ?? date('Y-m-d');
    
    if ($type === 'requests') {
        $stmt = $pdo->prepare("
            SELECT r.id, u.username, r.model, r.question, r.answer, r.created_at
            FROM api_requests r
            LEFT JOIN users u ON r.user_id = u.id
            WHERE DATE(r.created_at) BETWEEN ? AND ?
            ORDER BY r.created_at DESC
        ");
        $stmt->execute([$from, $to]);
        $data = $stmt->fetchAll();
        $csv = [['ID', 'Usuario', 'Modelo', 'Pregunta', 'Respuesta', 'Fecha']];
        foreach ($data as $row) {
            $csv[] = [
                $row['id'],
                $row['username'],
                $row['model'],
                substr($row['question'], 0, 100),
                substr($row['answer'], 0, 100),
                $row['created_at']
            ];
        }
        array_to_csv_download($csv, "requests_$from-to-$to.csv");
    } elseif ($type === 'users') {
        $stmt = $pdo->query("SELECT id, username, email, created_at FROM users ORDER BY id");
        $data = $stmt->fetchAll();
        $csv = [['ID', 'Usuario', 'Email', 'Fecha creación']];
        foreach ($data as $row) {
            $csv[] = [$row['id'], $row['username'], $row['email'], $row['created_at']];
        }
        array_to_csv_download($csv, "users.csv");
    }
}

// ============================================
// DASHBOARD: OBTENER KPIS
// ============================================
if ($section === 'dashboard') {
    // Usuarios activos hoy
    $active_users_today = $pdo->query("
        SELECT COUNT(DISTINCT user_id) FROM api_requests 
        WHERE DATE(created_at) = CURDATE()
    ")->fetchColumn() ?: 0;
    
    // Requests hoy
    $requests_today = $pdo->query("
        SELECT COUNT(*) FROM api_requests WHERE DATE(created_at) = CURDATE()
    ")->fetchColumn() ?: 0;
    
    // Requests este mes
    $requests_month = $pdo->query("
        SELECT COUNT(*) FROM api_requests 
        WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())
    ")->fetchColumn() ?: 0;
    
    // Tiempo promedio de respuesta hoy
    $avg_time = $pdo->query("
        SELECT AVG(total_time_ms) FROM api_requests 
        WHERE DATE(created_at) = CURDATE() AND total_time_ms IS NOT NULL
    ")->fetchColumn() ?: 0;
    
    // Alertas críticas no resueltas
    $critical_alerts = $pdo->query("
        SELECT COUNT(*) FROM alerts WHERE severity = 'critical' AND status = 'new'
    ")->fetchColumn() ?: 0;
    
    // Requests por hora últimas 24h para gráfica
    $requests_by_hour = $pdo->query("
        SELECT HOUR(created_at) as hour, COUNT(*) as count
        FROM api_requests
        WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        GROUP BY HOUR(created_at)
        ORDER BY hour
    ")->fetchAll();
    
    // Top 5 modelos
    $top_models = $pdo->query("
        SELECT model, COUNT(*) as count
        FROM api_requests
        WHERE model IS NOT NULL
        GROUP BY model
        ORDER BY count DESC
        LIMIT 5
    ")->fetchAll();
}

// ============================================
// ANALYTICS: DATOS PARA GRÁFICAS
// ============================================
if ($section === 'analytics') {
    $from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
    $to   = $_GET['to'] ?? date('Y-m-d');
    
    // Requests por día
    $requests_by_day = $pdo->prepare("
        SELECT DATE(created_at) as date, COUNT(*) as count
        FROM api_requests
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY DATE(created_at)
        ORDER BY date
    ");
    $requests_by_day->execute([$from, $to]);
    $requests_by_day = $requests_by_day->fetchAll();
    
    // Top usuarios
    $top_users = $pdo->prepare("
        SELECT u.username, COUNT(*) as count
        FROM api_requests r
        JOIN users u ON r.user_id = u.id
        WHERE DATE(r.created_at) BETWEEN ? AND ?
        GROUP BY r.user_id
        ORDER BY count DESC
        LIMIT 10
    ");
    $top_users->execute([$from, $to]);
    $top_users = $top_users->fetchAll();
    
    // Distribución por modelo
    $model_dist = $pdo->prepare("
        SELECT model, COUNT(*) as count
        FROM api_requests
        WHERE DATE(created_at) BETWEEN ? AND ? AND model IS NOT NULL
        GROUP BY model
        ORDER BY count DESC
    ");
    $model_dist->execute([$from, $to]);
    $model_dist = $model_dist->fetchAll();
}

// ============================================
// ALERTAS: OBTENER LISTA (simulada desde logs)
// ============================================
if ($section === 'alerts') {
    // Leer umbrales desde settings (o usar valores por defecto)
    $thresholds = [];
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('cpu_threshold','ram_threshold','disk_threshold','gpu_temp_threshold')");
    while ($row = $stmt->fetch()) {
        $thresholds[$row['setting_key']] = (int)$row['setting_value'];
    }
    $cpu_th = $thresholds['cpu_threshold'] ?? 80;
    $ram_th = $thresholds['ram_threshold'] ?? 85;
    $disk_th = $thresholds['disk_threshold'] ?? 90;
    $gpu_temp_th = $thresholds['gpu_temp_threshold'] ?? 85;
    
    // Leer logs del monitor para generar alertas (simulación)
    $alerts = [];
    $log_files = [
        'minutes' => __DIR__ . '/log_minutes.jsonl',
    ];
    if (file_exists($log_files['minutes'])) {
        $lines = file($log_files['minutes'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $lines = array_slice($lines, -100); // últimos 100 registros
        foreach ($lines as $line) {
            $entry = json_decode($line, true);
            if (!$entry) continue;
            
            $time = $entry['timestamp'] ?? '';
            $cpu = $entry['cpu_load_percent'] ?? 0;
            $ram = $entry['ram']['percent'] ?? 0;
            $disk = $entry['disk_nvme0n1p2']['percent'] ?? 0;
            $gpu_temp = isset($entry['gpus'][0]['temp_gpu_c']) ? $entry['gpus'][0]['temp_gpu_c'] : 0;
            
            if ($cpu > $cpu_th) {
                $alerts[] = ['time' => $time, 'type' => 'CPU', 'value' => $cpu, 'threshold' => $cpu_th, 'severity' => 'warning'];
            }
            if ($ram > $ram_th) {
                $alerts[] = ['time' => $time, 'type' => 'RAM', 'value' => $ram, 'threshold' => $ram_th, 'severity' => 'warning'];
            }
            if ($disk > $disk_th) {
                $alerts[] = ['time' => $time, 'type' => 'DISK', 'value' => $disk, 'threshold' => $disk_th, 'severity' => 'critical'];
            }
            if ($gpu_temp > $gpu_temp_th) {
                $alerts[] = ['time' => $time, 'type' => 'GPU Temp', 'value' => $gpu_temp, 'threshold' => $gpu_temp_th, 'severity' => 'critical'];
            }
        }
        // Ordenar por tiempo descendente
        usort($alerts, function($a, $b) {
            return strtotime($b['time']) - strtotime($a['time']);
        });
    }
}

// ============================================
// CONFIGURACIÓN: CARGAR VALORES ACTUALES
// ============================================
if ($section === 'settings') {
    $settings = [];
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
    while ($row = $stmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= $_COOKIE['theme'] ?? 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ollama API Admin - <?= ucfirst($section) ?></title>
    <link rel="stylesheet" href="admin.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<div class="admin-header">
    <div class="title">Ollama API Admin</div>
    <div class="user-info">
        <?php
        $lang = $_COOKIE['lang'] ?? 'es';
        $theme = $_COOKIE['theme'] ?? 'light';
        ?>
        <select id="langSelector" onchange="changeLang(this.value)">
            <option value="es" <?= $lang == 'es' ? 'selected' : '' ?>>🇪🇸 Español</option>
            <option value="en" <?= $lang == 'en' ? 'selected' : '' ?>>🇬🇧 English</option>
        </select>
        <button onclick="toggleTheme()" class="theme-toggle">🌓</button>
        <button onclick="toggleSidebar()" class="sidebar-toggle">☰</button>
        <span class="username"><?= html_escape($_SESSION['admin_username']) ?></span>
        <a href="?logout=1" class="logout">Salir</a>
    </div>
</div>
<div class="admin-container <?= isset($_COOKIE['sidebar_collapsed']) && $_COOKIE['sidebar_collapsed'] === 'true' ? 'sidebar-collapsed' : '' ?>">
    <div class="admin-sidebar">
        <a href="?section=dashboard" class="<?= $section === 'dashboard' ? 'active' : '' ?>">
            <span class="icon">📊</span> <span>Dashboard</span>
        </a>
        <a href="?section=users" class="<?= $section === 'users' ? 'active' : '' ?>">
            <span class="icon">👥</span> <span>Usuarios</span>
        </a>
        <a href="?section=plans" class="<?= $section === 'plans' ? 'active' : '' ?>">
            <span class="icon">📋</span> <span>Planes</span>
        </a>
        <a href="?section=user_plans" class="<?= $section === 'user_plans' ? 'active' : '' ?>">
            <span class="icon">📌</span> <span>Asignaciones</span>
        </a>
        <a href="?section=api_keys" class="<?= $section === 'api_keys' ? 'active' : '' ?>">
            <span class="icon">🔑</span> <span>API Keys</span>
        </a>
        <a href="?section=requests" class="<?= $section === 'requests' ? 'active' : '' ?>">
            <span class="icon">📨</span> <span>Peticiones</span>
        </a>
        <a href="?section=monitor" class="<?= $section === 'monitor' ? 'active' : '' ?>">
            <span class="icon">📡</span> <span>Monitor</span>
        </a>
        <a href="?section=analytics" class="<?= $section === 'analytics' ? 'active' : '' ?>">
            <span class="icon">📈</span> <span>Analytics</span>
        </a>
        <a href="?section=alerts" class="<?= $section === 'alerts' ? 'active' : '' ?>">
            <span class="icon">⚠️</span> <span>Alertas</span>
            <?php if ($critical_alerts ?? 0 > 0): ?>
                <span class="badge"><?= $critical_alerts ?></span>
            <?php endif; ?>
        </a>
        <a href="?section=settings" class="<?= $section === 'settings' ? 'active' : '' ?>">
            <span class="icon">⚙️</span> <span>Configuración</span>
        </a>
    </div>
    <div class="admin-content">
        <?php if ($message): ?>
            <div class="alert success"><?= html_escape($message) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert error"><?= html_escape($error) ?></div>
        <?php endif; ?>
        
        <!-- ========== DASHBOARD ========== -->
        <?php if ($section === 'dashboard'): ?>
            <h1>Dashboard</h1>
            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-icon">👥</div>
                    <div class="kpi-value"><?= $active_users_today ?></div>
                    <div class="kpi-label">Usuarios activos hoy</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon">📊</div>
                    <div class="kpi-value"><?= number_format($requests_today) ?></div>
                    <div class="kpi-label">Requests hoy</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon">🗓️</div>
                    <div class="kpi-value"><?= number_format($requests_month) ?></div>
                    <div class="kpi-label">Requests este mes</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon">⏱️</div>
                    <div class="kpi-value"><?= round($avg_time, 2) ?> ms</div>
                    <div class="kpi-label">Tiempo medio</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon">⚠️</div>
                    <div class="kpi-value"><?= $critical_alerts ?></div>
                    <div class="kpi-label">Alertas críticas</div>
                </div>
            </div>
            
            <div class="charts-grid">
                <div class="chart-card">
                    <h3>Requests por hora (últimas 24h)</h3>
                    <canvas id="chartRequestsHour"></canvas>
                </div>
                <div class="chart-card">
                    <h3>Top 5 modelos</h3>
                    <canvas id="chartTopModels"></canvas>
                </div>
            </div>
            
            <script>
                const requestsHourData = <?= json_encode($requests_by_hour) ?>;
                const topModelsData = <?= json_encode($top_models) ?>;
                
                new Chart(document.getElementById('chartRequestsHour'), {
                    type: 'line',
                    data: {
                        labels: requestsHourData.map(d => d.hour + ':00'),
                        datasets: [{
                            label: 'Requests',
                            data: requestsHourData.map(d => d.count),
                            borderColor: 'rgb(75, 192, 192)',
                            tension: 0.1
                        }]
                    }
                });
                
                new Chart(document.getElementById('chartTopModels'), {
                    type: 'bar',
                    data: {
                        labels: topModelsData.map(d => d.model),
                        datasets: [{
                            label: 'Usos',
                            data: topModelsData.map(d => d.count),
                            backgroundColor: 'rgba(54, 162, 235, 0.5)'
                        }]
                    }
                });
            </script>
            
        <!-- ========== USUARIOS ========== -->
        <?php elseif ($section === 'users'): ?>
            <h1>Usuarios</h1>
            <form method="post" class="form-inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_user">
                <input type="hidden" name="section" value="users">
                <strong>Añadir usuario:</strong>
                <label>Usuario <input type="text" name="username" required></label>
                <label>Contraseña <input type="text" name="password" required></label>
                <label>Email <input type="email" name="email"></label>
                <label>Rol 
                    <select name="role">
                        <option value="admin">Admin</option>
                        <option value="viewer">Viewer</option>
                    </select>
                </label>
                <label><input type="checkbox" name="is_active" checked> Activo</label>
                <button type="submit" class="button">Añadir</button>
            </form>
            
            <table class="table-responsive">
                <thead>
                    <tr>
                        <th>ID</th><th>Usuario</th><th>Contraseña</th><th>Email</th><th>Rol</th><th>Activo</th><th>Creado</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $users_all = $pdo->query("SELECT * FROM users ORDER BY id")->fetchAll();
                foreach ($users_all as $u): ?>
                    <tr>
                        <form method="post">
                            <td><?= $u['id'] ?>
                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="section" value="users">
                            </td>
                            <td><input type="text" name="username" value="<?= html_escape($u['username']) ?>"></td>
                            <td><input type="text" name="password" value="<?= html_escape($u['password']) ?>"></td>
                            <td><input type="email" name="email" value="<?= html_escape($u['email']) ?>"></td>
                            <td>
                                <select name="role">
                                    <option value="admin" <?= $u['role'] == 'admin' ? 'selected' : '' ?>>Admin</option>
                                    <option value="viewer" <?= $u['role'] == 'viewer' ? 'selected' : '' ?>>Viewer</option>
                                </select>
                            </td>
                            <td><input type="checkbox" name="is_active" <?= $u['is_active'] ? 'checked' : '' ?>></td>
                            <td><?= $u['created_at'] ?></td>
                            <td>
                                <button type="submit" name="action" value="update_user" class="button secondary">Guardar</button>
                                <button type="submit" name="action" value="delete_user" class="button danger" onclick="return confirm('¿Eliminar usuario?')">Eliminar</button>
                            </td>
                        </form>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            
        <!-- ========== PLANES ========== -->
        <?php elseif ($section === 'plans'): ?>
            <h1>Planes</h1>
            <form method="post" class="form-inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_plan">
                <input type="hidden" name="section" value="plans">
                <strong>Añadir plan:</strong>
                <label>Nombre <input type="text" name="name" required></label>
                <label>Descripción <input type="text" name="description"></label>
                <label>Queries/hora <input type="number" name="queries_per_hour" value="100"></label>
                <label><input type="checkbox" name="is_active" checked> Activo</label>
                <button type="submit" class="button">Añadir</button>
            </form>
            
            <table class="table-responsive">
                <thead>
                    <tr>
                        <th>ID</th><th>Nombre</th><th>Descripción</th><th>Queries/hora</th><th>Activo</th><th>Creado</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $plans_all = $pdo->query("SELECT * FROM plans ORDER BY id")->fetchAll();
                foreach ($plans_all as $p): ?>
                    <tr>
                        <form method="post">
                            <td><?= $p['id'] ?>
                                <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="section" value="plans">
                            </td>
                            <td><input type="text" name="name" value="<?= html_escape($p['name']) ?>"></td>
                            <td><input type="text" name="description" value="<?= html_escape($p['description']) ?>"></td>
                            <td><input type="number" name="queries_per_hour" value="<?= $p['queries_per_hour'] ?>"></td>
                            <td><input type="checkbox" name="is_active" <?= $p['is_active'] ? 'checked' : '' ?>></td>
                            <td><?= $p['created_at'] ?></td>
                            <td>
                                <button type="submit" name="action" value="update_plan" class="button secondary">Guardar</button>
                                <button type="submit" name="action" value="delete_plan" class="button danger" onclick="return confirm('¿Eliminar plan?')">Eliminar</button>
                            </td>
                        </form>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            
        <!-- ========== USER PLANS ========== -->
        <?php elseif ($section === 'user_plans'): ?>
            <h1>Asignaciones de Planes</h1>
            <form method="post" class="form-inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_user_plan">
                <input type="hidden" name="section" value="user_plans">
                <strong>Asignar plan a usuario:</strong>
                <label>Usuario 
                    <select name="user_id">
                        <?php foreach ($users as $u): ?>
                            <option value="<?= $u['id'] ?>"><?= html_escape($u['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Plan 
                    <select name="plan_id">
                        <?php foreach ($plans as $p): ?>
                            <option value="<?= $p['id'] ?>"><?= html_escape($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><input type="checkbox" name="is_active" checked> Activo</label>
                <button type="submit" class="button">Asignar</button>
            </form>
            
            <table class="table-responsive">
                <thead>
                    <tr>
                        <th>ID</th><th>Usuario</th><th>Plan</th><th>Inicio</th><th>Expira</th><th>Activo</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $ups = $pdo->query("
                    SELECT up.*, u.username, p.name as plan_name
                    FROM user_plans up
                    JOIN users u ON up.user_id = u.id
                    JOIN plans p ON up.plan_id = p.id
                    ORDER BY up.id
                ")->fetchAll();
                foreach ($ups as $up): ?>
                    <tr>
                        <form method="post">
                            <td><?= $up['id'] ?>
                                <input type="hidden" name="id" value="<?= $up['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="section" value="user_plans">
                            </td>
                            <td>
                                <select name="user_id">
                                    <?php foreach ($users as $u): ?>
                                        <option value="<?= $u['id'] ?>" <?= $u['id'] == $up['user_id'] ? 'selected' : '' ?>><?= html_escape($u['username']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select name="plan_id">
                                    <?php foreach ($plans as $p): ?>
                                        <option value="<?= $p['id'] ?>" <?= $p['id'] == $up['plan_id'] ? 'selected' : '' ?>><?= html_escape($p['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="started_at" value="<?= $up['started_at'] ?>" placeholder="YYYY-MM-DD HH:MM:SS"></td>
                            <td><input type="text" name="expires_at" value="<?= $up['expires_at'] ?>" placeholder="YYYY-MM-DD HH:MM:SS"></td>
                            <td><input type="checkbox" name="is_active" <?= $up['is_active'] ? 'checked' : '' ?>></td>
                            <td>
                                <button type="submit" name="action" value="update_user_plan" class="button secondary">Guardar</button>
                                <button type="submit" name="action" value="delete_user_plan" class="button danger" onclick="return confirm('¿Eliminar asignación?')">Eliminar</button>
                            </td>
                        </form>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            
        <!-- ========== API KEYS ========== -->
        <?php elseif ($section === 'api_keys'): ?>
            <h1>Claves API</h1>
            <form method="post" class="form-inline">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_api_key">
                <input type="hidden" name="section" value="api_keys">
                <strong>Generar nueva clave:</strong>
                <label>Usuario 
                    <select name="user_id">
                        <?php foreach ($users as $u): ?>
                            <option value="<?= $u['id'] ?>"><?= html_escape($u['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Descripción <input type="text" name="description"></label>
                <button type="submit" class="button">Generar</button>
            </form>
            
            <table class="table-responsive">
                <thead>
                    <tr>
                        <th>ID</th><th>Usuario</th><th>API Key</th><th>Descripción</th><th>Activa</th><th>Creada</th><th>Último uso</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $keys = $pdo->query("
                    SELECT ak.*, u.username
                    FROM api_keys ak
                    JOIN users u ON ak.user_id = u.id
                    ORDER BY ak.id
                ")->fetchAll();
                foreach ($keys as $k): ?>
                    <tr>
                        <form method="post">
                            <td><?= $k['id'] ?>
                                <input type="hidden" name="id" value="<?= $k['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="section" value="api_keys">
                            </td>
                            <td><?= html_escape($k['username']) ?></td>
                            <td><code><?= html_escape($k['api_key']) ?></code></td>
                            <td><input type="text" name="description" value="<?= html_escape($k['description']) ?>"></td>
                            <td><input type="checkbox" name="is_active" <?= $k['is_active'] ? 'checked' : '' ?>></td>
                            <td><?= $k['created_at'] ?></td>
                            <td><?= $k['last_used_at'] ?? '-' ?></td>
                            <td>
                                <button type="submit" name="action" value="update_api_key" class="button secondary">Guardar</button>
                                <button type="submit" name="action" value="delete_api_key" class="button danger" onclick="return confirm('¿Eliminar clave?')">Eliminar</button>
                            </td>
                        </form>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            
        <!-- ========== REQUESTS ========== -->
        <?php elseif ($section === 'requests'): ?>
            <h1>Peticiones</h1>
            
            <?php
            // Paginación y filtros
            $page = max(1, (int)($_GET['page'] ?? 1));
            $offset = ($page - 1) * ITEMS_PER_PAGE;
            
            $search = $_GET['q'] ?? '';
            $user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
            $model = $_GET['model'] ?? '';
            $date_from = $_GET['date_from'] ?? '';
            $date_to = $_GET['date_to'] ?? '';
            
            $where = [];
            $params = [];
            if ($search) {
                $where[] = "(question LIKE ? OR answer LIKE ?)";
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            if ($user_id > 0) {
                $where[] = "user_id = ?";
                $params[] = $user_id;
            }
            if ($model) {
                $where[] = "model = ?";
                $params[] = $model;
            }
            if ($date_from) {
                $where[] = "DATE(created_at) >= ?";
                $params[] = $date_from;
            }
            if ($date_to) {
                $where[] = "DATE(created_at) <= ?";
                $params[] = $date_to;
            }
            $where_clause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            
            // Total de registros para paginación
            $total = $pdo->prepare("SELECT COUNT(*) FROM api_requests $where_clause");
            $total->execute($params);
            $total = $total->fetchColumn();
            
            $requests = $pdo->prepare("
                SELECT r.*, u.username
                FROM api_requests r
                LEFT JOIN users u ON r.user_id = u.id
                $where_clause
                ORDER BY r.id DESC
                LIMIT ? OFFSET ?
            ");
            $params[] = ITEMS_PER_PAGE;
            $params[] = $offset;
            $requests->execute($params);
            $requests = $requests->fetchAll();
            ?>
            
            <form method="get" class="filters-form">
                <input type="hidden" name="section" value="requests">
                <div class="filter-group">
                    <label>Buscar</label>
                    <input type="text" name="q" value="<?= html_escape($search) ?>" placeholder="Texto en pregunta/respuesta">
                </div>
                <div class="filter-group">
                    <label>Usuario</label>
                    <select name="user_id">
                        <option value="0">Todos</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= $u['id'] ?>" <?= $user_id == $u['id'] ? 'selected' : '' ?>><?= html_escape($u['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Modelo</label>
                    <input type="text" name="model" value="<?= html_escape($model) ?>" placeholder="ej: llama2">
                </div>
                <div class="filter-group">
                    <label>Desde</label>
                    <input type="date" name="date_from" value="<?= html_escape($date_from) ?>">
                </div>
                <div class="filter-group">
                    <label>Hasta</label>
                    <input type="date" name="date_to" value="<?= html_escape($date_to) ?>">
                </div>
                <button type="submit" class="button">Filtrar</button>
            </form>
            
            <p class="small">Mostrando <?= count($requests) ?> de <?= $total ?> registros.</p>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th><th>Usuario</th><th>Modelo</th><th>Pregunta</th><th>Respuesta</th><th>Fecha</th><th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($requests as $r): ?>
                        <tr>
                            <form method="post">
                                <td><?= $r['id'] ?>
                                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="section" value="requests">
                                </td>
                                <td><?= html_escape($r['username'] ?? 'N/A') ?></td>
                                <td><input type="text" name="model" value="<?= html_escape($r['model']) ?>" size="10"></td>
                                <td><textarea name="question" rows="2"><?= html_escape($r['question']) ?></textarea></td>
                                <td><textarea name="answer" rows="2"><?= html_escape($r['answer']) ?></textarea></td>
                                <td><?= $r['created_at'] ?></td>
                                <td>
                                    <button type="submit" name="action" value="update_request" class="button secondary">Guardar</button>
                                    <button type="submit" name="action" value="delete_request" class="button danger" onclick="return confirm('¿Eliminar?')">Eliminar</button>
                                </td>
                            </form>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Paginación -->
            <?php if ($total > ITEMS_PER_PAGE): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= ceil($total / ITEMS_PER_PAGE); $i++): ?>
                        <a href="?section=requests&page=<?= $i ?>&q=<?= urlencode($search) ?>&user_id=<?= $user_id ?>&model=<?= urlencode($model) ?>&date_from=<?= urlencode($date_from) ?>&date_to=<?= urlencode($date_to) ?>" class="<?= $i == $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
            
        <!-- ========== MONITOR (mejorado) ========== -->
        <?php elseif ($section === 'monitor'): ?>
            <h1>Monitor del Sistema</h1>
            
            <?php
            // Leer logs y mostrar gráficas (código similar al original pero con selector de rango)
            $scale = $_GET['scale'] ?? 'minutes';
            $allowed_scales = ['minutes', 'hours', 'weeks', 'months'];
            if (!in_array($scale, $allowed_scales)) $scale = 'minutes';
            
            $logFiles = [
                'minutes' => __DIR__ . '/log_minutes.jsonl',
                'hours'   => __DIR__ . '/log_hours.jsonl',
                'weeks'   => __DIR__ . '/log_weeks.jsonl',
                'months'  => __DIR__ . '/log_months.jsonl',
            ];
            
            $monitor_data = [
                'labels' => [], 'cpu' => [], 'ram' => [], 'gpu' => [], 'gpu_mem' => [], 'disk' => [], 'gpu_temp' => [], 'disk_temp' => []
            ];
            
            if (file_exists($logFiles[$scale])) {
                $lines = file($logFiles[$scale], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                $lines = array_slice($lines, -120); // últimos 120 puntos
                foreach ($lines as $line) {
                    $entry = json_decode($line, true);
                    if (!$entry) continue;
                    
                    $ts = $entry['timestamp'] ?? '';
                    try {
                        $dt = new DateTime($ts);
                        $label = $dt->format($scale === 'minutes' ? 'H:i:s' : ($scale === 'hours' ? 'd-m H:i' : ($scale === 'weeks' ? 'W' : 'Y-m')));
                    } catch (Exception $e) {
                        $label = $ts;
                    }
                    
                    $monitor_data['labels'][] = $label;
                    $monitor_data['cpu'][] = $entry['cpu_load_percent'] ?? null;
                    $monitor_data['ram'][] = $entry['ram']['percent'] ?? null;
                    
                    if (!empty($entry['gpus'])) {
                        $gpu = $entry['gpus'][0];
                        $monitor_data['gpu'][] = $gpu['util_gpu_percent'] ?? null;
                        $monitor_data['gpu_mem'][] = $gpu['mem_percent'] ?? null;
                        $monitor_data['gpu_temp'][] = $gpu['temp_gpu_c'] ?? null;
                    } else {
                        $monitor_data['gpu'][] = null;
                        $monitor_data['gpu_mem'][] = null;
                        $monitor_data['gpu_temp'][] = null;
                    }
                    
                    $disk = $entry['disk_nvme0n1p2'] ?? [];
                    $monitor_data['disk'][] = $disk['percent'] ?? null;
                    $monitor_data['disk_temp'][] = $disk['temp_c'] ?? null;
                }
            }
            ?>
            
            <div class="scale-selector">
                <a href="?section=monitor&scale=minutes" class="scale-btn <?= $scale == 'minutes' ? 'active' : '' ?>">Minutos</a>
                <a href="?section=monitor&scale=hours" class="scale-btn <?= $scale == 'hours' ? 'active' : '' ?>">Horas</a>
                <a href="?section=monitor&scale=weeks" class="scale-btn <?= $scale == 'weeks' ? 'active' : '' ?>">Semanas</a>
                <a href="?section=monitor&scale=months" class="scale-btn <?= $scale == 'months' ? 'active' : '' ?>">Meses</a>
            </div>
            
            <div class="charts-grid">
                <div class="chart-card">
                    <h3>CPU %</h3>
                    <canvas id="chartCpu"></canvas>
                </div>
                <div class="chart-card">
                    <h3>RAM %</h3>
                    <canvas id="chartRam"></canvas>
                </div>
                <div class="chart-card">
                    <h3>GPU %</h3>
                    <canvas id="chartGpu"></canvas>
                </div>
                <div class="chart-card">
                    <h3>GPU Mem %</h3>
                    <canvas id="chartGpuMem"></canvas>
                </div>
                <div class="chart-card">
                    <h3>Disk %</h3>
                    <canvas id="chartDisk"></canvas>
                </div>
                <div class="chart-card">
                    <h3>GPU Temp °C</h3>
                    <canvas id="chartGpuTemp"></canvas>
                </div>
                <div class="chart-card">
                    <h3>Disk Temp °C</h3>
                    <canvas id="chartDiskTemp"></canvas>
                </div>
            </div>
            
            <script>
                const monitor = <?= json_encode($monitor_data) ?>;
                
                function createChart(id, label, data, color) {
                    new Chart(document.getElementById(id), {
                        type: 'line',
                        data: {
                            labels: monitor.labels,
                            datasets: [{
                                label: label,
                                data: data,
                                borderColor: color,
                                backgroundColor: 'rgba(0,0,0,0)',
                                tension: 0.2,
                                pointRadius: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: { y: { beginAtZero: true } }
                        }
                    });
                }
                
                createChart('chartCpu', 'CPU %', monitor.cpu, 'rgb(54, 162, 235)');
                createChart('chartRam', 'RAM %', monitor.ram, 'rgb(75, 192, 192)');
                createChart('chartGpu', 'GPU %', monitor.gpu, 'rgb(255, 99, 132)');
                createChart('chartGpuMem', 'GPU Mem %', monitor.gpu_mem, 'rgb(255, 159, 64)');
                createChart('chartDisk', 'Disk %', monitor.disk, 'rgb(153, 102, 255)');
                createChart('chartGpuTemp', 'GPU Temp °C', monitor.gpu_temp, 'rgb(201, 203, 207)');
                createChart('chartDiskTemp', 'Disk Temp °C', monitor.disk_temp, 'rgb(140, 86, 75)');
            </script>
            
        <!-- ========== ANALYTICS (nuevo) ========== -->
        <?php elseif ($section === 'analytics'): ?>
            <h1>Analytics de Uso</h1>
            
            <form method="get" class="filters-form">
                <input type="hidden" name="section" value="analytics">
                <div class="filter-group">
                    <label>Desde</label>
                    <input type="date" name="from" value="<?= html_escape($from) ?>" required>
                </div>
                <div class="filter-group">
                    <label>Hasta</label>
                    <input type="date" name="to" value="<?= html_escape($to) ?>" required>
                </div>
                <button type="submit" class="button">Actualizar</button>
                <a href="?section=analytics&export_csv=1&type=requests&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>" class="button secondary">Exportar CSV</a>
            </form>
            
            <div class="charts-grid">
                <div class="chart-card">
                    <h3>Requests por día</h3>
                    <canvas id="chartRequestsDay"></canvas>
                </div>
                <div class="chart-card">
                    <h3>Top 10 usuarios</h3>
                    <canvas id="chartTopUsers"></canvas>
                </div>
                <div class="chart-card">
                    <h3>Distribución por modelo</h3>
                    <canvas id="chartModelDist"></canvas>
                </div>
            </div>
            
            <script>
                const requestsDay = <?= json_encode($requests_by_day) ?>;
                const topUsers = <?= json_encode($top_users) ?>;
                const modelDist = <?= json_encode($model_dist) ?>;
                
                new Chart(document.getElementById('chartRequestsDay'), {
                    type: 'line',
                    data: {
                        labels: requestsDay.map(d => d.date),
                        datasets: [{
                            label: 'Requests',
                            data: requestsDay.map(d => d.count),
                            borderColor: 'rgb(75, 192, 192)',
                            fill: false
                        }]
                    }
                });
                
                new Chart(document.getElementById('chartTopUsers'), {
                    type: 'bar',
                    data: {
                        labels: topUsers.map(u => u.username),
                        datasets: [{
                            label: 'Requests',
                            data: topUsers.map(u => u.count),
                            backgroundColor: 'rgba(54, 162, 235, 0.5)'
                        }]
                    },
                    options: { indexAxis: 'y' }
                });
                
                new Chart(document.getElementById('chartModelDist'), {
                    type: 'pie',
                    data: {
                        labels: modelDist.map(m => m.model),
                        datasets: [{
                            data: modelDist.map(m => m.count),
                            backgroundColor: ['#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF']
                        }]
                    }
                });
            </script>
            
        <!-- ========== ALERTAS ========== -->
        <?php elseif ($section === 'alerts'): ?>
            <h1>Alertas del Sistema</h1>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Valor</th>
                            <th>Umbral</th>
                            <th>Severidad</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($alerts)): ?>
                            <tr><td colspan="5" class="text-center">No hay alertas recientes.</td></tr>
                        <?php else: ?>
                            <?php foreach ($alerts as $a): ?>
                                <tr class="alert-<?= $a['severity'] ?>">
                                    <td><?= html_escape($a['time']) ?></td>
                                    <td><?= html_escape($a['type']) ?></td>
                                    <td><?= round($a['value'], 1) ?></td>
                                    <td><?= $a['threshold'] ?></td>
                                    <td><span class="badge <?= $a['severity'] ?>"><?= ucfirst($a['severity']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
        <!-- ========== CONFIGURACIÓN ========== -->
        <?php elseif ($section === 'settings'): ?>
            <h1>Configuración</h1>
            
            <form method="post" class="form-vertical">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="save_settings">
                <input type="hidden" name="section" value="settings">
                
                <fieldset>
                    <legend>Umbrales de alerta</legend>
                    
                    <div class="form-group">
                        <label>CPU % máximo:</label>
                        <input type="number" name="cpu_threshold" value="<?= $settings['cpu_threshold'] ?? 80 ?>" min="0" max="100">
                    </div>
                    
                    <div class="form-group">
                        <label>RAM % máximo:</label>
                        <input type="number" name="ram_threshold" value="<?= $settings['ram_threshold'] ?? 85 ?>" min="0" max="100">
                    </div>
                    
                    <div class="form-group">
                        <label>Disco % máximo:</label>
                        <input type="number" name="disk_threshold" value="<?= $settings['disk_threshold'] ?? 90 ?>" min="0" max="100">
                    </div>
                    
                    <div class="form-group">
                        <label>GPU temperatura máxima (°C):</label>
                        <input type="number" name="gpu_temp_threshold" value="<?= $settings['gpu_temp_threshold'] ?? 85 ?>" min="0" max="120">
                    </div>
                    
                    <button type="submit" class="button">Guardar configuración</button>
                </fieldset>
            </form>
            
        <?php endif; ?>
    </div>
</div>

<script>
function toggleTheme() {
    const html = document.documentElement;
    const current = html.getAttribute('data-theme');
    const newTheme = current === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', newTheme);
    document.cookie = `theme=${newTheme};path=/;max-age=31536000`;
}

function toggleSidebar() {
    const container = document.querySelector('.admin-container');
    container.classList.toggle('sidebar-collapsed');
    const collapsed = container.classList.contains('sidebar-collapsed');
    document.cookie = `sidebar_collapsed=${collapsed};path=/;max-age=31536000`;
}

function changeLang(lang) {
    document.cookie = `lang=${lang};path=/;max-age=31536000`;
    location.reload();
}
</script>
</body>
</html>