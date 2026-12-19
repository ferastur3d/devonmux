<p align="center">
  <img src="assets/images/logo.png" alt="DevonMux Logo" width="96" />
</p>

<h1 align="center">DevonMux v2.0.1</h1>

<p align="center">
  <strong>Centro de control web, explorador de proyectos, auditoría de sintaxis/seguridad e IDE con cascada Multi-IA (Local &amp; Cloud).</strong>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL / MariaDB">
  <img src="https://img.shields.io/badge/Security-AES--256--GCM%20%2B%20CSRF-10B981?style=flat-square" alt="Security">
  <img src="https://img.shields.io/badge/Local%20AI-Ollama%20%7C%20LM%20Studio-38BDF8?style=flat-square" alt="Local AI">
  <img src="https://img.shields.io/badge/i18n-ES%20%7C%20EN-6366F1?style=flat-square" alt="ES / EN">
</p>

---

<p align="center">
  <img src="assets/images/hero-devonmux.webp" alt="DevonMux Control Center & Web IDE" width="920" />
</p>

## Qué es DevonMux

**DevonMux** es una aplicación web autoalojada para explorar carpetas de proyectos en tu servidor o PC local, detectar errores de sintaxis y vulnerabilidades, gestionar fichas técnicas, tareas e informes, y editar código de forma segura desde cualquier navegador (PC, Mac, tablet o móvil).

---

## Características principales

- **Explorador de servidor y buscador interno:**
  - Registro selectivo de carpetas del servidor o disco local, con opción de separar subcarpetas automáticamente en proyectos independientes.
  - Modo **Solo Lectura (RO)** o **Lectura/Escritura (RW)** por carpeta.
  - **Buscador de texto en archivos** del proyecto y **visor de código** con resaltado de palabras, contador de coincidencias y salto a línea.
- **Auditoría estática de sintaxis y seguridad (sin coste de API):**
  - Comprobación de errores de sintaxis PHP mediante `TOKEN_PARSE`.
  - Detección de patrones de riesgo (SQLi, XSS, CSRF, LFI/RFI, `eval()`, inyección de comandos, secretos escritos en código, archivos `.env`/`.sql` expuestos).
  - Clasificación por **criticidad** y **urgencia**, generación de informes HTML/PDF y conversión directa en tareas.
- **IDE Web completo (CodeMirror):**
  - Creación de **archivos y carpetas** respetando permisos y modo RO.
  - Barra de **Buscar (`Ctrl+F`)**, **Buscar y Reemplazar (`Ctrl+H`)** con distinción `Aa` y `Regex .*`, **Ir a línea (`Ctrl+G`)** y ajuste de línea (`Wrap`).
  - **Backups `.bak` automáticos** en `_backups/` antes de guardar, sobrescribir o eliminar archivos físicos, con restauración en 1 clic.
  - Soporte de **borradores fantasma** en base de datos y **asistente de parches paso a paso** (`<<<PATCH>>>`).
- **Cascada Multi-IA (Local 0 Tokens + Cloud):**
  - Motores locales compatibles con API OpenAI: **Ollama**, **LM Studio**, **llama.cpp**, **Jan**, **vLLM** y endpoints personalizados.
  - Proveedores Cloud: **Google Gemini**, **OpenAI**, **Anthropic Claude** y **xAI Grok**.
  - Priorización por orden `#1, #2, #3...` con salto automático en cascada si un modelo falla o agota cuota.
  - Claves cifradas en servidor con **AES-256-GCM** (retrocompatible con AES-256-CBC).
- **Control multiusuario y portal corporativo:**
  - Roles `admin`, `manager`, `developer` y `auditor`, con permisos granulares por carpeta (`Editar`, `Auditar`, `IDE`, `IA`, `Agentes`).
  - Protección contra fuerza bruta por IP y tokens CSRF en todas las peticiones mutadoras.
  - Generador opcional de portal de entrada multiusuario en la raíz del servidor web.
- **Multi-idioma:** Español (`es`) e Inglés (`en`) de serie, tanto en el panel como en el instalador y la landing (`presentacion.html`), con carga de nuevos paquetes `.json`.

<p align="center">
  <img src="assets/images/auditor-ide.png" alt="Auditoría de seguridad y parches paso a paso" width="48%" />
  <img src="assets/images/ai-cascade.png" alt="Cascada Multi-IA local y cloud" width="48%" />
</p>

---

## Flujo multi-dispositivo y con Muse

Al ejecutarse como aplicación web en tu servidor o PC Windows (XAMPP, Laragon, Nginx/Apache + PHP), puedes abrir DevonMux desde cualquier dispositivo en tu red local o túnel HTTPS privado (Tailscale / Cloudflare Tunnel), revisar hallazgos o código real con el buscador integrado, idear soluciones con Muse o con el Copilot integrado y aplicar los cambios con respaldo `.bak` automático.

<p align="center">
  <img src="assets/images/muse-multi-device.png" alt="DevonMux y Muse en múltiples dispositivos" width="840" />
</p>

---

## Requisitos

- **PHP 8.1 o superior** con extensiones `pdo_mysql`, `openssl`, `curl`, `mbstring`, `json` y `tokenizer`.
- **MySQL 5.7+ / MariaDB 10.3+**.
- Servidor web **Apache** (con `mod_rewrite`/`AllowOverride` para respetar `.htaccess`) o equivalente configurado para bloquear el acceso directo a `src/`, `templates/`, `config/` y `_backups/`.

---

## Instalación rápida

1. **Clona o descarga** el repositorio en tu directorio web (por ejemplo `C:\xampp\htdocs\devonmux\` o `/var/www/html/devonmux/`).
2. Asegúrate de que PHP tiene permisos de escritura en la carpeta raíz (para crear `config.php`), `config/` y `_backups/`.
3. Abre en tu navegador:
   ```text
   http://127.0.0.1/devonmux/
