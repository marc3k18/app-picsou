// Picsou : interface. Aucun script en ligne (CSP stricte). Les données des graphiques arrivent par fetch.
'use strict';
(() => {
  const corps = document.body;
  const CSRF = corps.dataset.csrf || '';

  // Appel JSON avec le jeton CSRF. Si Cloudflare Access redemande la connexion (redirection), on recharge la page entière.
  const PAS_DE_RESEAU = 'Pas de réseau. Ta saisie est gardée : réessaie dans un instant.';
  async function appel(url, donnees, methode = 'POST') {
    let r;
    try {
      r = await fetch(url, {
        method: methode, credentials: 'same-origin', redirect: 'manual',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF': CSRF },
        body: methode === 'POST' ? JSON.stringify(donnees || {}) : undefined,
      });
    } catch (e) {
      // fetch échoue avec TypeError quand il n'y a pas de réseau (mode avion) : message en français (R-47).
      if (e instanceof TypeError) throw new Error(PAS_DE_RESEAU);
      throw e;
    }
    if (r.type === 'opaqueredirect' || r.status === 0) { location.reload(); throw new Error('Reconnexion nécessaire.'); }
    let j = {};
    try { j = await r.json(); } catch (_) { j = { erreur: 'Réponse illisible du serveur.' }; }
    if (j.recharger) { location.reload(); }
    if (!r.ok) throw new Error(j.erreur || 'Erreur ' + r.status);
    return j;
  }

  // Largeur des jauges : posée en CSSOM (permis par la CSP, contrairement à un attribut style).
  document.querySelectorAll('[data-pct]').forEach((el) => { el.style.width = Math.max(0, Math.min(100, +el.dataset.pct)) + '%'; });
  document.querySelectorAll('[data-couleur]').forEach((el) => { el.style.background = el.dataset.couleur; });
  // Repère du temps écoulé sur la jauge d'une enveloppe (R-43).
  document.querySelectorAll('[data-pos]').forEach((el) => { el.style.left = Math.max(0, Math.min(100, +el.dataset.pos)) + '%'; });

  // Quoi de neuf : une fois par version.
  const qdn = document.querySelector('[data-quoi-de-neuf]');
  if (qdn) {
    try {
      const v = qdn.dataset.quoiDeNeuf; const vu = localStorage.getItem('picsou-version');
      if (vu && vu !== v) qdn.hidden = false;
      localStorage.setItem('picsou-version', v);
    } catch (_) { /* stockage indisponible : on n'affiche rien */ }
  }

  /* ------------------------------------------------------------ Clés d'accès (WebAuthn) */
  const b64u = {
    dec: (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4)), (c) => c.charCodeAt(0)),
    enc: (b) => btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''),
  };
  const routesCle = {
    connexion: ['/cle/options', '/cle/verifier', false], reconfirmer: ['/reconfirmer/cle/options', '/reconfirmer/cle/verifier', false],
    inscription: ['/inscription/cle/options', '/inscription/cle/verifier', true], ajout: ['/admin/securite/cle/options', '/admin/securite/cle/verifier', true],
  };
  document.querySelectorAll('[data-cle]').forEach((bouton) => {
    bouton.addEventListener('click', async () => {
      const msg = bouton.parentElement.querySelector('[data-message]');
      if (msg) msg.hidden = true;
      const [urlO, urlV, creer] = routesCle[bouton.dataset.cle];
      bouton.disabled = true;
      try {
        if (!window.PublicKeyCredential) throw new Error('Ce navigateur ne gère pas les clés d\'accès.');
        const o = await appel(urlO, {});
        let rep;
        if (creer) {
          o.challenge = b64u.dec(o.challenge); o.user.id = b64u.dec(o.user.id);
          o.excludeCredentials = (o.excludeCredentials || []).map((c) => ({ ...c, id: b64u.dec(c.id) }));
          const cred = await navigator.credentials.create({ publicKey: o });
          const nom = (document.querySelector('[data-nom-cle]') || {}).value || '';
          rep = { clientDataJSON: b64u.enc(cred.response.clientDataJSON), attestationObject: b64u.enc(cred.response.attestationObject), nom };
        } else {
          o.challenge = b64u.dec(o.challenge);
          o.allowCredentials = (o.allowCredentials || []).map((c) => ({ ...c, id: b64u.dec(c.id) }));
          const cred = await navigator.credentials.get({ publicKey: o });
          rep = { id: cred.id, clientDataJSON: b64u.enc(cred.response.clientDataJSON), authenticatorData: b64u.enc(cred.response.authenticatorData),
            signature: b64u.enc(cred.response.signature), userHandle: cred.response.userHandle ? b64u.enc(cred.response.userHandle) : '' };
        }
        const fin = await appel(urlV, rep);
        location.assign(fin.vers || '/');
      } catch (e) {
        if (msg) { msg.textContent = e.name === 'NotAllowedError' ? 'Annulé ou délai dépassé. Réessaie.' : e.message; msg.hidden = false; }
      } finally { bouton.disabled = false; }
    });
  });

  /* ------------------------------------------------------------ Saisie rapide : clé unique, un seul brouillon */
  const saisie = document.querySelector('[data-saisie]');
  if (saisie) {
    const cleChamp = saisie.querySelector('[data-cle-client]');
    const msg = saisie.querySelector('[data-message]');
    const nouvelleCle = () => (crypto.randomUUID ? crypto.randomUUID() : ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, (c) => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16)));
    const BROUILLON = 'picsou-brouillon';
    try {
      const b = JSON.parse(localStorage.getItem(BROUILLON) || 'null');
      if (b && b.cle_client) {
        cleChamp.value = b.cle_client;
        for (const [k, v] of Object.entries(b)) {
          const els = saisie.querySelectorAll('[name="' + CSS.escape(k) + '"]');
          els.forEach((el) => { if (el.type === 'radio') el.checked = el.value === v; else if (k !== '_csrf') el.value = v; });
        }
        msg.textContent = 'Saisie non enregistrée la dernière fois : vérifie et réessaie.'; msg.hidden = false;
      }
    } catch (_) { /* rien */ }
    if (!cleChamp.value) cleChamp.value = nouvelleCle();
    // Dernier mode de paiement retenu sur ce cellulaire et coché d'office (R-38). Un revenu n'exige pas de mode.
    const MODE = 'picsou-mode';
    try {
      const dm = localStorage.getItem(MODE);
      const r = dm && saisie.querySelector('input[name="mode"][value="' + CSS.escape(dm) + '"]');
      if (r && !saisie.querySelector('input[name="mode"]:checked')) r.checked = true;
    } catch (_) { /* rien */ }
    const nature = saisie.querySelector('[name="nature"]');
    const modes = saisie.querySelectorAll('input[name="mode"]');
    const exigerMode = () => { const req = !nature || nature.value !== 'revenu'; modes.forEach((x, i) => { x.required = req && i === 0; }); };
    if (nature) { nature.addEventListener('change', exigerMode); exigerMode(); }
    saisie.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const d = Object.fromEntries(new FormData(saisie).entries());
      delete d._csrf;
      const bouton = saisie.querySelector('button');
      bouton.disabled = true;
      try { localStorage.setItem(BROUILLON, JSON.stringify(d)); if (d.mode) localStorage.setItem(MODE, d.mode); } catch (_) { /* rien */ }
      try {
        await appel('/api/saisie', d);
        try { localStorage.removeItem(BROUILLON); } catch (_) { /* rien */ }
        location.assign('/saisie');
      } catch (e) {
        msg.textContent = e.message === PAS_DE_RESEAU || e.message.startsWith('Non enregistré') ? e.message : 'Non enregistré : ' + e.message + ' Le formulaire reste rempli.';
        msg.hidden = false;
      } finally { bouton.disabled = false; }
    });
    const m = saisie.querySelector('[data-montant]');
    if (m && !msg.textContent) m.focus();
  }

  /* ------------------------------------------------------------ Graphiques (ECharts, rendu canvas, infobulles en texte) */
  const sombre = () => document.documentElement.dataset.theme === 'sombre' || (document.documentElement.dataset.theme === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches);
  const fmt = (c) => (c / 100).toLocaleString('fr-CA', { style: 'currency', currency: 'CAD', maximumFractionDigits: 0 });
  // Les couleurs sont écrites avec light-dark() : on les fait calculer par le navigateur sur un témoin caché (CSSOM, permis par la CSP).
  const couleurs = () => {
    const temoin = document.createElement('span'); temoin.hidden = true; document.body.appendChild(temoin);
    const lire = (v) => { temoin.style.color = 'var(' + v + ')'; return getComputedStyle(temoin).color; };
    const s = { getPropertyValue: lire };
    try { return couleursDe(s); } finally { temoin.remove(); }
  };
  const couleursDe = (s) => {
    return { encre: s.getPropertyValue('--encre').trim(), doux: s.getPropertyValue('--doux').trim(), or: s.getPropertyValue('--or').trim(), sarcelle: s.getPropertyValue('--sarcelle').trim(), orange: s.getPropertyValue('--orange').trim(), ligne: s.getPropertyValue('--ligne').trim(), carte: s.getPropertyValue('--carte').trim() };
  };
  const base = (c) => ({ textStyle: { fontFamily: 'Inter, system-ui, sans-serif', color: c.encre }, animation: false, tooltip: { renderMode: 'richText', trigger: 'axis' } });
  const constructeurs = {
    enveloppe: (d, c) => ({ ...base(c), grid: { left: 48, right: 12, top: 16, bottom: 28 },
      xAxis: { type: 'category', data: d.jours, axisLabel: { color: c.doux, interval: 6 } }, yAxis: { type: 'value', axisLabel: { color: c.doux, formatter: fmt }, splitLine: { lineStyle: { color: c.ligne } } },
      tooltip: { renderMode: 'richText', trigger: 'axis', valueFormatter: (v) => (v == null ? '' : fmt(v)) },
      series: [{ name: 'Dépensé', type: 'line', data: d.depense, showSymbol: false, lineStyle: { width: 3, color: c.encre }, itemStyle: { color: c.encre } },
        { name: 'Rythme idéal', type: 'line', data: d.ideal, showSymbol: false, lineStyle: { type: 'dashed', color: c.or }, itemStyle: { color: c.or } }] }),
    flux: (d, c) => ({ ...base(c), tooltip: { renderMode: 'richText', trigger: 'item', formatter: (p) => (p.dataType === 'edge' ? '' : p.data.label + ' : ') + fmt(p.value || 0) },
      series: [{ type: 'sankey', orient: 'vertical', nodeAlign: 'justify', top: 8, bottom: 8, left: 8, right: 8, nodeGap: 10,
        label: { color: c.encre, formatter: (p) => p.data.label, fontSize: 11 }, lineStyle: { color: 'gradient', opacity: 0.35 },
        data: d.noeuds.map((n) => ({ ...n, itemStyle: { color: n.name.startsWith('e:') ? c.sarcelle : (n.name.startsWith('s:') ? c.or : c.encre) } })), links: d.liens }] }),
    bilan: (d, c) => ({ ...base(c), grid: { left: 52, right: 8, top: 24, bottom: 28 }, legend: { textStyle: { color: c.doux }, top: 0 },
      tooltip: { renderMode: 'richText', trigger: 'axis', valueFormatter: (v) => fmt(v) },
      xAxis: { type: 'category', data: d.mois, axisLabel: { color: c.doux } }, yAxis: { type: 'value', axisLabel: { color: c.doux, formatter: fmt }, splitLine: { lineStyle: { color: c.ligne } } },
      series: [{ name: 'Entré', type: 'bar', data: d.entrees, itemStyle: { color: c.sarcelle } }, { name: 'Sorti', type: 'bar', data: d.sorties, itemStyle: { color: c.orange } }] }),
    placement: (d, c) => ({ ...base(c), grid: { left: 8, right: 70, top: 14, bottom: 26, containLabel: true },
      tooltip: { renderMode: 'richText', trigger: 'axis', valueFormatter: (v) => fmt(v) },
      xAxis: { type: 'time', axisLabel: { color: c.doux, hideOverlap: true }, axisLine: { lineStyle: { color: c.ligne } }, splitLine: { show: false } },
      yAxis: { type: 'value', scale: true, axisLabel: { color: c.doux, formatter: fmt }, splitLine: { lineStyle: { color: c.ligne, width: 1 } } },
      series: [{ name: d.nom, type: 'line', data: d.points, symbol: 'circle', symbolSize: 9, lineStyle: { width: 2, color: c.sarcelle, cap: 'round', join: 'round' },
        itemStyle: { color: c.sarcelle, borderColor: c.carte, borderWidth: 2 }, areaStyle: { color: c.sarcelle, opacity: 0.1 },
        endLabel: { show: true, color: c.encre, formatter: (p) => fmt(p.value[1]), fontWeight: 600 } }] }),
    tendances: (d, c) => ({ ...base(c), grid: { left: 52, right: 8, top: 56, bottom: 28 }, legend: { type: 'scroll', textStyle: { color: c.doux }, top: 0 },
      tooltip: { renderMode: 'richText', trigger: 'axis', valueFormatter: (v) => fmt(v) },
      xAxis: { type: 'category', data: d.mois, axisLabel: { color: c.doux } }, yAxis: { type: 'value', axisLabel: { color: c.doux, formatter: fmt }, splitLine: { lineStyle: { color: c.ligne } } },
      series: d.series.map((s) => ({ name: s.nom, type: 'line', data: s.valeurs, showSymbol: false,
        ...(s.couleur ? { itemStyle: { color: s.couleur }, lineStyle: { color: s.couleur } } : {}) })) }),
  };
  const graphes = [];
  async function dessiner(el) {
    if (!window.echarts) return;
    try {
      const d = await appel(el.dataset.source, null, 'GET');
      const g = echarts.init(el, sombre() ? 'dark' : null, { renderer: 'canvas' });
      g.setOption({ ...constructeurs[el.dataset.graphique](d, couleurs()), backgroundColor: 'transparent' });
      graphes.push(g);
    } catch (e) { el.textContent = 'Graphique indisponible : ' + e.message; }
  }
  if (corps.dataset.page === 'graphiques') {
    const go = () => document.querySelectorAll('[data-graphique]').forEach(dessiner);
    if (window.echarts) go(); else window.addEventListener('load', go);
    window.addEventListener('resize', () => graphes.forEach((g) => g.resize()));
  }

  // Menu du compte : se ferme en touchant ailleurs ou avec Échap.
  const menu = document.getElementById('menu-compte');
  if (menu) {
    document.addEventListener('click', (ev) => { if (menu.open && !menu.contains(ev.target)) menu.open = false; });
    document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); } });
  }

  // Service worker : fichiers statiques seulement.
  if ('serviceWorker' in navigator && location.protocol === 'https:') navigator.serviceWorker.register('/sw.js').catch(() => {});
})();
