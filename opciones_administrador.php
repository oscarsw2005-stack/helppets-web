<?php
session_start();

if (strcasecmp((string) ($_SESSION['rol'] ?? ''), 'Administrador') !== 0) {
    header('Location: index.html');
    exit;
}

if (empty($_SESSION['csrf_solicitudes'])) {
    $_SESSION['csrf_solicitudes'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_solicitudes'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Opciones de Administrador - HelpPets</title>
    <link rel="stylesheet" href="estilos/estilo_administrador.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>
    <header class="navbar">
        <div class="navbar-brand">
            <i data-lucide="star" class="navbar-icon" aria-hidden="true"></i>
            <span>Opciones de Administrador</span>
        </div>
        <div class="admin-navbar-actions">
            <button type="button" class="notification-toggle" id="notification-toggle"
                    aria-label="Solicitudes de colaboradores" aria-expanded="false"
                    aria-controls="notification-panel">
                <i data-lucide="bell" aria-hidden="true"></i>
                <span>Solicitudes</span>
                <span class="notification-count" id="notification-count" hidden>0</span>
            </button>
        </div>
    </header>

    <section class="notification-panel" id="notification-panel" aria-label="Solicitudes de colaboradores" hidden>
        <div class="notification-panel-heading">
            <div>
                <h2>Solicitudes de colaboradores</h2>
                <p>Aprueba el acceso y activa el perfil del rol solicitado.</p>
            </div>
            <button type="button" class="notification-refresh" id="notification-refresh">Actualizar</button>
        </div>
        <p class="notification-message" id="notification-message" role="status" aria-live="polite"></p>
        <div class="notification-list" id="notification-list"></div>
    </section>

    <main class="main-container">
        <section class="logo-section">
            <div class="logo-circle">
                <img src="estilos/veterinaria.webp" alt="Logo HelpPets">
            </div>
        </section>

        <section class="options-section">
            <nav class="options-menu" aria-label="Opciones de administración">
                <a href="panel_control.html" class="option-btn">
                    <i data-lucide="layout-dashboard" class="btn-icon" aria-hidden="true"></i>
                    <span>Panel de control</span>
                </a>
                <a href="opc_regis_nuv_emple.php" class="option-btn">
                    <i data-lucide="users-round" class="btn-icon" aria-hidden="true"></i>
                    <span>Registrar nuevo empleado</span>
                </a>
                <a href="gestion_roles.html" class="option-btn">
                    <i data-lucide="settings-2" class="btn-icon" aria-hidden="true"></i>
                    <span>Gestión de roles</span>
                </a>
                <a href="reportes.html" class="option-btn">
                    <i data-lucide="chart-no-axes-column-increasing" class="btn-icon" aria-hidden="true"></i>
                    <span>Reportes</span>
                </a>
                <a href="horarios.html" class="option-btn">
                    <i data-lucide="calendar-clock" class="btn-icon" aria-hidden="true"></i>
                    <span>Horarios</span>
                </a>
                <a href="logout.php" class="option-btn btn-logout">
                    <i data-lucide="lock" class="btn-icon" aria-hidden="true"></i>
                    <span>Cerrar sesión</span>
                </a>
            </nav>
        </section>
    </main>

    <footer class="footer">
        <p>Contacto: info@veterinaria.com | Teléfono: 123-456-7890</p>
        <p>© 2026 HelpPets</p>
    </footer>

    <script>
        lucide.createIcons();
        const csrfToken = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const toggle = document.getElementById("notification-toggle");
        const panel = document.getElementById("notification-panel");
        const count = document.getElementById("notification-count");
        const list = document.getElementById("notification-list");
        const message = document.getElementById("notification-message");

        function createTextElement(tagName, className, text) {
            const element = document.createElement(tagName);
            if (className) element.className = className;
            element.textContent = text;
            return element;
        }

        function createRequestCard(request) {
            const card = document.createElement("article");
            card.className = "notification-card";
            card.append(
                createTextElement("h3", "", request.nombre),
                createTextElement(
                    "p",
                    "notification-details",
                    request.nombre_rol + " · " + request.correo + " · Documento: " + request.documento
                )
            );

            const form = document.createElement("div");
            form.className = "notification-actions";
            if (request.nombre_rol.toLowerCase() === "veterinario") {
                const specialty = document.createElement("input");
                specialty.className = "notification-specialty";
                specialty.type = "text";
                specialty.maxLength = 45;
                specialty.placeholder = "Especialidad veterinaria (requerida para aprobar)";
                specialty.setAttribute("aria-label", "Especialidad veterinaria para " + request.nombre);
                form.append(specialty);
            }

            const approve = createTextElement("button", "notification-approve", "Aprobar");
            approve.type = "button";
            approve.addEventListener("click", () => resolveRequest(request.id_usuario, "aprobar", form, approve, reject));
            const reject = createTextElement("button", "notification-reject", "Rechazar");
            reject.type = "button";
            reject.addEventListener("click", () => resolveRequest(request.id_usuario, "rechazar", form, approve, reject));
            form.append(approve, reject);
            card.append(form);
            return card;
        }

        async function loadRequests() {
            message.textContent = "Cargando solicitudes…";
            try {
                const response = await fetch("solicitudes_colaborador.php", { credentials: "same-origin" });
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || "No se pudieron consultar las solicitudes.");

                const requests = data.solicitudes;
                count.textContent = String(requests.length);
                count.hidden = requests.length === 0;
                list.replaceChildren();
                if (requests.length === 0) {
                    list.append(createTextElement("p", "notification-empty", "No hay solicitudes pendientes."));
                } else {
                    requests.forEach(request => list.append(createRequestCard(request)));
                }
                message.textContent = "";
            } catch (error) {
                message.textContent = error.message || "No se pudieron cargar las solicitudes.";
                list.replaceChildren();
            }
        }

        async function resolveRequest(userId, action, form, approve, reject) {
            const specialty = form.querySelector(".notification-specialty");
            if (action === "aprobar" && specialty && specialty.value.trim() === "") {
                message.textContent = "Indica la especialidad para aprobar el perfil veterinario.";
                specialty.focus();
                return;
            }

            approve.disabled = true;
            reject.disabled = true;
            message.textContent = action === "aprobar" ? "Aprobando solicitud…" : "Rechazando solicitud…";
            try {
                const body = new URLSearchParams({
                    csrf_token: csrfToken,
                    usuario_id: String(userId),
                    accion: action,
                    especialidad: specialty ? specialty.value.trim() : ""
                });
                const response = await fetch("resolver_solicitud_colaborador.php", {
                    method: "POST",
                    credentials: "same-origin",
                    headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
                    body
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || "No se pudo procesar la solicitud.");
                await loadRequests();
                if (!message.textContent) message.textContent = data.mensaje;
            } catch (error) {
                message.textContent = error.message || "No se pudo procesar la solicitud.";
                approve.disabled = false;
                reject.disabled = false;
            }
        }

        toggle.addEventListener("click", () => {
            const isOpening = panel.hidden;
            panel.hidden = !isOpening;
            toggle.setAttribute("aria-expanded", String(isOpening));
            if (isOpening) loadRequests();
        });
        document.getElementById("notification-refresh").addEventListener("click", loadRequests);
        loadRequests();
    </script>
</body>
</html>
