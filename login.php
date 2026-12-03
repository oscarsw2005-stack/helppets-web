
<?php
session_start();

require_once __DIR__ . '/conexion_bd.php';

$documento = trim($_POST['documento'] ?? '');
$contrasena = $_POST['password'] ?? '';

$mensaje = '';
$codigoEstado = 400;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $documento === '' || $contrasena === '') {
    $mensaje = 'Ingresa tu documento y contraseña para iniciar sesión.';
} else {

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
                c.idCliente
            FROM usuario u
            LEFT JOIN rol r ON u.rol_id_rol = r.id_rol
            LEFT JOIN cliente c ON c.usuario_id_usuario = u.id_usuario
            WHERE TRIM(u.documento) = ?
            LIMIT 1";

    $stmt = $conexion->prepare($sql);

    if (!$stmt) {
        $mensaje = 'No fue posible procesar el inicio de sesión.';
        $codigoEstado = 500;
    } else {

        $stmt->bind_param('s', $documento);
        $stmt->execute();

        $resultado = $stmt->get_result();
        $usuario = $resultado->fetch_assoc();

        $stmt->close();

        if (!$usuario) {

            $codigoEstado = 404;
            $mensaje = 'No encontramos ese documento. Verifica tus datos o regístrate.';

        } else {

            $pass_bd = (string) $usuario['contrasena'];

            $password_valida =
                password_verify($contrasena, $pass_bd)
                || hash_equals($pass_bd, $contrasena);

            if (!$password_valida) {

                $codigoEstado = 401;
                $mensaje = 'La contraseña no es correcta. Verifícala e inténtalo de nuevo.';

            } else {

                session_regenerate_id(true);

                // Información general del usuario
                $_SESSION['id_usuario'] = (int) $usuario['id_usuario'];
                $_SESSION['nombre'] = $usuario['nombre'];
                $_SESSION['documento'] = $usuario['documento'];
                $_SESSION['rol_id'] = (int) $usuario['rol_id_rol'];
                $_SESSION['rol_nombre'] = $usuario['nombre_rol'];

                // Compatibilidad con los módulos que utilizan estas variables
                $_SESSION['rol'] = $usuario['nombre_rol'];

                // Identificación del cliente
                if (!empty($usuario['idCliente'])) {
                    $_SESSION['id_cliente'] = (int) $usuario['idCliente'];
                }

                $rolId = (int) $usuario['rol_id_rol'];
                $nombreRol = trim((string) $usuario['nombre_rol']);

                $esCliente = $rolId === 4
                    || !empty($usuario['idCliente'])
                    || strcasecmp($nombreRol, 'Cliente') === 0;

                if ($esCliente) {

                    $_SESSION['rol'] = 'Cliente';
                    header('Location: panel_cliente.php');
                    exit;

                }

                // Redirección según el rol
                switch ($rolId) {

                    case 1:
                        header('Location: opciones_administrador.html');
                        exit;

                    case 2:
                        header('Location: panel_control.html');
                        exit;

                    case 3:
                        header('Location: Panel_veterinaria.html');
                        exit;

                    default:
                        $codigoEstado = 403;
                        $mensaje = 'Tu cuenta no tiene un panel disponible en este momento.';
                }
            }
        }
    }
}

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

                <p>
                    <?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?>
                </p>

                <div class="links-group">
                    <a href="index.html">Volver a intentar</a>
                    <a href="registro.html">Registrarme</a>
                </div>

            </div>
        </section>
    </main>

</body>
</html>
