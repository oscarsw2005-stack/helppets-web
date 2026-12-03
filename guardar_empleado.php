<?php
session_start();

// Aplicar la regla de acceso también en el servidor, no solo en el formulario.
if (strcasecmp($_SESSION['rol'] ?? '', 'Administrador') !== 0) {
    http_response_code(403);
    exit('No tienes permiso para crear cuentas de personal.');
}

// Devolver al formulario con un mensaje visible y temporal.
function redirigirFormularioEmpleado(string $tipo, string $mensaje): void
{
    $_SESSION[$tipo === 'error' ? 'empleado_error' : 'empleado_exito'] = $mensaje;
    header('Location: opc_regis_nuv_emple.php');
    exit;
}

// Aceptar únicamente envíos POST del formulario de registro.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}

// Rechazar formularios falsificados o enviados desde una sesión distinta.
$csrfRecibido = $_POST['csrf_token'] ?? '';
if (
    empty($_SESSION['csrf_empleado'])
    || !is_string($csrfRecibido)
    || !hash_equals($_SESSION['csrf_empleado'], $csrfRecibido)
) {
    http_response_code(400);
    redirigirFormularioEmpleado('error', 'La sesión del formulario venció. Intenta de nuevo.');
}

// Recoger y validar los datos conforme a los límites definidos en la base de datos.
$leerTexto = static function (string $campo): string {
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? trim($valor) : '';
};
$nombre = $leerTexto('nombre_completo');
$documento = $leerTexto('documento_identidad');
$correo = $leerTexto('correo_electronico');
$telefono = $leerTexto('telefono');
$direccion = $leerTexto('direccion');
$contrasenaEnviada = $_POST['contrasena_temporal'] ?? '';
$contrasena = is_string($contrasenaEnviada) ? $contrasenaEnviada : '';
$especialidad = $leerTexto('especialidad');
$rolEnviado = $_POST['rol_id_rol'] ?? '';
$rolId = is_string($rolEnviado) ? filter_var($rolEnviado, FILTER_VALIDATE_INT) : false;

if (
    $nombre === '' || $documento === '' || $correo === '' || $telefono === ''
    || $direccion === '' || !is_string($contrasena) || strlen($contrasena) < 8
    || !$rolId || !filter_var($correo, FILTER_VALIDATE_EMAIL)
    || strlen($nombre) > 100 || strlen($documento) > 20 || strlen($correo) > 100
    || strlen($telefono) > 20 || strlen($direccion) > 100 || strlen($contrasena) > 255
) {
    redirigirFormularioEmpleado('error', 'Revisa los datos obligatorios y sus longitudes.');
}

require_once __DIR__ . '/conexion_bd.php';
$transaccionIniciada = false;

try {
    // Verificar el rol en la tabla y permitir solo perfiles de personal soportados.
    $stmtRol = $conexion->prepare(
        'SELECT nombre_rol FROM rol WHERE id_rol = ? LIMIT 1'
    );
    if (!$stmtRol) {
        throw new mysqli_sql_exception($conexion->error);
    }
    $stmtRol->bind_param('i', $rolId);
    $stmtRol->execute();
    $rol = $stmtRol->get_result()->fetch_assoc();
    $stmtRol->close();

    $perfil = null;
    switch (strtolower(trim((string) ($rol['nombre_rol'] ?? '')))) {
        case 'administrador':
            $perfil = 'administrador';
            break;
        case 'recepcionista':
            $perfil = 'recepcionista';
            break;
        case 'veterinario':
            $perfil = 'veterinario';
            break;
        default:
            redirigirFormularioEmpleado('error', 'El rol seleccionado no es válido para este registro.');
    }

    if ($perfil === 'veterinario' && ($especialidad === '' || strlen($especialidad) > 45)) {
        redirigirFormularioEmpleado('error', 'Indica una especialidad veterinaria válida.');
    }

    // Comprobar duplicados antes de crear el usuario; la base conserva sus restricciones únicas.
    $stmtDuplicado = $conexion->prepare(
        'SELECT id_usuario FROM usuario WHERE documento = ? OR correo = ? LIMIT 1'
    );
    if (!$stmtDuplicado) {
        throw new mysqli_sql_exception($conexion->error);
    }
    $stmtDuplicado->bind_param('ss', $documento, $correo);
    $stmtDuplicado->execute();
    $stmtDuplicado->store_result();
    $hayDuplicado = $stmtDuplicado->num_rows > 0;
    $stmtDuplicado->close();
    if ($hayDuplicado) {
        redirigirFormularioEmpleado('error', 'Ese documento o correo ya está registrado.');
    }

    // Guardar usuario y perfil específico en una transacción para evitar registros incompletos.
    $conexion->begin_transaction();
    $transaccionIniciada = true;
    $hashContrasena = password_hash($contrasena, PASSWORD_DEFAULT);
    $stmtUsuario = $conexion->prepare(
        'INSERT INTO usuario (nombre, documento, telefono, correo, direccion, contrasena, rol_id_rol)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmtUsuario) {
        throw new mysqli_sql_exception($conexion->error);
    }
    $stmtUsuario->bind_param(
        'ssssssi',
        $nombre,
        $documento,
        $telefono,
        $correo,
        $direccion,
        $hashContrasena,
        $rolId
    );
    $stmtUsuario->execute();
    $nuevoUsuarioId = (int) $conexion->insert_id;
    $stmtUsuario->close();

    if ($perfil === 'veterinario') {
        $stmtPerfil = $conexion->prepare(
            'INSERT INTO veterinario (especialidad, usuario_id_usuario) VALUES (?, ?)'
        );
        if (!$stmtPerfil) {
            throw new mysqli_sql_exception($conexion->error);
        }
        $stmtPerfil->bind_param('si', $especialidad, $nuevoUsuarioId);
    } else {
        $stmtPerfil = $conexion->prepare(
            "INSERT INTO {$perfil} (usuario_id_usuario) VALUES (?)"
        );
        if (!$stmtPerfil) {
            throw new mysqli_sql_exception($conexion->error);
        }
        $stmtPerfil->bind_param('i', $nuevoUsuarioId);
    }
    $stmtPerfil->execute();
    $stmtPerfil->close();

    $conexion->commit();
    $transaccionIniciada = false;
    $conexion->close();
    redirigirFormularioEmpleado('exito', 'La cuenta y su perfil se crearon correctamente.');
} catch (mysqli_sql_exception $exception) {
    // Revertir ambos inserts si el usuario o su perfil no pudieron guardarse.
    if ($transaccionIniciada) {
        $conexion->rollback();
    }
    error_log('Error al registrar usuario de personal: ' . $exception->getMessage());
    $conexion->close();
    redirigirFormularioEmpleado('error', 'No fue posible crear la cuenta. Verifica los datos e inténtalo de nuevo.');
}
