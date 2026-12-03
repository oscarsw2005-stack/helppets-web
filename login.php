<?php
session_start();
require_once __DIR__ . '/conexion_bd.php';

$documentoEnviado = $_POST['documento'] ?? '';
$contrasenaEnviada = $_POST['password'] ?? '';
$tipoCuentaEnviado = $_POST['tipo_cuenta'] ?? '';
$documento = is_string($documentoEnviado) ? trim($documentoEnviado) : '';
$contrasena = is_string($contrasenaEnviada) ? $contrasenaEnviada : '';
$tipoCuenta = is_string($tipoCuentaEnviado) ? $tipoCuentaEnviado : '';

$mensaje = '';
$codigoEstado = 400;

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST'
    || $documento === ''
    || $contrasena === ''
    || !in_array($tipoCuenta, ['cliente', 'colaborador'], true)
) {
    $mensaje = 'Ingresa tus datos y selecciona si iniciarás sesión como cliente o colaborador.';
} else {
    // Consultar el perfil asociado al usuario para validar el tipo de cuenta y su aprobación.
    $sql = "SELECT
                u.id_usuario,
                u.nombre,
                u.documento,
                u.correo,
                u.telefono,
                u.direccion,
                u.contrasena,
                u.rol_id_rol,
                r.nombre_rol,
                c.idCliente,
                a.id_administrador,
                re.idRecepcionista,
                v.idveterinario
            FROM usuario u
            LEFT JOIN rol r ON u.rol_id_rol = r.id_rol
            LEFT JOIN cliente c ON c.usuario_id_usuario = u.id_usuario
            LEFT JOIN administrador a ON a.usuario_id_usuario = u.id_usuario
            LEFT JOIN recepcionista re ON re.usuario_id_usuario = u.id_usuario
            LEFT JOIN veterinario v ON v.usuario_id_usuario = u.id_usuario
            WHERE TRIM(u.documento) = ?
            LIMIT 1";

    $stmt = $conexion->prepare($sql);
    if (!$stmt) {
        $mensaje = 'No fue posible procesar el inicio de sesión.';
        $codigoEstado = 500;
    } else {
        $stmt->bind_param('s', $documento);
        $stmt->execute();
        $usuario = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$usuario) {
            $codigoEstado = 404;
            $mensaje = 'No encontramos ese documento. Verifica tus datos o regístrate.';
        } elseif (!password_verify($contrasena, (string) $usuario['contrasena'])
            && !hash_equals((string) $usuario['contrasena'], $contrasena)
        ) {
            $codigoEstado = 401;
            $mensaje = 'La contraseña no es correcta. Verifícala e inténtalo de nuevo.';
        } else {
            $nombreRol = strtolower(trim((string) $usuario['nombre_rol']));
            $esCliente = $nombreRol === 'cliente';

            // Evitar que una cuenta cliente use el acceso de colaborador, o viceversa.
            if (($tipoCuenta === 'cliente') !== $esCliente) {
                $codigoEstado = 403;
                $mensaje = 'El tipo de cuenta seleccionado no coincide con el rol de este usuario.';
            } else {
                $destino = '';
                $perfilExiste = false;

                switch ($nombreRol) {
                    case 'cliente':
                        $perfilExiste = !empty($usuario['idCliente']);
                        $destino = 'panel_cliente.php';
                        break;
                    case 'administrador':
                        $perfilExiste = !empty($usuario['id_administrador']);
                        $destino = 'opciones_administrador.php';
                        break;
                    case 'recepcionista':
                        $perfilExiste = !empty($usuario['idRecepcionista']);
                        $destino = 'panel_control.html';
                        break;
                    case 'veterinario':
                        $perfilExiste = !empty($usuario['idveterinario']);
                        $destino = 'Panel_veterinaria.html';
                        break;
                    default:
                        $codigoEstado = 403;
                        $mensaje = 'Tu cuenta no tiene un panel disponible en este momento.';
                }

                // La ausencia del perfil identifica una solicitud de colaborador aún no aprobada.
                if ($destino !== '' && !$perfilExiste) {
                    $codigoEstado = 403;
                    $mensaje = $nombreRol === 'cliente'
                        ? 'Tu cuenta de cliente todavía no tiene un perfil habilitado.'
                        : 'Tu solicitud de colaborador está pendiente de autorización del administrador.';
                } elseif ($destino !== '' && $perfilExiste) {
                    session_regenerate_id(true);
                    $_SESSION = [
                        'id_usuario' => (int) $usuario['id_usuario'],
                        'nombre' => $usuario['nombre'],
                        'documento' => $usuario['documento'],
                        'rol_id' => (int) $usuario['rol_id_rol'],
                        'rol_nombre' => $usuario['nombre_rol'],
                        'rol' => $usuario['nombre_rol'],
                    ];
                    if ($nombreRol === 'cliente') {
                        $_SESSION['id_cliente'] = (int) $usuario['idCliente'];
                    }
                    header('Location: ' . $destino);
                    exit;
                }
            }
        }
    }
}

$conexion->close();
http_response_code($codigoEstado);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Problema al iniciar sesión - Help Pets</title>
    <link rel="stylesheet" href="estilos/inicio_sesion.css">
</head>
<body>
    <header class="header-banner">
        <div class="header-content">
            <h1>Inicio de Sesión</h1>
        </div>
    </header>

    <main class="main-container">
        <section class="login-card-container">
            <div class="login-card">
                <h2 class="card-title">No pudimos iniciar sesión</h2>
                <p><?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></p>
                <div class="links-group">
                    <a href="index.html">Volver a intentar</a>
                    <a href="registrar_usuario.php?tipo=<?= $tipoCuenta === 'colaborador' ? 'colaborador' : 'cliente' ?>">
                        Crear una cuenta
                    </a>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
