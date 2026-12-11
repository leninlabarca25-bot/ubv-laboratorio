-- ============================================================
-- UBV Laboratorio · MySQL 5.7+ / 8.0 / MariaDB
-- Sistema de Control de Prácticas Académicas e Inventario
-- Base de datos: ubv_laboratorio · 10 tablas normalizadas en 3FN
-- Ejecutar sobre una base ya creada o usar instalar.php
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS reservas_laboratorio;
DROP TABLE IF EXISTS dias_semana;
DROP TABLE IF EXISTS secciones;
DROP TABLE IF EXISTS materias;
DROP TABLE IF EXISTS equipos;
DROP TABLE IF EXISTS categorias_equipo;
DROP TABLE IF EXISTS configuracion_usuario;
DROP TABLE IF EXISTS preguntas_seguridad;
DROP TABLE IF EXISTS usuarios;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- 1. roles
-- ------------------------------------------------------------
CREATE TABLE roles (
    id_rol INT AUTO_INCREMENT PRIMARY KEY,
    nombre_rol VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. usuarios
-- ------------------------------------------------------------
CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    cedula VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(80) NOT NULL,
    apellido VARCHAR(80) NOT NULL,
    correo VARCHAR(120) NOT NULL UNIQUE,
    telefono VARCHAR(25) NOT NULL,
    clave_hash VARCHAR(255) NOT NULL,
    id_rol INT NOT NULL,
    intentos_fallidos INT NOT NULL DEFAULT 0,
    bloqueado TINYINT(1) NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuarios_roles FOREIGN KEY (id_rol) REFERENCES roles (id_rol)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_usuarios_intentos CHECK (intentos_fallidos >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. preguntas_seguridad
-- ------------------------------------------------------------
CREATE TABLE preguntas_seguridad (
    id_pregunta INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL UNIQUE,
    pregunta VARCHAR(255) NOT NULL,
    respuesta_hash VARCHAR(255) NOT NULL,
    CONSTRAINT fk_preguntas_usuarios FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. configuracion_usuario
-- ------------------------------------------------------------
CREATE TABLE configuracion_usuario (
    id_config INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL UNIQUE,
    color_tema VARCHAR(7) NOT NULL DEFAULT '#0b3d6b',
    CONSTRAINT fk_config_usuarios FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. categorias_equipo
-- ------------------------------------------------------------
CREATE TABLE categorias_equipo (
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    nombre_categoria VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. equipos
--    Estado técnico: Operativo / En mantenimiento / Desincorporado
-- ------------------------------------------------------------
CREATE TABLE equipos (
    id_equipo INT AUTO_INCREMENT PRIMARY KEY,
    codigo_inventario VARCHAR(40) NOT NULL UNIQUE,
    nombre_equipo VARCHAR(120) NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'Operativo',
    id_categoria INT NULL,
    CONSTRAINT fk_equipos_categorias FOREIGN KEY (id_categoria) REFERENCES categorias_equipo (id_categoria)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_equipos_estado CHECK (estado IN ('Operativo', 'En mantenimiento', 'Desincorporado'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. materias
-- ------------------------------------------------------------
CREATE TABLE materias (
    id_materia INT AUTO_INCREMENT PRIMARY KEY,
    codigo_materia VARCHAR(30) NOT NULL UNIQUE,
    nombre_materia VARCHAR(120) NOT NULL,
    trayecto VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. secciones
-- ------------------------------------------------------------
CREATE TABLE secciones (
    id_seccion INT AUTO_INCREMENT PRIMARY KEY,
    codigo_seccion VARCHAR(20) NOT NULL UNIQUE,
    turno VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. dias_semana
-- ------------------------------------------------------------
CREATE TABLE dias_semana (
    id_dia INT AUTO_INCREMENT PRIMARY KEY,
    nombre_dia VARCHAR(20) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. reservas_laboratorio
--     Registro de Prácticas y Asignaciones de Laboratorio.
--     Se conserva el nombre físico para no romper las llaves
--     foráneas. estado_reserva queda como dato histórico fijo.
-- ------------------------------------------------------------
CREATE TABLE reservas_laboratorio (
    id_reserva INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_equipo INT NOT NULL,
    id_materia INT NOT NULL,
    id_seccion INT NOT NULL,
    id_dia INT NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fin TIME NOT NULL,
    estado_reserva VARCHAR(30) NOT NULL DEFAULT 'Asignada',
    CONSTRAINT fk_reservas_usuarios FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_reservas_equipos FOREIGN KEY (id_equipo) REFERENCES equipos (id_equipo)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_reservas_materias FOREIGN KEY (id_materia) REFERENCES materias (id_materia)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservas_secciones FOREIGN KEY (id_seccion) REFERENCES secciones (id_seccion)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservas_dias FOREIGN KEY (id_dia) REFERENCES dias_semana (id_dia)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_reservas_horas CHECK (hora_fin > hora_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- DATOS DE PRUEBA
-- Contraseña de todos los usuarios: 123456
-- Respuestas de seguridad: Firulais / Maracaibo / Azul / Firulais
-- ============================================================

INSERT INTO roles (nombre_rol) VALUES
('Administrador'),
('Docente'),
('Estudiante');

INSERT INTO usuarios (cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado) VALUES
('31249847', 'Lenin', 'Labarca', 'admin@ubv.edu.ve', '0414-3124747', '$2y$12$h/1QOqtTKbUEO1sx1enxR.FPAquCl6dI/Jf2xArKOC3fcWmE9hBTi', 1, 0, 0),
('8855669932', 'Alberto', 'Pirela', 'alberto.pirela@ubv.edu.ve', '0424-8856699', '$2y$12$BPJqHXksWnX8q55GSJ5D9eoQvLE0b3Mv64R77a.KhSoaH70yzLgcG', 2, 0, 0),
('33333333', 'María', 'Rodríguez', 'maria.rodriguez@ubv.edu.ve', '0416-3333333', '$2y$10$vIxWICiJ.5WSaNomklxmzeMIKSM0tB.RxdgKXfXHB8BNy1sfpLP5S', 3, 0, 0),
('44444444', 'Carlos', 'Díaz', 'carlos.diaz@ubv.edu.ve', '0412-4444444', '$2y$10$vIxWICiJ.5WSaNomklxmzeMIKSM0tB.RxdgKXfXHB8BNy1sfpLP5S', 3, 0, 0);

INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash) VALUES
(1, '¿Nombre de su primera mascota?', '$2y$10$8eXaB9EkkIafdDWtX9nXt.ksO8fC7U66TPePp2qigcXh2sVO81yrm'),
(2, '¿Ciudad donde nació?', '$2y$10$qQijT0V0GuTclr5B7EI0xe3GY2LSE/KpOjdD7QipziagSrIwNgBSu'),
(3, '¿Color favorito?', '$2y$10$Dh0AM5/BiJj3YL1KnapNneH5M3t2K.WfvKQYQTOlZLaLURVUOo99.'),
(4, '¿Nombre de su primera mascota?', '$2y$10$8eXaB9EkkIafdDWtX9nXt.ksO8fC7U66TPePp2qigcXh2sVO81yrm');

INSERT INTO configuracion_usuario (id_usuario, color_tema) VALUES
(1, '#0b3d6b'),
(2, '#14532d'),
(3, '#1f4e79'),
(4, '#3f3f46');

INSERT INTO categorias_equipo (nombre_categoria) VALUES
('Computación'),
('Redes'),
('Servidores'),
('Periféricos'),
('Proyectores');

INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria) VALUES
('LAB-PC-001', 'Estación de trabajo HP ProDesk 600', 'Operativo', 1),
('LAB-PC-002', 'Estación de trabajo Dell OptiPlex 7090', 'Operativo', 1),
('LAB-PC-003', 'Estación de trabajo Lenovo ThinkCentre', 'En mantenimiento', 1),
('LAB-RED-001', 'Switch Cisco Catalyst 24 puertos', 'Operativo', 2),
('LAB-RED-002', 'Router MikroTik hEX', 'Operativo', 2),
('LAB-SRV-001', 'Servidor Dell PowerEdge R740', 'Operativo', 3),
('LAB-SRV-002', 'Servidor HP ProLiant DL380', 'Desincorporado', 3),
('LAB-PER-001', 'Teclado y ratón inalámbrico Logitech', 'Operativo', 4),
('LAB-PRO-001', 'Video beam Epson PowerLite', 'Operativo', 5),
('LAB-PRO-002', 'Pizarra digital interactiva', 'En mantenimiento', 5),
('LAB-OTR-001', 'Cargador universal de portátiles', 'Operativo', NULL);

INSERT INTO materias (codigo_materia, nombre_materia, trayecto) VALUES
('PRG-I', 'Programación I', 'Trayecto I'),
('ARQ-PC', 'Arquitectura del Computador', 'Trayecto I'),
('BD-II', 'Base de Datos II', 'Trayecto II'),
('RED-I', 'Redes I', 'Trayecto II'),
('ING-SW', 'Ingeniería de Software', 'Trayecto III');

INSERT INTO secciones (codigo_seccion, turno) VALUES
('SEC-01', 'Mañana'),
('SEC-02', 'Tarde'),
('SEC-03', 'Noche');

INSERT INTO dias_semana (nombre_dia) VALUES
('Lunes'),
('Martes'),
('Miércoles'),
('Jueves'),
('Viernes');

-- Registro de prácticas y asignaciones.
-- El usuario 44444444 y los equipos LAB-PC-003, LAB-SRV-002,
-- LAB-PRO-002 y LAB-OTR-001 quedan sin prácticas para los
-- reportes LEFT JOIN y RIGHT JOIN.
INSERT INTO reservas_laboratorio (id_usuario, id_equipo, id_materia, id_seccion, id_dia, hora_inicio, hora_fin, estado_reserva) VALUES
(3, 1, 3, 1, 1, '08:00', '10:00', 'Asignada'),
(2, 6, 1, 2, 2, '14:00', '16:00', 'Asignada'),
(3, 4, 4, 3, 3, '18:00', '20:00', 'Asignada'),
(2, 2, 5, 1, 4, '10:00', '12:00', 'Asignada'),
(3, 5, 3, 2, 5, '16:00', '18:00', 'Asignada'),
(1, 8, 2, 3, 1, '19:00', '21:00', 'Asignada'),
(2, 9, 1, 1, 3, '08:00', '10:00', 'Asignada'),
(3, 1, 3, 1, 2, '10:00', '12:00', 'Asignada');
