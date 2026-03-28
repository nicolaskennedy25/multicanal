-- =====================================================
-- SISTEMA MULTICANAL - Esquema de Base de Datos
-- Archivo: sql/schema.sql
-- =====================================================

CREATE DATABASE IF NOT EXISTS multicanal_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE multicanal_db;

-- Tabla de usuarios que recibirán notificaciones
CREATE TABLE IF NOT EXISTS usuarios (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  nombre      VARCHAR(100) NOT NULL,
  email       VARCHAR(255) NOT NULL UNIQUE,
  telefono    VARCHAR(20),            -- Número para SMS (formato E.164)
  push_token  VARCHAR(512),           -- Token dispositivo Push
  activo      TINYINT(1) DEFAULT 1,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Historial de todas las notificaciones enviadas
CREATE TABLE IF NOT EXISTS notificaciones (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id      INT NOT NULL,
  canal           ENUM('email','sms','push') NOT NULL,
  asunto          VARCHAR(255),
  mensaje         TEXT NOT NULL,
  estado          ENUM('pendiente','enviado','fallido','fallback') DEFAULT 'pendiente',
  intentos        INT DEFAULT 0,
  canal_fallback  VARCHAR(50),   -- Canal alternativo usado si hubo fallback
  error_msg       TEXT,          -- Detalle del error si falló
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  sent_at         TIMESTAMP NULL,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Estado persistente de los Circuit Breakers por canal
CREATE TABLE IF NOT EXISTS circuit_breakers (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  canal         VARCHAR(50) NOT NULL UNIQUE,
  estado        ENUM('CLOSED','OPEN','HALF_OPEN') DEFAULT 'CLOSED',
  failure_count INT DEFAULT 0,
  last_failure  TIMESTAMP NULL,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Datos de prueba
INSERT INTO usuarios (nombre, email, telefono, push_token) VALUES
  ('Ana García',  'ana@ejemplo.com',  '+521234567890', 'token_ana_push_123'),
  ('Luis Torres', 'luis@ejemplo.com', '+529876543210', 'token_luis_push_456');

-- Inicializar Circuit Breakers en estado CLOSED
INSERT INTO circuit_breakers (canal) VALUES ('email'), ('sms'), ('push');
