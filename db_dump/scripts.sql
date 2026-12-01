-- Tablas del Sistema
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS citas_medicas
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE citas_medicas;

CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    rol_id INT NOT NULL,
    activo BOOLEAN DEFAULT 1,
    tkRef VARCHAR(255),
    FOREIGN KEY (rol_id) REFERENCES roles(id)
);

CREATE TABLE pacientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT, -- Vinculado para login
    cedula VARCHAR(20) NOT NULL UNIQUE,
    nombre_completo VARCHAR(150) NOT NULL,
    fecha_nacimiento DATE NOT NULL,    
    telefono VARCHAR(20),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE TABLE especialidades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL
);

CREATE TABLE medicos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL, -- Vinculado para login
    especialidad_id INT NOT NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    licencia VARCHAR(50) NOT NULL UNIQUE,
    telefono VARCHAR(20),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
);

CREATE TABLE administradores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT, -- Vinculado para login
    nombre_completo VARCHAR(150) NOT NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE TABLE citas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id INT NOT NULL,
    medico_id INT NOT NULL,
    fecha_hora DATETIME NOT NULL,
    estado ENUM('Programada', 'Completada', 'Cancelada') DEFAULT 'Programada',
    motivo TEXT,
    -- 1 solo cuando la cita está Programada; NULL en otro caso (UNIQUE admite varios NULL),
    -- así un horario cancelado o completado puede volver a agendarse
    slot_activo TINYINT GENERATED ALWAYS AS (IF(estado = 'Programada', 1, NULL)) STORED,
    FOREIGN KEY (paciente_id) REFERENCES pacientes(id),
    FOREIGN KEY (medico_id) REFERENCES medicos(id),
    -- Evita citas programadas simultáneas para médico o paciente.
    UNIQUE KEY uq_cita_medico_horario (medico_id, fecha_hora, slot_activo),
    UNIQUE KEY uq_cita_paciente_horario (paciente_id, fecha_hora, slot_activo)
);

-- Procedimiento Almacenado: Agendar Cita con validación
DELIMITER //
CREATE PROCEDURE sp_crear_cita(
    IN p_paciente_id INT,
    IN p_medico_id INT,
    IN p_fecha_hora DATETIME,
    IN p_motivo TEXT,
    OUT p_resultado VARCHAR(100)
)
BEGIN
    DECLARE v_existe_medico INT;
    DECLARE v_existe_paciente INT;

    -- Verificar que el médico no tenga otra cita en esa hora exacta
    SELECT COUNT(*) INTO v_existe_medico
    FROM citas 
    WHERE medico_id = p_medico_id 
      AND fecha_hora = p_fecha_hora 
      AND estado = 'Programada';

    SELECT COUNT(*) INTO v_existe_paciente
    FROM citas
    WHERE paciente_id = p_paciente_id
      AND fecha_hora = p_fecha_hora
      AND estado = 'Programada';

    IF v_existe_medico > 0 THEN
        SET p_resultado = 'Error: El médico ya tiene una cita en ese horario.';
    ELSEIF v_existe_paciente > 0 THEN
        SET p_resultado = 'Error: El paciente ya tiene una cita en ese horario.';
    ELSE
        INSERT INTO citas (paciente_id, medico_id, fecha_hora, motivo)
        VALUES (p_paciente_id, p_medico_id, p_fecha_hora, p_motivo);
        SET p_resultado = 'Cita agendada exitosamente.';
    END IF;
END //

-- SP para obtener citas de un paciente
CREATE PROCEDURE sp_obtener_citas_paciente(
    IN p_paciente_id INT
)
BEGIN
    SELECT c.id, c.fecha_hora, c.estado, c.motivo, m.nombre_completo AS medico, e.nombre AS especialidad
    FROM citas c
    INNER JOIN medicos m ON c.medico_id = m.id
    INNER JOIN especialidades e ON m.especialidad_id = e.id
    WHERE c.paciente_id = p_paciente_id
    ORDER BY c.fecha_hora DESC;
END //

-- SP para obtener citas de un paciente
CREATE PROCEDURE sp_obtener_citas_medico(
    IN m_medico_id INT
)
BEGIN
    SELECT c.id, c.fecha_hora, c.estado, c.motivo, p.nombre_completo AS paciente
    FROM citas c
    INNER JOIN pacientes p ON c.paciente_id = p.id
    WHERE c.medico_id = m_medico_id
    ORDER BY c.fecha_hora DESC;
END //

DELIMITER ;

INSERT INTO roles (id, nombre) VALUES
    (1, 'Administrador'),
    (2, 'Médico'),
    (3, 'Paciente');

INSERT INTO especialidades (id, nombre) VALUES
    (1, 'Cardiología'),
    (2, 'Dermatología'),
    (3, 'Pediatría');

-- Hash bcrypt válido para password_verify(); las cuentas son solo de demostración.
INSERT INTO usuarios (id, username, password, rol_id, activo) VALUES
    (1, 'admin_demo', '$2y$12$C89Y2w5//lfoVg9aBDDLseViUzkHeJfA3vcLPzBsh8Oav2c30RAxq', 1, 1),
    (2, 'medico_demo', '$2y$12$2P62pjqP/kFSF2Phd/O0WOvdiILm1MgJpEg1iGqJJZcBxX01LO1pq', 2, 1),
    (3, 'paciente_demo', '$2y$12$XeWrgmgPl436PKCHXzdY2eME3/zoF5.tPXCxKR5vzd3UPokE55KIq', 3, 1);

INSERT INTO pacientes (id, usuario_id, cedula, nombre_completo, fecha_nacimiento, telefono) VALUES
    (1, 3, '123456789', 'Paciente de Prueba', '1990-05-15', '2222-3333');

INSERT INTO medicos (id, usuario_id, especialidad_id, nombre_completo, licencia, telefono) VALUES
    (1, 2, 1, 'Dra. Médica de Prueba', 'LIC-DEMO-001', '2222-0102');

INSERT INTO administradores (id, usuario_id, nombre_completo) VALUES
    (1, 1, 'Administrador de Prueba');

INSERT INTO citas (paciente_id, medico_id, fecha_hora, estado, motivo) VALUES
    (1, 1, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR), 'Programada', 'Cita de demostración programada'),
    (1, 1, DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 DAY), 'Completada', 'Cita de demostración completada'),
    (1, 1, DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 DAY), 'Cancelada', 'Cita de demostración cancelada');
