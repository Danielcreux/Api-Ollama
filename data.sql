-- ============================================
-- Base de datos: ollama2
-- ============================================
CREATE DATABASE IF NOT EXISTS ollama2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ollama2;

-- ============================================
-- Tabla: users (usuarios del sistema)
-- ============================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,  -- En producción usar hash
    email VARCHAR(100),
    role ENUM('admin', 'viewer') DEFAULT 'viewer',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP NULL,
    total_tokens_used BIGINT DEFAULT 0,
    stripe_customer_id VARCHAR(100) NULL
);

-- ============================================
-- Tabla: plans (planes de suscripción)
-- ============================================
CREATE TABLE IF NOT EXISTS plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    description TEXT,
    queries_per_hour INT DEFAULT 60,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================
-- Tabla: user_plans (asignación de planes a usuarios)
-- ============================================
CREATE TABLE IF NOT EXISTS user_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    plan_id INT NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
);

-- ============================================
-- Tabla: api_keys (claves API de usuarios)
-- ============================================
CREATE TABLE IF NOT EXISTS api_keys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    api_key VARCHAR(64) NOT NULL UNIQUE,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_used_at TIMESTAMP NULL,
    last_used_ip VARCHAR(45) NULL,
    total_requests INT DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- Tabla: api_requests (registro de peticiones a la API)
-- ============================================
CREATE TABLE IF NOT EXISTS api_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    api_key_id INT NOT NULL,
    model VARCHAR(50),
    question TEXT,
    answer TEXT,
    tokens_prompt INT DEFAULT 0,
    tokens_completion INT DEFAULT 0,
    total_time_ms INT DEFAULT 0,
    ttft_ms INT DEFAULT 0,          -- time to first token
    http_code INT DEFAULT 200,
    error_message TEXT NULL,
    request_headers TEXT NULL,
    response_headers TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE
);

-- ============================================
-- Tabla: alerts (alertas del sistema)
-- ============================================
CREATE TABLE IF NOT EXISTS alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type ENUM('system', 'usage', 'security') NOT NULL,
    severity ENUM('critical', 'warning', 'info') NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    status ENUM('new', 'acknowledged', 'resolved') DEFAULT 'new',
    user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_severity (severity)
);

-- ============================================
-- Tabla: audit_logs (registro de acciones administrativas)
-- ============================================
CREATE TABLE IF NOT EXISTS audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    username VARCHAR(100),
    action ENUM('LOGIN', 'LOGOUT', 'CREATE', 'UPDATE', 'DELETE', 'VIEW') NOT NULL,
    entity VARCHAR(50) NOT NULL,
    entity_id INT NULL,
    old_value TEXT,
    new_value TEXT,
    ip_address VARCHAR(45) NOT NULL,
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_action (action),
    INDEX idx_entity (entity),
    INDEX idx_created (created_at)
);

-- ============================================
-- Tabla: ai_models (modelos de IA disponibles)
-- ============================================
CREATE TABLE IF NOT EXISTS ai_models (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    size BIGINT,
    parameters VARCHAR(50),
    format VARCHAR(20),
    quantization VARCHAR(50),
    digest VARCHAR(255),
    is_available BOOLEAN DEFAULT TRUE,
    allow_public BOOLEAN DEFAULT FALSE,
    pulled_at TIMESTAMP NULL,
    last_used_at TIMESTAMP NULL,
    total_requests INT DEFAULT 0,
    total_tokens_prompt BIGINT DEFAULT 0,
    total_tokens_completion BIGINT DEFAULT 0,
    INDEX idx_name (name),
    INDEX idx_available (is_available)
);

-- ============================================
-- Tabla: billing_transactions (transacciones de facturación)
-- ============================================
CREATE TABLE IF NOT EXISTS billing_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    plan_id INT NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) DEFAULT 'EUR',
    status ENUM('pending', 'paid', 'failed', 'refunded') DEFAULT 'pending',
    payment_method VARCHAR(50),
    transaction_id VARCHAR(100),
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    paid_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_status (status),
    INDEX idx_created (created_at)
);

-- ============================================
-- Tabla: system_settings (configuración del sistema)
-- ============================================
CREATE TABLE IF NOT EXISTS system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT,
    setting_type ENUM('string', 'int', 'bool', 'json') DEFAULT 'string',
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ============================================
-- Tabla: login_attempts (intentos de login fallidos para rate limiting)
-- ============================================
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    username VARCHAR(100),
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip (ip_address),
    INDEX idx_attempted (attempted_at)
);

-- ============================================
-- DATOS DE EJEMPLO (opcional)
-- ============================================

-- Insertar usuario administrador por defecto (contraseña: admin123)
-- NOTA: En producción usar hash de contraseña
INSERT INTO users (username, password, email, role, is_active) 
VALUES ('admin', 'admin123', 'admin@localhost', 'admin', 1);

-- Insertar algunos planes de ejemplo
INSERT INTO plans (name, description, queries_per_hour, is_active) VALUES
('Free', 'Plan gratuito con límite bajo', 10, 1),
('Basic', 'Plan básico para uso personal', 60, 1),
('Pro', 'Plan profesional para equipos', 300, 1),
('Enterprise', 'Plan empresarial sin límites', 1000, 1);

-- Asignar el plan 'Pro' al usuario admin
INSERT INTO user_plans (user_id, plan_id, is_active) VALUES (1, 3, 1);

-- Insertar configuración por defecto
INSERT INTO system_settings (setting_key, setting_value, setting_type, description) VALUES
('cpu_threshold', '80', 'int', 'Umbral de alerta para CPU (%)'),
('ram_threshold', '85', 'int', 'Umbral de alerta para RAM (%)'),
('disk_threshold', '90', 'int', 'Umbral de alerta para Disco (%)'),
('gpu_temp_threshold', '85', 'int', 'Umbral de alerta para temperatura GPU (°C)');

-- Insertar algunos modelos de ejemplo
INSERT INTO ai_models (name, size, parameters, format, is_available) VALUES
('llama2:7b', 3791650816, '7B', 'gguf', 1),
('mistral:7b', 4100388864, '7B', 'gguf', 1),
('codellama:13b', 7685193728, '13B', 'gguf', 1);

-- ============================================
-- FIN DEL SCRIPT
-- ============================================