<?php
session_start();
require_once __DIR__ . '/conexion_bd.php';

// Guardar mensajes entre la redirección posterior al envío y la siguiente vista del formulario.
function redirigirRegistro(string $tipoCuenta, string $mensaje, bool $esExito = false): void
{
    $_SESSION[$esExito ? 'registro_exito' : 'registro_error'] = $mensaje;
    $_SESSION['registro_tipo'] = $tipoCuenta;
    header('Location: registrar_usuario.php?tipo=' . urlencode($tipoCuenta));
    exit;
}

// Obtener del catálogo los roles de colaborador que tienen un perfil compatible con el proyecto.
$rolesColaborador = [];
$resultadoRoles = $conexion->query('SELECT id_rol, nombre_rol FROM rol ORDER BY nombre_rol');
if (!$resultadoRoles) {
    http_response_code(500);
    exit('No fue posible consultar los roles disponibles.');
}
$rolesSoportados = ['administrador', 'recepcionista', 'veterinario'];
foreach ($resultadoRoles->fetch_all(MYSQLI_ASSOC) as $rol) {
    if (in_array(strtolower(trim($rol['nombre_rol'])), $rolesSoportados, true)) {
        $rolesColaborador[] = $rol;
    }
}
$resultadoRoles->free();

// Crear una cuenta de cliente activa o una solicitud de colaborador pendiente de aprobación.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $leerTexto = static function (string $campo): string {
        $valor = $_POST[$campo] ?? '';
        return is_string($valor) ? trim($valor) : '';
    };

    $tipoCuenta = $leerTexto('tipo_cuenta');
    $nombre = $leerTexto('nombre');
    $documento = $leerTexto('documento');
    $correo = $leerTexto('correo');
    $telefono = $leerTexto('telefono');
    $direccion = $leerTexto('direccion');
    $contrasenaEnviada = $_POST['contrasena'] ?? '';
    $confirmarEnviada = $_POST['confirmar_contrasena'] ?? '';
    $contrasena = is_string($contrasenaEnviada) ? $contrasenaEnviada : '';
    $confirmarContrasena = is_string($confirmarEnviada) ? $confirmarEnviada : '';
    $rolEnviado = $_POST['rol_id_rol'] ?? '';
    $rolId = is_string($rolEnviado) ? filter_var($rolEnviado, FILTER_VALIDATE_INT) : false;
    $tokenEnviado = $_POST['csrf_token'] ?? '';

    // Rechazar solicitudes falsificadas o campos de cuenta inesperados.
    if (
        empty($_SESSION['csrf_registro'])
        || !is_string($tokenEnviado)
        || !hash_equals($_SESSION['csrf_registro'], $tokenEnviado)
    ) {
        redirigirRegistro(
            in_array($tipoCuenta, ['cliente', 'colaborador'], true) ? $tipoCuenta : 'cliente',
            'La sesión del formulario venció. Intenta de nuevo.'
        );
    }

    // Validar campos comunes usando los tamaños y formatos del esquema existente.
    if (
        !in_array($tipoCuenta, ['cliente', 'colaborador'], true)
        || $nombre === '' || $documento === '' || $correo === '' || $telefono === ''
        || $direccion === '' || strlen($nombre) > 100 || strlen($documento) > 20
        || strlen($correo) > 100 || strlen($telefono) > 20 || strlen($direccion) > 100
        || !filter_var($correo, FILTER_VALIDATE_EMAIL)
        || strlen($contrasena) < 8 || strlen($contrasena) > 255
        || $confirmarContrasena !== $contrasena
    ) {
        redirigirRegistro(
            in_array($tipoCuenta, ['cliente', 'colaborador'], true) ? $tipoCuenta : 'cliente',
            'Completa los campos y revisa que los datos y contraseñas sean válidos.'
        );
    }

    $transaccionIniciada = false;
    try {
        // Resolver el rol exclusivamente desde la tabla rol, ignorando roles enviados por clientes.
        if ($tipoCuenta === 'cliente') {
            $stmtRol = $conexion->prepare(
                "SELECT id_rol, nombre_rol FROM rol WHERE LOWER(nombre_rol) = 'cliente' LIMIT 1"
            );
            if (!$stmtRol) {
                throw new mysqli_sql_exception($conexion->error);
            }
            $stmtRol->execute();
        } else {
            if (!$rolId) {
                redirigirRegistro('colaborador', 'Selecciona un rol de colaborador válido.');
            }
            $stmtRol = $conexion->prepare(
                'SELECT id_rol, nombre_rol FROM rol WHERE id_rol = ? LIMIT 1'
            );
            if (!$stmtRol) {
                throw new mysqli_sql_exception($conexion->error);
            }
            $stmtRol->bind_param('i', $rolId);
            $stmtRol->execute();
        }

        $rol = $stmtRol->get_result()->fetch_assoc();
        $stmtRol->close();
        $nombreRol = strtolower(trim((string) ($rol['nombre_rol'] ?? '')));
        if (
            !$rol
            || ($tipoCuenta === 'cliente' && $nombreRol !== 'cliente')
            || ($tipoCuenta === 'colaborador' && !in_array($nombreRol, $rolesSoportados, true))
        ) {
            redirigirRegistro($tipoCuenta, 'El rol seleccionado no está disponible.');
        }
        $rolId = (int) $rol['id_rol'];

        // Impedir que un documento o correo existentes se reutilicen en otra solicitud.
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
            redirigirRegistro($tipoCuenta, 'Ese documento o correo ya está registrado.');
        }

        // Insertar el usuario; los colaboradores quedan sin perfil hasta que el administrador apruebe.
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

        if ($tipoCuenta === 'cliente') {
            $stmtPerfil = $conexion->prepare(
                'INSERT INTO cliente (usuario_id_usuario) VALUES (?)'
            );
            if (!$stmtPerfil) {
                throw new mysqli_sql_exception($conexion->error);
            }
            $stmtPerfil->bind_param('i', $nuevoUsuarioId);
            $stmtPerfil->execute();
            $stmtPerfil->close();
        }

        $conexion->commit();
        $transaccionIniciada = false;
        $conexion->close();
        $_SESSION['csrf_registro'] = bin2hex(random_bytes(32));

        $mensaje = $tipoCuenta === 'cliente'
            ? 'Tu cuenta de cliente está lista. Inicia sesión para solicitar citas.'
            : 'Tu solicitud fue enviada al administrador. Podrás iniciar sesión cuando sea aprobada.';
        redirigirRegistro($tipoCuenta, $mensaje, true);
    } catch (mysqli_sql_exception $exception) {
        if ($transaccionIniciada) {
            $conexion->rollback();
        }
        error_log('Error al registrar una cuenta: ' . $exception->getMessage());
        $conexion->close();
        redirigirRegistro($tipoCuenta, 'No fue posible completar el registro. Verifica los datos e inténtalo de nuevo.');
    }
}

