<?php
require_once "conexion_bd.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $documento  = trim($_POST["documento"] ?? "");
    $nombre     = trim($_POST["nombre"] ?? "");
    if ($nombre === "") {
        $nombre = trim(($_POST["nombres"] ?? "") . " " . ($_POST["apellidos"] ?? ""));
    }
    $correo     = trim($_POST["correo"] ?? "");
    $telefono   = trim($_POST["telefono"] ?? "");
    $direccion  = trim($_POST["direccion"] ?? "");
    $contrasena = $_POST["contrasena"] ?? "";
    $rol_id_rol = 4; // Cliente

    $confirmar_contrasena = $_POST["confirmar_contrasena"] ?? "";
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

    // Guardar contraseña encriptada (COLUMNA VARCHAR(255))
    $hash = password_hash($contrasena, PASSWORD_DEFAULT);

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
