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
    <link rel="stylesheet" href="estilos/panel_cliente.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>

    <header class="panel-topbar">
        <button class="sidebar-toggle" type="button" aria-controls="panel-sidebar" aria-expanded="true" aria-label="Ocultar menú lateral">
            <span aria-hidden="true">☰</span>
        </button>
        <div class="navbar-brand">
            <i data-lucide="star" class="navbar-icon"></i>
            <span>Opciones de Cliente</span>
        </div>
    </header>

    <div class="customer-layout">
        <button class="sidebar-backdrop" type="button" aria-label="Cerrar menú lateral"></button>
        <aside class="panel-sidebar" id="panel-sidebar" aria-label="Menú del cliente">
            <a class="sidebar-brand" href="panel_cliente.php">
                <img src="estilos/veterinaria.webp" alt="">
                <span>HelpPets</span>
            </a>
            <p class="sidebar-heading">Menú principal</p>
            <nav class="panel-nav">
                <a href="solicitud_cita.php" class="panel-nav-link">
                    <i data-lucide="calendar-days" class="btn-icon" aria-hidden="true"></i>
                    <span>Solicitar cita</span>
                </a>
                <a href="historial_clinico.html" class="panel-nav-link">
                    <i data-lucide="clipboard-list" class="btn-icon" aria-hidden="true"></i>
                    <span>Historial clínico</span>
                </a>
                <a href="actualizacion_datos.html" class="panel-nav-link">
                    <i data-lucide="user-round-pen" class="btn-icon" aria-hidden="true"></i>
                    <span>Actualizar datos</span>
                </a>
                <a href="registro_mascota.html" class="panel-nav-link">
                    <i data-lucide="paw-print" class="btn-icon" aria-hidden="true"></i>
                    <span>Registrar mascota</span>
                </a>
                <a href="logout.php" class="panel-nav-link logout-link">
                    <i data-lucide="log-out" class="btn-icon" aria-hidden="true"></i>
                    <span>Cerrar sesión</span>
                </a>
            </nav>
        </aside>

        <main class="customer-content">
            <section class="welcome-card" id="customer-home-view">
                <p class="welcome-eyebrow">Área de cliente</p>
                <h1>Bienvenido a HelpPets</h1>
                <p>Administra las citas, la información y el cuidado de tus mascotas desde el menú lateral.</p>
            </section>
            <iframe class="panel-view-frame" id="customer-view-frame" title="Contenido del panel" hidden></iframe>
        </main>
    </div>

    <footer class="footer">
        <p>Contacto: info@veterinaria.com | Teléfono: 123-456-7890</p>
        <p>© 2023 Veterinaria. Todos los derechos reservados.</p>
    </footer>

    <script>
        lucide.createIcons();

        const sidebarToggle = document.querySelector(".sidebar-toggle");
        const sidebarBackdrop = document.querySelector(".sidebar-backdrop");
        const homeView = document.getElementById("customer-home-view");
        const contentFrame = document.getElementById("customer-view-frame");
        const panelLinks = Array.from(document.querySelectorAll(".panel-nav-link:not(.logout-link)"));

        function showHomeView() {
            homeView.hidden = false;
            contentFrame.hidden = true;
            contentFrame.removeAttribute("src");
            panelLinks.forEach(function (link) {
                link.removeAttribute("aria-current");
            });
        }

        function openPanelView(link) {
            homeView.hidden = true;
            contentFrame.hidden = false;
            contentFrame.title = link.textContent.trim();
            contentFrame.src = link.href;
            panelLinks.forEach(function (panelLink) {
                if (panelLink === link) {
                    panelLink.setAttribute("aria-current", "page");
                } else {
                    panelLink.removeAttribute("aria-current");
                }
            });
        }

        panelLinks.forEach(function (link) {
            link.addEventListener("click", function (event) {
                event.preventDefault();
                openPanelView(link);
                if (window.matchMedia("(max-width: 760px)").matches) {
                    setSidebarCollapsed(true);
                }
            });
        });

        document.querySelector(".sidebar-brand").addEventListener("click", function (event) {
            event.preventDefault();
            showHomeView();
            if (window.matchMedia("(max-width: 760px)").matches) {
                setSidebarCollapsed(true);
            }
        });

        function setSidebarCollapsed(collapsed) {
            document.body.classList.toggle("sidebar-collapsed", collapsed);
            sidebarToggle.setAttribute("aria-expanded", String(!collapsed));
            sidebarToggle.setAttribute("aria-label", collapsed ? "Mostrar menú lateral" : "Ocultar menú lateral");
        }

        if (window.matchMedia("(max-width: 760px)").matches) {
            setSidebarCollapsed(true);
        }

        sidebarToggle.addEventListener("click", function () {
            setSidebarCollapsed(!document.body.classList.contains("sidebar-collapsed"));
        });
        document.querySelectorAll(".panel-nav-link[href^='#']").forEach(function (link) {
            link.addEventListener("click", function () {
                setSidebarCollapsed(true);
            });
        });
        sidebarBackdrop.addEventListener("click", function () {
            setSidebarCollapsed(true);
        });
        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                setSidebarCollapsed(true);
            }
        });
    </script>
</body>
</html>