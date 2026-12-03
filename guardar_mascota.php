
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

// 2. Si datos extra viene vacío, guardamos NULL en la base de datos
if ($datosExtra === "") {
    $datosExtra = null;
}

// 3. INSERT: cada dato va en su propia columna
$sql = "INSERT INTO mascota (nombre, raza, especie, sexo, peso, observaciones, datos_extra, Cliente_idCliente)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
$stmt = $conexion->prepare($sql);

if (!$stmt) {
    die("Error al preparar la consulta: " . $conexion->error);
}

$stmt->bind_param("ssssdssi", $nombre, $raza, $especie, $sexo, $peso, $descripcion, $datosExtra, $cliente);

// 4. Ejecutar
if ($stmt->execute()) {
    header("Location: registro_mascota_exitoso.html");
    exit;
} else {
    $error = $stmt->error;
    $stmt->close();
    $conexion->close();
    die("Error al registrar la mascota: " . $error);
}

$stmt->close();
$conexion->close();