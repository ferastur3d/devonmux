<div align="center">

<img src="assets/images/logo.webp" alt="Logo de DevOnMux" width="160">

# DevOnMux

**Controla tu código y programa con IA y Muse desde cualquier pantalla**

🇬🇧 [English](README.md) | 🇪🇸 **Español**

![Versión](https://img.shields.io/badge/versi%C3%B3n-v2.0.1-blue)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4)
![MySQL](https://img.shields.io/badge/MySQL-8.0%2B%20%7C%20MariaDB-4479A1)
![Licencia](https://img.shields.io/badge/licencia-MIT-green)

[📖 Manual web](docs/index.html) · [🧭 Manual completo](docs/manual.html) · [🎬 Presentación](https://ferastur3d.github.io/devonmux/presentacion.html) · [🛠 Instalación](docs/INSTALLATION.md) · [🔐 Seguridad](SECURITY.md)

<img src="assets/images/hero-devonmux.webp" alt="Panel de DevOnMux" width="860">

</div>

> ⚠️ **Seguridad primero.** DevOnMux te da a ti —y a los modelos de IA que conectes— acceso real al código de tu servidor. Instálalo solo en servidores que controles, siempre con HTTPS, con una contraseña fuerte, y no subas nunca tu carpeta `config/` ni tus claves API a un repositorio. Lee [SECURITY.md](SECURITY.md) antes de exponerlo.

## Índice

- [¿Qué es DevOnMux?](#qué-es-devonmux)
- [¿Para quién es y qué problema resuelve?](#para-quién-es-y-qué-problema-resuelve)
- [Qué puedes hacer con él](#qué-puedes-hacer-con-él)
- [Flujos de ejemplo](#flujos-de-ejemplo)
- [¿Por qué no FTP + editor suelto + chatbot?](#por-qué-no-ftp--editor-suelto--chatbot)
- [Qué no es DevOnMux: límites honestos](#qué-no-es-devonmux-límites-honestos)
- [Capturas](#capturas)
- [Módulos](#módulos)
- [Arquitectura](#arquitectura)
- [Requisitos](#requisitos)
- [Instalación rápida](#instalación-rápida)
- [Configuración](#configuración)
- [Seguridad](#seguridad)
- [Estructura del repositorio](#estructura-del-repositorio)
- [Hoja de ruta](#hoja-de-ruta)
- [Cambios](#cambios)
- [Licencia y créditos](#licencia-y-créditos)

## ¿Qué es DevOnMux?

DevOnMux es una webapp autoalojada escrita en PHP que te permite controlar los archivos de tu hosting en internet o los de tu ordenador en local: da igual el sistema operativo, solo necesita ejecutar PHP. Recuerda tus agentes y los usa, realiza tareas y saca informes de todo tipo, procesando tus documentos con IA local o externa para mejorarlos directamente, con la ayuda de Muse de Meta o de otro agente. Descubre y audita tus aplicaciones y te deja editar, crear y organizar sus archivos desde cualquier pantalla —ordenador, tableta o móvil—.

Nació para gobernar cientos de pequeños proyectos web en una sola cuenta de hosting: en vez de abrir un cliente FTP y un editor local para cada cambio, abres DevOnMux, eliges el proyecto y a trabajar, con tus propios proveedores de IA, tu cascada de modelos y Muse operando la interfaz cuando tú quieras.

Ideas clave:

- **Tu servidor, tu código.** Sin dependencia de un SaaS: DevOnMux corre en tu hosting y tu base de datos.
- **Agentes con memoria.** Guarda tus agentes y habilidades una vez y reutilízalos en cualquier proyecto para realizar tareas, mejorar documentos y generar informes, con IA local o externa.
- **IA visible.** Cada llamada muestra qué proveedor y modelo respondió, qué dijo y cuánto tardó. Nada de esperas silenciosas.
- **Seguro por defecto.** Copias antes de escribir, secretos enmascarados, rutas internas del servidor nunca visibles y confirmaciones antes de acciones destructivas.


## ¿Para quién es y qué problema resuelve?

DevOnMux es para quien acumula proyectos web más rápido de lo que puede mantenerlos: una cuenta de hosting compartido con decenas o cientos de aplicaciones pequeñas, un árbol de carpetas local lleno de experimentos, webs de clientes, utilidades e ideas a medias, y ningún sitio único donde verlos todos, entender su estado y actuar sobre ellos.

La alternativa habitual es un apaño: un cliente FTP para mirar archivos, un IDE pesado de escritorio para editarlos, un chatbot en otra pestaña que no sabe nada de tu código, y tu memoria para recordar qué proyecto está roto, cuál no tiene README y cuál tenías que revisar. Cada cambio pequeño significa abrir tres herramientas y reconstruir el contexto.

DevOnMux sustituye ese apaño por una sola webapp que vive donde vive tu código:

- **En tu hosting en internet**, para gobernar cada proyecto desde cualquier pantalla —ordenador, tableta o móvil— sin instalar nada en el aparato que tengas en la mano.
- **O en local en tu propio ordenador**, en Windows, Linux o macOS, porque solo necesita PHP. La misma interfaz, los mismos agentes y los mismos hábitos, estén donde estén los archivos.
- **Con la IA dentro del flujo de trabajo, no al lado.** Tus agentes, tus proveedores, tu cascada de modelos —IA local o externa— procesando los documentos reales del proyecto real, y Muse de Meta capaz de operar la propia interfaz cuando quieres un segundo par de manos.

Si mantienes una sola web, quizá no necesitas DevOnMux. Si mantienes muchas, convierte una carpeta llena de proyectos olvidados en un taller gobernado.

## Qué puedes hacer con él

Usos concretos y cotidianos, todo desde el navegador y en tu propio servidor:

- **Auditar la seguridad de todos tus proyectos y sacar un informe.** El Explorador descubre las carpetas de tu hosting, las registra como proyectos y el Auditor las escanea en busca de riesgos y tareas urgentes: ves los puntos débiles de toda la cuenta de un vistazo, sin abrir proyecto a proyecto.
- **Documentar un proyecto con agentes, en serie.** Ejecutas un agente recordado que escribe un README para GitHub, esperas a que termine y luego ejecutas el agente que genera un informe HTML de estado. Los agentes escriben archivos nuevos y nunca sobrescriben: cada ejecución deja una huella que puedes comparar.
- **Mejorar documentos y código con IA sin salir de la webapp.** Pides al copiloto o a un agente que procese un documento con IA local o externa y aplique la mejora directamente sobre el archivo, con copia previa antes de escribir.
- **Programar con Muse de Meta, o con otro agente.** Muse puede operar DevOnMux desde el navegador: abrir un proyecto, leer sus archivos, crear y editar código por la misma interfaz que usas tú. ¿Prefieres otro agente? La interfaz es una webapp normal; cualquier agente capaz de manejar un navegador puede trabajar en ella, y el copiloto integrado cubre el resto.
- **Explorar y editar archivos del hosting sin FTP.** Árbol de archivos, editor, crear/renombrar/borrar con diálogos en página, inventario de archivos registrados y copias con restauración. Sin cliente FTP y sin descargar un archivo para corregir una línea.
- **Trabajar en local en cualquier sistema operativo.** Windows, Linux o macOS: si la máquina ejecuta PHP, ejecuta DevOnMux, con los mismos agentes e informes que en el hosting.
- **Recordar agentes para tareas repetidas.** Guardas un agente una vez —«escribe el README», «revisa este código», «resume el estado de este proyecto»— y lo reutilizas en cualquier proyecto, en vez de volver a explicarle la tarea a un chatbot cada vez.
- **Revisar riesgos, copias y estado proyecto a proyecto.** El Panel muestra archivos, riesgos, tareas pendientes y actividad reciente de cada aplicación descubierta: el mantenimiento se convierte en una lista que vas trabajando, no en una sorpresa con la que te tropiezas.

## Flujos de ejemplo

### De cientos de carpetas a un informe

1. Abres DevOnMux en tu hosting y dejas que el Explorador descubra las carpetas.
2. Registras como proyectos las que te importan (o todas, y podas después).
3. Ejecutas el Auditor: los riesgos y tareas urgentes aparecen por proyecto en el Panel.
4. Lanzas tu agente de informes sobre los proyectos que importan, de uno en uno, y recoges un informe HTML de estado nuevo para cada uno: archivo nuevo en cada ejecución, nada sobrescrito.
5. Trabajas la lista: arreglar, documentar, copiar. Al mes siguiente repites y comparas informes.

### Un agente que documenta un proyecto

1. Eliges un proyecto sin README; el Panel los hace fáciles de localizar.
2. Ejecutas sobre él tu agente recordado «README para GitHub». DevOnMux le pasa los archivos reales del proyecto, con tu cascada de modelos, y muestra qué modelo respondió y cuánto tardó.
3. Revisas el archivo generado en el IDE, lo ajustas con el copiloto si hace falta y lo publicas. El agente queda guardado para el siguiente proyecto.

### Mejorar un documento con IA

1. Abres el documento en el IDE.
2. Pides al copiloto —o ejecutas un agente guardado— que lo mejore con IA local o externa, la que hayas configurado.
3. DevOnMux hace una copia previa, aplica la mejora directamente sobre el archivo y te muestra el modelo, su respuesta y el tiempo que tardó. Si no te gusta el resultado, restauras la copia.

## ¿Por qué no FTP + editor suelto + chatbot?

| El apaño | Con DevOnMux |
|---|---|
| El FTP muestra archivos, pero no sabe nada de proyectos, riesgos ni estado. | Los proyectos se descubren, se registran y se auditan; el estado se ve de un vistazo. |
| Un IDE de escritorio edita bien, pero solo en la máquina donde está instalado. | Cualquier pantalla con navegador: el taller está donde está el código. |
| Un chatbot responde en general, sin tus archivos, y olvida tus instrucciones. | Los agentes se recuerdan, se ejecutan sobre los documentos reales y cada llamada al modelo es visible. |
| Los informes son manuales: abrir, mirar, escribir y repetir por proyecto. | Los agentes generan README e informes de estado en serie, como archivos nuevos listos para comparar. |
| Las copias dependen de tu disciplina antes de cada edición arriesgada. | Copias antes de escribir y confirmaciones antes de acciones destructivas, integradas. |

Sin cifras mágicas: DevOnMux no convierte un mal modelo en bueno ni un proyecto roto en sano. Quita la fricción entre ver tus proyectos, entenderlos y actuar sobre ellos con IA.

## Qué no es DevOnMux: límites honestos

- **No es un servicio alojado.** Lo instalas en un servidor u ordenador que controlas; no hay una nube de DevOnMux guardando tu código.
- **Necesita PHP y HTTPS.** PHP 8.1+ y MySQL/MariaDB, servido por HTTPS con una contraseña de administrador fuerte. Sin HTTPS, no lo expongas.
- **La IA actúa bajo tu supervisión.** Los agentes y el copiloto pueden escribir archivos reales. Revisa lo que producen, conserva las copias y ejecuta los agentes que escriben de uno en uno.
- **Tus claves son tuyas, y tu responsabilidad.** No subas nunca `config/`, `.env` ni claves API a un repositorio. DevOnMux enmascara los secretos en pantalla, en informes y en el contexto IA, pero no puede proteger una clave que publiques tú.
- **No sustituye al control de versiones.** Usa Git para el historial; usa DevOnMux para gobernar, auditar, documentar y mejorar lo que realmente hay en el servidor.

## Capturas

| Auditor e IDE | Cascada de IA | Muse multiagente |
|---|---|---|
| ![Auditor e IDE](assets/images/auditor-ide.webp) | ![Cascada de IA](assets/images/ai-cascade.webp) | ![Muse multiagente](assets/images/muse-multi-device.webp) |

## Módulos

| Módulo | Qué hace |
|---|---|
| **Panel** | Salud de cada aplicación descubierta: archivos, riesgos, tareas pendientes y actividad reciente de un vistazo. |
| **Explorador / Auditor** | Descubre carpetas en el hosting, las registra como proyectos y las escanea en busca de riesgos y tareas urgentes. |
| **IDE** | Árbol de archivos, editor, crear/renombrar/borrar con diálogos en página, inventario de archivos registrados y copias con restauración. |
| **Agentes** | Agentes y habilidades de IA reutilizables (README, informe HTML, revisor de código…) que se ejecutan sobre un proyecto, de uno en uno, escribiendo archivos nuevos, nunca sobrescribiendo. |
| **Muse** | Opera DevOnMux con Muse desde el navegador: abrir un proyecto, leer sus archivos, crear y editar código por la misma interfaz que usas tú. |
| **Copiloto** | Copiloto senior flotante con cascada priorizada de tus proveedores y modelos; muestra el modelo que respondió y cada intento fallido. |
| **Administración** | Usuarios, permisos y ajustes. Solo administrador por defecto; sin registro abierto. |
| **Sistema** | Instalador, actualizaciones de esquema, comprobaciones de configuración y mantenimiento. |

## Arquitectura

```mermaid
flowchart TD
    Browser["Navegador / Muse"] --> Index["index.php<br/>punto de entrada"]
    Index --> Router["src/ApiRouter.php<br/>rutas y API"]
    Router --> Core["src/<br/>AIConfigManager · AutoExplorer<br/>Helpers · Installer · Schema · Security"]
    Router --> Template["templates/workspace.php<br/>carcasa del espacio de trabajo"]
    Template --> Assets["assets/css/app.css<br/>assets/js/app.js"]
    Core --> DB[("MySQL / MariaDB")]
    Core --> FS["Sistema de archivos<br/>tus proyectos"]
    Core --> AI["Proveedores IA<br/>tus claves, tu cascada"]
    Lang["lang/en.php · lang/es.php"] --> Template
```

La aplicación es deliberadamente pequeña: un punto de entrada, un router, siete clases de núcleo, una plantilla y recursos estáticos. Sin paso de compilación ni framework que te ate: copias los archivos a tu hosting y ejecutas el instalador.

## Requisitos

- PHP 8.1+ con extensiones `pdo_mysql`, `mbstring`, `json`, `curl` y `openssl`.
- MySQL 8.0+ o MariaDB 10.5+.
- Apache o Nginx con HTTPS.
- Permiso de escritura del servidor web en `config/` (instalador) y en las carpetas de proyecto que quieras editar.
- Opcional: claves API de los proveedores de IA que quieras usar. Sin ellas DevOnMux funciona; el copiloto y los agentes quedan en espera.

## Instalación rápida

1. Descarga este repositorio (Code → Download ZIP) o clónalo:
   ```bash
   git clone https://github.com/ferastur3d/devonmux.git
   ```
2. Sube los archivos a una carpeta de tu hosting, por ejemplo `devonmux/`.
3. Abre `https://tu-dominio.example/devonmux/` en el navegador.
4. El instalador web comprueba requisitos, pide los datos de tu base de datos, crea el esquema y tu cuenta de administrador, y escribe `config/` por ti.
5. Entra, registra tu primera carpeta de proyecto y a programar.

Guía completa: [docs/INSTALLATION.md](docs/INSTALLATION.md). Funciona igual en un hosting en internet o en local en tu ordenador, en cualquier sistema operativo que pueda ejecutar PHP.

## Configuración

La configuración vive en `config/` y la escribe el instalador. **Nunca** se versiona en este repositorio; `config/config.example.php` documenta su forma sin valores reales.

| Ajuste | Significado |
|---|---|
| Host / nombre / usuario / contraseña de BD | Conexión a MySQL/MariaDB. |
| Cuenta de administrador | Primer administrador creado por el instalador. |
| Proveedores IA y claves | Guardados en servidor, enmascarados en pantalla, nunca en informes ni exportaciones. |
| Cascada de modelos | Lista ordenada de proveedor/modelo que se prueba hasta que uno responde. |
| Idioma | Interfaz en inglés/español (`lang/en.php`, `lang/es.php`). |
| Nombre de sesión | Único por instalación, para que las sesiones no se crucen entre aplicaciones del mismo dominio. |

Plantilla de entorno: [`.env.example`](.env.example), cópiala, rellena tus valores en local y no subas el resultado.

## Seguridad

- Sirve DevOnMux siempre por **HTTPS** y mantenlo solo para administradores.
- No subas nunca `config/`, `.env`, copias ni logs a un repositorio público; el `.gitignore` incluido ya los excluye.
- Las claves API se guardan en servidor y se enmascaran en pantalla, API, informes, exportaciones y contexto IA.
- Las rutas internas del servidor se sustituyen por tu dominio en vistas y errores.
- Las acciones destructivas piden confirmación y crean copia previa.
- ¿Encontraste una vulnerabilidad? Mira [SECURITY.md](SECURITY.md).

## Estructura del repositorio

```text
devonmux/
├── index.php                  Punto de entrada
├── logout.php
├── presentacion.html          Página de presentación
├── assets/
│   ├── css/app.css
│   ├── js/app.js
│   └── images/                Logo, hero y capturas
├── lang/
│   ├── en.php
│   └── es.php
├── src/
│   ├── AIConfigManager.php    Proveedores, claves y cascada
│   ├── ApiRouter.php          Rutas y API JSON
│   ├── AutoExplorer.php       Descubrimiento de proyectos
│   ├── Helpers.php
│   ├── Installer.php          Instalador web
│   ├── Schema.php             Esquema de base de datos
│   └── Security.php           Auth, enmascarado y endurecimiento
├── templates/
│   └── workspace.php          Carcasa del espacio de trabajo
├── config/
│   └── config.example.php     Solo plantilla; la real se genera
├── docs/                      Manual web (GitHub Pages)
├── README.md                  English
└── README.es.md               Este archivo
```

## Hoja de ruta

- [ ] Crear una carpeta de proyecto nueva en la raíz del hosting desde la interfaz.
- [ ] Contador de archivos registrados totalmente sincronizado en la ficha del proyecto.
- [ ] Actualizaciones con un clic, copia automática y reversión.
- [ ] Más habilidades de agentes y auditorías programadas.
- [ ] Modo demo público de solo lectura opcional.

La hoja de ruta es intención, no promesa ni fecha.

## Cambios

Mira [CHANGELOG.md](CHANGELOG.md). Versión actual: **v2.0.1**.

## Licencia y créditos

Licencia MIT, mira [LICENSE](LICENSE).

Creado por **Ferastur3D** (Fernando Vázquez González), con Muse, el agente personal de Meta, como asistencia de desarrollo. 

---

<div align="center">Realizado por Ferastur3D con Muse, el agente personal de Meta</div>
