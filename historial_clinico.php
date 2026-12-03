<?php
session_start();

if (($_GET['formato'] ?? '') !== 'json') {
    header('Location: historial_clinico.html');
    exit;
}

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['id_cliente']) || ($_SESSION['rol'] ?? '') !== 'Cliente') {
    http_response_code(401);
    echo json_encode(['error' => 'Debes iniciar sesión como cliente para consultar el historial.']);
    exit;
}

require 'conexion_bd.php';

$idCliente = (int) $_SESSION['id_cliente'];
$sql = "
    SELECT
        c.idcita,
        c.fecha_hora,
        c.tipo_servicio,
        c.estado,
        c.motivo,
        m.nombre AS nombre_mascota,
        (
            SELECT h.receta_cuidados
            FROM Historial_Medico h
            WHERE h.cita_idcita = c.idcita
            ORDER BY h.fecha_hora DESC
            LIMIT 1
        ) AS tratamiento,
        (
            SELECT h.vacunas_desparasitantes
            FROM Historial_Medico h
            WHERE h.cita_idcita = c.idcita
            ORDER BY h.fecha_hora DESC
            LIMIT 1
        ) AS vacunas_desparasitantes,
        COALESCE(
            (
                SELECT u.nombre
                FROM Historial_Medico h
                JOIN veterinario v ON v.idveterinario = h.veterinario_idveterinario
                JOIN usuario u ON u.id_usuario = v.usuario_id_usuario
                WHERE h.cita_idcita = c.idcita
                ORDER BY h.fecha_hora DESC
                LIMIT 1
            ),
            (
                SELECT u.nombre
                FROM veterinario v
                JOIN usuario u ON u.id_usuario = v.usuario_id_usuario
                WHERE v.idveterinario = c.veterinario_idveterinario
                LIMIT 1
            )
        ) AS medico_tratante,
        (
            SELECT MIN(c2.fecha_hora)
            FROM cita c2
            WHERE c2.mascota_idmascota = c.mascota_idmascota
              AND c2.fecha_hora > c.fecha_hora
              AND LOWER(c2.estado) NOT IN ('cancelada', 'cancelado')
        ) AS proxima_cita
    FROM cita c
    JOIN mascota m ON m.idmascota = c.mascota_idmascota
    WHERE m.Cliente_idCliente = ?
    ORDER BY c.fecha_hora DESC, c.idcita DESC
";

try {
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('i', $idCliente);
    $stmt->execute();
    $historial = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    echo json_encode($historial, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (mysqli_sql_exception $exception) {
    error_log('Error al consultar el historial clínico: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No fue posible consultar el historial clínico.']);
}
