<?php
session_start();
require_once __DIR__ . '/conexion_bd.php';

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST'
    || empty($_SESSION['id_cliente'])
    || strcasecmp($_SESSION['rol'] ?? '', 'Cliente') !== 0
) {
    http_response_code(403);
    die('Acceso no permitido.');
}

$idMascota = filter_var($_POST['mascota_id'] ?? '', FILTER_VALIDATE_INT);
$tipoServicio = $_POST['tipo_servicio'] ?? '';
$fechaEntrada = trim($_POST['fecha_hora'] ?? '');

if (!$idMascota || !in_array($tipoServicio, ['medico', 'peluqueria'], true) || $fechaEntrada === '') {
    http_response_code(400);
    die('Completa todos los datos de la solicitud.');
}

$fechaHora = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $fechaEntrada);
$erroresFecha = DateTimeImmutable::getLastErrors();
if (
    !$fechaHora
    || ($erroresFecha !== false && ($erroresFecha['warning_count'] > 0 || $erroresFecha['error_count'] > 0))
    || $fechaHora->format('Y-m-d\TH:i') !== $fechaEntrada
    || $fechaHora <= new DateTimeImmutable()
) {
    http_response_code(400);
    die('Selecciona una fecha y hora futuras válidas.');
}

$idCliente = (int) $_SESSION['id_cliente'];
$stmt = $conexion->prepare(
    "SELECT idmascota
     FROM mascota
     WHERE idmascota = ? AND Cliente_idCliente = ?
     LIMIT 1"
);
if (!$stmt) {
    die('No fue posible validar la mascota: ' . $conexion->error);
}
$stmt->bind_param('ii', $idMascota, $idCliente);
$stmt->execute();
$stmt->store_result();
$mascotaPropia = $stmt->num_rows === 1;
$stmt->close();

if (!$mascotaPropia) {
    http_response_code(403);
    die('La mascota seleccionada no pertenece a tu cuenta.');
}

$fechaParaBaseDeDatos = $fechaHora->format('Y-m-d H:i:s');
$stmt = null;

try {
    $conexion->begin_transaction();
    $stmt = $conexion->prepare('CALL sp_solicitar_cita(?, ?, ?)');
    $stmt->bind_param('iss', $idMascota, $tipoServicio, $fechaParaBaseDeDatos);
    $stmt->execute();
    $stmt->close();
    $stmt = null;
    $conexion->commit();
} catch (mysqli_sql_exception $error) {
    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
    $conexion->rollback();
    error_log('Error al registrar cita: ' . $error->getMessage());
    $conexion->close();
    http_response_code(409);
    die('No se pudo registrar la cita. Verifica que la fecha y hora estén disponibles e inténtalo nuevamente.');
}

$conexion->close();
header('Location: solicitud_cita_mensaje.html');
exit;
