<?php
session_start();
require_once __DIR__ . '/conexion_bd.php';

if (empty($_SESSION['id_cliente']) || strcasecmp($_SESSION['rol'] ?? '', 'Cliente') !== 0) {
    header('Location: index.html');
    exit;
}

$idCliente = (int) $_SESSION['id_cliente'];
$stmt = $conexion->prepare(
    "SELECT idmascota, nombre
     FROM mascota
     WHERE Cliente_idCliente = ?
     ORDER BY nombre"
);
if (!$stmt) {
    die("Error al consultar tus mascotas: " . $conexion->error);
}
$stmt->bind_param("i", $idCliente);
$stmt->execute();
$mascotas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$conexion->close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HelpPets - Solicitud de Cita</title>
    <link rel="stylesheet" href="estilos/solicitud_cita.css">
</head>
<body class="bg-pattern">

    <!-- Contenedor principal estilo ventana de navegador -->
    <div class="web-page-container">

        <!-- Franja Superior Azul ("Solicitud de cita") -->
        <header class="top-bar">
            <h1 class="options-title">Solicitud de cita</h1>
        </header>

        <!-- Cuerpo central con el formulario de solicitud -->
        <main class="main-content">
            <div class="form-card-container">
                
                <?php if (!$mascotas) { ?>
                    <p class="empty-pets">
                        Aún no tienes mascotas registradas.
                        <a href="registro_mascota.html">Registra una mascota</a> para solicitar una cita.
                    </p>
                <?php } else { ?>
                <form action="solicitar_cita.php" method="POST">
                    <!-- Campo Mascota (Obligatorio) -->
                    <div class="form-row">
                        <label for="mascota">MASCOTA:</label>
                        <select id="mascota" name="mascota_id" class="form-select" required>
                            <option value="">Seleccione mascota</option>
                            <?php foreach ($mascotas as $mascota) { ?>
                                <option value="<?= (int) $mascota['idmascota'] ?>">
                                    <?= htmlspecialchars($mascota['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>

                    <!-- Tipo de Servicio (Botones de opción / radio obligatorios) -->
                    <div class="form-row">
                        <label>TIPO DE<br>SERVICIO:</label>
                        <div class="service-radio-group">
                            <label class="radio-btn-label">
                                <input type="radio" name="tipo_servicio" value="medico" required> 
                                <span>medico</span>
                            </label>
                            <label class="radio-btn-label">
                                <input type="radio" name="tipo_servicio" value="peluqueria" required> 
                                <span>peluqueria</span>
                            </label>
                        </div>
                    </div>

                    <!-- Fecha / Horarios configurados por el administrador (Obligatorio) -->
                    <div class="form-row">
                        <label for="fecha_hora">FECHA Y HORA:</label>
                        <input id="fecha_hora" name="fecha_hora" type="datetime-local"
                               min="<?= htmlspecialchars(date('Y-m-d\TH:i'), ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <!-- Botón Enviar -->
                    <div class="button-container">
                        <button type="submit" class="btn-submit">ENVIAR</button>
                        <a href="panel_cliente.php" class="btn-panel-back">Volver al panel cliente</a>
                    </div>

                </form>
                <?php } ?>
            </div>
        </main>

    </div>

</body>
</html>