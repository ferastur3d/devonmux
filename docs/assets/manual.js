const I18N = {
  en: {
    homeTitle: "DevOnMux — Control your code and program with AI and Muse",
    manualTitle: "DevOnMux — Manual",
    title: "DevOnMux Manual",
    tagline: "Control your code and program with AI and Muse from any screen",
    search: "Search the manual…",
    searchLabel: "Search the manual",
    noResults: "No sections match your search.",
    presentation: "Presentation",
    footer: "Made by Ferastur3D with Muse, Meta's personal agent",
    altLogo: "DevOnMux logo",
    altDashboard: "DevOnMux dashboard",
    altAuditorIde: "Auditor and IDE",
    altAiCascade: "AI cascade",
    altMuse: "Muse multi-agent",
    navIntro: "Introduction",
    navArch: "Architecture",
    navInstall: "Installation",
    navFirst: "First run & installer",
    navAi: "AI providers & Muse",
    navModules: "Module guide",
    navSecurity: "Security & backups",
    navDeploy: "Deployment",
    navTrouble: "Troubleshooting",
    navFaq: "FAQ",
    navChangelog: "Changelog",
    navLicense: "License"
  },
  es: {
    homeTitle: "DevOnMux — Controla tu código y programa con IA y Muse",
    manualTitle: "DevOnMux — Manual",
    title: "Manual de DevOnMux",
    tagline: "Controla tu código y programa con IA y Muse desde cualquier pantalla",
    search: "Buscar en el manual…",
    searchLabel: "Buscar en el manual",
    noResults: "Ninguna sección coincide con tu búsqueda.",
    presentation: "Presentación",
    footer: "Realizado por Ferastur3D con Muse, el agente personal de Meta",
    altLogo: "Logotipo de DevOnMux",
    altDashboard: "Panel de DevOnMux",
    altAuditorIde: "Auditor e IDE",
    altAiCascade: "Cascada de IA",
    altMuse: "Muse multiagente",
    navIntro: "Introducción",
    navArch: "Arquitectura",
    navInstall: "Instalación",
    navFirst: "Primer arranque e instalador",
    navAi: "Proveedores IA y Muse",
    navModules: "Guía de módulos",
    navSecurity: "Seguridad y copias",
    navDeploy: "Despliegue",
    navTrouble: "Problemas frecuentes",
    navFaq: "Preguntas frecuentes",
    navChangelog: "Cambios",
    navLicense: "Licencia"
  }
};

// English is always the default. Only a language chosen manually with the
// EN/ES selector (stored under this key) is remembered on later visits.
// The legacy 'devonmux-lang' key is ignored and removed: it was written
// automatically on every load, so it cannot tell a manual choice apart
// from the old Spanish default.
const LANG_KEY = 'devonmux-lang-choice';
let currentLang = 'en';

function applySearch() {
  const s = document.getElementById('search');
  if (!s) return;
  const q = s.value.trim().toLowerCase();
  let visible = 0;
  document.querySelectorAll('section').forEach(sec => {
    // Search only the heading and the block in the current language,
    // never the hidden translation.
    const heading = sec.querySelector('h2');
    const block = sec.querySelector('[data-lang-block="' + currentLang + '"]');
    const text = ((heading ? heading.textContent : '') + ' ' +
      (block ? block.textContent : '')).toLowerCase();
    const show = !q || text.includes(q);
    sec.style.display = show ? '' : 'none';
    if (show) visible++;
  });
  const empty = document.getElementById('no-results');
  if (empty) empty.hidden = visible !== 0;
}

function setLang(l, remember = true) {
  if (l !== 'en' && l !== 'es') l = 'en';
  currentLang = l;
  document.documentElement.lang = l;
  document.querySelectorAll('[data-i18n]').forEach(e => {
    const v = I18N[l][e.dataset.i18n];
    if (v) e.textContent = v;
  });
  document.querySelectorAll('[data-i18n-alt]').forEach(e => {
    const v = I18N[l][e.dataset.i18nAlt];
    if (v) e.alt = v;
  });
  document.querySelectorAll('[data-i18n-aria-label]').forEach(e => {
    const v = I18N[l][e.dataset.i18nAriaLabel];
    if (v) e.setAttribute('aria-label', v);
  });
  const s = document.getElementById('search');
  if (s) s.placeholder = I18N[l].search;
  document.querySelectorAll('[data-lang-block]').forEach(e => {
    e.style.display = e.dataset.langBlock === l ? '' : 'none';
  });
  document.querySelectorAll('[data-lang-btn]').forEach(e => {
    e.setAttribute('aria-pressed', String(e.dataset.langBtn === l));
  });
  if (remember) {
    try { localStorage.setItem(LANG_KEY, l); } catch (e) {}
  }
  applySearch();
}

document.addEventListener('DOMContentLoaded', () => {
  let l = 'en';
  try {
    localStorage.removeItem('devonmux-lang');
    const saved = localStorage.getItem(LANG_KEY);
    if (saved === 'en' || saved === 'es') l = saved;
  } catch (e) {}
  setLang(l, false);
  const s = document.getElementById('search');
  if (s) s.addEventListener('input', applySearch);
});
