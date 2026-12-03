
<?php
session_start();
require_once "conexion_bd.php";

if (
    $_SERVER["REQUEST_METHOD"] !== "POST"
    || empty($_SESSION["id_cliente"])
    || ($_SESSION["rol"] ?? "") !== "Cliente"
) {
    die("Acceso no permitido.");
}

// 1. Recibir datos del formulario
$nombre      = trim($_POST['nombre'] ?? '');
$raza        = trim($_POST['raza'] ?? '');
$especie     = trim($_POST['especie'] ?? '');
$sexo        = trim($_POST['sexo'] ?? '');
$cliente     = (int) $_SESSION["id_cliente"];
$pesoEntrada = $_POST['peso'] ?? '';
$peso        = is_numeric($pesoEntrada) ? (float) $pesoEntrada : 0;
$descripcion = trim($_POST['descripcion'] ?? '');
$datosExtra  = trim($_POST['datos_extra'] ?? '');

$razasPorEspecie = [
    'Canino' => ['Criollo', 'Labrador', 'Poodle'],
    'Felino' => ['Siamés', 'Persa'],
];

if (
    $nombre === '' || strlen($nombre) > 45
    || !isset($razasPorEspecie[$especie])
    || !in_array($raza, $razasPorEspecie[$especie], true)
    || !in_array($sexo, ['Macho', 'Hembra'], true)
    || $peso <= 0 || $peso > 999.99
    || $descripcion === '' || strlen($descripcion) > 45
) {
    die("Completa todos los campos obligatorios de la mascota.");
}

$stmt_raza = $conexion->prepare(
    "SELECT r.idraza
     FROM raza r
     JOIN especie e ON e.idespecie = r.especie_idespecie
     WHERE r.nombre_raza = ? AND e.nombre_especie = ?
     LIMIT 1"
);
if (!$stmt_raza) {
    die("Error al validar la raza: " . $conexion->error);
}
$stmt_raza->bind_param("ss", $raza, $especie);
$stmt_raza->execute();
$stmt_raza->bind_result($id_raza);
$raza_encontrada = $stmt_raza->fetch();
$stmt_raza->close();

if (!$raza_encontrada) {
    die("La raza seleccionada no corresponde a la especie indicada.");
}

// 2. Si datos extra viene vacío, guardamos NULL en la base de datos
if ($datosExtra === "") {
    $datosExtra = null;
}

$columnas_resultado = $conexion->query("SHOW COLUMNS FROM mascota");
if (!$columnas_resultado) {
    die("Error al consultar el esquema de mascotas: " . $conexion->error);
}
$columnas_mascota = array_column($columnas_resultado->fetch_all(MYSQLI_ASSOC), "Field");
$columnas_resultado->free();

if (in_array("raza_idraza", $columnas_mascota, true)) {
    $sql = "INSERT INTO mascota (nombre, sexo, peso, observaciones, datos_extra, raza_idraza, Cliente_idCliente)
            VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conexion->prepare($sql);
    if (!$stmt) {
        die("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("ssdssii", $nombre, $sexo, $peso, $descripcion, $datosExtra, $id_raza, $cliente);
} elseif (
    in_array("raza", $columnas_mascota, true)
    && in_array("especie", $columnas_mascota, true)
) {
    $sql = "INSERT INTO mascota (nombre, raza, especie, sexo, peso, observaciones, datos_extra, Cliente_idCliente)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conexion->prepare($sql);
    if (!$stmt) {
        die("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("ssssdssi", $nombre, $raza, $especie, $sexo, $peso, $descripcion, $datosExtra, $cliente);
} else {
    die("El esquema actual de mascotas no contiene las columnas esperadas.");
}

if ($stmt->execute()) {
    $stmt->close();
    $conexion->close();
    header("Location: registro_mascota_exitoso.html");
    exit;
}

$error = $stmt->error;
$stmt->close();
$conexion->close();
die("Error al registrar la mascota: " . $error);