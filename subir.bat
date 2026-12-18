git init
git status   # Comprueba aquí que NO aparecen config.php, config/ai_catalog.json ni *.bak
git add .
git commit -m "Initial release: DevonMux modular v2.3"
git branch -M main
git remote add origin https://github.com/ferastur3d/devonmux.git
git push -u origin main