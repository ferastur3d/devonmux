<div align="center">

<img src="assets/images/logo.webp" alt="DevOnMux logo" width="160">

# DevOnMux

**Control your code and program with AI and Muse from any screen**

🇬🇧 **English** | 🇪🇸 [Español](README.es.md)

![Version](https://img.shields.io/badge/version-v2.0.1-blue)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4)
![MySQL](https://img.shields.io/badge/MySQL-8.0%2B%20%7C%20MariaDB-4479A1)
![License](https://img.shields.io/badge/license-MIT-green)

[📖 Web manual](docs/index.html) · [🧭 Full manual](docs/manual.html) · [🎬 Presentation](https://ferastur3d.github.io/devonmux/presentacion.html) · [🛠 Installation](docs/INSTALLATION.md) · [🔐 Security](SECURITY.md)

<img src="assets/images/hero-devonmux.webp" alt="DevOnMux dashboard" width="860">

</div>

> ⚠️ **Security first.** DevOnMux gives you — and the AI models you connect — real access to the code on your server. Install it only on servers you control, always behind HTTPS, with a strong password, and never commit your `config/` folder or API keys to a repository. Read [SECURITY.md](SECURITY.md) before exposing it.

## Table of contents

- [What is DevOnMux?](#what-is-devonmux)
- [Who is it for, and what problem does it solve?](#who-is-it-for-and-what-problem-does-it-solve)
- [What you can do with it](#what-you-can-do-with-it)
- [Example workflows](#example-workflows)
- [Why not FTP + a loose editor + a chatbot?](#why-not-ftp--a-loose-editor--a-chatbot)
- [What DevOnMux is not — honest limits](#what-devonmux-is-not--honest-limits)
- [Screenshots](#screenshots)
- [Modules](#modules)
- [Architecture](#architecture)
- [Requirements](#requirements)
- [Quick installation](#quick-installation)
- [Configuration](#configuration)
- [Security](#security)
- [Repository structure](#repository-structure)
- [Roadmap](#roadmap)
- [Changelog](#changelog)
- [License and credits](#license-and-credits)

## What is DevOnMux?

DevOnMux is a self-hosted webapp written in PHP that lets you control the files on your hosting on the internet or on your own computer locally — any operating system works, it only needs to run PHP. It remembers your agents and uses them, carries out tasks and produces reports of all kinds, processing your documents with local or external AI to improve them directly, with the help of Muse from Meta or another agent. It discovers and audits your applications and lets you edit, create and organise their files from any screen — desktop, tablet or phone.

It was born to govern hundreds of small web projects on a single hosting account: instead of opening an FTP client and a local editor for every change, you open DevOnMux, pick the project, and work — with your own AI providers, your own cascade of models, and Muse operating the interface when you want it to.

Key ideas:

- **Your server, your code.** No SaaS lock-in: DevOnMux runs on your hosting and your database.
- **Agents that remember.** Save your agents and skills once and reuse them on any project to run tasks, improve documents and generate reports, with local or external AI.
- **AI with visibility.** Every model call shows which provider and model answered, what it said and how long it took. No silent waiting.
- **Safe by default.** Backups before writes, masked secrets, internal server paths never shown, and confirmations before destructive actions.


## Who is it for, and what problem does it solve?

DevOnMux is for anyone who accumulates web projects faster than they can maintain them: a shared hosting account with dozens or hundreds of small applications, a local folder tree full of experiments, client sites, utilities and half-finished ideas — and no single place to see them all, understand their state and act on them.

The usual alternative is a patchwork: an FTP client to look at files, a heavy desktop IDE to edit them, a chatbot in another tab that knows nothing about your code, and your memory to remember which project is broken, which one has no README and which one you were supposed to review. Every small change means opening three tools and rebuilding context.

DevOnMux replaces that patchwork with one webapp that lives where your code lives:

- **On your internet hosting**, so you can govern every project from any screen — desktop, tablet or phone — without installing anything on the device in your hand.
- **Or locally on your own computer**, on Windows, Linux or macOS, because it only needs PHP. The same interface, the same agents, the same habits, wherever the files are.
- **With AI inside the workflow, not beside it.** Your agents, your providers, your model cascade — local or external AI — processing the actual documents of the actual project, and Muse from Meta able to operate the interface itself when you want a second pair of hands.

If you maintain one website, you may not need DevOnMux. If you maintain many, it turns a folder full of forgotten projects into a governed workshop.

## What you can do with it

Concrete, everyday uses — all from the browser, all on your own server:

- **Audit the security of all your projects and get a report.** The Explorer discovers the folders on your hosting, registers them as projects and the Auditor scans them for risks and urgent tasks, so you see the weak spots of the whole account at a glance instead of opening project after project.
- **Document a project with agents, in series.** Run a remembered agent that writes a README for GitHub, wait for it to finish, then run the agent that produces an HTML status report. Agents write new files and never overwrite, so every run leaves a trace you can compare.
- **Improve documents and code with AI without leaving the webapp.** Ask the copilot or an agent to process a document with local or external AI and apply the improvement directly to the file, with a backup taken before the write.
- **Program with Muse from Meta — or another agent.** Muse can operate DevOnMux from the browser: open a project, read its files, create and edit code through the same interface you use. Prefer a different agent? The interface is a normal webapp; any agent that can drive a browser can work in it, and the built-in copilot covers the rest.
- **Explore and edit hosting files without FTP.** File tree, editor, create/rename/delete with in-page dialogs, registered-files inventory and backups with restore. No FTP client, no downloading a file just to fix one line.
- **Work locally on any operating system.** Windows, Linux or macOS: if the machine runs PHP, it runs DevOnMux, with the same agents and reports as on the hosting.
- **Remember agents for repeated tasks.** Save an agent once — "write the README", "review this code", "summarise the state of this project" — and reuse it on any project, instead of re-explaining the task to a chatbot every time.
- **Review risks, backups and state project by project.** The Dashboard shows files, risks, pending tasks and recent activity for every discovered application, so maintenance becomes a list you work through, not a surprise you stumble on.

## Example workflows

### From hundreds of folders to one report

1. Open DevOnMux on your hosting and let the Explorer discover the folders.
2. Register the ones you care about as projects (or register them all and prune later).
3. Run the Auditor: risks and urgent tasks appear per project on the Dashboard.
4. Launch your report agent on the projects that matter, one at a time, and collect a fresh HTML status report for each — new file every run, nothing overwritten.
5. Work the list: fix, document, back up. Next month, repeat and compare reports.

### An agent that documents a project

1. Pick a project with no README — the Dashboard makes them easy to spot.
2. Run your remembered "README for GitHub" agent on it. DevOnMux feeds it the project's real files, with your chosen model cascade, and shows which model answered and how long it took.
3. Review the generated file in the IDE, adjust it with the copilot if needed, and publish. The agent stays saved for the next project.

### Improving a document with AI

1. Open the document in the IDE.
2. Ask the copilot — or run a saved agent — to improve it with local or external AI, whichever you configured.
3. DevOnMux takes a backup, applies the improvement directly to the file and shows you the model, its answer and the time it took. If you don't like the result, restore the backup.

## Why not FTP + a loose editor + a chatbot?

| The patchwork | With DevOnMux |
|---|---|
| FTP shows files, but knows nothing about projects, risks or state. | Projects are discovered, registered and audited; state is visible at a glance. |
| A desktop IDE edits well, but only on the machine where it is installed. | Any screen with a browser: the workshop is where the code is. |
| A chatbot answers in general, without your files, and forgets your instructions. | Agents are remembered, run on the real documents, and every model call is visible. |
| Reports are manual: open, look, write, repeat for every project. | Agents generate README and status reports in series, as new files, ready to compare. |
| Backups depend on your discipline before every risky edit. | Backups before writes and confirmations before destructive actions are built in. |

No magic numbers here: DevOnMux does not make a bad model good or a broken project healthy. It removes the friction between seeing your projects, understanding them and acting on them with AI.

## What DevOnMux is not — honest limits

- **It is not a hosted service.** You install it on a server or computer you control; there is no DevOnMux cloud holding your code.
- **It needs PHP and HTTPS.** PHP 8.1+ and MySQL/MariaDB, served over HTTPS with a strong admin password. Without HTTPS, do not expose it.
- **The AI acts under your supervision.** Agents and the copilot can write real files. Review what they produce, keep the backups, and run writing agents one at a time.
- **Your keys stay yours — and your responsibility.** Never commit `config/`, `.env` or API keys to a repository. DevOnMux masks secrets on screen, in reports and in AI context, but it cannot protect a key you publish yourself.
- **It does not replace version control.** Use Git for history; use DevOnMux to govern, audit, document and improve what is actually on the server.

## Screenshots

| Auditor & IDE | AI cascade | Muse multi-agent |
|---|---|---|
| ![Auditor and IDE](assets/images/auditor-ide.webp) | ![AI cascade](assets/images/ai-cascade.webp) | ![Muse multi-agent](assets/images/muse-multi-device.webp) |

## Modules

| Module | What it does |
|---|---|
| **Dashboard** | Health of every discovered application: files, risks, pending tasks and recent activity at a glance. |
| **Explorer / Auditor** | Auto-discovers folders on the hosting, registers them as projects and scans them for risks and urgent tasks. |
| **IDE** | File tree, editor, create/rename/delete with in-page dialogs, registered-files inventory and backups with restore. |
| **Agents** | Reusable AI agents and skills (README writer, HTML status report, code reviewer…) run on a project, one at a time, writing new files — never overwriting. |
| **Muse** | Operate DevOnMux with Muse from the browser: open a project, read its files, create and edit code through the same interface you use. |
| **Copilot** | Floating senior copilot with a prioritised cascade of your AI providers and models; it shows the model that answered and every failed attempt. |
| **Admin** | Users, permissions and application settings. Admin-only by default; no open registration. |
| **System** | Installer, schema updates, configuration checks and maintenance tools. |

## Architecture

```mermaid
flowchart TD
    Browser["Browser / Muse"] --> Index["index.php<br/>entry point"]
    Index --> Router["src/ApiRouter.php<br/>routing & API"]
    Router --> Core["src/<br/>AIConfigManager · AutoExplorer<br/>Helpers · Installer · Schema · Security"]
    Router --> Template["templates/workspace.php<br/>workspace shell"]
    Template --> Assets["assets/css/app.css<br/>assets/js/app.js"]
    Core --> DB[("MySQL / MariaDB")]
    Core --> FS["Hosting filesystem<br/>your projects"]
    Core --> AI["AI providers<br/>your keys, your cascade"]
    Lang["lang/en.php · lang/es.php"] --> Template
```

The application is intentionally small: one entry point, one router, seven core classes, one workspace template and static assets. No build step, no framework lock-in — copy the files to your hosting and run the installer.

## Requirements

- PHP 8.1+ with `pdo_mysql`, `mbstring`, `json`, `curl` and `openssl` extensions.
- MySQL 8.0+ or MariaDB 10.5+.
- Apache or Nginx with HTTPS.
- Write permission for the web server on `config/` (installer) and on the project folders you want to edit.
- Optional: API keys for the AI providers you want to use. DevOnMux works without them; the copilot and agents simply stay idle.

## Quick installation

1. Download this repository (Code → Download ZIP) or clone it:
   ```bash
   git clone https://github.com/ferastur3d/devonmux.git
   ```
2. Upload the files to a folder on your hosting, for example `devonmux/`.
3. Open `https://your-domain.example/devonmux/` in your browser.
4. The web installer checks requirements, asks for your database credentials, creates the schema and your admin account, and writes `config/` for you.
5. Log in, register your first project folder, and start programming.

Full guide: [docs/INSTALLATION.md](docs/INSTALLATION.md). It runs the same on internet hosting or locally on your own computer, on any operating system that can run PHP.

## Configuration

Configuration lives in `config/` and is written by the installer. It is **never** committed to this repository; `config/config.example.php` documents the shape without real values.

| Setting | Meaning |
|---|---|
| Database host / name / user / password | Connection to MySQL/MariaDB. |
| Admin account | First administrator created by the installer. |
| AI providers & keys | Stored server-side, masked on screen, never shown in reports or exports. |
| Model cascade | Ordered list of provider/model pairs tried until one answers. |
| Language | English / Spanish interface (`lang/en.php`, `lang/es.php`). |
| Session name | Unique per installation, so sessions never leak between applications on the same domain. |

Environment template: [`.env.example`](.env.example) — copy it, fill your own values locally, never commit the result.

## Security

- Always serve DevOnMux over **HTTPS** and keep it admin-only.
- Never upload `config/`, `.env`, backups or logs to a public repository — the included `.gitignore` already excludes them.
- API keys are stored server-side and masked everywhere: screen, API responses, reports, exports and AI context.
- Internal server paths are replaced by your domain in every view and error.
- Destructive actions ask for confirmation and create a backup first.
- Found a vulnerability? See [SECURITY.md](SECURITY.md) for responsible disclosure.

## Repository structure

```text
devonmux/
├── index.php                  Entry point
├── logout.php
├── presentacion.html          Product presentation page
├── assets/
│   ├── css/app.css
│   ├── js/app.js
│   └── images/                Logo, hero and screenshots
├── lang/
│   ├── en.php
│   └── es.php
├── src/
│   ├── AIConfigManager.php    Providers, keys and model cascade
│   ├── ApiRouter.php          Routing and JSON API
│   ├── AutoExplorer.php       Project discovery on the hosting
│   ├── Helpers.php
│   ├── Installer.php          Web installer
│   ├── Schema.php             Database schema
│   └── Security.php           Auth, masking and hardening
├── templates/
│   └── workspace.php          Workspace shell
├── config/
│   └── config.example.php     Template only — real config is generated
├── docs/                      Web manual (GitHub Pages)
├── README.md                  This file (English)
└── README.es.md               Espejo en español
```

## Roadmap

- [ ] Create a brand-new project folder at the hosting root from the interface.
- [ ] Registered-files counter fully in sync on the project card.
- [ ] One-click updates with automatic backup and rollback.
- [ ] More agent skills and scheduled audits.
- [ ] Optional read-only public demo mode.

Roadmap items are intentions, not promises or dates.

## Changelog

See [CHANGELOG.md](CHANGELOG.md). Current release: **v2.0.1**.

## License and credits

MIT License — see [LICENSE](LICENSE).

Created by **Ferastur3D** (Fernando Vázquez González), with Muse, Meta's personal agent, as development assistance. 

---

<div align="center">Realizado por Ferastur3D con Muse, el agente personal de Meta</div>
