<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (strcasecmp((string) ($_SESSION['rol'] ?? ''), 'Administrador') !== 0) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permiso para resolver solicitudes.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

$tokenEnviado = $_POST['csrf_token'] ?? '';
if (
    empty($_SESSION['csrf_solicitudes'])
    || !is_string($tokenEnviado)
    || !hash_equals($_SESSION['csrf_solicitudes'], $tokenEnviado)
) {
    http_response_code(400);
    echo json_encode(['error' => 'La sesión de administrador venció. Actualiza la página.']);
    exit;
}

$usuarioEnviado = $_POST['usuario_id'] ?? '';
$usuarioId = is_string($usuarioEnviado) ? filter_var($usuarioEnviado, FILTER_VALIDATE_INT) : false;
$accion = $_POST['accion'] ?? '';
$especialidadEnviada = $_POST['especialidad'] ?? '';
$especialidad = is_string($especialidadEnviada) ? trim($especialidadEnviada) : '';
if (!$usuarioId || !in_array($accion, ['aprobar', 'rechazar'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'La solicitud indicada no es válida.']);
    exit;
}

require_once __DIR__ . '/conexion_bd.php';
$transaccionIniciada = false;

try {
    $conexion->begin_transaction();
    $transaccionIniciada = true;

    // Bloquear el usuario durante la decisión para evitar aprobaciones o rechazos duplicados.
    $stmtUsuario = $conexion->prepare(
        'SELECT u.id_usuario, r.nombre_rol
         FROM usuario u
         INNER JOIN rol r ON r.id_rol = u.rol_id_rol
         WHERE u.id_usuario = ?
         FOR UPDATE'
    );
    if (!$stmtUsuario) {
        throw new mysqli_sql_exception($conexion->error);
    }
    $stmtUsuario->bind_param('i', $usuarioId);
    $stmtUsuario->execute();
    $solicitud = $stmtUsuario->get_result()->fetch_assoc();
    $stmtUsuario->close();

    if (!$solicitud) {
        $conexion->rollback();
        $transaccionIniciada = false;
        http_response_code(404);
        echo json_encode(['error' => 'La solicitud ya no existe.']);
        $conexion->close();
        exit;
    }

    // Mapear roles a sus tablas de perfil, sin aceptar nombres de tabla del formulario.
    switch (strtolower(trim($solicitud['nombre_rol']))) {
        case 'administrador':
            $tablaPerfil = 'administrador';
            $columnaPerfil = 'id_administrador';
            break;
        case 'recepcionista':
            $tablaPerfil = 'recepcionista';
            $columnaPerfil = 'idRecepcionista';
            break;
        case 'veterinario':
            $tablaPerfil = 'veterinario';
            $columnaPerfil = 'idveterinario';
            break;
        default:
            $conexion->rollback();
            $transaccionIniciada = false;
            http_response_code(409);
            echo json_encode(['error' => 'El rol solicitado no se puede aprobar desde aquí.']);
            $conexion->close();
            exit;
    }

    $stmtPerfilExistente = $conexion->prepare(
        "SELECT {$columnaPerfil} FROM {$tablaPerfil} WHERE usuario_id_usuario = ? LIMIT 1"
    );
    if (!$stmtPerfilExistente) {
        throw new mysqli_sql_exception($conexion->error);
    }
    $stmtPerfilExistente->bind_param('i', $usuarioId);
    $stmtPerfilExistente->execute();
    $perfilExiste = $stmtPerfilExistente->get_result()->fetch_assoc();
    $stmtPerfilExistente->close();
    if ($perfilExiste) {
        $conexion->rollback();
        $transaccionIniciada = false;
        http_response_code(409);
        echo json_encode(['error' => 'Esta cuenta ya fue aprobada.']);
        $conexion->close();
        exit;
    }

    if ($accion === 'rechazar') {
        // Sin perfil ni actividad asociada, la cuenta pendiente puede eliminarse sin alterar el esquema.
        $stmtEliminar = $conexion->prepare('DELETE FROM usuario WHERE id_usuario = ?');
        if (!$stmtEliminar) {
            throw new mysqli_sql_exception($conexion->error);
        }
        $stmtEliminar->bind_param('i', $usuarioId);
        $stmtEliminar->execute();
        $stmtEliminar->close();
        $mensaje = 'La solicitud fue rechazada y la cuenta pendiente se eliminó.';
    } elseif ($tablaPerfil === 'veterinario') {
        if ($especialidad === '' || strlen($especialidad) > 45) {
            $conexion->rollback();
            $transaccionIniciada = false;
            http_response_code(400);
            echo json_encode(['error' => 'Indica una especialidad de máximo 45 caracteres.']);
            $conexion->close();
            exit;
        }
        $stmtCrearPerfil = $conexion->prepare(
            'INSERT INTO veterinario (especialidad, usuario_id_usuario) VALUES (?, ?)'
        );
        if (!$stmtCrearPerfil) {
            throw new mysqli_sql_exception($conexion->error);
        }
        $stmtCrearPerfil->bind_param('si', $especialidad, $usuarioId);
        $stmtCrearPerfil->execute();
        $stmtCrearPerfil->close();
        $mensaje = 'La solicitud fue aprobada y el perfil veterinario quedó activo.';
    } else {
        $stmtCrearPerfil = $conexion->prepare(
            "INSERT INTO {$tablaPerfil} (usuario_id_usuario) VALUES (?)"
        );
        if (!$stmtCrearPerfil) {
            throw new mysqli_sql_exception($conexion->error);
        }
        $stmtCrearPerfil->bind_param('i', $usuarioId);
        $stmtCrearPerfil->execute();
        $stmtCrearPerfil->close();
        $mensaje = 'La solicitud fue aprobada y la cuenta quedó activa.';
    }

    $conexion->commit();
    $transaccionIniciada = false;
    echo json_encode(['mensaje' => $mensaje], JSON_UNESCAPED_UNICODE);
    $conexion->close();
} catch (mysqli_sql_exception $exception) {
    if ($transaccionIniciada) {
        $conexion->rollback();
    }
    error_log('Error al resolver solicitud de colaborador: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No fue posible resolver la solicitud.']);
    $conexion->close();
}
