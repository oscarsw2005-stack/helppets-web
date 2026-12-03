<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (strcasecmp((string) ($_SESSION['rol'] ?? ''), 'Administrador') !== 0) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permiso para consultar solicitudes.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

require_once __DIR__ . '/conexion_bd.php';

try {
    // Los perfiles inexistentes representan solicitudes todavía pendientes en el esquema actual.
    $sql = "SELECT u.id_usuario, u.nombre, u.documento, u.correo, r.nombre_rol
            FROM usuario u
            INNER JOIN rol r ON r.id_rol = u.rol_id_rol
            WHERE
                (LOWER(r.nombre_rol) = 'administrador'
                    AND NOT EXISTS (
                        SELECT 1 FROM administrador p WHERE p.usuario_id_usuario = u.id_usuario
                    ))
                OR (LOWER(r.nombre_rol) = 'recepcionista'
                    AND NOT EXISTS (
                        SELECT 1 FROM recepcionista p WHERE p.usuario_id_usuario = u.id_usuario
                    ))
                OR (LOWER(r.nombre_rol) = 'veterinario'
                    AND NOT EXISTS (
                        SELECT 1 FROM veterinario p WHERE p.usuario_id_usuario = u.id_usuario
                    ))
            ORDER BY u.id_usuario";
    $resultado = $conexion->query($sql);
    if (!$resultado) {
        throw new mysqli_sql_exception($conexion->error);
    }

    echo json_encode(
        ['solicitudes' => $resultado->fetch_all(MYSQLI_ASSOC)],
        JSON_UNESCAPED_UNICODE
    );
    $resultado->free();
    $conexion->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Error al consultar solicitudes de colaboradores: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No fue posible consultar las solicitudes.']);
    $conexion->close();
}