// Preparar estado inicial, mensajes y protección CSRF para mostrar el formulario.
$tipoCuenta = $_GET['tipo'] ?? ($_SESSION['registro_tipo'] ?? 'cliente');
if (!in_array($tipoCuenta, ['cliente', 'colaborador'], true)) {
    $tipoCuenta = 'cliente';
}
$mensajeError = $_SESSION['registro_error'] ?? '';
$mensajeExito = $_SESSION['registro_exito'] ?? '';
unset($_SESSION['registro_error'], $_SESSION['registro_exito']);
$_SESSION['registro_tipo'] = $tipoCuenta;
if (empty($_SESSION['csrf_registro'])) {
    $_SESSION['csrf_registro'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_registro'];
$conexion->close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear cuenta - HelpPets</title>
    <link rel="stylesheet" href="estilos/estilo_usuario.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>
    <header class="navbar">
        <div class="navbar-brand">
            <i data-lucide="star" class="navbar-icon" aria-hidden="true"></i>
            <span>Crear cuenta HelpPets</span>
        </div>
    </header>

    <main class="main-container">
        <section class="logo-section">
            <div class="logo-circle">
                <img src="estilos/veterinaria.webp" alt="Logo HelpPets">
            </div>
        </section>

        <section class="options-section registration-card">
            <h2>Crear cuenta</h2>
            <p class="registration-note">Elige si deseas registrarte como cliente o solicitar acceso como colaborador.</p>

            <?php if ($mensajeError !== '') { ?>
                <p class="registration-feedback registration-feedback-error" role="alert">
                    <?= htmlspecialchars($mensajeError, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php } ?>
            <?php if ($mensajeExito !== '') { ?>
                <p class="registration-feedback registration-feedback-success" role="status">
                    <?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php } ?>

            <form action="registrar_usuario.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="grupo-campo">
                    <label for="tipo_cuenta">Tipo de cuenta</label>
                    <select id="tipo_cuenta" name="tipo_cuenta" required>
                        <option value="cliente" <?= $tipoCuenta === 'cliente' ? 'selected' : '' ?>>Cliente</option>
                        <option value="colaborador" <?= $tipoCuenta === 'colaborador' ? 'selected' : '' ?>>Colaborador</option>
                    </select>
                </div>

                <div class="grupo-campo" id="rol-group" <?= $tipoCuenta === 'cliente' ? 'hidden' : '' ?>>
                    <label for="rol_id_rol">Rol de colaborador</label>
                    <select id="rol_id_rol" name="rol_id_rol">
                        <option value="">Selecciona un rol</option>
                        <?php foreach ($rolesColaborador as $rol) { ?>
                            <option value="<?= (int) $rol['id_rol'] ?>">
                                <?= htmlspecialchars($rol['nombre_rol'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php } ?>
                    </select>
                    <small>El rol quedará pendiente hasta que un administrador revise tu solicitud.</small>
                </div>

                <div class="grupo-campo">
                    <label for="nombre">Nombre completo</label>
                    <input type="text" id="nombre" name="nombre" maxlength="100" required>
                </div>
                <div class="grupo-campo">
                    <label for="documento">Documento</label>
                    <input type="text" id="documento" name="documento" maxlength="20" required>
                </div>
                <div class="grupo-campo">
                    <label for="correo">Correo electrónico</label>
                    <input type="email" id="correo" name="correo" maxlength="100" required>
                </div>
                <div class="grupo-campo">
                    <label for="telefono">Teléfono</label>
                    <input type="tel" id="telefono" name="telefono" maxlength="20" required>
                </div>
                <div class="grupo-campo">
                    <label for="direccion">Dirección</label>
                    <input type="text" id="direccion" name="direccion" maxlength="100" required>
                </div>
                <div class="grupo-campo">
                    <label for="contrasena">Contraseña</label>
                    <input type="password" id="contrasena" name="contrasena" minlength="8" maxlength="255" required>
                </div>
                <div class="grupo-campo">
                    <label for="confirmar_contrasena">Confirmar contraseña</label>
                    <input type="password" id="confirmar_contrasena" name="confirmar_contrasena" minlength="8" maxlength="255" required>
                </div>

                <div class="enlaces-extra">
                    <a href="index.html">¿Ya tienes cuenta? Inicia sesión</a>
                </div>
                <button type="submit" class="option-btn registration-submit">Enviar registro</button>
            </form>
        </section>
    </main>

    <footer class="footer">
        <p>Contacto: info@veterinaria.com | Teléfono: 123-456-7890</p>
        <p>© 2026 HelpPets</p>
    </footer>

    <script>
        lucide.createIcons();
        const accountType = document.getElementById("tipo_cuenta");
        const roleGroup = document.getElementById("rol-group");
        const roleSelect = document.getElementById("rol_id_rol");

        function updateRegistrationFields() {
            const isCollaborator = accountType.value === "colaborador";
            roleGroup.hidden = !isCollaborator;
            roleSelect.required = isCollaborator;
            roleSelect.disabled = !isCollaborator;
        }

        accountType.addEventListener("change", updateRegistrationFields);
        updateRegistrationFields();
    </script>
</body>
</html>
