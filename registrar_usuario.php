<?php
require_once "conexion_bd.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Leer campos de texto sin aceptar arreglos u otros tipos inesperados del POST.
    $leerTexto = static function (string $campo): string {
        $valor = $_POST[$campo] ?? "";
        return is_string($valor) ? trim($valor) : "";
    };

    $documento  = $leerTexto("documento");
    $nombre     = $leerTexto("nombre");
    if ($nombre === "") {
        $nombre = trim($leerTexto("nombres") . " " . $leerTexto("apellidos"));
    }
    $correo     = $leerTexto("correo");
    $telefono   = $leerTexto("telefono");
    $direccion  = $leerTexto("direccion");
    $contrasenaEnviada = $_POST["contrasena"] ?? "";
    $contrasena = is_string($contrasenaEnviada) ? $contrasenaEnviada : "";

    $confirmarEnviada = $_POST["confirmar_contrasena"] ?? "";
    $confirmar_contrasena = is_string($confirmarEnviada) ? $confirmarEnviada : "";
    if (
        $documento === "" || $nombre === "" || $correo === "" || $telefono === ""
        || $direccion === "" || $contrasena === ""
    ) {
        die("Completa todos los campos obligatorios.");
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($nombre) > 100 || strlen($documento) > 20
        || strlen($telefono) > 20 || strlen($direccion) > 100) {
        die("Verifica el formato y la longitud de los datos ingresados.");
    }

    if ($confirmar_contrasena !== "" && $confirmar_contrasena !== $contrasena) {
        die("Las contraseñas no coinciden.");
    }

    // Comprobar si ya existe documento o correo
    $stmt_check = $conexion->prepare("SELECT id_usuario FROM usuario WHERE documento = ? OR correo = ?");
    $stmt_check->bind_param("ss", $documento, $correo);
    $stmt_check->execute();
    $stmt_check->store_result();

    if ($stmt_check->num_rows > 0) {
        $stmt_check->close();
        die("Ese documento o correo ya está registrado.");
    }
    $stmt_check->close();

    // Asignar siempre el rol Cliente desde el servidor; el formulario no puede elegir otro rol.
    $stmt_rol = $conexion->prepare(
        "SELECT id_rol FROM rol WHERE LOWER(nombre_rol) = 'cliente' LIMIT 1"
    );
    if (!$stmt_rol || !$stmt_rol->execute()) {
        if ($stmt_rol) {
            $stmt_rol->close();
        }
        die("No fue posible verificar el rol de cliente.");
    }

    $rol_cliente = $stmt_rol->get_result()->fetch_assoc();
    $stmt_rol->close();
    if (!$rol_cliente) {
        die("El rol de cliente no está configurado.");
    }
    $rol_id_rol = (int) $rol_cliente["id_rol"];

    // Guardar la contraseña como hash compatible con la columna contrasena VARCHAR(255).
    $hash = password_hash($contrasena, PASSWORD_DEFAULT);

    // Crear el usuario y su perfil de cliente en una sola transacción.
    $conexion->begin_transaction();
    $stmt = $conexion->prepare(
        "INSERT INTO usuario (nombre, documento, telefono, correo, direccion, contrasena, rol_id_rol)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        $conexion->rollback();
        die("Error al preparar el registro: " . $conexion->error);
    }
    $stmt->bind_param("ssssssi", $nombre, $documento, $telefono, $correo, $direccion, $hash, $rol_id_rol);

    if ($stmt->execute()) {
        $id_nuevo_usuario = $conexion->insert_id;

        $stmt_cli = $conexion->prepare("INSERT INTO cliente (usuario_id_usuario) VALUES (?)");
        if (!$stmt_cli) {
            $stmt->close();
            $conexion->rollback();
            die("Error al preparar el perfil de cliente: " . $conexion->error);
        }
        $stmt_cli->bind_param("i", $id_nuevo_usuario);
        if (!$stmt_cli->execute()) {
            $error = $stmt_cli->error;
            $stmt_cli->close();
            $stmt->close();
            $conexion->rollback();
            die("Error al crear el perfil de cliente: " . $error);
        }
        $stmt_cli->close();

        $stmt->close();
        $conexion->commit();
        $conexion->close();

        header("Location: registro_exitoso.html");
        exit;
    } else {
        $error = $stmt->error;
        $stmt->close();
        $conexion->rollback();
        die("Error al guardar el usuario: " . $error);
    }
}

$conexion->close();
