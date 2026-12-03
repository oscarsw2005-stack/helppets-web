<?php
session_start();

if (
    empty($_SESSION['id_usuario'])
    || !isset($_SESSION['rol'])
    || strcasecmp($_SESSION['rol'], 'Cliente') !== 0
) {
    header('Location: index.html');
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HelpPets - Opciones Cliente</title>
    <link rel="stylesheet" href="estilos/estilo_administrador.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>

    <header class="navbar">
        <div class="navbar-brand">
            <i data-lucide="star" class="navbar-icon"></i>
            <span>Opciones de Cliente</span>
        </div>
    </header>

    <main class="main-container">
        <section class="logo-section">
            <div class="logo-circle">
                <img src="estilos/veterinaria.webp" alt="Logo HelpPets">
            </div>
        </section>

        <section class="options-section">
            <nav class="options-menu">
                <a href="solicitud_cita.html" class="option-btn">
                    <i data-lucide="paw-print" class="btn-icon"></i>
                    <span>Solicitar cita</span>
                </a>

                <a href="historial_clinico.html" class="option-btn">
                    <i data-lucide="paw-print" class="btn-icon"></i>
                    <span>HISTORIAL CLINICO</span>
                </a>

                <a href="actualizacion_datos.html" class="option-btn">
                    <i data-lucide="refresh-cw" class="btn-icon"></i>
                    <span>Actualizar datos</span>
                </a>

                <a href="registro_mascota.html" class="option-btn">
                    <i data-lucide="paw-print" class="btn-icon"></i>
                    <span>Registrar mascota</span>
                </a>

                    <a href="index.html" class="btn-option btn-red">
                        <i data-lucide="lock" class="btn-icon"></i>
                        <span>Cerrar sesión</span>
                    </a>

                </div>

            </div>
        </main>

    <footer class="footer">
        <p>Contacto: info@veterinaria.com | Teléfono: 123-456-7890</p>
        <p>© 2023 Veterinaria. Todos los derechos reservados.</p>
    </footer>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>