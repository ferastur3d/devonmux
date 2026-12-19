# Changelog

All notable changes to DevOnMux are documented here. / Todos los cambios importantes de DevOnMux se documentan aquí.

## [2.0.1]

### Added / Añadido
- Architecture: `index.php` entry point, `src/ApiRouter.php`, seven core classes in `src/`, `templates/workspace.php`, static `assets/`.
- In-page dialogs for create / rename / delete files and folders in the IDE (no native `prompt()`/`confirm()`), showing the target project name.
- Create folder inside a project from the IDE.
- Registered-files inventory kept in sync on file creation.
- English/Spanish interface (`lang/en.php`, `lang/es.php`).
- Web installer, admin-only access, masked secrets and internal paths.

### Known limitations / Limitaciones conocidas
- A brand-new project folder at the hosting root cannot be created from the interface yet: register an existing folder instead.
- The project card's registered-files counter can lag behind the IDE until the next scan.
- Folders cannot be deleted from the interface yet.

