<?php
session_start();

// Limitar el formulario de creación de cuentas de personal a administradores autenticados.
if (strcasecmp($_SESSION['rol'] ?? '', 'Administrador') !== 0) {
    header('Location: index.html');
    exit;
}

require_once __DIR__ . '/conexion_bd.php';

// Mostrar únicamente los roles no cliente que tienen un perfil soportado por el proyecto.
$rolesDisponibles = [];
$resultadoRoles = $conexion->query(
    "SELECT id_rol, nombre_rol FROM rol ORDER BY nombre_rol"
);
if (!$resultadoRoles) {
    http_response_code(500);
    exit('No fue posible consultar los roles disponibles.');
}

$rolesSoportados = ['administrador', 'recepcionista', 'veterinario'];
foreach ($resultadoRoles->fetch_all(MYSQLI_ASSOC) as $rol) {
    if (in_array(strtolower(trim($rol['nombre_rol'])), $rolesSoportados, true)) {
        $rolesDisponibles[] = $rol;
    }
}
$resultadoRoles->free();
$conexion->close();

// Preparar protección CSRF y mensajes de una sola vista para el formulario.
if (empty($_SESSION['csrf_empleado'])) {
    $_SESSION['csrf_empleado'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_empleado'];
$mensajeError = $_SESSION['empleado_error'] ?? '';
$mensajeExito = $_SESSION['empleado_exito'] ?? '';
unset($_SESSION['empleado_error'], $_SESSION['empleado_exito']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear cuenta de personal - HelpPets</title>
    <link rel="stylesheet" href="estilos/estilo_nuvempleado.css">
</head>
<body>
    <header class="navbar">
        <div class="navbar-brand">
            <span>Crear cuenta de personal</span>
        </div>
        <div class="navbar-actions">
            <a href="panel_control.html" class="nav-btn btn-back">Volver al panel</a>
            <a href="logout.php" class="nav-btn btn-logout-top">Cerrar sesión</a>
        </div>
    </header>

    <main class="main-container">
        <section class="logo-section">
            <div class="logo-circle">
                <img src="estilos/veterinaria.webp" alt="Logo HelpPets">
            </div>
        </section>

        <section class="form-section">
            <form action="guardar_empleado.php" method="POST" class="employee-form">
                <h1>Registrar usuario no cliente</h1>
                <p class="form-note">Solo un administrador puede asignar roles de personal.</p>

                <?php if ($mensajeError !== '') { ?>
                    <p class="form-feedback form-feedback-error" role="alert">
                        <?= htmlspecialchars($mensajeError, ENT_QUOTES, 'UTF-8') ?>
                    </p>
                <?php } ?>
                <?php if ($mensajeExito !== '') { ?>
                    <p class="form-feedback form-feedback-success" role="status">
                        <?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?>
                    </p>
                <?php } ?>

                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-group">
                    <label for="nombre_completo">Nombre completo</label>
                    <input type="text" id="nombre_completo" name="nombre_completo" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="documento_identidad">Documento de identidad</label>
                    <input type="text" id="documento_identidad" name="documento_identidad" maxlength="20" required>
                </div>

                <div class="form-group">
                    <label for="correo_electronico">Correo electrónico</label>
                    <input type="email" id="correo_electronico" name="correo_electronico" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="telefono">Teléfono</label>
                    <input type="tel" id="telefono" name="telefono" maxlength="20" required>
                </div>

                <div class="form-group">
                    <label for="direccion">Dirección</label>
                    <input type="text" id="direccion" name="direccion" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="rol_id_rol">Rol</label>
                    <select id="rol_id_rol" name="rol_id_rol" required>
                        <option value="">Selecciona un rol no cliente</option>
                        <?php foreach ($rolesDisponibles as $rol) { ?>
                            <option value="<?= (int) $rol['id_rol'] ?>">
                                <?= htmlspecialchars($rol['nombre_rol'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="form-group" id="especialidad-group" hidden>
                    <label for="especialidad">Especialidad veterinaria</label>
                    <input type="text" id="especialidad" name="especialidad" maxlength="45">
                </div>

                <div class="form-group">
                    <label for="contrasena_temporal">Contraseña inicial</label>
                    <input type="password" id="contrasena_temporal" name="contrasena_temporal" minlength="8" maxlength="255" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-submit">Crear cuenta</button>
                    <a href="panel_control.html" class="btn-cancel">Cancelar</a>
                </div>
            </form>
        </section>
    </main>

    <footer class="footer">
        <p>Contacto: info@veterinaria.com | Teléfono: 123-456-7890</p>
        <p>© 2026 HelpPets</p>
    </footer>

    <script>
        const roleSelect = document.getElementById("rol_id_rol");
        const specialtyGroup = document.getElementById("especialidad-group");
        const specialtyInput = document.getElementById("especialidad");

        function updateSpecialtyField() {
            const selectedRole = roleSelect.options[roleSelect.selectedIndex];
            const isVeterinarian = selectedRole
                && selectedRole.textContent.trim().toLowerCase() === "veterinario";
            specialtyGroup.hidden = !isVeterinarian;
            specialtyInput.required = Boolean(isVeterinarian);
        }

        roleSelect.addEventListener("change", updateSpecialtyField);
        updateSpecialtyField();
    </script>
</body>
</html>
