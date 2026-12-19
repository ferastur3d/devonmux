# Security Policy / Política de seguridad

## Supported version / Versión soportada
DevOnMux v2.0.1 is the current supported release.

## Reporting a vulnerability / Reportar una vulnerabilidad
Please report vulnerabilities privately to the maintainer (Ferastur3D, via the contact on his portfolio) instead of opening a public issue with exploit details. Include the affected version, steps to reproduce and impact. Do not include real credentials, API keys or personal data in your report.

Por favor, reporta las vulnerabilidades en privado al mantenedor (Ferastur3D, mediante el contacto de su portfolio) en vez de abrir un issue público con detalles de explotación. Incluye versión afectada, pasos para reproducir e impacto. No incluyas credenciales reales, claves API ni datos personales.

## Hardening checklist / Lista de endurecimiento
- Serve DevOnMux only over HTTPS, admin-only, strong password.
- Never commit `config/`, `.env`, backups, logs or session data.
- Rotate any API key that was ever committed or shared, even if later removed from history.
- Keep PHP and MySQL/MariaDB updated; restrict write permissions to the folders DevOnMux must edit.
- Review registered projects and users periodically; remove what you no longer use.
