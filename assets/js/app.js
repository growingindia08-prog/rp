/* ============================================================
   RP Master CRM — UI behaviour
   ============================================================ */
(function () {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  /* ---------------- Theme ---------------- */
  /* ---------------- Theme (light / dark) ---------------- */
  const svgIcon = (inner) =>
    '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" ' +
    'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + inner + '</svg>';
  const SUN_PATH = svgIcon('<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>');
  const MOON_PATH = svgIcon('<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/>');
  const THEME_COLORS = { light: '#4f46e5', dark: '#0b1226' };

  /* Icon + browser/app chrome colour ko current theme ke hisaab se set karo.
     Pehle ye sirf click par hota tha, isliye dark me reload ke baad galti se
     moon icon dikhta tha (theme actually dark hone ke bawajood). */
  const syncThemeUI = () => {
    const isDark = document.documentElement.classList.contains('dark');
    $$('[data-theme-icon]').forEach(el => { el.innerHTML = isDark ? SUN_PATH : MOON_PATH; });
    $$('[data-theme-toggle]').forEach(btn => {
      btn.setAttribute('aria-label', isDark ? 'Light mode on karein' : 'Dark mode on karein');
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      btn.setAttribute('title', isDark ? 'Light mode' : 'Dark mode');
    });
    /* Single theme-color meta (light/dark media wale hata ke ek hi rakho,
       warna toggle karne par OS chrome colour match nahi karta). */
    let meta = document.querySelector('meta[name="theme-color"]:not([media])');
    if (!meta) {
      $$('meta[name="theme-color"]').forEach(m => m.remove());
      meta = document.createElement('meta');
      meta.setAttribute('name', 'theme-color');
      document.head.appendChild(meta);
    }
    meta.setAttribute('content', isDark ? THEME_COLORS.dark : THEME_COLORS.light);
  };

  const themeToggle = () => {
    const isDark = document.documentElement.classList.toggle('dark');
    try { localStorage.setItem('rp-theme', isDark ? 'dark' : 'light'); } catch (e) {}
    syncThemeUI();
  };

  $$('[data-theme-toggle]').forEach(btn => btn.addEventListener('click', themeToggle));
  syncThemeUI();   // page load par bhi icon sahi ho

  /* ---------------- Install as app (PWA) ---------------- */
  let deferredInstall = null;
  const installBtns = $$('[data-install-app]');
  const isStandalone = () => {
    try {
      return ['standalone', 'window-controls-overlay', 'minimal-ui', 'fullscreen']
        .some(m => window.matchMedia('(display-mode: ' + m + ')').matches) || window.navigator.standalone === true;
    } catch (e) { return false; }
  };
  const showInstallBtns = (show) => installBtns.forEach(b => { b.hidden = !show; });

  const onInstallable = () => {
    if (window.__rpInstallPrompt) deferredInstall = window.__rpInstallPrompt;
    if (deferredInstall && !isStandalone()) showInstallBtns(true);
  };
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredInstall = e;
    window.__rpInstallPrompt = e;
    if (!isStandalone()) showInstallBtns(true);
  });
  document.addEventListener('rp-installable', onInstallable);
  onInstallable();   // head me pehle se pakda hua prompt ho to turant dikhao

  installBtns.forEach(btn => btn.addEventListener('click', async () => {
    if (deferredInstall) {
      deferredInstall.prompt();
      try {
        const choice = await deferredInstall.userChoice;
        if (choice && choice.outcome === 'accepted') showInstallBtns(false);
      } catch (e) {}
      deferredInstall = null;
      window.__rpInstallPrompt = null;
      return;
    }
    /* iOS / jahan prompt support nahi — steps batayein */
    toast('Browser menu (⋮) me "Install app" / "Add to Home screen" chunein.', 'info');
  }));

  window.addEventListener('appinstalled', () => {
    showInstallBtns(false);
    deferredInstall = null;
    toast('App install ho gaya — ab desktop / Start menu / home screen se kholein.', 'success');
  });

  const setInstallState = () => {
    const badge = document.querySelector('[data-install-state]');
    if (!badge) return;
    if (isStandalone()) {
      badge.textContent = 'App mode';
      badge.classList.add('green');
    } else {
      badge.textContent = 'Browser';
      badge.classList.remove('green');
    }
  };
  setInstallState();

  $$('[data-install-hint]').forEach(a => a.addEventListener('click', (ev) => {
    ev.preventDefault();
    toast('Chrome/Edge: address bar ke install icon ⊕ ya menu ⋮ → "Install app". Phone par menu → "Add to Home screen".', 'info');
  }));

  if (isStandalone()) document.documentElement.classList.add('app-mode');

  /* ---------------- Service worker (offline shell + fast assets) ---------------- */
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register((window.RP_BASE || '') + 'sw.js', { scope: (window.RP_BASE || '') + './' })
        .catch(() => {});
    });
  }

  /* ---------------- Sidebar mobile ---------------- */
  const sidebar = $('#sidebar');
  const backdrop = $('#sidebarBackdrop');
  const closeSidebar = () => { sidebar?.classList.remove('open'); backdrop?.classList.remove('open'); document.body.style.overflow = ''; };
  $$('[data-sidebar-toggle]').forEach(btn => btn.addEventListener('click', () => {
    sidebar?.classList.toggle('open');
    const open = sidebar?.classList.contains('open');
    backdrop?.classList.toggle('open', !!open);
    document.body.style.overflow = open ? 'hidden' : '';
  }));
  backdrop?.addEventListener('click', closeSidebar);
  $$('.sidebar .nav-link').forEach(a => a.addEventListener('click', () => { if (window.innerWidth <= 1024) closeSidebar(); }));

  /* ---------------- Dropdowns ---------------- */
  $$('[data-dropdown]').forEach(trigger => {
    trigger.addEventListener('click', (e) => {
      e.stopPropagation();
      const target = document.getElementById(trigger.dataset.dropdown);
      const isOpen = target?.classList.contains('open');
      $$('.dropdown-menu.open').forEach(m => m.classList.remove('open'));
      if (target && !isOpen) target.classList.add('open');
    });
  });
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.dropdown-menu') && !e.target.closest('[data-dropdown]')) {
      $$('.dropdown-menu.open').forEach(m => m.classList.remove('open'));
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      $$('.dropdown-menu.open').forEach(m => m.classList.remove('open'));
      $$('.modal-backdrop.open').forEach(m => m.classList.remove('open'));
      closeChatDrawer();
      closeSidebar();
    }
    if (e.key === '/' && !/input|textarea|select/i.test(document.activeElement.tagName)) {
      const search = $('#globalSearch') || $('.topbar-search input');
      if (search) { e.preventDefault(); search.focus(); }
    }
  });

  /* ---------------- Flash ---------------- */
  $$('[data-flash]').forEach(el => {
    const close = $('.flash-close', el);
    const dismiss = () => {
      el.style.transition = 'opacity .25s, transform .25s';
      el.style.opacity = '0';
      el.style.transform = 'translateX(14px)';
      setTimeout(() => el.remove(), 260);
    };
    close?.addEventListener('click', dismiss);
    setTimeout(dismiss, 6500);
  });

  /* ---------------- Modals ---------------- */
  const openModal = (id) => {
    const m = document.getElementById(id);
    if (!m) return;
    m.classList.add('open');
    document.body.style.overflow = 'hidden';
    const focusEl = m.querySelector('[autofocus], input:not([type=hidden]), select, textarea');
    setTimeout(() => focusEl?.focus(), 80);
  };
  const closeModal = (m) => {
    m.classList.remove('open');
    if (!$$('.modal-backdrop.open').length) document.body.style.overflow = '';
  };
  $$('[data-modal-open]').forEach(btn => btn.addEventListener('click', (e) => {
    e.preventDefault();
    openModal(btn.dataset.modalOpen);
  }));
  $$('.modal-backdrop').forEach(m => {
    m.addEventListener('mousedown', (e) => { if (e.target === m) closeModal(m); });
    $$('[data-modal-close]', m).forEach(b => b.addEventListener('click', (e) => { e.preventDefault(); closeModal(m); }));
  });
  window.rpModal = { open: openModal, close: closeModal };

  /* ---------------- Confirm actions ---------------- */
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.dataset.confirm) {
      if (!window.confirm(form.dataset.confirm)) { e.preventDefault(); return; }
    }
    const btn = form.querySelector('button[type=submit]');
    if (btn && !btn.dataset.noSpinner && !form.dataset.noSpinner) {
      setTimeout(() => {
        const label = btn.innerHTML;
        btn.dataset.label = label;
        btn.innerHTML = '<span class="spinner"></span> Please wait…';
        btn.disabled = true;
        setTimeout(() => { btn.disabled = false; btn.innerHTML = label; }, 6000);
      }, 10);
    }
  });
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[data-confirm]');
    if (link && !window.confirm(link.dataset.confirm)) e.preventDefault();
  });

  /* ---------------- Table filter ---------------- */
  $$('[data-table-filter]').forEach(input => {
    const table = document.getElementById(input.dataset.tableFilter);
    if (!table) return;
    input.addEventListener('input', () => {
      const q = input.value.toLowerCase().trim();
      let visible = 0;
      $$('tbody tr', table).forEach(tr => {
        if (tr.dataset.emptyRow) return;
        const match = tr.innerText.toLowerCase().includes(q);
        tr.style.display = match ? '' : 'none';
        if (match) visible++;
      });
      const empty = $('[data-filter-empty]', table.closest('.card') || document);
      if (empty) empty.style.display = visible === 0 ? '' : 'none';
    });
  });

  /* ---------------- State → City dropdowns ---------------- */
  function initStateCity(stateSel) {
    const citySel = document.getElementById(stateSel.dataset.stateSelect);
    if (!citySel) return;

    let cities = {};
    try {
      cities = JSON.parse(stateSel.dataset.cities || '{}') || {};
    } catch (e) {
      console.warn('City data parse failed', e);
    }

    // Pre-selected value (edit / validation error ke baad)
    let current = citySel.dataset.current || citySel.value || '';

    const fill = (keepSelected) => {
      const list = cities[stateSel.value] || [];
      const want = keepSelected ? (current || citySel.value) : '';
      citySel.innerHTML = '<option value="">' + (stateSel.value ? 'Select city' : 'Select state first') + '</option>' +
        list.map(c => {
          const safe = String(c).replace(/"/g, '&quot;');
          return '<option value="' + safe + '">' + safe + '</option>';
        }).join('');
      if (want && list.map(String).includes(String(want))) {
        citySel.value = want;
      }
      citySel.disabled = list.length === 0;
      // ek baar pre-select hone ke baad reset, taaki naya state chunne par old city force na ho
      current = '';
      citySel.dataset.current = '';
    };

    fill(true);
    stateSel.addEventListener('change', () => {
      citySel.dataset.current = '';
      fill(false);
    });
  }
  $$('[data-state-select]').forEach(initStateCity);

  /* ---------------- Password toggle ---------------- */
  $$('[data-password-toggle]').forEach(btn => btn.addEventListener('click', () => {
    const input = document.getElementById(btn.dataset.passwordToggle);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.innerHTML = show
      ? '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/><path d="m3 3 18 18"/></svg>'
      : '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>';
  }));

  /* ---------------- Copy ---------------- */
  $$('[data-copy]').forEach(btn => btn.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(btn.dataset.copy);
      const old = btn.innerHTML;
      btn.innerHTML = '✓';
      setTimeout(() => { btn.innerHTML = old; }, 1200);
    } catch (e) {}
  }));

  /* ---------------- Auto-grow textarea ---------------- */
  $$('textarea[data-autogrow]').forEach(ta => {
    const grow = () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 140) + 'px'; };
    ta.addEventListener('input', grow);
    grow();
  });

  /* ---------------- Live clock ---------------- */
  const clock = $('#liveClock');
  if (clock) {
    const tick = () => {
      const d = new Date();
      clock.textContent = d.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' }) + ' · ' +
        d.toLocaleDateString('en-IN', { weekday: 'short', day: '2-digit', month: 'short' });
    };
    tick();
    setInterval(tick, 30000);
  }

  /* ---------------- Chat drawer ---------------- */
  const chatFab = $('#chatFab');
  const chatDrawer = $('#chatDrawer');
  function openChatDrawer() {
    chatDrawer?.classList.add('open');
    chatFab?.style.setProperty('display', 'none');
  }
  function closeChatDrawer() {
    chatDrawer?.classList.remove('open');
    chatFab?.style.removeProperty('display');
  }
  chatFab?.addEventListener('click', openChatDrawer);
  $$('[data-chat-drawer-close]').forEach(b => b.addEventListener('click', closeChatDrawer));
  window.rpChatDrawer = { open: openChatDrawer, close: closeChatDrawer };

  window.rpInitStateCity = initStateCity;

  /* ---------------- Toast ---------------- */
  function toast(message, type = 'success') {
    let stack = $('.flash-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.className = 'flash-stack';
      document.body.appendChild(stack);
    }
    const el = document.createElement('div');
    el.className = 'flash flash-' + type;
    el.innerHTML = '<span>' + message + '</span><button type="button" class="flash-close">×</button>';
    stack.appendChild(el);
    el.querySelector('.flash-close').addEventListener('click', () => el.remove());
    setTimeout(() => {
      el.style.opacity = '0';
      setTimeout(() => el.remove(), 300);
    }, 4200);
  }
  window.rpToast = toast;

  /* ---------------- Chat page ---------------- */
  const chatRoot = $('#chatRoot');
  if (chatRoot) initChat(chatRoot);

  function initChat(root) {
    const meId = parseInt(root.dataset.me, 10);
    const peerId = parseInt(root.dataset.peer || '0', 10);
    const groupId = parseInt(root.dataset.group || '0', 10);
    const csrf = root.dataset.csrf;
    const list = $('#chatMessages');
    const form = $('#chatForm');
    const input = $('#chatInput');
    let lastId = parseInt(root.dataset.lastId || '0', 10);
    let polling = null;
    const isGroup = groupId > 0;

    const scrollBottom = (smooth = false) => {
      if (!list) return;
      list.scrollTo({ top: list.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
    };
    scrollBottom();

    if ((!peerId && !isGroup) || !form) return;

    const append = (m) => {
      if (!list) return;
      if (document.getElementById('msg-' + m.id)) return;
      const mine = Number(m.sender_id) === meId;
      const el = document.createElement('div');
      el.className = 'msg' + (mine ? ' me' : '');
      el.id = 'msg-' + m.id;
      const canEdit = mine;
      const canDel = (mine && list.dataset.canDeleteOwn !== '0') || (!mine && list.dataset.canDelete === '1');
      const tools = (canEdit || canDel)
        ? `<div class="msg-tools">${canEdit ? `<button type="button" class="icon-btn btn-sm chat-edit-btn" data-msg-id="${m.id}" title="Edit message">✎</button>` : ''}${canDel ? `<button type="button" class="icon-btn btn-sm chat-del-btn" data-msg-id="${m.id}" title="Delete message">🗑</button>` : ''}</div>`
        : '';
      el.innerHTML = `<div class="bubble"></div><div class="msg-meta">${m.time}${mine ? ' · Sent' : ''}</div>${tools}`;
      if (isGroup && !mine && m.sender_name) {
        const sn = document.createElement('div');
        sn.className = 'msg-sender';
        sn.textContent = m.sender_name;
        el.prepend(sn);
      }
      el.querySelector('.bubble').textContent = m.message;
      list.appendChild(el);
      lastId = Math.max(lastId, Number(m.id));
    };

    const poll = async () => {
      try {
        const url = isGroup
          ? `api.php?action=group_fetch&group=${groupId}&after=${lastId}`
          : `api.php?action=chat_fetch&user=${peerId}&after=${lastId}`;
        const res = await fetch(url, { headers: { 'X-Requested-With': 'fetch' } });
        if (!res.ok) return;
        const data = await res.json();
        if (data.messages && data.messages.length) {
          data.messages.forEach(append);
          scrollBottom(true);
        }
      } catch (e) {}
    };

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const text = input.value.trim();
      if (!text) return;
      input.value = '';
      input.style.height = 'auto';
      const fd = new FormData();
      fd.append('_token', csrf);
      if (isGroup) {
        fd.append('action', 'group_send');
        fd.append('group_id', groupId);
      } else {
        fd.append('action', 'chat_send');
        fd.append('user_id', peerId);
      }
      fd.append('message', text);
      try {
        const res = await fetch('api.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } });
        const data = await res.json();
        if (data.ok && data.message) { append(data.message); scrollBottom(true); }
        else { toast(data.error || 'Message send nahi hua', 'error'); input.value = text; }
      } catch (err) {
        toast('Network error — message send nahi hua', 'error');
        input.value = text;
      }
    });

    input?.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        form.requestSubmit();
      }
    });

    polling = setInterval(poll, 6000);
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) { clearInterval(polling); }
      else { clearInterval(polling); polling = setInterval(poll, 6000); poll(); }
    });
  }

  /* ---------------- Chat notifications (sound + popup + desktop) ---------------- */
  const notifyCfg = window.RP_NOTIFY;
  if (notifyCfg && notifyCfg.enabled) initNotify(notifyCfg);

  function initNotify(cfg) {
    const key = 'rp_last_msg_' + cfg.userId;
    let lastId = parseInt(localStorage.getItem(key) || '0', 10);
    let audioCtx = null;

    const ensureAudio = () => {
      try {
        if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        if (audioCtx.state === 'suspended') audioCtx.resume();
      } catch (e) {}
      return audioCtx;
    };

    const playSound = () => {
      if (!cfg.sound) return;
      const ctx = ensureAudio();
      if (!ctx) return;
      try {
        const now = ctx.currentTime;
        [880, 1180].forEach((freq, i) => {
          const o = ctx.createOscillator();
          const g = ctx.createGain();
          o.type = 'sine';
          o.frequency.value = freq;
          g.gain.setValueAtTime(0.0001, now + i * 0.14);
          g.gain.exponentialRampToValueAtTime(0.22, now + i * 0.14 + 0.02);
          g.gain.exponentialRampToValueAtTime(0.0001, now + i * 0.14 + 0.16);
          o.connect(g); g.connect(ctx.destination);
          o.start(now + i * 0.14); o.stop(now + i * 0.14 + 0.2);
        });
      } catch (e) {}
    };
    window.rpPlayNotifySound = playSound;

    const showPopup = (item) => {
      if (!cfg.popup) return;
      let host = document.getElementById('rpNotifStack');
      if (!host) {
        host = document.createElement('div');
        host.id = 'rpNotifStack';
        host.className = 'notif-stack';
        document.body.appendChild(host);
      }
      const el = document.createElement('a');
      el.className = 'notif-toast';
      el.href = item.url || '#';
      const title = item.type === 'group' ? (item.group || 'Group') + ' · ' + item.from : item.from;
      el.innerHTML = '<span class="nt-ico"></span><span class="nt-body"><span class="nt-title"></span><span class="nt-text"></span></span><button class="nt-close" type="button" aria-label="Close">&times;</button>';
      el.querySelector('.nt-ico').innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>';
      el.querySelector('.nt-title').textContent = title;
      el.querySelector('.nt-text').textContent = item.text + ' · ' + item.time;
      el.querySelector('.nt-close').addEventListener('click', (ev) => { ev.preventDefault(); el.remove(); });
      host.appendChild(el);
      setTimeout(() => { if (el.parentNode) el.remove(); }, 7000);
    };

    const desktopNotify = (item) => {
      if (!cfg.desktop) return;
      if (!('Notification' in window) || Notification.permission !== 'granted') return;
      try {
        const title = item.type === 'group' ? (item.group || 'Group') : item.from;
        const n = new Notification(title + ' — naya message', { body: item.text, tag: 'rp-msg-' + item.id, icon: (window.RP_BASE || '') + '/assets/img/icons/icon-192.png' });
        n.onclick = () => { window.focus(); if (item.url) location.href = item.url; n.close(); };
      } catch (e) {}
    };

    const updateBadge = (n) => {
      const btn = document.querySelector('[data-dropdown="notifMenu"]');
      if (!btn) return;
      let dot = btn.querySelector('.dot');
      if (n > 0 && !dot) {
        dot = document.createElement('span');
        dot.className = 'dot';
        btn.appendChild(dot);
      } else if (n <= 0 && dot) {
        dot.remove();
      }
      document.querySelectorAll('.nav-link .nav-badge').forEach((b) => {
        if (b.closest('a[href*="chats"]')) {
          b.textContent = n;
          b.style.display = n > 0 ? '' : 'none';
        }
      });
    };

    // Jo chat abhi khuli hai, uske messages par toast mat dikhao
    const openPeer = (() => {
      const root = document.getElementById('chatRoot');
      return root ? parseInt(root.dataset.peer || '0', 10) : 0;
    })();
    const openGroup = (() => {
      const root = document.getElementById('chatRoot');
      return root ? parseInt(root.dataset.group || '0', 10) : 0;
    })();

    const handle = (items) => {
      let newest = 0;
      items.forEach((it) => {
        const sameDirect = openPeer && it.type === 'direct' && Number(it.peer_id) === openPeer;
        const sameGroup = openGroup && it.type === 'group' && Number(it.group_id) === openGroup;
        if (!sameDirect && !sameGroup) showPopup(it);
        newest = Math.max(newest, it.id);
      });
      if (newest) {
        playSound();
        desktopNotify(items[items.length - 1]);
      }
    };

    const poll = async () => {
      try {
        const res = await fetch(cfg.base + '?action=notify_poll&after=' + lastId, { headers: { 'X-Requested-With': 'fetch' } });
        if (!res.ok) return;
        const d = await res.json();
        if (!d.ok) return;
        const baseline = lastId === 0;
        if (d.items && d.items.length && !baseline) handle(d.items);
        if (d.max_id > lastId) {
          lastId = d.max_id;
          localStorage.setItem(key, String(lastId));
        }
        updateBadge(Number(d.unread || 0));
      } catch (e) {}
    };

    // Pehla poll = sirf baseline (purane unread ke liye popup nahi)
    poll();
    setInterval(() => { if (!document.hidden) poll(); }, 20000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });

    // Pehle user gesture par audio unlock
    const prime = () => { ensureAudio(); document.removeEventListener('click', prime); document.removeEventListener('keydown', prime); };
    document.addEventListener('click', prime);
    document.addEventListener('keydown', prime);

    // Settings page buttons
    const testBtn = document.getElementById('testSoundBtn');
    if (testBtn) testBtn.addEventListener('click', () => { ensureAudio(); playSound(); });
    const permBtn = document.getElementById('askNotifyPerm');
    if (permBtn) permBtn.addEventListener('click', async () => {
      if (!('Notification' in window)) { toast('Ye browser desktop notifications support nahi karta.', 'error'); return; }
      const p = await Notification.requestPermission();
      toast(p === 'granted' ? 'Desktop notifications ON ho gaye.' : 'Permission nahi mili — browser settings se allow karein.', p === 'granted' ? 'success' : 'error');
    });
  }

  /* ---------------- Global search submit ---------------- */
  const gs = $('#globalSearch');
  if (gs) {
    gs.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        const q = gs.value.trim();
        const base = gs.dataset.baseUrl || 'index.php?page=clients';
        window.location.href = base + (q ? '&q=' + encodeURIComponent(q) : '');
      }
    });
  }

  /* ---------------- v2.3 : Global mobile check (live) ---------------- */
  (function () {
    const inp = document.querySelector('[data-mobile-check]');
    const out = document.getElementById('addMobileMsg');
    if (!inp || !out) return;
    let timer = null, last = '';
    function clearBox() { out.innerHTML = ''; }
    function run() {
      const m = inp.value.replace(/\D/g, '');
      if (m.length < 6) { clearBox(); return; }
      if (m === last) return;
      last = m;
      out.innerHTML = '<span class="text-muted" style="font-size:12px">Checking poore CRM me…</span>';
      fetch('api.php?action=mobile_lookup&mobile=' + encodeURIComponent(m), { credentials: 'same-origin' })
        .then(r => r.json())
        .then(d => {
          if (!d.ok) { clearBox(); return; }
          if (!d.found) {
            out.innerHTML = '<div class="mobile-lock-ok">✓ Ye number CRM me nahi hai — aap add kar sakte hain.</div>';
            inp.setCustomValidity('');
            return;
          }
          const safe = (d.message || '').replace(/[<>&]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c]));
          out.innerHTML = '<div class="mobile-lock-hit"><span>🔒</span><span><b>Ye number pehle se hai.</b> ' + safe +
            (d.client_name && d.client_name !== '••••' ? ' <br><span class="text-xs">Client: <b>' + d.client_name + '</b></span>' : '') + '</span></div>';
          inp.setCustomValidity('Ye mobile number pehle se CRM me hai');
        })
        .catch(() => clearBox());
    }
    inp.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 450); });
    inp.addEventListener('blur', run);
    inp.addEventListener('input', () => { if (inp.value.replace(/\D/g,'').length < 6) inp.setCustomValidity(''); });
    if (inp.value.replace(/\D/g,'').length >= 6) run();
  })();

  /* ---------------- Danger: reset local confirm text ---------------- */
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-toggle-target]');
    if (t) {
      const target = document.getElementById(t.dataset.toggleTarget);
      if (target) target.hidden = !target.hidden;
    }
  });
})();
