<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/conexion_bd.php';

// No permitir que el bootstrap se use para crear administradores adicionales.
$resultadoAdministradores = $conexion->query(
    "SELECT COUNT(*) AS total
     FROM administrador a
     INNER JOIN usuario u ON u.id_usuario = a.usuario_id_usuario
     INNER JOIN rol r ON r.id_rol = u.rol_id_rol
     WHERE LOWER(r.nombre_rol) = 'administrador'"
);
$administradoresActivos = (int) $resultadoAdministradores->fetch_assoc()['total'];
$resultadoAdministradores->free();
if ($administradoresActivos > 0) {
    fwrite(STDERR, "Ya existe un administrador activo. No se creó otra cuenta.\n");
    $conexion->close();
    exit(1);
}

$transaccionIniciada = false;
try {
    // Resolver el rol desde la tabla para respetar el catálogo y sus identificadores.
    $resultadoRol = $conexion->query(
        "SELECT id_rol FROM rol WHERE LOWER(nombre_rol) = 'administrador' LIMIT 1"
    );
    $rol = $resultadoRol->fetch_assoc();
    $resultadoRol->free();
    if (!$rol) {
        throw new RuntimeException('No existe el rol Administrador en la tabla rol.');
    }

    // Generar credenciales únicas que se mostrarán solo en la consola una vez creada la cuenta.
    $documento = '';
    $correo = '';
    for ($intento = 0; $intento < 20; $intento++) {
        $documento = (string) random_int(1000000000, 9999999999);
        $correo = 'admin.' . $documento . '@example.test';
        $stmtUnico = $conexion->prepare(
            'SELECT id_usuario FROM usuario WHERE documento = ? OR correo = ? LIMIT 1'
        );
        $stmtUnico->bind_param('ss', $documento, $correo);
        $stmtUnico->execute();
        $stmtUnico->store_result();
        $esUnico = $stmtUnico->num_rows === 0;
        $stmtUnico->close();
        if ($esUnico) {
            break;
        }
        $documento = '';
    }
    if ($documento === '') {
        throw new RuntimeException('No se pudo generar un documento único.');
    }

    $contrasena = bin2hex(random_bytes(16));
    $hashContrasena = password_hash($contrasena, PASSWORD_DEFAULT);
    $nombre = 'Administrador inicial HelpPets';
    $telefono = '3000000000';
    $direccion = 'Sede administrativa HelpPets';
    $rolId = (int) $rol['id_rol'];

    // Crear usuario y perfil administrativo en una sola transacción.
    $conexion->begin_transaction();
    $transaccionIniciada = true;
    $stmtUsuario = $conexion->prepare(
        'INSERT INTO usuario (nombre, documento, telefono, correo, direccion, contrasena, rol_id_rol)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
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

    $stmtPerfil = $conexion->prepare(
        'INSERT INTO administrador (usuario_id_usuario) VALUES (?)'
    );
    $stmtPerfil->bind_param('i', $nuevoUsuarioId);
    $stmtPerfil->execute();
    $stmtPerfil->close();

    $conexion->commit();
    $transaccionIniciada = false;
    echo "Administrador inicial creado.\n";
    echo "Documento: {$documento}\n";
    echo "Contraseña: {$contrasena}\n";
    echo "Correo asociado: {$correo} (dirección de prueba, no recibe mensajes).\n";
} catch (Throwable $exception) {
    if ($transaccionIniciada) {
        $conexion->rollback();
    }
    error_log('Error al crear el administrador inicial: ' . $exception->getMessage());
    fwrite(STDERR, "No fue posible crear el administrador inicial: {$exception->getMessage()}\n");
    $conexion->close();
    exit(1);
}

$conexion->close();
