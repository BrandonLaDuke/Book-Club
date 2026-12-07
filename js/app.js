(() => {
  const state = {
    authenticated: false,
    user: null,
    activeClub: null,
    userClubs: [],
    unreadNotifications: 0,
    isLocalhost: false,
  };

  const $app = document.getElementById('app');
  const $sidebar = document.getElementById('sidebar');
  const $mobileTopbar = document.getElementById('mobile-topbar');
  const $mobileBottom = document.getElementById('mobile-bottomnav');
  const $modalRoot = document.getElementById('modal-root');
  const $toastRoot = document.getElementById('toast-root');

  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  let activePollTimer = null;

  function clearActiveTimers() {
    if (activePollTimer) {
      clearInterval(activePollTimer);
      activePollTimer = null;
    }
  }

  function formatCountdown(totalSec) {
    const s = Math.max(0, Math.floor(totalSec));
    const days = Math.floor(s / 86400);
    const hrs = Math.floor((s % 86400) / 3600);
    const mins = Math.floor((s % 3600) / 60);
    const secs = s % 60;
    const pad = (n) => String(n).padStart(2, '0');
    if (days > 0) return `${days}d ${pad(hrs)}h ${pad(mins)}m ${pad(secs)}s`;
    if (hrs > 0) return `${pad(hrs)}h ${pad(mins)}m ${pad(secs)}s`;
    return `${pad(mins)}m ${pad(secs)}s`;
  }

  function formatDate(dt) {
    if (!dt) return '';
    const d = new Date(dt.replace(' ', 'T'));
    if (isNaN(d.getTime())) return dt;
    return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
  }

  function formatDateTime(dt) {
    if (!dt) return '';
    const d = new Date(dt.replace(' ', 'T'));
    if (isNaN(d.getTime())) return dt;
    return d.toLocaleString(undefined, { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  }

  function renderTimeoutBannerHtml(timeout) {
    if (!timeout) return '';
    return `
      <div class="timeout-banner" role="alert">
        <span class="material-icons-round">hourglass_top</span>
        <div style="flex:1;min-width:0">
          <div style="font-weight:800;font-size:0.94rem;margin-bottom:2px">
            Account Restricted &mdash; Time Out (${esc(timeout.remainingLabel)} remaining)
          </div>
          <div style="font-size:0.84rem;color:var(--text-muted)">
            ${timeout.reason ? `<strong>Reason:</strong> ${esc(timeout.reason)} &bull; ` : ''}
            You can continue browsing this club, but posting, commenting, voting, and creating events are paused until ${formatDateTime(timeout.timedOutUntil)}.
          </div>
        </div>
      </div>
    `;
  }

  const BOOK_PLACEHOLDER = 'img/book-placeholder.svg';

  function bookCoverUrl(url) {
    const v = String(url || '').trim();
    if (!v || v === 'img/books.jpg') return BOOK_PLACEHOLDER;
    return v;
  }

  function workTypeBadgeHtml(workType) {
    const map = {
      fanfic: 'Fanfic',
      webtoon: 'Webtoon',
      webnovel: 'Web Novel',
      online: 'Online Work',
    };
    const label = map[workType];
    return label ? `<span class="badge badge--work">${label}</span>` : '';
  }

  function readLinkLabel(url, workType) {
    const u = String(url || '').toLowerCase();
    if (u.includes('archiveofourown.org') || u.includes('ao3.org')) return 'Read on AO3';
    if (u.includes('webtoons.com')) return 'Read on Webtoon';
    if (u.includes('wattpad.com')) return 'Read on Wattpad';
    if (u.includes('royalroad.com')) return 'Read on Royal Road';
    if (u.includes('tapas.io')) return 'Read on Tapas';
    if (u.includes('fanfiction.net')) return 'Read on FanFiction.net';
    if (u.includes('scribblehub.com')) return 'Read on Scribble Hub';
    return (workType && workType !== 'book') ? 'Read Online' : 'Get Book / Info';
  }

  const MEETING_MODES = {
    zoom: { label: 'Zoom', icon: 'videocam', needsUrl: true, needsLocation: false, placeholder: 'https://zoom.us/j/...' },
    google_meet: { label: 'Google Meet', icon: 'video_call', needsUrl: true, needsLocation: false, placeholder: 'https://meet.google.com/...' },
    teams: { label: 'Microsoft Teams', icon: 'groups_2', needsUrl: true, needsLocation: false, placeholder: 'https://teams.microsoft.com/l/meetup-join/...' },
    discord: { label: 'Discord', icon: 'headset_mic', needsUrl: true, needsLocation: false, placeholder: 'https://discord.gg/...' },
    other_online: { label: 'Other Online', icon: 'link', needsUrl: true, needsLocation: false, placeholder: 'https://...' },
    in_person: { label: 'In-Person', icon: 'location_on', needsUrl: false, needsLocation: true, placeholder: '' },
    hybrid: { label: 'Hybrid (In-Person + Online)', icon: 'diversity_3', needsUrl: true, needsLocation: true, placeholder: 'https://zoom.us/j/... or meet link' },
    none: { label: 'Milestone', icon: 'flag', needsUrl: false, needsLocation: false, placeholder: '' },
  };

  function meetingModeLabel(mode) {
    return (MEETING_MODES[mode] || MEETING_MODES.none).label;
  }

  function downloadIcsFile(ev, clubName) {
    const pad = (n) => String(n).padStart(2, '0');
    const toIcsUtc = (d) => `${d.getUTCFullYear()}${pad(d.getUTCMonth() + 1)}${pad(d.getUTCDate())}T${pad(d.getUTCHours())}${pad(d.getUTCMinutes())}${pad(d.getUTCSeconds())}Z`;
    const start = new Date(ev.startsAt.replace(' ', 'T'));
    const end = ev.endsAt ? new Date(ev.endsAt.replace(' ', 'T')) : new Date(start.getTime() + 60 * 60 * 1000);
    const escIcs = (s) => String(s || '').replace(/\\/g, '\\\\').replace(/\n/g, '\\n').replace(/,/g, '\\,').replace(/;/g, '\\;');
    const loc = ev.location || ev.meetingUrl || '';
    const descParts = [];
    if (ev.description) descParts.push(ev.description);
    if (ev.meetingUrl) descParts.push(`Meeting Link: ${ev.meetingUrl}`);
    const ics = [
      'BEGIN:VCALENDAR',
      'VERSION:2.0',
      'PRODID:-//SpinelessBound//BookClub//EN',
      'BEGIN:VEVENT',
      `UID:club-event-${ev.eventId}@spinelessbound`,
      `DTSTAMP:${toIcsUtc(new Date())}`,
      `DTSTART:${toIcsUtc(start)}`,
      `DTEND:${toIcsUtc(end)}`,
      `SUMMARY:${escIcs(`${clubName}: ${ev.title}`)}`,
      `LOCATION:${escIcs(loc)}`,
      `DESCRIPTION:${escIcs(descParts.join('\n\n'))}`,
      'END:VEVENT',
      'END:VCALENDAR',
    ].join('\r\n');
    const blob = new Blob([ics], { type: 'text/calendar;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `${ev.title.toLowerCase().replace(/[^a-z0-9]+/g, '-')}.ics`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }

  const CLUB_ICON_PRESETS = [
    'auto_stories', 'menu_book', 'local_library', 'coffee',
    'nightlight', 'rocket_launch', 'favorite', 'bolt',
    'psychology', 'pets', 'castle', 'palette',
  ];

  function clubInitials(name) {
    const words = String(name || 'BC').trim().split(/\s+/).filter(Boolean);
    if (words.length >= 2) return (words[0][0] + words[1][0]).toUpperCase();
    return (words[0] || 'BC').slice(0, 2).toUpperCase();
  }

  function renderClubIcon(club, size = '') {
    const cls = `club-icon${size ? ` club-icon--${size}` : ''}`;
    const icon = (club && club.clubIcon) ? String(club.clubIcon).trim() : '';
    if (icon.startsWith('icon:')) {
      const name = icon.slice(5);
      return `<div class="${cls}"><span class="material-icons-round">${esc(name)}</span></div>`;
    }
    if (icon !== '') {
      return `<div class="${cls}"><img src="${esc(icon)}" alt="${esc(club?.clubName || 'Club')}"></div>`;
    }
    return `<div class="${cls}">${esc(clubInitials(club?.clubName || 'SB'))}</div>`;
  }

  async function hydrateDiscordCard(containerId) {
    const el = document.getElementById(containerId);
    if (!el) return;
    try {
      const d = await api('club_discord_status');
      if (!d.configured) {
        el.classList.add('hidden');
        return;
      }
      el.classList.remove('hidden');
      const membersHtml = (d.onlineMembers || []).length > 0 ? `
        <div>
          <div style="font-size:0.74rem;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:var(--text-muted);margin-bottom:6px">Online Now</div>
          <div class="discord-members-strip">
            ${d.onlineMembers.map((m) => `
              <div class="discord-member-chip">
                <div class="discord-member-chip__avatar-wrap">
                  <img src="${esc(m.avatarUrl || 'img/pic.png')}" alt="">
                  <span class="discord-status-dot discord-status-dot--${esc(m.status)}"></span>
                </div>
                <span>${esc(m.username)}</span>
              </div>
            `).join('')}
          </div>
        </div>
      ` : '';

      const channelsHtml = (d.channels || []).length > 0 ? `
        <div class="discord-channels-list">
          ${d.channels.map((ch) => `<span class="discord-channel-tag"><span class="material-icons-round" style="font-size:14px">volume_up</span>${esc(ch.name)}</span>`).join('')}
        </div>
      ` : '';

      el.innerHTML = `
        <div class="discord-card">
          <div class="discord-card__head">
            <div style="display:flex;align-items:center;gap:10px">
              <span class="material-icons-round" style="color:var(--discord);font-size:26px">headset_mic</span>
              <div>
                <div style="font-weight:800;font-size:1rem">${esc(d.serverName)}</div>
                <div style="font-size:0.78rem;color:var(--text-muted)">Club Discord Community</div>
              </div>
            </div>
            ${d.widgetEnabled ? `<span class="discord-online-pill"><span class="discord-pulse"></span>${d.presenceCount} Online</span>` : ''}
          </div>
          ${membersHtml}
          ${channelsHtml}
          ${(!d.widgetEnabled && d.serverId) ? `<div style="font-size:0.78rem;color:var(--text-muted)">Tip: Enable <strong>Server Settings → Widget</strong> in Discord to show live online members here.</div>` : ''}
          ${d.inviteUrl ? `<a href="${esc(d.inviteUrl)}" target="_blank" rel="noopener" class="btn-discord" style="align-self:flex-start"><span class="material-icons-round" style="font-size:18px">login</span>Join Discord Server</a>` : ''}
        </div>
      `;
    } catch (_) {
      el.classList.add('hidden');
    }
  }

  function renderIconPickerHtml(currentIcon = '', clubName = 'Book Club', prefix = 'clubicon') {
    const isPreset = String(currentIcon).startsWith('icon:');
    return `
      <div class="icon-picker-box" id="${prefix}-box">
        <div class="icon-picker-top">
          <div id="${prefix}-preview">${renderClubIcon({ clubName, clubIcon: currentIcon }, 'lg')}</div>
          <div style="flex:1;min-width:180px;display:flex;flex-direction:column;gap:6px">
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
              <label class="btn-secondary" style="cursor:pointer;padding:6px 12px;font-size:0.82rem">
                <span class="material-icons-round" style="font-size:16px">upload</span>Upload Image
                <input type="file" name="clubIconFile" id="${prefix}-file" accept="image/*" class="hidden">
              </label>
              <button type="button" class="btn-secondary" id="${prefix}-clear" style="padding:6px 12px;font-size:0.82rem">Use Initials</button>
            </div>
            <div style="font-size:0.78rem;color:var(--text-muted)">Upload a custom icon image or pick a preset icon below.</div>
          </div>
        </div>
        <input type="hidden" name="clubIcon" id="${prefix}-hidden" value="${esc(isPreset ? currentIcon : '')}">
        <input type="hidden" name="clearClubIcon" id="${prefix}-clear-flag" value="0">
        <div class="icon-picker-grid">
          ${CLUB_ICON_PRESETS.map((ic) => {
      const val = `icon:${ic}`;
      return `<button type="button" class="icon-option ${currentIcon === val ? 'selected' : ''}" data-icon="${val}" title="${ic.replace(/_/g, ' ')}"><span class="material-icons-round">${ic}</span></button>`;
    }).join('')}
        </div>
      </div>
    `;
  }

  function bindIconPicker(prefix, clubNameGetter) {
    const box = document.getElementById(`${prefix}-box`);
    if (!box) return;
    const preview = document.getElementById(`${prefix}-preview`);
    const fileInput = document.getElementById(`${prefix}-file`);
    const hiddenInput = document.getElementById(`${prefix}-hidden`);
    const clearFlag = document.getElementById(`${prefix}-clear-flag`);
    const clearBtn = document.getElementById(`${prefix}-clear`);

    const setSelectedBtn = (val) => {
      box.querySelectorAll('.icon-option').forEach((b) => {
        b.classList.toggle('selected', b.dataset.icon === val);
      });
    };

    box.querySelectorAll('.icon-option').forEach((btn) => {
      btn.onclick = () => {
        const val = btn.dataset.icon;
        hiddenInput.value = val;
        clearFlag.value = '0';
        fileInput.value = '';
        setSelectedBtn(val);
        preview.innerHTML = renderClubIcon({ clubName: clubNameGetter(), clubIcon: val }, 'lg');
      };
    });

    fileInput.onchange = (e) => {
      const f = e.target.files[0];
      if (!f) return;
      hiddenInput.value = '';
      clearFlag.value = '0';
      setSelectedBtn('');
      preview.innerHTML = renderClubIcon({ clubName: clubNameGetter(), clubIcon: URL.createObjectURL(f) }, 'lg');
    };

    clearBtn.onclick = () => {
      hiddenInput.value = '';
      fileInput.value = '';
      clearFlag.value = '1';
      setSelectedBtn('');
      preview.innerHTML = renderClubIcon({ clubName: clubNameGetter(), clubIcon: '' }, 'lg');
    };
  }

  function toast(message, isError = false) {
    const el = document.createElement('div');
    el.className = 'toast' + (isError ? ' toast--error' : '');
    el.textContent = message;
    $toastRoot.appendChild(el);
    setTimeout(() => el.remove(), 3800);
  }

  async function api(action, { method = 'GET', body = null, isFormData = false, params = null } = {}) {
    const opts = { method, credentials: 'same-origin' };
    if (body !== null) {
      if (isFormData) {
        opts.body = body;
      } else {
        opts.headers = { 'Content-Type': 'application/json' };
        opts.body = JSON.stringify(body);
      }
    }
    const [actionName, ...extraParts] = String(action).split('&');
    let url = `api/index.php?action=${encodeURIComponent(actionName)}`;
    if (extraParts.length > 0) {
      url += '&' + extraParts.join('&');
    }
    if (params) {
      const qs = new URLSearchParams(params).toString();
      if (qs) url += '&' + qs;
    }
    const res = await fetch(url, opts);
    const data = await res.json();
    if (!data.ok) {
      const err = new Error(data.error || 'Request failed');
      err.data = data;
      throw err;
    }
    return data;
  }

  function applyBootstrap(data) {
    state.authenticated = !!data.authenticated;
    state.user = data.user || null;
    state.activeClub = data.activeClub || null;
    state.userClubs = data.userClubs || [];
    state.unreadNotifications = data.unreadNotifications || 0;
    state.isLocalhost = !!data.isLocalhost;
    renderChrome();
  }

  function navigate(hash) {
    if (window.location.hash === hash) {
      renderRoute();
    } else {
      window.location.hash = hash;
    }
  }

  function openModal(title, contentHtml, onMount) {
    $modalRoot.innerHTML = `
      <div class="modal-backdrop" id="modal-backdrop">
        <div class="modal-card">
          <div class="modal-head">
            <h3>${esc(title)}</h3>
            <button class="btn-icon" id="modal-close"><span class="material-icons-round">close</span></button>
          </div>
          <div id="modal-body">${contentHtml}</div>
        </div>
      </div>
    `;
    const close = () => { $modalRoot.innerHTML = ''; };
    document.getElementById('modal-close').onclick = close;
    document.getElementById('modal-backdrop').onclick = (e) => {
      if (e.target.id === 'modal-backdrop') close();
    };
    if (onMount) onMount(close);
  }

  function getRoute() {
    const raw = (window.location.hash || '#/stream').replace(/^#\/?/, '');
    const [path] = raw.split('?');
    const parts = path.split('/').filter(Boolean);
    return { view: parts[0] || 'stream', param: parts[1] || null };
  }

  function renderChrome() {
    const { view } = getRoute();
    const showNav = state.authenticated && state.user && state.user.onboardingComplete === 1;

    if (!showNav) {
      $sidebar.classList.add('hidden');
      $mobileTopbar.classList.add('hidden');
      $mobileBottom.classList.add('hidden');
      $app.classList.add('main-area--full');
      return;
    }

    $sidebar.classList.remove('hidden');
    $mobileTopbar.classList.remove('hidden');
    $mobileBottom.classList.remove('hidden');
    $app.classList.remove('main-area--full');

    const activeClubId = state.activeClub ? Number(state.activeClub.clubId) : 0;
    const clubOptions = state.userClubs.map((c) => `
      <option value="${c.clubId}" ${Number(c.clubId) === activeClubId ? 'selected' : ''}>
        ${esc(c.clubName)}${Number(c.isPrivate) ? ' (Private)' : ''}
      </option>
    `).join('');

    const navLink = (route, icon, label, badge = 0) => `
      <a href="#/${route}" class="nav-item ${view === route ? 'active' : ''}">
        <span class="material-icons-round">${icon}</span>
        <span>${label}</span>
        ${badge > 0 ? `<span class="nav-badge">${badge}</span>` : ''}
      </a>
    `;

    $sidebar.innerHTML = `
      <div class="brand">
        ${state.activeClub ? renderClubIcon(state.activeClub, 'sm') : `<div class="brand__logo">SB</div>`}
        <div class="brand__title">${state.activeClub ? esc(state.activeClub.clubName) : 'Book Clubs'}</div>
      </div>

      ${state.userClubs.length > 0 ? `
        <div class="club-switcher">
          <label for="sidebar-club-select">Active Book Club</label>
          <select id="sidebar-club-select">${clubOptions}</select>
        </div>
      ` : ''}

      ${state.activeClub ? `
        <div class="nav-group">
          <div class="nav-group__label">Club Space</div>
          ${navLink('stream', 'dynamic_feed', 'Stream')}
          ${navLink('library', 'local_library', 'Library')}
          ${navLink('discussions', 'forum', 'Discussion Board')}
          ${navLink('calendar', 'calendar_month', 'Calendar')}
          ${navLink('club', 'groups', 'Club Profile')}
        </div>
      ` : ''}

      <div class="nav-group">
        <div class="nav-group__label">Account</div>
        ${state.userClubs.length > 0 ? navLink('feed', 'auto_awesome_motion', 'All Clubs Feed') : ''}
        ${navLink('clubs', 'explore', 'All Clubs')}
        ${navLink('notifications', 'notifications', 'Notifications', state.unreadNotifications)}
        ${navLink('profile', 'person', 'My Profile')}
      </div>

      <div class="sidebar__footer">
        <div class="sidebar__user" id="sidebar-profile-btn">
          <img class="avatar avatar--sm" src="${esc(state.user.profilepic)}" alt="">
          <div style="min-width:0">
            <div class="sidebar__user-name">${esc(state.user.displayName)}</div>
            <div class="sidebar__user-sub">@${esc(state.user.uidUsers)}</div>
          </div>
        </div>
        <button class="btn-icon" id="logout-btn" title="Logout">
          <span class="material-icons-round">logout</span>
        </button>
      </div>
    `;

    $mobileTopbar.innerHTML = `
      <div class="brand" style="padding:0">
        ${state.activeClub ? renderClubIcon(state.activeClub, 'sm') : `<div class="brand__logo" style="width:30px;height:30px;font-size:0.9rem">SB</div>`}
        <div class="brand__title" style="font-size:1rem">${state.activeClub ? esc(state.activeClub.clubName) : 'Book Clubs'}</div>
      </div>
      <div style="display:flex;align-items:center;gap:8px">
        ${state.userClubs.length > 0 ? `<a href="#/feed" class="btn-icon ${view === 'feed' ? 'active' : ''}" title="All Clubs Feed" style="${view === 'feed' ? 'color:var(--accent-green)' : ''}"><span class="material-icons-round">auto_awesome_motion</span></a>` : ''}
        ${state.userClubs.length > 1 ? `<select id="mobile-club-select" class="club-switcher-select" style="background:var(--surface-2);color:var(--text);border:1px solid var(--border);border-radius:8px;padding:5px 8px;max-width:140px">${clubOptions}</select>` : ''}
        <a href="#/profile"><img class="avatar avatar--sm" src="${esc(state.user.profilepic)}" alt=""></a>
      </div>
    `;

    $mobileBottom.innerHTML = `
      <a href="#/stream" class="${view === 'stream' ? 'active' : ''}"><span class="material-icons-round">dynamic_feed</span>Stream</a>
      <a href="#/library" class="${view === 'library' ? 'active' : ''}"><span class="material-icons-round">local_library</span>Library</a>
      <a href="#/discussions" class="${view === 'discussions' ? 'active' : ''}"><span class="material-icons-round">forum</span>Board</a>
      <a href="#/calendar" class="${view === 'calendar' ? 'active' : ''}"><span class="material-icons-round">calendar_month</span>Calendar</a>
      <a href="#/club" class="${view === 'club' ? 'active' : ''}"><span class="material-icons-round">groups</span>Club</a>
    `;

    const handleSwitch = async (e) => {
      try {
        const data = await api('club_switch', { method: 'POST', body: { clubId: Number(e.target.value) } });
        applyBootstrap(data);
        toast(`Switched to ${state.activeClub.clubName}`);
        renderRoute();
      } catch (err) {
        toast(err.message, true);
      }
    };

    const sSel = document.getElementById('sidebar-club-select');
    if (sSel) sSel.onchange = handleSwitch;
    const mSel = document.getElementById('mobile-club-select');
    if (mSel) mSel.onchange = handleSwitch;

    document.getElementById('sidebar-profile-btn').onclick = () => navigate('#/profile');
    document.getElementById('logout-btn').onclick = async () => {
      await api('logout', { method: 'POST' });
      applyBootstrap({ authenticated: false });
      navigate('#/auth');
      toast('Signed out');
    };
  }

  // ==================== VIEWS ====================
  function renderAuthView() {
    let tab = 'login';
    const render = () => {
      $app.innerHTML = `
        <div class="auth-home">
          <div class="auth-home__backdrop" aria-hidden="true"></div>
          <div class="auth-home__container">
            <div class="auth-hero">
              <div class="auth-brand">
                <img class="auth-brand__mascot" src="icons/sb-bookworm.png?v=3" alt="Spineless Bound Bookworm">
                <h1 class="auth-brand__title">Spineless Bound</h1>
              </div>

              <h2>Read together, <span class="gradient-text">your way.</span></h2>
              <p>A cozy home for fellow bookworms. Start a public or private book club, vote on your next read, schedule meetups, and chat chapter by chapter.</p>

              <div class="auth-features">
                <div class="auth-feature"><span class="material-icons-round">groups</span>Public &amp; Private Clubs</div>
                <div class="auth-feature"><span class="material-icons-round">local_library</span>Shared Library &amp; Voting</div>
                <div class="auth-feature"><span class="material-icons-round">forum</span>Threaded Discussions</div>
                <div class="auth-feature"><span class="material-icons-round">calendar_month</span>Calendar, Meetings &amp; Discord</div>
              </div>
            </div>

            <div class="card auth-card">
              <div class="auth-card__head">
                <h3 class="auth-card__title">${tab === 'login' ? 'Welcome back' : 'Join Spineless Bound'}</h3>
                <p class="auth-card__sub">${tab === 'login' ? 'Sign in to jump right back into your book clubs.' : 'Create your free account to start or join a club.'}</p>
              </div>

              <div class="auth-tabs">
                <button class="auth-tab ${tab === 'login' ? 'active' : ''}" id="tab-login">Sign In</button>
                <button class="auth-tab ${tab === 'signup' ? 'active' : ''}" id="tab-signup">Create Account</button>
              </div>

              ${tab === 'login' ? `
                <form id="login-form" class="form-stack">
                  <div class="field">
                    <label>Username or Email</label>
                    <input type="text" name="mailuid" placeholder="reader123 or you@example.com" required>
                  </div>
                  <div class="field">
                    <label>Password</label>
                    <input type="password" name="pwd" placeholder="••••••••" required>
                  </div>
                  <button type="submit" class="btn-gradient" style="width:100%">Sign In</button>
                </form>
              ` : `
                <form id="signup-form" class="form-stack">
                  <div class="field">
                    <label>Username</label>
                    <input type="text" name="uid" placeholder="letters, numbers, underscores" required>
                  </div>
                  <div class="field">
                    <label>Email</label>
                    <input type="email" name="mail" placeholder="you@example.com" required>
                  </div>
                  <div class="field-row">
                    <div class="field">
                      <label>Password</label>
                      <input type="password" name="pwd" placeholder="Min 6 chars" required>
                    </div>
                    <div class="field">
                      <label>Confirm Password</label>
                      <input type="password" name="pwdRepeat" placeholder="Repeat password" required>
                    </div>
                  </div>
                  <button type="submit" class="btn-gradient" style="width:100%">Create Account</button>
                </form>
              `}
              <div id="auth-feedback"></div>
            </div>
          </div>
        </div>
      `;

      document.getElementById('tab-login').onclick = () => { tab = 'login'; render(); };
      document.getElementById('tab-signup').onclick = () => { tab = 'signup'; render(); };

      const loginForm = document.getElementById('login-form');
      if (loginForm) {
        loginForm.onsubmit = async (e) => {
          e.preventDefault();
          const fd = new FormData(loginForm);
          try {
            const data = await api('login', {
              method: 'POST',
              body: { mailuid: fd.get('mailuid'), pwd: fd.get('pwd') },
            });
            applyBootstrap(data);
            if (!state.user.onboardingComplete) {
              navigate('#/onboarding');
            } else if (!state.activeClub) {
              navigate('#/clubs');
            } else {
              navigate('#/stream');
            }
          } catch (err) {
            toast(err.message, true);
            if (err.data && err.data.devVerifyLink) {
              document.getElementById('auth-feedback').innerHTML = `
                <div class="dev-banner">
                  <strong>Localhost Testing:</strong> <a href="${esc(err.data.devVerifyLink)}">Click here to verify your account</a>.
                </div>`;
            }
          }
        };
      }

      const signupForm = document.getElementById('signup-form');
      if (signupForm) {
        signupForm.onsubmit = async (e) => {
          e.preventDefault();
          const fd = new FormData(signupForm);
          try {
            const data = await api('signup', {
              method: 'POST',
              body: {
                uid: fd.get('uid'),
                mail: fd.get('mail'),
                pwd: fd.get('pwd'),
                pwdRepeat: fd.get('pwdRepeat'),
              },
            });
            toast(data.message);
            const fb = document.getElementById('auth-feedback');
            if (data.devVerifyLink) {
              fb.innerHTML = `
                <div class="dev-banner">
                  <strong>Localhost Testing:</strong> Email is disabled locally.<br>
                  <a href="${esc(data.devVerifyLink)}" style="font-weight:700">Click here to verify your account &rarr;</a>
                </div>`;
            } else {
              fb.innerHTML = `<div class="dev-banner">${esc(data.message)}</div>`;
            }
            signupForm.reset();
          } catch (err) {
            toast(err.message, true);
          }
        };
      }
    };
    render();
  }

  function renderOnboardingView() {
    let pref = state.user.displayPreference || 'username';
    $app.innerHTML = `
      <div class="onboarding-wrap">
        <div class="card card--gradient-border">
          <span class="badge badge--active" style="margin-bottom:10px">Account Verified</span>
          <h2 class="page-title" style="margin-bottom:6px">Set up your profile</h2>
          <p class="page-subtitle" style="margin-bottom:20px">Choose how other readers see you, add a profile photo, and tell clubs a bit about what you love to read.</p>

          <form id="onboarding-form" class="form-stack">
            <div class="field">
              <label>How should your name appear across book clubs?</label>
              <div class="choice-grid">
                <label class="choice-card ${pref === 'name' ? 'selected' : ''}" id="choice-name">
                  <input type="radio" name="displayPreference" value="name" ${pref === 'name' ? 'checked' : ''}>
                  <div class="choice-card__title">Real Name</div>
                  <div class="choice-card__desc">Show your first &amp; last name</div>
                </label>
                <label class="choice-card ${pref === 'username' ? 'selected' : ''}" id="choice-username">
                  <input type="radio" name="displayPreference" value="username" ${pref === 'username' ? 'checked' : ''}>
                  <div class="choice-card__title">Username</div>
                  <div class="choice-card__desc">Show @${esc(state.user.uidUsers)}</div>
                </label>
              </div>
            </div>

            <div class="field-row" id="realname-fields">
              <div class="field">
                <label>First Name</label>
                <input type="text" name="firstName" value="${esc(state.user.firstName)}" placeholder="Jane">
              </div>
              <div class="field">
                <label>Last Name</label>
                <input type="text" name="lastName" value="${esc(state.user.lastName)}" placeholder="Austen">
              </div>
            </div>

            <div class="field">
              <label>Profile Picture</label>
              <div class="avatar-picker">
                <img id="onboarding-avatar-preview" class="avatar avatar--lg" src="${esc(state.user.profilepic)}" alt="">
                <div>
                  <input type="file" name="profilepic" id="onboarding-avatar-input" accept="image/*">
                  <div style="font-size:0.78rem;color:var(--text-muted);margin-top:4px">JPG, PNG, GIF, or WebP (max 2 MB)</div>
                </div>
              </div>
            </div>

            <div class="field">
              <label>Short Bio</label>
              <textarea name="about" rows="3" placeholder="Favorite genres, authors, or what you're excited to read next...">${esc(state.user.about)}</textarea>
            </div>

            <button type="submit" class="btn-gradient" style="width:100%">Save Profile &amp; Continue</button>
          </form>
        </div>
      </div>
    `;

    const choiceName = document.getElementById('choice-name');
    const choiceUser = document.getElementById('choice-username');
    const updateChoiceUI = () => {
      const val = document.querySelector('input[name="displayPreference"]:checked').value;
      choiceName.classList.toggle('selected', val === 'name');
      choiceUser.classList.toggle('selected', val === 'username');
    };
    choiceName.onclick = updateChoiceUI;
    choiceUser.onclick = updateChoiceUI;

    document.getElementById('onboarding-avatar-input').onchange = (e) => {
      const f = e.target.files[0];
      if (f) {
        document.getElementById('onboarding-avatar-preview').src = URL.createObjectURL(f);
      }
    };

    document.getElementById('onboarding-form').onsubmit = async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        const data = await api('complete_onboarding', { method: 'POST', body: fd, isFormData: true });
        applyBootstrap(data);
        toast('Profile saved! Welcome aboard.');
        navigate(state.activeClub ? '#/stream' : '#/clubs');
      } catch (err) {
        toast(err.message, true);
      }
    };
  }

  function renderStreamPostCard(p, { showClubPill = false } = {}) {
    const type = p.postType || 'user';
    const isAuto = type !== 'user';
    const meta = p.postMeta || {};

    const clubBarHtml = showClubPill ? `
      <div class="feed-club-bar">
        <button type="button" class="feed-club-pill jump-club-btn" data-club-id="${p.clubId}">
          ${renderClubIcon({ clubName: p.clubName, clubIcon: p.clubIcon }, 'xs')}
          <span>${esc(p.clubName || 'Book Club')}</span>
          <span class="material-icons-round" style="font-size:15px;color:var(--text-muted)">arrow_forward</span>
        </button>
        <span class="post-card__time">${formatDate(p.timeStamp)}</span>
      </div>
    ` : '';

    const actionsAndCommentsHtml = `
      <div class="post-card__actions">
        <button class="like-btn ${p.likedByMe ? 'liked' : ''}" data-id="${p.postId}">
          <span class="material-icons-round" style="font-size:18px">thumb_up</span>
          <span class="like-count">${p.likeCount}</span>
        </button>
        <span style="font-size:0.84rem;color:var(--text-muted)">${p.comments.length} ${p.comments.length === 1 ? 'comment' : 'comments'}</span>
      </div>

      <div class="comments-box">
        ${p.comments.map((c) => `
          <div class="comment-item">
            <img class="avatar avatar--sm" src="${esc(c.authorAvatar)}" alt="" onclick="window.location.hash='#/profile/${esc(c.uidUsers)}'" style="cursor:pointer">
            <div>
              <strong style="font-size:0.84rem;cursor:pointer" onclick="window.location.hash='#/profile/${esc(c.uidUsers)}'">${esc(c.authorName)}</strong>
              <div style="font-size:0.88rem">${esc(c.commentText)}</div>
            </div>
          </div>
        `).join('')}
        <form class="comment-form" data-id="${p.postId}">
          <input type="text" name="commentText" placeholder="Write a comment..." required>
          <button type="submit" class="btn-secondary">Send</button>
        </form>
      </div>
    `;

    if (!isAuto) {
      return `
        <article class="card post-card" data-post-id="${p.postId}">
          ${clubBarHtml}
          <div class="post-card__head">
            <img class="avatar" src="${esc(p.authorAvatar)}" alt="" onclick="window.location.hash='#/profile/${esc(p.uidUsers)}'" style="cursor:pointer">
            <div style="flex:1">
              <div class="post-card__author" onclick="window.location.hash='#/profile/${esc(p.uidUsers)}'">${esc(p.authorName)}</div>
              ${!showClubPill ? `<div class="post-card__time">${formatDate(p.timeStamp)}</div>` : ''}
            </div>
            ${p.isOwner ? `
              <button class="btn-icon edit-post-btn" data-id="${p.postId}" data-text="${esc(p.postText)}" title="Edit"><span class="material-icons-round">edit</span></button>
              <button class="btn-icon delete-post-btn" data-id="${p.postId}" title="Delete"><span class="material-icons-round">delete</span></button>
            ` : ''}
          </div>
          ${p.postText ? `<p class="post-card__body">${esc(p.postText)}</p>` : ''}
          ${p.postImg ? `<img class="post-card__img" src="${esc(p.postImg)}" alt="">` : ''}
          ${actionsAndCommentsHtml}
        </article>
      `;
    }

    // Automated post header badge config
    const tagMap = {
      member_joined: { icon: 'person_add', label: 'New Member Joined', tone: '' },
      book_started: { icon: 'menu_book', label: 'New Book Chosen', tone: '' },
      vote_started: {
        icon: 'how_to_vote',
        label: p.livePoll && p.livePoll.status === 'closed' ? 'Book Vote Closed' : 'Book Vote Open',
        tone: p.livePoll && p.livePoll.status === 'closed' ? 'auto-post-tag--cyan' : '',
      },
      vote_ended: { icon: 'emoji_events', label: 'Vote Winner', tone: '' },
      event_created: { icon: 'event', label: 'New Event Scheduled', tone: 'auto-post-tag--cyan' },
      goal_updated: { icon: 'flag', label: 'Reading Goal Updated', tone: 'auto-post-tag--cyan' },
    };
    const tag = tagMap[type] || { icon: 'auto_awesome', label: 'Club Update', tone: 'auto-post-tag--cyan' };

    let dynamicBodyHtml = '';

    if (type === 'member_joined') {
      const jUid = meta.joinedUid || p.uidUsers || '';
      const jName = meta.joinedName || p.authorName || 'A new member';
      const jAvatar = meta.joinedAvatar || p.postImg || p.authorAvatar || 'img/pic.png';
      dynamicBodyHtml = `
        <div class="auto-welcome-feature">
          <img class="auto-welcome-feature__avatar" src="${esc(jAvatar)}" alt="${esc(jName)}" onclick="window.location.hash='#/profile/${esc(jUid)}'">
          <div style="flex:1;min-width:0">
            <div style="font-size:1.05rem;font-weight:800;margin-bottom:4px">Welcome, ${esc(jName)}!</div>
            <div style="font-size:0.88rem;color:var(--text-muted);margin-bottom:10px">Joined <strong>${esc(p.clubName || 'the club')}</strong>. Drop a quick hello below!</div>
            ${jUid ? `<a href="#/profile/${esc(jUid)}" class="btn-secondary" style="padding:6px 12px;font-size:0.8rem">View Profile</a>` : ''}
          </div>
        </div>
      `;
    } else if (type === 'book_started') {
      const cover = meta.coverUrl || p.postImg || 'img/book-placeholder.svg';
      const bookId = Number(meta.bookId || 0);
      dynamicBodyHtml = `
        <div class="auto-book-feature">
          <img class="auto-book-feature__cover ${bookId ? 'open-book-btn' : ''}" data-id="${bookId}" src="${esc(cover)}" alt="${esc(meta.bookTitle || 'Book cover')}">
          <div class="auto-book-feature__body">
            <span class="badge badge--active" style="margin-bottom:6px">Now Reading</span>
            <h4 class="auto-book-feature__title ${bookId ? 'open-book-btn' : ''}" data-id="${bookId}">${esc(meta.bookTitle || 'New Club Read')}</h4>
            ${meta.bookAuthor ? `<div style="font-size:0.86rem;color:var(--text-muted);margin-bottom:6px">by ${esc(meta.bookAuthor)}</div>` : ''}
            ${meta.startedBy ? `<div style="font-size:0.8rem;color:var(--text-muted);margin-bottom:10px">Started by ${esc(meta.startedBy)}</div>` : ''}
            ${bookId ? `<button type="button" class="btn-gradient open-book-btn" data-id="${bookId}" style="padding:6px 14px;font-size:0.8rem">View Book &amp; Reviews</button>` : ''}
          </div>
        </div>
      `;
    } else if (type === 'vote_ended') {
      const cover = meta.coverUrl || p.postImg || 'img/book-placeholder.svg';
      const bookId = Number(meta.bookId || 0);
      const votes = Number(meta.voteCount || 0);
      dynamicBodyHtml = `
        <div class="auto-book-feature auto-book-feature--winner">
          <img class="auto-book-feature__cover ${bookId ? 'open-book-btn' : ''}" data-id="${bookId}" src="${esc(cover)}" alt="${esc(meta.bookTitle || 'Winner')}">
          <div class="auto-book-feature__body">
            <span class="badge badge--active" style="margin-bottom:6px">Added to Reading Queue</span>
            <h4 class="auto-book-feature__title ${bookId ? 'open-book-btn' : ''}" data-id="${bookId}">${esc(meta.bookTitle || 'Winning Book')}</h4>
            ${meta.bookAuthor ? `<div style="font-size:0.86rem;color:var(--text-muted);margin-bottom:6px">by ${esc(meta.bookAuthor)}</div>` : ''}
            <div style="font-size:0.84rem;margin-bottom:10px">Won the club vote with <strong>${votes} ${votes === 1 ? 'vote' : 'votes'}</strong>!</div>
            ${bookId ? `<button type="button" class="btn-secondary open-book-btn" data-id="${bookId}" style="padding:6px 12px;font-size:0.8rem">Book Details</button>` : ''}
          </div>
        </div>
      `;
    } else if (type === 'goal_updated') {
      const cover = meta.coverUrl || p.postImg || 'img/book-placeholder.svg';
      const bookId = Number(meta.bookId || 0);
      dynamicBodyHtml = `
        <div class="auto-book-feature">
          <img class="auto-book-feature__cover ${bookId ? 'open-book-btn' : ''}" data-id="${bookId}" src="${esc(cover)}" alt="${esc(meta.bookTitle || 'Book cover')}">
          <div class="auto-book-feature__body">
            <span class="badge badge--public" style="margin-bottom:6px">New Reading Goal</span>
            <div style="font-size:1.04rem;font-weight:800;margin-bottom:4px">${esc(meta.goalLabel || p.postText)}</div>
            <div style="font-size:0.85rem;color:var(--text-muted);margin-bottom:6px">Book: <strong>${esc(meta.bookTitle || 'Current Read')}</strong></div>
            ${meta.goalDueDate ? `<div style="font-size:0.82rem;color:var(--accent-green);font-weight:700;margin-bottom:6px"><span class="material-icons-round" style="font-size:15px;vertical-align:middle">event</span> Target Date: ${esc(meta.goalDueDate)}</div>` : ''}
            ${meta.updatedBy ? `<div style="font-size:0.78rem;color:var(--text-muted)">Updated by ${esc(meta.updatedBy)}</div>` : ''}
          </div>
        </div>
      `;
    } else if (type === 'vote_started') {
      const lp = p.livePoll;
      if (lp && lp.options && lp.options.length > 0) {
        const isOpen = lp.status === 'open' && lp.remainingSeconds > 0;
        dynamicBodyHtml = `
          <div class="auto-poll-box">
            <div class="auto-poll-box__head">
              <div>
                <div style="font-weight:800;font-size:1.02rem">${esc(lp.title)}</div>
                <div style="font-size:0.8rem;color:var(--text-muted)">
                  ${lp.totalVotes} ${lp.totalVotes === 1 ? 'vote' : 'votes'} cast${isOpen ? ' · Cast or change your vote right here!' : ' · Final results'}
                </div>
              </div>
              ${isOpen
            ? `<div class="poll-countdown"><span class="material-icons-round" style="font-size:16px">timer</span><span class="stream-poll-countdown" data-poll-id="${lp.pollId}" data-remaining="${lp.remainingSeconds}">${formatCountdown(lp.remainingSeconds)}</span></div>`
            : `<span class="badge badge--public">Voting Closed</span>`}
            </div>
            <div class="auto-poll-options">
              ${lp.options.map((o) => {
              const pct = lp.totalVotes > 0 ? Math.round((o.voteCount / lp.totalVotes) * 100) : 0;
              const isVoted = lp.myVoteBookId === o.bookId;
              const isWinner = !isOpen && lp.winnerBookId === o.bookId;
              return `
                  <div class="auto-poll-option ${isVoted ? 'voted' : ''} ${isWinner ? 'winner' : ''}">
                    <img src="${esc(o.coverArtURL || 'img/book-placeholder.svg')}" class="open-book-btn" data-id="${o.bookId}" alt="${esc(o.bookTitle)}">
                    <div class="poll-option__main">
                      <div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px;flex-wrap:wrap">
                        <div style="font-weight:700;font-size:0.92rem;cursor:pointer" class="open-book-btn" data-id="${o.bookId}">${esc(o.bookTitle)}</div>
                        <div style="font-size:0.78rem;font-weight:700;color:var(--accent-cyan)">${o.voteCount} ${o.voteCount === 1 ? 'vote' : 'votes'} (${pct}%)</div>
                      </div>
                      <div style="font-size:0.78rem;color:var(--text-muted)">by ${esc(o.bookAuthor)}</div>
                      <div class="poll-bar-track"><div class="poll-bar-fill" style="width:${pct}%"></div></div>
                    </div>
                    ${isOpen ? `
                      <button type="button" class="${isVoted ? 'btn-gradient' : 'btn-secondary'} stream-poll-vote-btn" data-poll-id="${lp.pollId}" data-book-id="${o.bookId}" style="padding:7px 13px;font-size:0.8rem;flex-shrink:0">
                        ${isVoted ? 'Voted ✓' : 'Vote'}
                      </button>
                    ` : (isWinner ? `<span class="badge badge--active" style="flex-shrink:0">Winner</span>` : '')}
                  </div>
                `;
            }).join('')}
            </div>
          </div>
        `;
      } else {
        dynamicBodyHtml = `<p class="post-card__body">${esc(p.postText)}</p>`;
      }
    } else if (type === 'event_created') {
      const ev = p.liveEvent || meta;
      const isLive = !!p.liveEvent;
      const dt = ev.startsAt ? new Date(String(ev.startsAt).replace(' ', 'T')) : null;
      const monthStr = dt && !isNaN(dt.getTime()) ? dt.toLocaleDateString(undefined, { month: 'short' }) : 'EVT';
      const dayStr = dt && !isNaN(dt.getTime()) ? dt.getDate() : '--';
      const modeInfo = MEETING_MODES[ev.meetingMode] || MEETING_MODES.none;
      const mapUrl = ev.location ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(ev.location)}` : '';
      dynamicBodyHtml = `
        <div class="auto-event-box">
          <div class="auto-event-date">
            <div class="auto-event-date__month">${esc(monthStr)}</div>
            <div class="auto-event-date__day">${esc(dayStr)}</div>
          </div>
          <div style="flex:1;min-width:0">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px">
              <div style="font-weight:800;font-size:1.02rem">${esc(ev.title || 'Club Event')}</div>
              ${ev.meetingMode && ev.meetingMode !== 'none' ? `<span class="meeting-mode-badge"><span class="material-icons-round" style="font-size:14px">${modeInfo.icon}</span>${esc(modeInfo.label)}</span>` : ''}
            </div>
            <div style="font-size:0.83rem;color:var(--text-muted);margin-bottom:6px">${formatDateTime(ev.startsAt)}</div>
            ${ev.location ? `<div style="font-size:0.83rem;margin-bottom:6px"><span class="material-icons-round" style="font-size:15px;vertical-align:middle;color:var(--accent-green)">location_on</span> ${esc(ev.location)}</div>` : ''}
            ${ev.description ? `<p style="font-size:0.86rem;color:var(--text-muted);margin:0 0 10px;white-space:pre-wrap">${esc(ev.description)}</p>` : ''}
            ${!isLive ? `<div style="font-size:0.8rem;color:var(--text-muted);font-style:italic">This event has been removed from the calendar.</div>` : `
              <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:8px">
                ${ev.eventType !== 'reading_goal' ? `
                  <button type="button" class="rsvp-btn stream-rsvp-btn ${ev.myRsvp === 'going' ? 'active-going' : ''}" data-event-id="${ev.eventId}" data-status="going">
                    <span class="material-icons-round" style="font-size:16px">check_circle</span>Going (${ev.goingCount})
                  </button>
                  <button type="button" class="rsvp-btn stream-rsvp-btn ${ev.myRsvp === 'maybe' ? 'active-maybe' : ''}" data-event-id="${ev.eventId}" data-status="maybe">
                    <span class="material-icons-round" style="font-size:16px">help</span>Maybe (${ev.maybeCount})
                  </button>
                ` : ''}
                ${ev.meetingUrl ? `<a href="${esc(ev.meetingUrl)}" target="_blank" rel="noopener" class="btn-gradient" style="padding:6px 12px;font-size:0.8rem">Join ${esc(modeInfo.label)}</a>` : ''}
                ${mapUrl ? `<a href="${esc(mapUrl)}" target="_blank" rel="noopener" class="btn-secondary" style="padding:6px 12px;font-size:0.8rem">Open Map</a>` : ''}
              </div>
            `}
          </div>
        </div>
      `;
    } else {
      dynamicBodyHtml = `<p class="post-card__body">${esc(p.postText)}</p>${p.postImg ? `<img class="post-card__img" src="${esc(p.postImg)}" alt="">` : ''}`;
    }

    return `
      <article class="card post-card auto-post-card auto-post-card--${esc(type)}" data-post-id="${p.postId}">
        ${clubBarHtml}
        <div class="auto-post-head">
          <span class="auto-post-tag ${tag.tone}">
            <span class="material-icons-round">${tag.icon}</span>
            ${esc(tag.label)}
          </span>
          ${!showClubPill ? `<span class="post-card__time">${formatDate(p.timeStamp)}</span>` : ''}
        </div>
        ${dynamicBodyHtml}
        ${actionsAndCommentsHtml}
      </article>
    `;
  }

  function bindStreamPostActions(container, reloadFn) {
    container.querySelectorAll('.like-btn').forEach((btn) => {
      btn.onclick = async () => {
        try {
          const res = await api('post_toggle_like', { method: 'POST', body: { postId: Number(btn.dataset.id) } });
          btn.classList.toggle('liked', res.liked);
          btn.querySelector('.like-count').textContent = res.likeCount;
        } catch (err) { toast(err.message, true); }
      };
    });

    container.querySelectorAll('.comment-form').forEach((form) => {
      form.onsubmit = async (e) => {
        e.preventDefault();
        const text = form.querySelector('input').value.trim();
        if (!text) return;
        try {
          await api('post_comment', { method: 'POST', body: { postId: Number(form.dataset.id), commentText: text } });
          reloadFn();
        } catch (err) { toast(err.message, true); }
      };
    });

    container.querySelectorAll('.delete-post-btn').forEach((btn) => {
      btn.onclick = async () => {
        if (!confirm('Delete this post?')) return;
        try {
          await api('post_delete', { method: 'POST', body: { postId: Number(btn.dataset.id) } });
          toast('Post deleted');
          reloadFn();
        } catch (err) { toast(err.message, true); }
      };
    });

    container.querySelectorAll('.edit-post-btn').forEach((btn) => {
      btn.onclick = () => {
        openModal('Edit Post', `
          <form id="edit-post-form" class="form-stack">
            <div class="field"><textarea name="postText" rows="4" required>${esc(btn.dataset.text)}</textarea></div>
            <button type="submit" class="btn-gradient">Save Changes</button>
          </form>
        `, (close) => {
          document.getElementById('edit-post-form').onsubmit = async (e) => {
            e.preventDefault();
            const txt = new FormData(e.target).get('postText');
            await api('post_edit', { method: 'POST', body: { postId: Number(btn.dataset.id), postText: txt } });
            close();
            toast('Post updated');
            reloadFn();
          };
        });
      };
    });

    container.querySelectorAll('.stream-poll-vote-btn').forEach((btn) => {
      btn.onclick = async () => {
        try {
          await api('book_poll_vote', {
            method: 'POST',
            body: { pollId: Number(btn.dataset.pollId), bookId: Number(btn.dataset.bookId) },
          });
          toast('Vote recorded!');
          reloadFn();
        } catch (err) { toast(err.message, true); }
      };
    });

    container.querySelectorAll('.stream-rsvp-btn').forEach((btn) => {
      btn.onclick = async () => {
        try {
          await api('event_rsvp', {
            method: 'POST',
            body: { eventId: Number(btn.dataset.eventId), status: btn.dataset.status },
          });
          toast(`RSVP updated to ${btn.dataset.status === 'going' ? 'Going' : 'Maybe'}!`);
          reloadFn();
        } catch (err) { toast(err.message, true); }
      };
    });

    container.querySelectorAll('.open-book-btn').forEach((el) => {
      const bid = Number(el.dataset.id);
      if (bid > 0) {
        el.onclick = () => openBookDetailModal(bid);
      }
    });

    container.querySelectorAll('.jump-club-btn').forEach((btn) => {
      btn.onclick = async () => {
        const cid = Number(btn.dataset.clubId);
        try {
          const data = await api('club_switch', { method: 'POST', body: { clubId: cid } });
          applyBootstrap(data);
          navigate('#/stream');
        } catch (err) { toast(err.message, true); }
      };
    });

    // Tick any active inline poll countdowns
    const countdownEls = Array.from(container.querySelectorAll('.stream-poll-countdown'));
    if (countdownEls.length > 0) {
      clearActiveTimers();
      activePollTimer = setInterval(() => {
        let shouldReload = false;
        countdownEls.forEach((el) => {
          const next = Math.max(0, Number(el.dataset.remaining || 0) - 1);
          el.dataset.remaining = String(next);
          el.textContent = formatCountdown(next);
          if (next === 0) shouldReload = true;
        });
        if (shouldReload) {
          clearActiveTimers();
          reloadFn();
        }
      }, 1000);
    }
  }

  async function renderStreamView() {
    if (!state.activeClub) return navigate('#/clubs');
    clearActiveTimers();
    $app.innerHTML = `<div class="empty-state">Loading stream...</div>`;
    const data = await api('stream_list');
    const cur = data.currentlyReading;
    const next = data.readingNext;
    const club = data.club;

    const goalText = cur
      ? (Number(cur.pageNumber) > 0 ? `Read to page ${cur.pageNumber}` : (cur.chapter ? `Read to chapter ${cur.chapter}` : cur.customGoal || 'Set Goal'))
      : '';

    $app.innerHTML = `
      <div class="page-header">
        <div>
          <h2 class="page-title">${esc(club.clubName)} Stream</h2>
          <p class="page-subtitle">Share reading updates, vote on books, RSVP to events, and catch club milestones.</p>
        </div>
        ${club.discordInviteUrl ? `<a href="${esc(club.discordInviteUrl)}" target="_blank" rel="noopener" class="btn-discord"><span class="material-icons-round">headset_mic</span>Join Club Discord</a>` : ''}
      </div>

      ${renderTimeoutBannerHtml(data.activeTimeout)}

      <div class="stream-grid">
        <div class="stream-col">
          <div class="card composer">
            <form id="post-composer-form">
              <textarea name="postText" placeholder="What are you reading right now, ${esc(state.user.displayName)}?" required></textarea>
              <div class="composer__footer" style="justify-content:flex-end">
                <button type="submit" class="btn-gradient">Post Update</button>
              </div>
            </form>
          </div>

          ${data.posts.length === 0 ? `<div class="card empty-state">No posts in this club yet. Start the conversation above!</div>` : data.posts.map((p) => renderStreamPostCard(p, { showClubPill: false })).join('')}
        </div>

        <div class="stream-col">
          <div class="card card--gradient-border">
            <span class="badge badge--active" style="margin-bottom:10px">Currently Reading</span>
            ${cur ? `
              <div style="display:flex;gap:14px;align-items:center">
                <img src="${esc(cur.coverArtURL || 'img/book-placeholder.svg')}" class="open-book-btn" data-id="${cur.bookId}" style="width:74px;height:110px;object-fit:cover;border-radius:8px;cursor:pointer" alt="">
                <div>
                  <h4 style="margin:0 0 4px;cursor:pointer" class="open-book-btn" data-id="${cur.bookId}">${esc(cur.bookTitle)}</h4>
                  <div style="font-size:0.84rem;color:var(--text-muted);margin-bottom:8px">by ${esc(cur.bookAuthor)}</div>
                  <div style="font-size:0.84rem"><strong>Goal:</strong> ${esc(goalText)}</div>
                </div>
              </div>
              <div style="margin-top:12px;display:flex;gap:8px">
                <a href="#/library" class="btn-secondary" style="font-size:0.8rem">Open Library</a>
              </div>
            ` : `<p style="color:var(--text-muted);margin:0">No book selected yet. Visit the <a href="#/library">Library</a> to add one!</p>`}
          </div>

          ${next ? `
            <div class="card">
              <span class="badge badge--public" style="margin-bottom:10px">Up Next</span>
              <div style="display:flex;gap:12px;align-items:center">
                <img src="${esc(next.coverArtURL || 'img/book-placeholder.svg')}" class="open-book-btn" data-id="${next.bookId}" style="width:56px;height:84px;object-fit:cover;border-radius:6px;cursor:pointer" alt="">
                <div>
                  <div style="font-weight:700;cursor:pointer" class="open-book-btn" data-id="${next.bookId}">${esc(next.bookTitle)}</div>
                  <div style="font-size:0.82rem;color:var(--text-muted)">by ${esc(next.bookAuthor)}</div>
                </div>
              </div>
            </div>
          ` : ''}

          ${data.nextEvent ? `
            <div class="card">
              <span class="badge badge--public" style="margin-bottom:8px">Upcoming ${data.nextEvent.eventType === 'reading_goal' ? 'Reading Goal' : (data.nextEvent.eventType === 'event' ? 'Event' : 'Meeting')}</span>
              <div style="font-weight:700;font-size:1rem;margin-bottom:4px">${esc(data.nextEvent.title)}</div>
              <div style="font-size:0.82rem;color:var(--text-muted);margin-bottom:8px">${formatDateTime(data.nextEvent.startsAt)}</div>
              ${data.nextEvent.location ? `<div style="font-size:0.82rem;margin-bottom:8px"><span class="material-icons-round" style="font-size:15px;vertical-align:middle;color:var(--accent-green)">location_on</span> ${esc(data.nextEvent.location)}</div>` : ''}
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                ${data.nextEvent.meetingUrl ? `<a href="${esc(data.nextEvent.meetingUrl)}" target="_blank" rel="noopener" class="btn-gradient" style="padding:6px 12px;font-size:0.8rem">Join ${esc(meetingModeLabel(data.nextEvent.meetingMode))}</a>` : ''}
                <a href="#/calendar" class="btn-secondary" style="padding:6px 12px;font-size:0.8rem">Open Calendar</a>
              </div>
            </div>
          ` : ''}

          ${(club.discordServerId || club.discordInviteUrl) ? `<div id="stream-discord-card" class="hidden"></div>` : ''}
        </div>
      </div>
    `;

    if (club.discordServerId || club.discordInviteUrl) {
      hydrateDiscordCard('stream-discord-card');
    }

    document.getElementById('post-composer-form').onsubmit = async (e) => {
      e.preventDefault();
      const postText = new FormData(e.target).get('postText');
      try {
        await api('post_create', { method: 'POST', body: { postText } });
        toast('Posted to club stream!');
        renderStreamView();
      } catch (err) { toast(err.message, true); }
    };

    bindStreamPostActions($app, () => renderStreamView());
  }

  async function renderAllClubsFeedView(filterClubId = 0) {
    clearActiveTimers();
    $app.innerHTML = `<div class="empty-state">Loading combined feed...</div>`;
    const data = await api('feed_all', { params: filterClubId ? { clubId: filterClubId } : null });
    const clubs = data.clubs || [];
    const activeFilter = Number(data.filterClubId || 0);

    if (clubs.length === 0) {
      $app.innerHTML = `
        <div class="page-header">
          <div>
            <h2 class="page-title">All Clubs Feed</h2>
            <p class="page-subtitle">Your combined stream across all book clubs you belong to.</p>
          </div>
        </div>
        <div class="card empty-state">
          You haven't joined any book clubs yet. <a href="#/clubs" style="font-weight:700">Discover or create a club &rarr;</a>
        </div>
      `;
      return;
    }

    $app.innerHTML = `
      <div class="page-header">
        <div>
          <h2 class="page-title">All Clubs Feed</h2>
          <p class="page-subtitle">Posts, live book votes, new reads, and events across all ${clubs.length} of your book clubs.</p>
        </div>
        <a href="#/clubs" class="btn-secondary"><span class="material-icons-round">explore</span>Manage Clubs</a>
      </div>

      ${clubs.length > 1 ? `
        <div class="feed-filter-bar">
          <button type="button" class="feed-filter-chip ${activeFilter === 0 ? 'active' : ''}" data-filter-club="0">
            <span class="material-icons-round" style="font-size:16px">auto_awesome_motion</span>
            All Clubs (${clubs.length})
          </button>
          ${clubs.map((c) => `
            <button type="button" class="feed-filter-chip ${activeFilter === Number(c.clubId) ? 'active' : ''}" data-filter-club="${c.clubId}">
              ${renderClubIcon(c, 'xs')}
              <span>${esc(c.clubName)}</span>
            </button>
          `).join('')}
        </div>
      ` : ''}

      <div class="stream-grid">
        <div class="stream-col">
          ${data.posts.length === 0
        ? `<div class="card empty-state">No activity yet across ${activeFilter ? 'this club' : 'your clubs'}. Post an update, start a vote, or schedule a meeting!</div>`
        : data.posts.map((p) => renderStreamPostCard(p, { showClubPill: true })).join('')}
        </div>

        <div class="stream-col">
          <div class="card card--gradient-border">
            <div style="font-weight:800;font-size:1rem;margin-bottom:10px;display:flex;align-items:center;gap:8px">
              <span class="material-icons-round" style="color:var(--accent-cyan)">groups</span>Your Book Clubs
            </div>
            <div style="display:flex;flex-direction:column;gap:4px">
              ${clubs.map((c) => `
                <div class="feed-club-list-item jump-club-btn" data-club-id="${c.clubId}">
                  ${renderClubIcon(c, 'sm')}
                  <div style="flex:1;min-width:0">
                    <div style="font-weight:700;font-size:0.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(c.clubName)}</div>
                    <div style="font-size:0.75rem;color:var(--text-muted)">${c.role === 'admin' ? 'Admin' : (c.role === 'moderator' ? 'Moderator' : 'Member')}</div>
                  </div>
                  <span class="material-icons-round" style="font-size:18px;color:var(--text-muted)">chevron_right</span>
                </div>
              `).join('')}
            </div>
          </div>
        </div>
      </div>
    `;

    $app.querySelectorAll('.feed-filter-chip').forEach((btn) => {
      btn.onclick = () => renderAllClubsFeedView(Number(btn.dataset.filterClub));
    });

    bindStreamPostActions($app, () => renderAllClubsFeedView(activeFilter));
  }

  let currentLibraryTab = 'queue';

  async function renderLibraryView(tabOverride = null) {
    if (!state.activeClub) return navigate('#/clubs');
    if (tabOverride && ['queue', 'voting', 'finished'].includes(tabOverride)) {
      currentLibraryTab = tabOverride;
    }
    clearActiveTimers();
    $app.innerHTML = `<div class="empty-state">Loading library...</div>`;
    const data = await api('library_list');
    const cur = data.currentlyReading;
    const activePoll = data.activePoll;
    const suggestions = data.suggestions || [];
    const pollBookIds = new Set((activePoll?.options || []).map((o) => Number(o.bookId)));

    const goalText = cur
      ? (Number(cur.pageNumber) > 0 ? `Read to page ${cur.pageNumber}` : (cur.chapter ? `Read to chapter ${cur.chapter}` : cur.customGoal || 'Set Goal'))
      : '';

    const bookCard = (b, { showStart = false, showSuggestionActions = false } = {}) => {
      const inPoll = pollBookIds.has(Number(b.bookId));
      return `
        <div class="book-tile">
          <img class="book-tile__cover open-book-btn" data-id="${b.bookId}" src="${esc(b.coverArtURL || 'img/book-placeholder.svg')}" alt="">
          <div class="book-tile__info">
            ${b.workType && b.workType !== 'book' ? `<div style="margin-bottom:4px">${workTypeBadgeHtml(b.workType)}</div>` : ''}
            <div class="book-tile__title open-book-btn" data-id="${b.bookId}">${esc(b.bookTitle)}</div>
            <div class="book-tile__author">by ${esc(b.bookAuthor)}</div>
            <div style="font-size:0.76rem;color:var(--text-muted)">Suggested by ${esc(b.suggestedByName)}</div>
            ${b.avgRating > 0 ? `<div class="stars-row" style="font-size:0.85rem">★ ${b.avgRating}</div>` : ''}
            ${showSuggestionActions && inPoll ? `<span class="badge badge--active" style="align-self:flex-start;margin-top:6px">In Active Vote</span>` : ''}
            ${showSuggestionActions && (data.isAdmin || (!inPoll && b.isSuggester)) ? `<button class="btn-danger remove-suggestion-btn" data-id="${b.bookId}" data-in-poll="${inPoll ? '1' : '0'}" style="margin-top:8px;padding:5px 10px;font-size:0.76rem;align-self:flex-start">Remove</button>` : ''}
            ${showStart && data.isAdmin ? `<button class="btn-gradient start-book-btn" data-id="${b.bookId}" style="margin-top:8px;padding:6px 12px;font-size:0.8rem">Start Reading</button>` : ''}
          </div>
        </div>
      `;
    };

    $app.innerHTML = `
      <div class="page-header">
        <div>
          <h2 class="page-title">${esc(state.activeClub.clubName)} Library</h2>
          <p class="page-subtitle">Suggest books, fan fiction, or webtoons for voting, and track your club's queue.</p>
        </div>
        <button class="btn-gradient" id="add-book-modal-btn"><span class="material-icons-round">add</span>Suggest a Book</button>
      </div>

      ${renderTimeoutBannerHtml(data.activeTimeout)}

      ${cur ? `
        <div class="card card--gradient-border currently-reading-hero">
          <img class="book-cover-lg open-book-btn" data-id="${cur.bookId}" src="${esc(cur.coverArtURL || 'img/book-placeholder.svg')}" alt="" style="cursor:pointer">
          <div style="flex:1">
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:8px">
              <span class="badge badge--active">Currently Reading</span>
              ${workTypeBadgeHtml(cur.workType)}
            </div>
            <h3 style="margin:0 0 4px;font-size:1.45rem;cursor:pointer" class="open-book-btn" data-id="${cur.bookId}">${esc(cur.bookTitle)}</h3>
            <div style="color:var(--text-muted);margin-bottom:10px">by ${esc(cur.bookAuthor)} &bull; Suggested by ${esc(cur.suggestedByName)}</div>
            <div style="margin-bottom:12px"><strong>Current Goal:</strong> ${esc(goalText)}${cur.goalDueDate ? ` <span class="badge badge--public" style="margin-left:6px">Due ${esc(formatDate(cur.goalDueDate + ' 00:00:00'))}</span>` : ''}</div>
            <div style="display:flex;flex-wrap:wrap;gap:10px">
              <button class="btn-secondary" id="update-goal-btn" data-id="${cur.bookId}">Update Reading Goal</button>
              <button class="btn-gradient open-book-btn" data-id="${cur.bookId}">Ratings &amp; Comments</button>
              ${cur.whereToBuy ? `<a href="${esc(cur.whereToBuy)}" target="_blank" rel="noopener" class="btn-secondary"><span class="material-icons-round" style="font-size:17px">open_in_new</span>${esc(readLinkLabel(cur.whereToBuy, cur.workType))}</a>` : ''}
            </div>
          </div>
        </div>
      ` : ''}

      <div class="library-tabs" role="tablist" aria-label="Library sections">
        <button type="button" role="tab" class="library-tab ${currentLibraryTab === 'queue' ? 'active' : ''}" data-lib-tab="queue" aria-selected="${currentLibraryTab === 'queue'}">
          <span class="material-icons-round" style="font-size:18px">queue_music</span>
          <span>Reading Queue</span>
          <span class="library-tab__count">${data.queue.length}</span>
        </button>
        <button type="button" role="tab" class="library-tab ${currentLibraryTab === 'voting' ? 'active' : ''}" data-lib-tab="voting" aria-selected="${currentLibraryTab === 'voting'}">
          ${activePoll ? `<span class="library-tab__live-dot" title="Vote Open"></span>` : `<span class="material-icons-round" style="font-size:18px">how_to_vote</span>`}
          <span>Voting &amp; Book Suggestions</span>
          <span class="library-tab__count">${suggestions.length}</span>
        </button>
        <button type="button" role="tab" class="library-tab ${currentLibraryTab === 'finished' ? 'active' : ''}" data-lib-tab="finished" aria-selected="${currentLibraryTab === 'finished'}">
          <span class="material-icons-round" style="font-size:18px">task_alt</span>
          <span>Finished Books</span>
          <span class="library-tab__count">${data.finished.length}</span>
        </button>
      </div>

      <!-- Reading Queue Panel -->
      <section id="lib-panel-queue" class="${currentLibraryTab === 'queue' ? '' : 'hidden'}">
        <div class="section-head-row" style="margin-top:0">
          <h3>Reading Queue (${data.queue.length})</h3>
          ${!activePoll ? (data.isAdmin ? `<button class="btn-gradient initiate-vote-btn" style="padding:7px 16px;font-size:0.85rem"><span class="material-icons-round" style="font-size:18px">how_to_vote</span>Initiate Vote for Next Book</button>` : '') : `<button type="button" class="badge badge--active switch-to-voting-btn" style="cursor:pointer;border:none">Vote Currently Open &rarr;</button>`}
        </div>
        ${data.queue.length === 0 ? `<div class="card empty-state">No books in the queue yet. Suggest books in the <strong>Voting &amp; Book Suggestions</strong> tab and ${data.isAdmin ? 'start a vote to pick your next read!' : 'a moderator or admin can start a vote!'}</div>` : `<div class="books-grid">${data.queue.map((b) => bookCard(b, { showStart: true })).join('')}</div>`}
      </section>

      <!-- Voting & Suggestions Panel -->
      <section id="lib-panel-voting" class="${currentLibraryTab === 'voting' ? '' : 'hidden'}">
        <div class="section-head-row" style="margin-top:0">
          <h3>Voting &amp; Book Suggestions (${suggestions.length})</h3>
          ${!activePoll && data.isAdmin && suggestions.length > 0 ? `<button class="btn-gradient initiate-vote-btn" style="padding:7px 14px;font-size:0.84rem"><span class="material-icons-round" style="font-size:17px">timer</span>Start Timed Vote</button>` : ''}
        </div>

        ${!activePoll && data.lastClosedPoll ? `
          <div class="poll-winner-banner">
            <span class="material-icons-round" style="color:var(--accent-green)">emoji_events</span>
            <div><strong>Last Vote Winner:</strong> ${esc(data.lastClosedPoll.bookTitle)} by ${esc(data.lastClosedPoll.bookAuthor)} — added to the Reading Queue!</div>
          </div>
        ` : ''}

        ${activePoll ? `
          <div class="card card--gradient-border poll-card">
            <div class="poll-card__top">
              <div>
                <span class="badge badge--active" style="margin-bottom:6px">Live Vote Open</span>
                <h4 style="margin:0;font-size:1.2rem">${esc(activePoll.title)}</h4>
                <div style="font-size:0.82rem;color:var(--text-muted);margin-top:2px">${activePoll.totalVotes} total ${activePoll.totalVotes === 1 ? 'vote' : 'votes'} &bull; Winner automatically joins the Reading Queue when time ends</div>
              </div>
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <div class="poll-countdown">
                  <span class="material-icons-round" style="font-size:16px">schedule</span>
                  <span id="poll-countdown-text">${formatCountdown(activePoll.remainingSeconds)}</span>
                </div>
                ${activePoll.canClose ? `<button class="btn-secondary" id="close-poll-early-btn" style="padding:6px 12px;font-size:0.8rem">End Vote Now</button>` : ''}
              </div>
            </div>

            <div class="poll-options">
              ${activePoll.options.map((o) => {
        const pct = activePoll.totalVotes > 0 ? Math.round((o.voteCount / activePoll.totalVotes) * 100) : 0;
        const isVoted = activePoll.myVoteBookId === o.bookId;
        return `
                  <div class="poll-option ${isVoted ? 'voted' : ''}">
                    <img class="open-book-btn" data-id="${o.bookId}" src="${esc(o.coverArtURL)}" alt="">
                    <div class="poll-option__main">
                      <div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px">
                        <strong class="open-book-btn" data-id="${o.bookId}" style="cursor:pointer">${esc(o.bookTitle)}</strong>
                        <span style="font-size:0.82rem;font-weight:700;color:var(--accent-green)">${o.voteCount} ${o.voteCount === 1 ? 'vote' : 'votes'} (${pct}%)</span>
                      </div>
                      <div style="font-size:0.8rem;color:var(--text-muted)">by ${esc(o.bookAuthor)} &bull; Suggested by ${esc(o.suggestedByName)}</div>
                      <div class="poll-bar-track"><div class="poll-bar-fill" style="width:${pct}%"></div></div>
                    </div>
                    <button class="${isVoted ? 'btn-secondary' : 'btn-gradient'} cast-vote-btn" data-book-id="${o.bookId}" style="padding:7px 14px;font-size:0.82rem;flex-shrink:0">
                      ${isVoted ? 'Voted ✓' : 'Vote'}
                    </button>
                  </div>
                `;
      }).join('')}
            </div>
          </div>
        ` : ''}

        ${suggestions.length === 0 ? `
          <div class="card empty-state">No suggested books waiting for a vote yet. Click <strong>Suggest a Book</strong> to nominate one!</div>
        ` : `
          <div class="books-grid">${suggestions.map((b) => bookCard(b, { showSuggestionActions: true })).join('')}</div>
        `}
      </section>

      <!-- Finished Books Panel -->
      <section id="lib-panel-finished" class="${currentLibraryTab === 'finished' ? '' : 'hidden'}">
        <div class="section-head-row" style="margin-top:0">
          <h3>Finished Books (${data.finished.length})</h3>
        </div>
        ${data.finished.length === 0 ? `<div class="card empty-state">Finished books will appear here.</div>` : `<div class="books-grid">${data.finished.map((b) => bookCard(b)).join('')}</div>`}
      </section>
    `;

    const setLibraryTab = (tabName) => {
      currentLibraryTab = tabName;
      $app.querySelectorAll('.library-tab').forEach((btn) => {
        const isActive = btn.dataset.libTab === tabName;
        btn.classList.toggle('active', isActive);
        btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
      });
      ['queue', 'voting', 'finished'].forEach((k) => {
        const panel = document.getElementById(`lib-panel-${k}`);
        if (panel) panel.classList.toggle('hidden', k !== tabName);
      });
    };

    $app.querySelectorAll('.library-tab').forEach((btn) => {
      btn.onclick = () => setLibraryTab(btn.dataset.libTab);
    });
    const jumpToVoteBtn = $app.querySelector('.switch-to-voting-btn');
    if (jumpToVoteBtn) jumpToVoteBtn.onclick = () => setLibraryTab('voting');

    // Live countdown for active poll -> auto-refresh when time ends to select winner!
    if (activePoll) {
      let remaining = Number(activePoll.remainingSeconds);
      const cdEl = document.getElementById('poll-countdown-text');
      activePollTimer = setInterval(() => {
        remaining -= 1;
        if (remaining <= 0) {
          clearActiveTimers();
          if (cdEl) cdEl.textContent = 'Finalizing...';
          toast('Vote ended! Selecting the winning book for the queue...');
          setTimeout(() => renderLibraryView(), 800);
        } else if (cdEl) {
          cdEl.textContent = formatCountdown(remaining);
        }
      }, 1000);

      $app.querySelectorAll('.cast-vote-btn').forEach((btn) => {
        btn.onclick = async () => {
          try {
            await api('book_poll_vote', {
              method: 'POST',
              body: { pollId: activePoll.pollId, bookId: Number(btn.dataset.bookId) },
            });
            toast('Vote recorded!');
            renderLibraryView();
          } catch (err) {
            toast(err.message, true);
            renderLibraryView();
          }
        };
      });

      const closeEarlyBtn = document.getElementById('close-poll-early-btn');
      if (closeEarlyBtn) {
        closeEarlyBtn.onclick = async () => {
          if (!confirm('End this vote now and move the winning book to the Reading Queue?')) return;
          try {
            const res = await api('book_poll_close', { method: 'POST', body: { pollId: activePoll.pollId } });
            toast(res.winner ? `"${res.winner.bookTitle}" won and was added to the Reading Queue!` : 'Vote closed.');
            renderLibraryView();
          } catch (err) { toast(err.message, true); }
        };
      }
    }

    // Initiate Vote Modal
    const openStartVoteModal = () => {
      if (suggestions.length === 0) {
        toast('Suggest at least one book first before starting a vote!', true);
        return;
      }
      openModal('Initiate Vote for Next Book', `
        <form id="start-vote-form" class="form-stack">
          <div class="field">
            <label>Vote Title</label>
            <input type="text" name="title" value="Vote for Next Book" required>
          </div>
          <div class="field">
            <label>How long should voting stay open?</label>
            <div class="duration-presets">
              <button type="button" class="preset-chip" data-val="1" data-unit="minutes">1 min</button>
              <button type="button" class="preset-chip" data-val="15" data-unit="minutes">15 min</button>
              <button type="button" class="preset-chip" data-val="1" data-unit="hours">1 hour</button>
              <button type="button" class="preset-chip" data-val="24" data-unit="hours">24 hours</button>
              <button type="button" class="preset-chip" data-val="3" data-unit="days">3 days</button>
              <button type="button" class="preset-chip" data-val="7" data-unit="days">7 days</button>
            </div>
            <div class="field-row">
              <input type="number" name="durationValue" id="vote-duration-val" value="24" min="1" max="720" required>
              <select name="durationUnit" id="vote-duration-unit">
                <option value="minutes">Minutes</option>
                <option value="hours" selected>Hours</option>
                <option value="days">Days</option>
              </select>
            </div>
          </div>
          <div class="field">
            <label>Select Suggested Books to Include</label>
            <div class="poll-pick-list">
              ${suggestions.map((b) => `
                <label class="poll-pick-item">
                  <input type="checkbox" name="bookIds" value="${b.bookId}" checked>
                  <img src="${esc(b.coverArtURL || 'img/book-placeholder.svg')}" alt="">
                  <div style="min-width:0">
                    <div style="font-weight:700;font-size:0.88rem">${esc(b.bookTitle)}</div>
                    <div style="font-size:0.78rem;color:var(--text-muted)">by ${esc(b.bookAuthor)}</div>
                  </div>
                </label>
              `).join('')}
            </div>
          </div>
          <button type="submit" class="btn-gradient">Start Vote</button>
        </form>
      `, (close) => {
        document.querySelectorAll('.preset-chip').forEach((chip) => {
          chip.onclick = () => {
            document.getElementById('vote-duration-val').value = chip.dataset.val;
            document.getElementById('vote-duration-unit').value = chip.dataset.unit;
          };
        });
        document.getElementById('start-vote-form').onsubmit = async (e) => {
          e.preventDefault();
          const form = e.target;
          const checkedIds = Array.from(form.querySelectorAll('input[name="bookIds"]:checked')).map((el) => Number(el.value));
          if (checkedIds.length === 0) {
            toast('Select at least one book to include in the vote.', true);
            return;
          }
          try {
            await api('book_poll_start', {
              method: 'POST',
              body: {
                title: form.querySelector('input[name="title"]').value.trim(),
                durationValue: Number(document.getElementById('vote-duration-val').value),
                durationUnit: document.getElementById('vote-duration-unit').value,
                bookIds: checkedIds,
              },
            });
            close();
            toast('Book vote is now open!');
            renderLibraryView('voting');
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    $app.querySelectorAll('.initiate-vote-btn').forEach((btn) => {
      btn.onclick = openStartVoteModal;
    });

    $app.querySelectorAll('.remove-suggestion-btn').forEach((btn) => {
      btn.onclick = async () => {
        const msg = btn.dataset.inPoll === '1'
          ? 'Remove this book from the active vote and voting queue?'
          : 'Remove this book from the voting queue?';
        if (!confirm(msg)) return;
        try {
          await api('book_remove_suggestion', { method: 'POST', body: { bookId: Number(btn.dataset.id) } });
          toast('Removed from voting queue');
          renderLibraryView();
        } catch (err) { toast(err.message, true); }
      };
    });

    document.getElementById('add-book-modal-btn').onclick = () => {
      openModal('Suggest a Read for Voting', `
        <div class="auth-tabs" style="margin-bottom:16px">
          <button type="button" class="auth-tab active" id="suggest-tab-book">Published Book</button>
          <button type="button" class="auth-tab" id="suggest-tab-online">Fanfic / Online Work</button>
        </div>

        <div id="suggest-book-search-panel" class="book-search-box" style="margin-bottom:16px">
          <label style="font-size:0.83rem;font-weight:600;color:var(--text-muted)">Search by Title, Author, or ISBN (auto-fills cover &amp; details)</label>
          <div class="book-search-row">
            <input type="text" id="book-search-input" placeholder="e.g. Dune, Project Hail Mary, The Hobbit...">
            <button type="button" class="btn-gradient" id="book-search-btn" style="padding:8px 16px;font-size:0.86rem">Search</button>
          </div>
          <div id="book-search-status" style="font-size:0.8rem;color:var(--text-muted)"></div>
          <div id="book-search-results" class="book-search-results hidden"></div>
        </div>

        <div id="suggest-online-link-panel" class="book-search-box hidden" style="margin-bottom:16px">
          <label style="font-size:0.83rem;font-weight:600;color:var(--text-muted)">Paste a link to pull title, author, cover &amp; summary (or enter details manually below)</label>
          <div class="platform-chips">
            <span class="platform-chip">AO3</span>
            <span class="platform-chip">Webtoon</span>
            <span class="platform-chip">Wattpad</span>
            <span class="platform-chip">Royal Road</span>
            <span class="platform-chip">Tapas</span>
            <span class="platform-chip">Any Reading Link</span>
          </div>
          <div class="book-search-row">
            <input type="url" id="work-link-input" placeholder="https://archiveofourown.org/works/... or webtoons.com/...">
            <button type="button" class="btn-gradient" id="work-fetch-btn" style="padding:8px 16px;font-size:0.86rem;white-space:nowrap">Pull Details</button>
          </div>
          <div id="work-fetch-status" style="font-size:0.8rem;color:var(--text-muted)"></div>
        </div>

        <form id="add-book-form" class="form-stack">
          <input type="hidden" name="coverArtUrl" id="book-cover-url-input" value="">
          <input type="hidden" name="workType" id="book-worktype-hidden" value="book">

          <div class="field hidden" id="work-type-field">
            <label>Work Category</label>
            <select id="work-type-select">
              <option value="fanfic">Fan Fiction (AO3, FFN, etc.)</option>
              <option value="webtoon">Webtoon / Webcomic</option>
              <option value="webnovel">Web Novel / Serial (Wattpad, Royal Road, etc.)</option>
              <option value="online">Other Online Work</option>
            </select>
          </div>

          <div class="field"><label id="book-title-label">Book Title</label><input type="text" name="bookTitle" id="book-title-input" required></div>
          <div class="field"><label id="book-author-label">Author</label><input type="text" name="bookAuthor" id="book-author-input" required></div>
          <div class="field">
            <label>Cover Art</label>
            <div class="book-cover-preview-row">
              <img id="book-cover-preview" src="img/book-placeholder.svg" alt="Cover preview">
              <div style="flex:1;display:flex;flex-direction:column;gap:6px">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                  <label class="btn-secondary" style="cursor:pointer;padding:6px 12px;font-size:0.82rem">
                    <span class="material-icons-round" style="font-size:16px">upload</span>Upload Custom Cover
                    <input type="file" name="coverArt" id="book-cover-file" accept="image/*" class="hidden">
                  </label>
                  <button type="button" class="btn-secondary" id="book-cover-clear" style="padding:6px 12px;font-size:0.82rem">Reset</button>
                </div>
                <div id="book-cover-hint" style="font-size:0.78rem;color:var(--text-muted)">Search or pull a link above to fetch cover art automatically, or upload your own.</div>
              </div>
            </div>
          </div>
          <div class="field">
            <label id="book-link-label">Where to Buy / Info URL (optional)</label>
            <input type="url" name="whereToBuy" id="book-buy-input" placeholder="https://...">
          </div>
          <div class="field"><label>Short Summary (optional)</label><textarea name="bookDescription" id="book-desc-input" rows="3"></textarea></div>
          <button type="submit" class="btn-gradient" id="book-submit-btn">Submit Book to Voting Section</button>
        </form>
      `, (close) => {
        const tabBook = document.getElementById('suggest-tab-book');
        const tabOnline = document.getElementById('suggest-tab-online');
        const bookSearchPanel = document.getElementById('suggest-book-search-panel');
        const onlineLinkPanel = document.getElementById('suggest-online-link-panel');
        const workTypeField = document.getElementById('work-type-field');
        const workTypeSelect = document.getElementById('work-type-select');
        const workTypeHidden = document.getElementById('book-worktype-hidden');
        const workLinkInput = document.getElementById('work-link-input');
        const workFetchBtn = document.getElementById('work-fetch-btn');
        const workFetchStatus = document.getElementById('work-fetch-status');

        const titleLabel = document.getElementById('book-title-label');
        const authorLabel = document.getElementById('book-author-label');
        const linkLabel = document.getElementById('book-link-label');
        const submitBtn = document.getElementById('book-submit-btn');

        const searchInput = document.getElementById('book-search-input');
        const searchBtn = document.getElementById('book-search-btn');
        const statusEl = document.getElementById('book-search-status');
        const resultsEl = document.getElementById('book-search-results');
        const coverUrlInput = document.getElementById('book-cover-url-input');
        const coverPreview = document.getElementById('book-cover-preview');
        const coverFile = document.getElementById('book-cover-file');
        const coverHint = document.getElementById('book-cover-hint');
        const titleInput = document.getElementById('book-title-input');
        const authorInput = document.getElementById('book-author-input');
        const buyInput = document.getElementById('book-buy-input');
        const descInput = document.getElementById('book-desc-input');

        const setMode = (mode) => {
          const isOnline = mode === 'online';
          tabBook.classList.toggle('active', !isOnline);
          tabOnline.classList.toggle('active', isOnline);
          bookSearchPanel.classList.toggle('hidden', isOnline);
          onlineLinkPanel.classList.toggle('hidden', !isOnline);
          workTypeField.classList.toggle('hidden', !isOnline);
          workTypeHidden.value = isOnline ? workTypeSelect.value : 'book';
          titleLabel.textContent = isOnline ? 'Work Title' : 'Book Title';
          authorLabel.textContent = isOnline ? 'Author / Creator' : 'Author';
          linkLabel.textContent = isOnline ? 'Link to Read Online (AO3, Webtoon, Wattpad, etc.)' : 'Where to Buy / Info URL (optional)';
          buyInput.placeholder = isOnline ? 'https://archiveofourown.org/works/...' : 'https://...';
          submitBtn.textContent = isOnline ? 'Submit Online Work to Voting Section' : 'Submit Book to Voting Section';
        };

        tabBook.onclick = () => setMode('book');
        tabOnline.onclick = () => setMode('online');
        workTypeSelect.onchange = () => {
          if (tabOnline.classList.contains('active')) {
            workTypeHidden.value = workTypeSelect.value;
          }
        };

        workLinkInput.addEventListener('input', () => {
          const v = workLinkInput.value.trim();
          if (v) buyInput.value = v;
        });

        const runPullLinkDetails = async () => {
          const rawUrl = workLinkInput.value.trim() || buyInput.value.trim();
          if (!rawUrl) {
            workFetchStatus.textContent = 'Paste a link above first.';
            return;
          }
          workFetchBtn.disabled = true;
          workFetchBtn.textContent = 'Pulling...';
          workFetchStatus.textContent = 'Fetching details from link...';
          try {
            const res = await api('book_fetch_link', { method: 'POST', body: { url: rawUrl } });
            buyInput.value = res.readUrl || rawUrl;
            workLinkInput.value = res.readUrl || rawUrl;
            if (res.workType && res.workType !== 'book') {
              workTypeSelect.value = res.workType;
              workTypeHidden.value = res.workType;
            }
            if (res.title) titleInput.value = res.title;
            if (res.author) authorInput.value = res.author;
            if (res.description) descInput.value = res.description;
            if (res.coverUrl) {
              coverFile.value = '';
              coverUrlInput.value = res.coverUrl;
              coverPreview.src = res.coverUrl;
              coverHint.textContent = `Cover image pulled from ${res.platformLabel || 'link'}.`;
            }

            if (res.fetched) {
              workFetchStatus.textContent = `Pulled details from ${res.platformLabel}! Review or edit any fields below.`;
            } else {
              workFetchStatus.textContent = res.warning || 'Link saved! Please fill in the title and author below.';
            }
          } catch (err) {
            workFetchStatus.textContent = err.message || 'Could not fetch link — you can enter the details manually below.';
          } finally {
            workFetchBtn.disabled = false;
            workFetchBtn.textContent = 'Pull Details';
          }
        };

        workFetchBtn.onclick = runPullLinkDetails;
        workLinkInput.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') {
            e.preventDefault();
            runPullLinkDetails();
          }
        });

        let searchResultsCache = [];
        let debounceTimer = null;

        const runBookSearch = async () => {
          const q = searchInput.value.trim();
          if (q.length < 2) {
            statusEl.textContent = 'Enter at least 2 characters to search.';
            resultsEl.classList.add('hidden');
            return;
          }
          statusEl.textContent = 'Searching books...';
          resultsEl.classList.add('hidden');
          try {
            const res = await api(`book_search&q=${encodeURIComponent(q)}`);
            searchResultsCache = res.results || [];
            if (searchResultsCache.length === 0) {
              statusEl.textContent = 'No matching books found. You can still enter the details manually below.';
              return;
            }
            statusEl.textContent = `Found ${searchResultsCache.length} results — click one to fill details:`;
            resultsEl.innerHTML = searchResultsCache.map((item, idx) => `
              <button type="button" class="book-search-item" data-idx="${idx}">
                <img src="${esc(item.coverUrl || 'img/book-placeholder.svg')}" alt="">
                <div style="min-width:0;flex:1">
                  <div style="font-weight:700;font-size:0.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(item.title)}</div>
                  <div style="font-size:0.8rem;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(item.author)}${item.year ? ` (${esc(item.year)})` : ''}</div>
                </div>
              </button>
            `).join('');
            resultsEl.classList.remove('hidden');

            resultsEl.querySelectorAll('.book-search-item').forEach((btn) => {
              btn.onclick = async () => {
                const picked = searchResultsCache[Number(btn.dataset.idx)];
                if (!picked) return;
                titleInput.value = picked.title;
                authorInput.value = picked.author;
                if (picked.infoLink) buyInput.value = picked.infoLink;
                descInput.value = picked.description || '';
                coverFile.value = '';
                if (picked.coverUrl) {
                  coverUrlInput.value = picked.coverUrl;
                  coverPreview.src = picked.coverUrl;
                  coverHint.textContent = 'Cover art loaded from book search.';
                } else {
                  coverUrlInput.value = '';
                  coverPreview.src = 'img/book-placeholder.svg';
                  coverHint.textContent = 'No cover art found for this edition — you can upload one manually.';
                }
                resultsEl.classList.add('hidden');
                statusEl.textContent = `Selected "${picked.title}"`;

                if (picked.workKey) {
                  try {
                    const summaryRes = await api(`book_work_summary&key=${encodeURIComponent(picked.workKey)}`);
                    if (summaryRes.description) {
                      descInput.value = summaryRes.description;
                    }
                  } catch (_) { /* optional summary */ }
                }
              };
            });
          } catch (err) {
            statusEl.textContent = 'Search failed. You can enter book details manually below.';
          }
        };

        searchBtn.onclick = runBookSearch;
        searchInput.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(debounceTimer);
            runBookSearch();
          }
        });
        searchInput.addEventListener('input', () => {
          clearTimeout(debounceTimer);
          if (searchInput.value.trim().length >= 3) {
            debounceTimer = setTimeout(runBookSearch, 450);
          }
        });

        coverFile.onchange = (e) => {
          const f = e.target.files[0];
          if (!f) return;
          coverUrlInput.value = '';
          coverPreview.src = URL.createObjectURL(f);
          coverHint.textContent = `Using uploaded file: ${f.name}`;
        };

        document.getElementById('book-cover-clear').onclick = () => {
          coverFile.value = '';
          coverUrlInput.value = '';
          coverPreview.src = 'img/book-placeholder.svg';
          coverHint.textContent = 'Reset to default cover.';
        };

        document.getElementById('add-book-form').onsubmit = async (e) => {
          e.preventDefault();
          try {
            await api('book_add', { method: 'POST', body: new FormData(e.target), isFormData: true });
            close();
            toast('Submitted to the Voting section!');
            renderLibraryView('voting');
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    const goalBtn = document.getElementById('update-goal-btn');
    if (goalBtn) {
      goalBtn.onclick = () => {
        openModal('Update Reading Goal', `
          <form id="goal-form" class="form-stack">
            <div class="field">
              <label>Goal Type</label>
              <select name="goalType">
                <option value="page">Page Number</option>
                <option value="chapter">Chapter</option>
                <option value="custom">Custom Goal</option>
              </select>
            </div>
            <div class="field"><label>Goal Value</label><input type="text" name="goalValue" placeholder="e.g. 120 or Chapter 5" required></div>
            <div class="field"><label>Target Date (optional — adds to Club Calendar)</label><input type="date" name="goalDueDate" value="${esc(cur?.goalDueDate || '')}"></div>
            <button type="submit" class="btn-gradient">Save Goal</button>
          </form>
        `, (close) => {
          document.getElementById('goal-form').onsubmit = async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            await api('book_update_goal', {
              method: 'POST',
              body: {
                bookId: Number(goalBtn.dataset.id),
                goalType: fd.get('goalType'),
                goalValue: fd.get('goalValue'),
                goalDueDate: fd.get('goalDueDate'),
              },
            });
            close();
            toast('Reading goal updated!');
            renderLibraryView();
          };
        });
      };
    }

    $app.querySelectorAll('.start-book-btn').forEach((btn) => {
      btn.onclick = async () => {
        try {
          await api('book_start_reading', { method: 'POST', body: { bookId: Number(btn.dataset.id) } });
          toast('Now reading this book!');
          renderLibraryView();
        } catch (err) { toast(err.message, true); }
      };
    });

    $app.querySelectorAll('.open-book-btn').forEach((el) => {
      el.onclick = () => openBookDetailModal(Number(el.dataset.id));
    });
  }

  async function openBookDetailModal(bookId) {
    try {
      const data = await api(`book_detail&bookId=${bookId}`);
      const b = data.book;
      const starsHtml = [1, 2, 3, 4, 5].map((n) => `<button type="button" class="star-btn ${n <= b.myRating ? 'filled' : ''}" data-rating="${n}">★</button>`).join('');

      openModal(b.bookTitle, `
        <div style="display:flex;gap:16px;margin-bottom:16px">
          <img src="${esc(b.coverArtURL || 'img/book-placeholder.svg')}" style="width:96px;height:142px;object-fit:cover;border-radius:8px;flex-shrink:0" alt="">
          <div>
            ${b.workType && b.workType !== 'book' ? `<div style="margin-bottom:6px">${workTypeBadgeHtml(b.workType)}</div>` : ''}
            <div style="color:var(--text-muted);margin-bottom:6px">by ${esc(b.bookAuthor)}</div>
            <div style="margin-bottom:8px">Average Rating: <strong>★ ${b.avgRating || 'No ratings yet'}</strong></div>
            <div>Your Rating: <span id="book-star-picker">${starsHtml}</span></div>
            ${b.whereToBuy ? `<a href="${esc(b.whereToBuy)}" target="_blank" rel="noopener" class="btn-gradient" style="margin-top:10px;padding:6px 14px;font-size:0.8rem"><span class="material-icons-round" style="font-size:16px">open_in_new</span>${esc(readLinkLabel(b.whereToBuy, b.workType))}</a>` : ''}
          </div>
        </div>
        ${b.bookDescription ? `<p style="color:var(--text-muted);font-size:0.92rem">${esc(b.bookDescription)}</p>` : ''}
        <hr style="border:none;border-top:1px solid var(--border);margin:14px 0">
        <form id="book-cmt-form" class="form-stack" style="margin-bottom:14px">
          <div class="field"><textarea name="commentText" rows="2" placeholder="Share your thoughts on this book..." required></textarea></div>
          <div style="display:flex;justify-content:space-between;align-items:center">
            <label style="font-size:0.85rem;color:var(--text-muted)"><input type="checkbox" name="spoiler" value="1"> Mark as spoiler</label>
            <button type="submit" class="btn-gradient" style="padding:7px 16px;font-size:0.85rem">Post Comment</button>
          </div>
        </form>
        <div class="form-stack">
          ${data.comments.length === 0 ? `<div style="color:var(--text-muted);font-size:0.88rem">No comments yet.</div>` : data.comments.map((c) => `
            <div class="comment-item">
              <img class="avatar avatar--sm" src="${esc(c.authorAvatar)}" alt="">
              <div>
                <strong style="font-size:0.84rem">${esc(c.authorName)}</strong> ${c.spoiler ? '<span class="badge badge--private">Spoiler (click to reveal)</span>' : ''}
                <div class="${c.spoiler ? 'spoiler-blur' : ''}" onclick="this.classList.toggle('revealed')" style="font-size:0.9rem;margin-top:2px">${esc(c.commentText)}</div>
              </div>
            </div>
          `).join('')}
        </div>
      `, () => {
        document.querySelectorAll('#book-star-picker .star-btn').forEach((btn) => {
          btn.onclick = async () => {
            await api('book_rate', { method: 'POST', body: { bookId, rating: Number(btn.dataset.rating) } });
            toast('Rating saved!');
            openBookDetailModal(bookId);
          };
        });
        document.getElementById('book-cmt-form').onsubmit = async (e) => {
          e.preventDefault();
          const fd = new FormData(e.target);
          await api('book_comment', {
            method: 'POST',
            body: { bookId, commentText: fd.get('commentText'), spoiler: fd.get('spoiler') ? 1 : 0 },
          });
          toast('Comment added!');
          openBookDetailModal(bookId);
        };
      });
    } catch (err) { toast(err.message, true); }
  }

  async function renderDiscussionsView(threadId = null, sortMode = 'hot') {
    if (!state.activeClub) return navigate('#/clubs');
    if (threadId) {
      return renderDiscussionDetail(Number(threadId));
    }

    $app.innerHTML = `<div class="empty-state">Loading discussion board...</div>`;
    const data = await api(`discussions_list&sort=${encodeURIComponent(sortMode)}`);

    const FLAIR_OPTIONS = ['', 'Book Talk', 'Spoiler Warning', 'Theory', 'Question', 'Recommendation', 'Off-Topic'];

    $app.innerHTML = `
      <div class="page-header">
        <div>
          <h2 class="page-title">${esc(state.activeClub.clubName)} Discussion Board</h2>
          <p class="page-subtitle">Upvote topics, spark chapter debates, and dive into threaded conversations.</p>
        </div>
        <button class="btn-gradient" id="new-thread-btn"><span class="material-icons-round">add_comment</span>New Post</button>
      </div>

      ${renderTimeoutBannerHtml(data.activeTimeout)}

      <div class="cal-filter-bar" style="margin-bottom:16px">
        ${[
        ['hot', 'Hot'],
        ['new', 'New'],
        ['top', 'Top'],
      ].map(([k, lbl]) => `<button class="cal-filter-chip disc-sort-chip ${sortMode === k ? 'active' : ''}" data-sort="${k}">${lbl}</button>`).join('')}
      </div>

      ${data.threads.length === 0 ? `
        <div class="card empty-state">No discussion posts yet. Start the first thread for your club!</div>
      ` : `
        <div class="thread-list">
          ${data.threads.map((t) => `
            <div class="reddit-card">
              <div class="vote-col">
                <button type="button" class="vote-btn disc-vote-btn ${t.myVote === 1 ? 'upvoted' : ''}" data-type="thread" data-id="${t.threadId}" data-vote="1" title="Upvote">
                  <span class="material-icons-round">arrow_upward</span>
                </button>
                <span class="vote-score ${t.myVote === 1 ? 'upvoted' : (t.myVote === -1 ? 'downvoted' : '')}" id="thread-score-${t.threadId}">${t.score}</span>
                <button type="button" class="vote-btn disc-vote-btn ${t.myVote === -1 ? 'downvoted' : ''}" data-type="thread" data-id="${t.threadId}" data-vote="-1" title="Downvote">
                  <span class="material-icons-round">arrow_downward</span>
                </button>
              </div>
              <div class="reddit-card__body open-thread-btn" data-id="${t.threadId}">
                <div class="reddit-card__meta">
                  ${t.isPinned ? `<span class="badge badge--active"><span class="material-icons-round" style="font-size:12px">push_pin</span>Pinned</span>` : ''}
                  ${t.flair ? `<span class="flair-pill">${esc(t.flair)}</span>` : ''}
                  <img class="avatar avatar--sm" style="width:20px;height:20px" src="${esc(t.authorAvatar)}" alt="">
                  <span>Posted by <strong>${esc(t.authorName)}</strong> &bull; ${formatDate(t.createdAt)}</span>
                </div>
                <h3 class="reddit-card__title">${esc(t.title)}</h3>
                ${t.bodyPreview ? `<p class="reddit-card__preview">${esc(t.bodyPreview)}</p>` : ''}
                <div class="reddit-card__footer">
                  <span style="display:inline-flex;align-items:center;gap:5px"><span class="material-icons-round" style="font-size:16px">chat_bubble_outline</span>${t.replyCount} ${t.replyCount === 1 ? 'Comment' : 'Comments'}</span>
                </div>
              </div>
            </div>
          `).join('')}
        </div>
      `}
    `;

    $app.querySelectorAll('.disc-sort-chip').forEach((chip) => {
      chip.onclick = () => renderDiscussionsView(null, chip.dataset.sort);
    });

    $app.querySelectorAll('.disc-vote-btn').forEach((btn) => {
      btn.onclick = async (e) => {
        e.stopPropagation();
        const tid = Number(btn.dataset.id);
        const vote = Number(btn.dataset.vote);
        try {
          const res = await api('discussion_vote', {
            method: 'POST',
            body: { targetType: 'thread', targetId: tid, vote },
          });
          const col = btn.closest('.vote-col');
          const scoreEl = col.querySelector('.vote-score');
          scoreEl.textContent = res.score;
          scoreEl.classList.toggle('upvoted', res.myVote === 1);
          scoreEl.classList.toggle('downvoted', res.myVote === -1);
          col.querySelectorAll('.disc-vote-btn').forEach((b) => {
            const v = Number(b.dataset.vote);
            b.classList.toggle('upvoted', v === 1 && res.myVote === 1);
            b.classList.toggle('downvoted', v === -1 && res.myVote === -1);
          });
        } catch (err) { toast(err.message, true); }
      };
    });

    document.getElementById('new-thread-btn').onclick = () => {
      openModal('Create a Discussion Post', `
        <form id="new-thread-form" class="form-stack">
          <div class="field"><label>Title</label><input type="text" name="title" placeholder="e.g. Chapter 4-6 Theories &amp; Thoughts" required></div>
          <div class="field">
            <label>Flair (optional)</label>
            <select name="flair">
              ${FLAIR_OPTIONS.map((f) => `<option value="${esc(f)}">${f || 'None'}</option>`).join('')}
            </select>
          </div>
          <div class="field"><label>Body</label><textarea name="body" rows="5" placeholder="Kick off the conversation..." required></textarea></div>
          <button type="submit" class="btn-gradient">Publish Post</button>
        </form>
      `, (close) => {
        document.getElementById('new-thread-form').onsubmit = async (e) => {
          e.preventDefault();
          const fd = new FormData(e.target);
          try {
            const res = await api('discussion_create', {
              method: 'POST',
              body: { title: fd.get('title'), flair: fd.get('flair'), body: fd.get('body') },
            });
            close();
            toast('Discussion post published!');
            navigate(`#/discussions/${res.threadId}`);
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    $app.querySelectorAll('.open-thread-btn').forEach((row) => {
      row.onclick = () => navigate(`#/discussions/${row.dataset.id}`);
    });
  }

  async function renderDiscussionDetail(threadId, commentSort = 'best') {
    $app.innerHTML = `<div class="empty-state">Loading discussion...</div>`;
    const data = await api(`discussion_detail&threadId=${threadId}`);
    const t = data.thread;
    const allReplies = data.replies || [];

    // Build nested comment tree from flat replies list
    const byId = new Map();
    const roots = [];
    for (const r of allReplies) {
      byId.set(r.replyId, { ...r, children: [] });
    }
    for (const node of byId.values()) {
      if (node.parentReplyId && byId.has(node.parentReplyId)) {
        byId.get(node.parentReplyId).children.push(node);
      } else {
        roots.push(node);
      }
    }

    const sortNodes = (nodes) => {
      nodes.sort((a, b) => {
        if (commentSort === 'new') return b.replyId - a.replyId;
        if (commentSort === 'old') return a.replyId - b.replyId;
        // 'best': highest score first, then oldest
        if (b.score !== a.score) return b.score - a.score;
        return a.replyId - b.replyId;
      });
      for (const n of nodes) {
        if (n.children.length > 0) sortNodes(n.children);
      }
    };
    sortNodes(roots);

    const countDescendants = (node) => node.children.reduce((sum, ch) => sum + 1 + countDescendants(ch), 0);
    const collapsedIds = new Set();

    const renderCommentNode = (node) => {
      const descCount = countDescendants(node);
      const isCollapsed = collapsedIds.has(node.replyId);

      if (isCollapsed) {
        return `
          <div class="comment-node" data-reply-id="${node.replyId}">
            <div class="comment-collapsed-bar toggle-collapse-btn" data-id="${node.replyId}">
              <span class="material-icons-round" style="font-size:16px">add_box</span>
              <strong>${esc(node.authorName)}</strong>
              <span>&bull; ${formatDate(node.createdAt)} &bull; (+${descCount + 1} ${descCount === 0 ? 'comment' : 'comments'})</span>
            </div>
          </div>
        `;
      }

      return `
        <div class="comment-node" data-reply-id="${node.replyId}">
          <div class="comment-node__row">
            <div class="comment-gutter">
              <img class="avatar avatar--sm" style="width:28px;height:28px;cursor:pointer" src="${esc(node.authorAvatar)}" alt="" ${!node.isDeleted ? `onclick="window.location.hash='#/profile/${esc(node.uidUsers)}'"` : ''}>
              <div class="comment-thread-line toggle-collapse-btn" data-id="${node.replyId}" title="Collapse thread"></div>
            </div>
            <div class="comment-node__content">
              <div class="comment-node__header">
                <strong style="${!node.isDeleted ? 'cursor:pointer' : 'color:var(--text-muted)'}" ${!node.isDeleted ? `onclick="window.location.hash='#/profile/${esc(node.uidUsers)}'"` : ''}>${esc(node.authorName)}</strong>
                ${node.uidUsers === t.uidUsers && !node.isDeleted ? `<span class="badge badge--public" style="padding:1px 6px;font-size:0.65rem">OP</span>` : ''}
                <span style="color:var(--text-muted)">&bull; ${formatDate(node.createdAt)}</span>
                <button type="button" class="comment-action-btn toggle-collapse-btn" data-id="${node.replyId}" style="padding:1px 5px;font-size:0.72rem">[–]</button>
              </div>
              <p class="comment-node__text ${node.isDeleted ? 'comment-node__text--deleted' : ''}">${esc(node.body)}</p>
              <div class="comment-node__actions">
                ${!node.isDeleted ? `
                  <div class="inline-vote">
                    <button type="button" class="vote-btn reply-vote-btn ${node.myVote === 1 ? 'upvoted' : ''}" data-id="${node.replyId}" data-vote="1" title="Upvote">
                      <span class="material-icons-round" style="font-size:16px">arrow_upward</span>
                    </button>
                    <span class="vote-score ${node.myVote === 1 ? 'upvoted' : (node.myVote === -1 ? 'downvoted' : '')}">${node.score}</span>
                    <button type="button" class="vote-btn reply-vote-btn ${node.myVote === -1 ? 'downvoted' : ''}" data-id="${node.replyId}" data-vote="-1" title="Downvote">
                      <span class="material-icons-round" style="font-size:16px">arrow_downward</span>
                    </button>
                  </div>
                  <button type="button" class="comment-action-btn open-inline-reply-btn" data-id="${node.replyId}">
                    <span class="material-icons-round" style="font-size:15px">reply</span>Reply
                  </button>
                ` : ''}
                ${node.canDelete ? `
                  <button type="button" class="comment-action-btn delete-reply-btn" data-id="${node.replyId}" style="color:#ff7a86">
                    <span class="material-icons-round" style="font-size:15px">delete</span>Delete
                  </button>
                ` : ''}
              </div>
              <div class="inline-reply-slot" id="reply-slot-${node.replyId}"></div>
              ${node.children.length > 0 ? `
                <div class="comment-children">
                  ${node.children.map(renderCommentNode).join('')}
                </div>
              ` : ''}
            </div>
          </div>
        </div>
      `;
    };

    const renderPage = () => {
      $app.innerHTML = `
        <div style="margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
          <a href="#/discussions" class="btn-secondary"><span class="material-icons-round" style="font-size:18px">arrow_back</span>Back to Board</a>
          <div style="display:flex;gap:8px">
            ${t.canPin ? `<button class="btn-secondary" id="pin-thread-btn"><span class="material-icons-round" style="font-size:17px">push_pin</span>${t.isPinned ? 'Unpin' : 'Pin Post'}</button>` : ''}
            ${t.canDelete ? `<button class="btn-danger" id="delete-thread-btn">Delete Post</button>` : ''}
          </div>
        </div>

        <div class="reddit-card card--gradient-border" style="margin-bottom:20px">
          <div class="vote-col">
            <button type="button" class="vote-btn detail-thread-vote-btn ${t.myVote === 1 ? 'upvoted' : ''}" data-vote="1" title="Upvote">
              <span class="material-icons-round">arrow_upward</span>
            </button>
            <span class="vote-score ${t.myVote === 1 ? 'upvoted' : (t.myVote === -1 ? 'downvoted' : '')}" id="detail-thread-score">${t.score}</span>
            <button type="button" class="vote-btn detail-thread-vote-btn ${t.myVote === -1 ? 'downvoted' : ''}" data-vote="-1" title="Downvote">
              <span class="material-icons-round">arrow_downward</span>
            </button>
          </div>
          <div class="reddit-card__body" style="cursor:default">
            <div class="reddit-card__meta">
              ${t.isPinned ? `<span class="badge badge--active"><span class="material-icons-round" style="font-size:12px">push_pin</span>Pinned</span>` : ''}
              ${t.flair ? `<span class="flair-pill">${esc(t.flair)}</span>` : ''}
              <img class="avatar avatar--sm" style="width:22px;height:22px;cursor:pointer" src="${esc(t.authorAvatar)}" alt="" onclick="window.location.hash='#/profile/${esc(t.uidUsers)}'">
              <span>Posted by <strong style="cursor:pointer" onclick="window.location.hash='#/profile/${esc(t.uidUsers)}'">${esc(t.authorName)}</strong> &bull; ${formatDate(t.createdAt)}</span>
            </div>
            <h2 style="margin:0 0 10px;font-size:1.4rem">${esc(t.title)}</h2>
            <p class="post-card__body" style="margin-bottom:0">${esc(t.body)}</p>
          </div>
        </div>

        <div class="card" style="margin-bottom:20px">
          <form id="reply-form" class="form-stack">
            <div class="field">
              <label>Comment as ${esc(state.user.displayName)}</label>
              <textarea name="body" rows="3" placeholder="What are your thoughts?" required></textarea>
            </div>
            <button type="submit" class="btn-gradient" style="align-self:flex-start">Comment</button>
          </form>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">
          <h3 style="margin:0">${allReplies.length} ${allReplies.length === 1 ? 'Comment' : 'Comments'}</h3>
          <div class="cal-filter-bar" style="margin:0">
            ${[
          ['best', 'Best'],
          ['new', 'New'],
          ['old', 'Old'],
        ].map(([k, lbl]) => `<button class="cal-filter-chip cmt-sort-chip ${commentSort === k ? 'active' : ''}" data-sort="${k}">${lbl}</button>`).join('')}
          </div>
        </div>

        <div class="card">
          ${roots.length === 0 ? `<div class="empty-state" style="padding:24px">No comments yet. Start the discussion above!</div>` : `
            <div class="comment-tree">
              ${roots.map(renderCommentNode).join('')}
            </div>
          `}
        </div>
      `;

      // Thread vote buttons
      $app.querySelectorAll('.detail-thread-vote-btn').forEach((btn) => {
        btn.onclick = async () => {
          try {
            const res = await api('discussion_vote', {
              method: 'POST',
              body: { targetType: 'thread', targetId: threadId, vote: Number(btn.dataset.vote) },
            });
            t.score = res.score;
            t.myVote = res.myVote;
            const scoreEl = document.getElementById('detail-thread-score');
            scoreEl.textContent = res.score;
            scoreEl.classList.toggle('upvoted', res.myVote === 1);
            scoreEl.classList.toggle('downvoted', res.myVote === -1);
            $app.querySelectorAll('.detail-thread-vote-btn').forEach((b) => {
              const v = Number(b.dataset.vote);
              b.classList.toggle('upvoted', v === 1 && res.myVote === 1);
              b.classList.toggle('downvoted', v === -1 && res.myVote === -1);
            });
          } catch (err) { toast(err.message, true); }
        };
      });

      const pinBtn = document.getElementById('pin-thread-btn');
      if (pinBtn) {
        pinBtn.onclick = async () => {
          await api('discussion_pin', { method: 'POST', body: { threadId } });
          toast(t.isPinned ? 'Unpinned post' : 'Pinned post to top of board');
          renderDiscussionDetail(threadId, commentSort);
        };
      }

      const delBtn = document.getElementById('delete-thread-btn');
      if (delBtn) {
        delBtn.onclick = async () => {
          if (!confirm('Delete this discussion post and all comments?')) return;
          await api('discussion_delete', { method: 'POST', body: { threadId } });
          toast('Post deleted');
          navigate('#/discussions');
        };
      }

      document.getElementById('reply-form').onsubmit = async (e) => {
        e.preventDefault();
        const body = new FormData(e.target).get('body');
        try {
          await api('discussion_reply', { method: 'POST', body: { threadId, body } });
          toast('Comment posted!');
          renderDiscussionDetail(threadId, commentSort);
        } catch (err) { toast(err.message, true); }
      };

      $app.querySelectorAll('.cmt-sort-chip').forEach((chip) => {
        chip.onclick = () => renderDiscussionDetail(threadId, chip.dataset.sort);
      });

      // Collapse / expand comment branches
      $app.querySelectorAll('.toggle-collapse-btn').forEach((el) => {
        el.onclick = () => {
          const id = Number(el.dataset.id);
          if (collapsedIds.has(id)) collapsedIds.delete(id);
          else collapsedIds.add(id);
          renderPage();
        };
      });

      // Reply vote buttons
      $app.querySelectorAll('.reply-vote-btn').forEach((btn) => {
        btn.onclick = async () => {
          const rid = Number(btn.dataset.id);
          try {
            const res = await api('discussion_vote', {
              method: 'POST',
              body: { targetType: 'reply', targetId: rid, vote: Number(btn.dataset.vote) },
            });
            const node = byId.get(rid);
            if (node) { node.score = res.score; node.myVote = res.myVote; }
            const wrap = btn.closest('.inline-vote');
            const scoreEl = wrap.querySelector('.vote-score');
            scoreEl.textContent = res.score;
            scoreEl.classList.toggle('upvoted', res.myVote === 1);
            scoreEl.classList.toggle('downvoted', res.myVote === -1);
            wrap.querySelectorAll('.reply-vote-btn').forEach((b) => {
              const v = Number(b.dataset.vote);
              b.classList.toggle('upvoted', v === 1 && res.myVote === 1);
              b.classList.toggle('downvoted', v === -1 && res.myVote === -1);
            });
          } catch (err) { toast(err.message, true); }
        };
      });

      // Inline threaded reply box
      $app.querySelectorAll('.open-inline-reply-btn').forEach((btn) => {
        btn.onclick = () => {
          const parentId = Number(btn.dataset.id);
          const slot = document.getElementById(`reply-slot-${parentId}`);
          if (!slot) return;
          if (slot.innerHTML.trim() !== '') {
            slot.innerHTML = '';
            return;
          }
          slot.innerHTML = `
            <form class="comment-inline-reply" data-parent-id="${parentId}">
              <textarea name="body" rows="2" placeholder="Write a reply..." required></textarea>
              <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:8px">
                <button type="button" class="btn-secondary cancel-inline-reply" style="padding:5px 12px;font-size:0.78rem">Cancel</button>
                <button type="submit" class="btn-gradient" style="padding:5px 14px;font-size:0.78rem">Reply</button>
              </div>
            </form>
          `;
          slot.querySelector('textarea').focus();
          slot.querySelector('.cancel-inline-reply').onclick = () => { slot.innerHTML = ''; };
          slot.querySelector('form').onsubmit = async (e) => {
            e.preventDefault();
            const body = new FormData(e.target).get('body');
            try {
              await api('discussion_reply', { method: 'POST', body: { threadId, parentReplyId: parentId, body } });
              toast('Reply posted!');
              renderDiscussionDetail(threadId, commentSort);
            } catch (err) { toast(err.message, true); }
          };
        };
      });

      // Delete comment
      $app.querySelectorAll('.delete-reply-btn').forEach((btn) => {
        btn.onclick = async () => {
          if (!confirm('Delete this comment?')) return;
          try {
            await api('discussion_delete_reply', { method: 'POST', body: { replyId: Number(btn.dataset.id) } });
            toast('Comment deleted');
            renderDiscussionDetail(threadId, commentSort);
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    renderPage();
  }

  async function renderCalendarView() {
    if (!state.activeClub) return navigate('#/clubs');
    $app.innerHTML = `<div class="empty-state">Loading club calendar...</div>`;
    const data = await api('calendar_list');

    const now = new Date();
    let viewYear = now.getFullYear();
    let viewMonth = now.getMonth();
    let selectedDateKey = null;
    let activeFilter = 'all';

    // Combine clubEvents, book readingGoals, and active pollDeadlines into unified calendar items
    const pad2 = (n) => String(n).padStart(2, '0');
    const dateKeyOf = (dtStr) => String(dtStr || '').slice(0, 10);

    const unifiedItems = [];
    for (const ev of (data.events || [])) {
      unifiedItems.push({
        kind: 'event',
        type: ev.eventType, // meeting | reading_goal | event
        dateKey: dateKeyOf(ev.startsAt),
        sortTs: new Date(ev.startsAt.replace(' ', 'T')).getTime() || 0,
        title: ev.title,
        raw: ev,
      });
    }
    for (const g of (data.readingGoals || [])) {
      unifiedItems.push({
        kind: 'book_goal',
        type: 'reading_goal',
        dateKey: g.goalDueDate,
        sortTs: new Date(`${g.goalDueDate}T23:59:00`).getTime() || 0,
        title: `${g.bookTitle}: ${g.goalText}`,
        raw: g,
      });
    }
    for (const p of (data.pollDeadlines || [])) {
      unifiedItems.push({
        kind: 'poll',
        type: 'poll',
        dateKey: dateKeyOf(p.endsAt),
        sortTs: new Date(p.endsAt.replace(' ', 'T')).getTime() || 0,
        title: `Vote ends: ${p.title}`,
        raw: p,
      });
    }
    unifiedItems.sort((a, b) => a.sortTs - b.sortTs);

    const openScheduleModal = (prefillDate = '') => {
      const defaultStart = prefillDate
        ? `${prefillDate}T18:00`
        : `${now.getFullYear()}-${pad2(now.getMonth() + 1)}-${pad2(now.getDate())}T18:00`;

      openModal('Schedule Club Meeting or Event', `
        <form id="create-event-form" class="form-stack">
          <div class="field-row">
            <div class="field">
              <label>Type</label>
              <select name="eventType" id="evt-type-select">
                <option value="meeting">Club Meeting</option>
                <option value="reading_goal">Reading Goal Milestone</option>
                <option value="event">Club Event / Hangout</option>
              </select>
            </div>
            <div class="field" id="evt-mode-field">
              <label>Meeting Platform / Format</label>
              <select name="meetingMode" id="evt-mode-select">
                <option value="zoom">Zoom</option>
                <option value="google_meet">Google Meet</option>
                <option value="teams">Microsoft Teams</option>
                <option value="discord">Discord</option>
                <option value="other_online">Other Online Link</option>
                <option value="in_person">In-Person</option>
                <option value="hybrid">Hybrid (In-Person + Online)</option>
              </select>
            </div>
          </div>

          <div class="field">
            <label>Title</label>
            <input type="text" name="title" placeholder="e.g. Chapter 1-5 Discussion, Coffee Shop Meetup" required>
          </div>

          <div class="field" id="evt-url-field">
            <label id="evt-url-label">Meeting Link</label>
            <input type="url" name="meetingUrl" id="evt-url-input" placeholder="https://zoom.us/j/...">
          </div>

          <div class="field hidden" id="evt-loc-field">
            <label>In-Person Location / Address</label>
            <input type="text" name="location" id="evt-loc-input" placeholder="e.g. Central Library Room 2B or 123 Main St Cafe">
          </div>

          <div class="field-row">
            <div class="field">
              <label>Starts At</label>
              <input type="datetime-local" name="startsAt" value="${esc(defaultStart)}" required>
            </div>
            <div class="field">
              <label>Ends At (optional)</label>
              <input type="datetime-local" name="endsAt">
            </div>
          </div>

          <div class="field">
            <label>Notes / Agenda (optional)</label>
            <textarea name="description" rows="3" placeholder="Chapters to discuss, parking info, snacks to bring..."></textarea>
          </div>

          <button type="submit" class="btn-gradient">Schedule &amp; Add to Calendar</button>
        </form>
      `, (close) => {
        const typeSel = document.getElementById('evt-type-select');
        const modeField = document.getElementById('evt-mode-field');
        const modeSel = document.getElementById('evt-mode-select');
        const urlField = document.getElementById('evt-url-field');
        const urlLabel = document.getElementById('evt-url-label');
        const urlInput = document.getElementById('evt-url-input');
        const locField = document.getElementById('evt-loc-field');

        const syncFormatFields = () => {
          const isGoal = typeSel.value === 'reading_goal';
          modeField.classList.toggle('hidden', isGoal);
          if (isGoal) {
            urlField.classList.add('hidden');
            locField.classList.add('hidden');
            return;
          }
          const cfg = MEETING_MODES[modeSel.value] || MEETING_MODES.zoom;
          urlField.classList.toggle('hidden', !cfg.needsUrl);
          locField.classList.toggle('hidden', !cfg.needsLocation);
          if (cfg.needsUrl) {
            urlLabel.textContent = `${cfg.label} Link`;
            urlInput.placeholder = cfg.placeholder || 'https://...';
            if (modeSel.value === 'discord' && !urlInput.value && data.club.discordInviteUrl) {
              urlInput.value = data.club.discordInviteUrl;
            }
          }
        };

        typeSel.onchange = syncFormatFields;
        modeSel.onchange = syncFormatFields;
        syncFormatFields();

        document.getElementById('create-event-form').onsubmit = async (e) => {
          e.preventDefault();
          const fd = new FormData(e.target);
          try {
            await api('event_create', {
              method: 'POST',
              body: {
                title: fd.get('title'),
                eventType: fd.get('eventType'),
                meetingMode: fd.get('meetingMode'),
                meetingUrl: fd.get('meetingUrl'),
                location: fd.get('location'),
                startsAt: fd.get('startsAt'),
                endsAt: fd.get('endsAt'),
                description: fd.get('description'),
              },
            });
            close();
            toast('Scheduled and added to the club calendar!');
            renderCalendarView();
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    const render = () => {
      const todayKey = `${now.getFullYear()}-${pad2(now.getMonth() + 1)}-${pad2(now.getDate())}`;
      const monthName = new Date(viewYear, viewMonth, 1).toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
      const firstDayOfWeek = new Date(viewYear, viewMonth, 1).getDay();
      const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
      const prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

      const itemsByDate = {};
      for (const item of unifiedItems) {
        if (!itemsByDate[item.dateKey]) itemsByDate[item.dateKey] = [];
        itemsByDate[item.dateKey].push(item);
      }

      const cells = [];
      for (let i = firstDayOfWeek - 1; i >= 0; i--) {
        const dNum = prevMonthDays - i;
        const dt = new Date(viewYear, viewMonth - 1, dNum);
        const key = `${dt.getFullYear()}-${pad2(dt.getMonth() + 1)}-${pad2(dNum)}`;
        cells.push({ dNum, key, muted: true });
      }
      for (let d = 1; d <= daysInMonth; d++) {
        const key = `${viewYear}-${pad2(viewMonth + 1)}-${pad2(d)}`;
        cells.push({ dNum: d, key, muted: false });
      }
      while (cells.length % 7 !== 0) {
        const dNum = cells.length - (firstDayOfWeek + daysInMonth) + 1;
        const dt = new Date(viewYear, viewMonth + 1, dNum);
        const key = `${dt.getFullYear()}-${pad2(dt.getMonth() + 1)}-${pad2(dNum)}`;
        cells.push({ dNum, key, muted: true });
      }

      const startOfTodayTs = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
      let listItems = unifiedItems.filter((it) => {
        if (selectedDateKey) return it.dateKey === selectedDateKey;
        return it.sortTs >= startOfTodayTs;
      });
      if (activeFilter !== 'all') {
        listItems = listItems.filter((it) => it.type === activeFilter);
      }

      const renderEventCard = (it) => {
        const dtObj = new Date(it.dateKey + 'T12:00:00');
        const mon = dtObj.toLocaleDateString(undefined, { month: 'short' });
        const day = dtObj.getDate();

        if (it.kind === 'book_goal') {
          const g = it.raw;
          return `
            <div class="event-card">
              <div class="event-date-box">
                <div class="event-date-box__month">${mon}</div>
                <div class="event-date-box__day">${day}</div>
              </div>
              <div class="event-card__body">
                <span class="badge badge--active" style="margin-bottom:4px">Reading Goal</span>
                <div style="font-weight:700">${esc(g.bookTitle)}</div>
                <div style="font-size:0.86rem;color:var(--text-muted)">${esc(g.goalText)}</div>
                <div class="event-actions-row">
                  <a href="#/library" class="btn-secondary" style="padding:5px 12px;font-size:0.78rem">Open Library</a>
                </div>
              </div>
            </div>
          `;
        }

        if (it.kind === 'poll') {
          const p = it.raw;
          return `
            <div class="event-card">
              <div class="event-date-box">
                <div class="event-date-box__month">${mon}</div>
                <div class="event-date-box__day">${day}</div>
              </div>
              <div class="event-card__body">
                <span class="badge badge--private" style="margin-bottom:4px">Book Vote Ends</span>
                <div style="font-weight:700">${esc(p.title)}</div>
                <div style="font-size:0.82rem;color:var(--text-muted)">Closes ${formatDateTime(p.endsAt)}</div>
                <div class="event-actions-row">
                  <a href="#/library" class="btn-gradient" style="padding:5px 12px;font-size:0.78rem">Cast Vote</a>
                </div>
              </div>
            </div>
          `;
        }

        const ev = it.raw;
        const modeCfg = MEETING_MODES[ev.meetingMode] || MEETING_MODES.none;
        const typeBadge = ev.eventType === 'reading_goal'
          ? '<span class="badge badge--active">Reading Goal</span>'
          : (ev.eventType === 'event'
            ? '<span class="badge badge--admin">Club Event</span>'
            : '<span class="badge badge--public">Meeting</span>');

        return `
          <div class="event-card">
            <div class="event-date-box">
              <div class="event-date-box__month">${mon}</div>
              <div class="event-date-box__day">${day}</div>
            </div>
            <div class="event-card__body">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                  ${typeBadge}
                  ${ev.meetingMode !== 'none' ? `<span class="badge badge--mod"><span class="material-icons-round" style="font-size:13px">${modeCfg.icon}</span>${esc(modeCfg.label)}</span>` : ''}
                </div>
                ${ev.canDelete ? `<button type="button" class="btn-icon delete-event-btn" data-id="${ev.eventId}" title="Delete" style="padding:2px"><span class="material-icons-round" style="font-size:18px">delete</span></button>` : ''}
              </div>
              <div style="font-weight:700;font-size:1rem;margin-top:4px">${esc(ev.title)}</div>
              <div class="event-meta-row">
                <span>${formatDateTime(ev.startsAt)}${ev.endsAt ? ` – ${new Date(ev.endsAt.replace(' ', 'T')).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })}` : ''}</span>
              </div>
              ${ev.location ? `
                <div style="font-size:0.84rem;margin-bottom:4px">
                  <span class="material-icons-round" style="font-size:15px;vertical-align:middle;color:var(--accent-green)">location_on</span>
                  ${esc(ev.location)}
                  <a href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(ev.location)}" target="_blank" rel="noopener" style="margin-left:6px;font-size:0.78rem">Map ↗</a>
                </div>
              ` : ''}
              ${ev.description ? `<p style="margin:6px 0 0;font-size:0.86rem;color:var(--text-muted);white-space:pre-wrap">${esc(ev.description)}</p>` : ''}

              <div class="event-actions-row">
                ${ev.meetingUrl ? `<a href="${esc(ev.meetingUrl)}" target="_blank" rel="noopener" class="btn-gradient" style="padding:5px 13px;font-size:0.8rem"><span class="material-icons-round" style="font-size:15px">${modeCfg.icon}</span>Join ${esc(modeCfg.label)}</a>` : ''}
                ${ev.eventType !== 'reading_goal' ? `
                  <button type="button" class="rsvp-btn ${ev.myRsvp === 'going' ? 'active' : ''}" data-id="${ev.eventId}" data-status="going">Going (${ev.goingCount})</button>
                  <button type="button" class="rsvp-btn ${ev.myRsvp === 'maybe' ? 'active' : ''}" data-id="${ev.eventId}" data-status="maybe">Maybe (${ev.maybeCount})</button>
                ` : ''}
                <button type="button" class="btn-secondary ics-export-btn" data-id="${ev.eventId}" style="padding:5px 10px;font-size:0.76rem"><span class="material-icons-round" style="font-size:14px">event_available</span>.ics</button>
              </div>
            </div>
          </div>
        `;
      };

      $app.innerHTML = `
        <div class="page-header">
          <div>
            <h2 class="page-title">${esc(state.activeClub.clubName)} Calendar</h2>
            <p class="page-subtitle">Schedule Zoom, Google Meet, Teams, Discord, or in-person meetings and track reading goals.</p>
          </div>
          <button class="btn-gradient" id="schedule-event-btn"><span class="material-icons-round">add</span>Schedule Meeting / Event</button>
        </div>

        ${renderTimeoutBannerHtml(data.activeTimeout)}

        <div class="calendar-layout">
          <div class="card">
            <div class="calendar-head">
              <h3>${esc(monthName)}</h3>
              <div style="display:flex;gap:6px">
                <button class="btn-secondary" id="cal-prev-btn" style="padding:6px 10px"><span class="material-icons-round" style="font-size:18px">chevron_left</span></button>
                <button class="btn-secondary" id="cal-today-btn" style="padding:6px 12px;font-size:0.82rem">Today</button>
                <button class="btn-secondary" id="cal-next-btn" style="padding:6px 10px"><span class="material-icons-round" style="font-size:18px">chevron_right</span></button>
              </div>
            </div>

            <div class="calendar-weekdays">
              <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
            </div>

            <div class="calendar-grid">
              ${cells.map((cell) => {
        const dayItems = itemsByDate[cell.key] || [];
        const classes = [
          'cal-day',
          cell.muted ? 'cal-day--muted' : '',
          cell.key === todayKey ? 'cal-day--today' : '',
          cell.key === selectedDateKey ? 'cal-day--selected' : '',
        ].filter(Boolean).join(' ');
        return `
                  <div class="${classes}" data-date="${cell.key}">
                    <div class="cal-day__num">${cell.dNum}</div>
                    ${dayItems.slice(0, 3).map((it) => `<div class="cal-pill cal-pill--${esc(it.type)}" title="${esc(it.title)}">${esc(it.title)}</div>`).join('')}
                    ${dayItems.length > 3 ? `<div style="font-size:0.68rem;color:var(--text-muted)">+${dayItems.length - 3} more</div>` : ''}
                  </div>
                `;
      }).join('')}
            </div>

            <div class="cal-legend">
              <span class="cal-legend-item"><span class="cal-legend-dot" style="background:#7cd8ff"></span>Meetings</span>
              <span class="cal-legend-item"><span class="cal-legend-dot" style="background:var(--accent-green)"></span>Reading Goals</span>
              <span class="cal-legend-item"><span class="cal-legend-dot" style="background:#c4b5fd"></span>Club Events</span>
              <span class="cal-legend-item"><span class="cal-legend-dot" style="background:#ffc870"></span>Book Votes</span>
            </div>
          </div>

          <div class="card">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px">
              <h3 style="margin:0">${selectedDateKey ? `Schedule for ${formatDate(selectedDateKey + ' 00:00:00')}` : 'Upcoming Schedule'}</h3>
              ${selectedDateKey ? `<button class="btn-secondary" id="clear-date-filter-btn" style="padding:4px 10px;font-size:0.78rem">Show All Upcoming</button>` : ''}
            </div>

            <div class="cal-filter-bar">
              ${[
          ['all', 'All'],
          ['meeting', 'Meetings'],
          ['reading_goal', 'Reading Goals'],
          ['event', 'Events'],
        ].map(([k, lbl]) => `<button class="cal-filter-chip ${activeFilter === k ? 'active' : ''}" data-filter="${k}">${lbl}</button>`).join('')}
            </div>

            <div class="form-stack">
              ${listItems.length === 0 ? `
                <div class="empty-state" style="padding:24px 10px">
                  No scheduled items here yet.<br>
                  <button class="btn-secondary" id="empty-schedule-btn" style="margin-top:10px">+ Schedule ${selectedDateKey ? 'on this date' : 'a Meeting or Goal'}</button>
                </div>
              ` : listItems.map(renderEventCard).join('')}
            </div>
          </div>
        </div>
      `;

      document.getElementById('schedule-event-btn').onclick = () => openScheduleModal(selectedDateKey || '');
      const emptyBtn = document.getElementById('empty-schedule-btn');
      if (emptyBtn) emptyBtn.onclick = () => openScheduleModal(selectedDateKey || '');

      document.getElementById('cal-prev-btn').onclick = () => {
        viewMonth -= 1;
        if (viewMonth < 0) { viewMonth = 11; viewYear -= 1; }
        render();
      };
      document.getElementById('cal-next-btn').onclick = () => {
        viewMonth += 1;
        if (viewMonth > 11) { viewMonth = 0; viewYear += 1; }
        render();
      };
      document.getElementById('cal-today-btn').onclick = () => {
        viewYear = now.getFullYear();
        viewMonth = now.getMonth();
        selectedDateKey = null;
        render();
      };

      const clearDateBtn = document.getElementById('clear-date-filter-btn');
      if (clearDateBtn) {
        clearDateBtn.onclick = () => { selectedDateKey = null; render(); };
      }

      $app.querySelectorAll('.cal-day').forEach((cell) => {
        cell.onclick = () => {
          selectedDateKey = selectedDateKey === cell.dataset.date ? null : cell.dataset.date;
          render();
        };
      });

      $app.querySelectorAll('.cal-filter-chip').forEach((chip) => {
        chip.onclick = () => {
          activeFilter = chip.dataset.filter;
          render();
        };
      });

      $app.querySelectorAll('.rsvp-btn').forEach((btn) => {
        btn.onclick = async () => {
          try {
            await api('event_rsvp', {
              method: 'POST',
              body: { eventId: Number(btn.dataset.id), status: btn.dataset.status },
            });
            toast(`RSVP updated to ${btn.dataset.status}`);
            renderCalendarView();
          } catch (err) { toast(err.message, true); }
        };
      });

      $app.querySelectorAll('.delete-event-btn').forEach((btn) => {
        btn.onclick = async () => {
          if (!confirm('Delete this scheduled event?')) return;
          try {
            await api('event_delete', { method: 'POST', body: { eventId: Number(btn.dataset.id) } });
            toast('Event deleted');
            renderCalendarView();
          } catch (err) { toast(err.message, true); }
        };
      });

      $app.querySelectorAll('.ics-export-btn').forEach((btn) => {
        btn.onclick = () => {
          const ev = (data.events || []).find((e) => Number(e.eventId) === Number(btn.dataset.id));
          if (ev) downloadIcsFile(ev, data.club.clubName);
        };
      });
    };

    render();
  }

  async function renderClubProfileView() {
    if (!state.activeClub) return navigate('#/clubs');
    $app.innerHTML = `<div class="empty-state">Loading club profile...</div>`;
    const data = await api('club_profile');
    const c = data.club;
    const pendingCount = (data.pendingRequests || []).length;
    const bannedMembers = data.bannedMembers || [];
    const bannedCount = bannedMembers.length;
    const adminCount = (data.members || []).filter((m) => m.role === 'admin').length;
    const myMember = (data.members || []).find((m) => Number(m.idUsers) === Number(data.currentUserId));
    const isSoleAdmin = !!(myMember && myMember.role === 'admin' && adminCount <= 1);

    const roleBadgeHtml = (role) => {
      if (role === 'admin') return `<span class="badge badge--admin" style="margin-top:4px">Club Admin</span>`;
      if (role === 'moderator') return `<span class="badge badge--mod" style="margin-top:4px">Moderator</span>`;
      return '';
    };

    const pendingRequestsHtml = pendingCount > 0 ? `
      <div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--border)">
        <h4 style="margin:0 0 10px">Pending Join Requests (${pendingCount})</h4>
        <div class="form-stack">
          ${data.pendingRequests.map((r) => `
            <div style="display:flex;justify-content:space-between;align-items:center;background:var(--surface-2);padding:10px 14px;border-radius:10px;gap:10px;flex-wrap:wrap">
              <div style="display:flex;align-items:center;gap:10px">
                <img class="avatar avatar--sm" src="${esc(r.profilepic)}" alt="">
                <div><strong>${esc(r.displayName)}</strong> <span style="color:var(--text-muted);font-size:0.82rem">@${esc(r.uidUsers)}</span></div>
              </div>
              <div style="display:flex;gap:8px">
                <button class="btn-gradient req-decision-btn" data-id="${r.requestId}" data-decision="approve" style="padding:6px 14px;font-size:0.82rem">Approve</button>
                <button class="btn-danger req-decision-btn" data-id="${r.requestId}" data-decision="reject" style="padding:6px 14px;font-size:0.82rem">Reject</button>
              </div>
            </div>
          `).join('')}
        </div>
      </div>
    ` : '';

    const bannedMembersHtml = `
      <div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--border)">
        <h4 style="margin:0 0 10px">Banned Members (${bannedCount})</h4>
        ${bannedCount === 0 ? `<div style="font-size:0.84rem;color:var(--text-muted)">No banned members in this club.</div>` : `
          <div class="form-stack">
            ${bannedMembers.map((b) => `
              <div style="display:flex;justify-content:space-between;align-items:center;background:var(--surface-2);padding:10px 14px;border-radius:10px;gap:10px;flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:10px;min-width:0">
                  <img class="avatar avatar--sm" src="${esc(b.profilepic)}" alt="">
                  <div style="min-width:0">
                    <div><strong>${esc(b.displayName)}</strong> <span style="color:var(--text-muted);font-size:0.82rem">@${esc(b.uidUsers)}</span></div>
                    <div style="font-size:0.78rem;color:var(--text-muted)">
                      Banned by ${esc(b.bannedByName)} &bull; ${formatDate(b.createdAt)}${b.reason ? ` &bull; Reason: ${esc(b.reason)}` : ''}
                    </div>
                  </div>
                </div>
                <button type="button" class="btn-secondary unban-member-btn" data-user-id="${b.userId}" data-name="${esc(b.displayName)}" style="padding:6px 14px;font-size:0.82rem">Unban</button>
              </div>
            `).join('')}
          </div>
        `}
      </div>
    `;

    $app.innerHTML = `
      ${renderTimeoutBannerHtml(data.activeTimeout)}

      <div class="club-banner">
        <div style="display:flex;align-items:flex-start;gap:18px;flex-wrap:wrap">
          ${renderClubIcon(c, 'lg')}
          <div>
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px">
              <h2 class="page-title">${esc(c.clubName)}</h2>
              <span class="badge ${Number(c.isPrivate) ? 'badge--private' : 'badge--public'}">${Number(c.isPrivate) ? 'Private' : 'Public'}</span>
            </div>
            <p class="page-subtitle" style="margin:0">${esc(c.clubDescription || 'A community book club.')}</p>
            <div class="stats-row">
              <div class="stat-pill">${data.stats.members} Members</div>
              <div class="stat-pill">${data.stats.books} Books</div>
              <div class="stat-pill">${data.stats.posts} Stream Posts</div>
              <div class="stat-pill">${data.stats.discussions} Discussions</div>
            </div>
          </div>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
          ${c.discordInviteUrl ? `<a href="${esc(c.discordInviteUrl)}" target="_blank" rel="noopener" class="btn-discord"><span class="material-icons-round">headset_mic</span>Join Discord</a>` : ''}
          ${(data.isStaff && data.hasWebhook) ? `<button class="btn-secondary" id="discord-announce-btn"><span class="material-icons-round" style="font-size:18px;color:var(--discord)">campaign</span>Announce to Discord</button>` : ''}
          ${data.isAdmin ? `
            <button class="btn-secondary" id="toggle-admin-settings-btn">
              <span class="material-icons-round" style="font-size:18px">settings</span>
              <span>Admin Settings</span>
              ${pendingCount > 0 ? `<span class="nav-badge" style="margin-left:4px">${pendingCount}</span>` : ''}
            </button>
          ` : (data.isStaff ? `
            <button class="btn-secondary" id="toggle-mod-requests-btn">
              <span class="material-icons-round" style="font-size:18px">shield</span>
              <span>Moderator Tools</span>
              ${pendingCount > 0 ? `<span class="nav-badge" style="margin-left:4px">${pendingCount}</span>` : ''}
            </button>
          ` : '')}
        </div>
      </div>

      ${(c.discordServerId || c.discordInviteUrl) ? `<div id="club-profile-discord-card" class="hidden" style="margin-bottom:22px"></div>` : ''}

      ${data.isAdmin ? `
        <div class="card hidden" id="club-admin-panel" style="margin-bottom:22px">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
            <h3 style="margin:0">Club Admin Settings</h3>
            <button type="button" class="btn-icon" id="close-admin-settings-btn" title="Hide Settings"><span class="material-icons-round">expand_less</span></button>
          </div>
          <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin-bottom:18px">
            <span>Invite Code:</span>
            <span class="invite-code-box" id="club-invite-code">${esc(c.inviteCode)}</span>
            <button class="btn-secondary" id="copy-code-btn">Copy Code</button>
            <button class="btn-secondary" id="regen-code-btn">Regenerate</button>
          </div>

          <form id="club-settings-form" class="form-stack">
            <div class="field">
              <label>Club Icon</label>
              ${renderIconPickerHtml(c.clubIcon || '', c.clubName, 'edit-club-icon')}
            </div>
            <div class="field">
              <label>Club Description</label>
              <textarea name="clubDescription" rows="2">${esc(c.clubDescription)}</textarea>
            </div>
            <div class="field">
              <label>Privacy</label>
              <select name="isPrivate">
                <option value="0" ${!Number(c.isPrivate) ? 'selected' : ''}>Public — Anyone can join immediately</option>
                <option value="1" ${Number(c.isPrivate) ? 'selected' : ''}>Private — Requires invite code or admin approval</option>
              </select>
            </div>
            <div style="padding-top:12px;border-top:1px solid var(--border)">
              <strong style="font-size:0.95rem;display:flex;align-items:center;gap:6px"><span class="material-icons-round" style="color:var(--discord);font-size:20px">headset_mic</span>Optional Discord Integration</strong>
              <p style="font-size:0.8rem;color:var(--text-muted);margin:4px 0 12px">Connect your club's Discord server for live online member status and rich automated embed alerts. Leave blank if unused.</p>
              <div class="field-row">
                <div class="field">
                  <label>Discord Invite Link</label>
                  <input type="url" name="discordInviteUrl" value="${esc(c.discordInviteUrl)}" placeholder="https://discord.gg/...">
                </div>
                <div class="field">
                  <label>Discord Server ID (enable Server Widget in Discord)</label>
                  <input type="text" name="discordServerId" value="${esc(c.discordServerId)}" placeholder="e.g. 671506431072632842">
                </div>
              </div>
              <div class="field" style="margin-top:10px">
                <label>Discord Webhook URL (Channel Settings → Integrations → Webhooks)</label>
                <div class="discord-webhook-row">
                  <input type="url" name="discordWebhookUrl" id="discord-webhook-input" value="${esc(c.discordWebhookUrl)}" placeholder="https://discord.com/api/webhooks/...">
                  <button type="button" class="btn-secondary" id="test-discord-webhook-btn" style="white-space:nowrap">Test Webhook</button>
                </div>
              </div>
              <div style="margin-top:12px">
                <label style="font-size:0.82rem;font-weight:600;color:var(--text-muted)">Automated Discord Alerts (sent as rich embeds)</label>
                <div class="discord-toggles-grid" id="discord-event-toggles">
                  ${[
          ['onNewBook', 'New book starts reading'],
          ['onGoalUpdate', 'Reading goal updated'],
          ['onBookSuggested', 'New book nominated'],
          ['onVoteStarted', 'Book vote started'],
          ['onVoteEnded', 'Vote winner selected'],
          ['onNewDiscussion', 'New discussion topic'],
          ['onNewEvent', 'New meeting or event scheduled'],
          ['onMemberJoined', 'New member joins club'],
          ['onNewStreamPost', 'Every stream post'],
        ].map(([k, lbl]) => `
                    <label class="discord-toggle-item">
                      <input type="checkbox" data-setting="${k}" ${data.discordSettings?.[k] ? 'checked' : ''}>
                      <span>${lbl}</span>
                    </label>
                  `).join('')}
                </div>
              </div>
            </div>
            <button type="submit" class="btn-gradient" style="align-self:flex-start">Save Club Settings</button>
          </form>

          ${pendingRequestsHtml}

          ${bannedMembersHtml}

          <div style="margin-top:22px;padding-top:16px;border-top:1px solid rgba(255,77,94,0.3);display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <div>
              <strong style="color:#ff7a86">Danger Zone</strong>
              <div style="font-size:0.8rem;color:var(--text-muted)">Permanently delete this book club and all of its books, stream posts, discussions, and calendar events. Only club admins can delete a club.</div>
            </div>
            <button type="button" class="btn-danger" id="delete-club-btn">Delete Club</button>
          </div>
        </div>
      ` : (data.isStaff ? `
        <div class="card hidden" id="club-mod-panel" style="margin-bottom:22px">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <h3 style="margin:0">Moderator Tools</h3>
            <button type="button" class="btn-icon" id="close-mod-panel-btn" title="Hide"><span class="material-icons-round">expand_less</span></button>
          </div>
          ${pendingRequestsHtml}
          ${bannedMembersHtml}
        </div>
      ` : '')}

      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">
          <h3 style="margin:0">Members (${data.members.length})</h3>
          ${data.isStaff ? `<span style="font-size:0.8rem;color:var(--text-muted)">${data.isAdmin ? 'Admins can change roles, time out, remove, or ban members below' : 'Moderators can time out, remove, or ban members below'}</span>` : ''}
        </div>
        <div class="members-grid" id="club-members-grid">
          ${data.members.map((m, idx) => {
          const isSelf = Number(m.idUsers) === Number(data.currentUserId);
          const canEditRole = data.isAdmin && !(isSelf && m.role === 'admin' && adminCount <= 1);
          const isOverflow = idx >= 8;
          return `
              <div class="member-card member-card--manage${isOverflow ? ' member-card--overflow hidden' : ''}" onclick="window.location.hash='#/profile/${esc(m.uidUsers)}'">
                <div class="member-card__info">
                  <img class="avatar" src="${esc(m.profilepic)}" alt="">
                  <div style="min-width:0">
                    <div style="font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(m.displayName)}</div>
                    <div style="font-size:0.78rem;color:var(--text-muted)">@${esc(m.uidUsers)}</div>
                    <div style="display:flex;flex-wrap:wrap;gap:5px;align-items:center">
                      ${roleBadgeHtml(m.role)}
                      ${m.isTimedOut ? `<span class="badge badge--timeout" style="margin-top:4px" title="${esc(m.timeoutReason || 'Timed out')}">Timed Out &middot; ${esc(m.timeoutRemainingLabel)}</span>` : ''}
                    </div>
                  </div>
                </div>
                ${(canEditRole || m.canModerate) ? `
                  <div class="member-card__actions" onclick="event.stopPropagation()">
                    ${canEditRole ? `
                      <select class="member-role-select" data-user-id="${m.idUsers}" data-name="${esc(m.displayName)}" aria-label="Role for ${esc(m.displayName)}">
                        <option value="member" ${m.role === 'member' ? 'selected' : ''}>Member</option>
                        <option value="moderator" ${m.role === 'moderator' ? 'selected' : ''}>Moderator</option>
                        <option value="admin" ${m.role === 'admin' ? 'selected' : ''}>Admin</option>
                      </select>
                    ` : ''}
                    ${m.canModerate ? `
                      <button type="button" class="btn-mod-action moderate-member-btn" data-user-id="${m.idUsers}" title="Moderate ${esc(m.displayName)}">
                        <span class="material-icons-round" style="font-size:17px">gavel</span>
                      </button>
                    ` : ''}
                  </div>
                ` : ''}
              </div>
            `;
        }).join('')}
        </div>
        ${data.members.length > 8 ? `
          <div class="members-expand-bar">
            <button type="button" class="btn-secondary" id="toggle-all-members-btn" data-expanded="0">
              <span class="material-icons-round" style="font-size:18px">expand_more</span>
              <span>View All Members (${data.members.length})</span>
            </button>
          </div>
        ` : ''}
      </div>

      <div class="club-leave-footer">
        <span style="font-size:0.8rem;color:var(--text-muted)">
          ${isSoleAdmin
        ? 'You are the only admin. Promote another member to Admin before leaving, or delete the club in Admin Settings.'
        : `No longer want to participate in ${esc(c.clubName)}?`}
        </span>
        <button type="button" class="btn-leave-subtle" id="leave-club-btn" ${isSoleAdmin ? 'disabled title="Assign another admin before leaving, or delete the club in Admin Settings."' : ''}>
          <span class="material-icons-round" style="font-size:15px">exit_to_app</span>
          Leave Club
        </button>
      </div>
    `;

    if (c.discordServerId || c.discordInviteUrl) {
      hydrateDiscordCard('club-profile-discord-card');
    }

    const toggleAllMembersBtn = document.getElementById('toggle-all-members-btn');
    if (toggleAllMembersBtn) {
      toggleAllMembersBtn.onclick = () => {
        const expanded = toggleAllMembersBtn.dataset.expanded === '1';
        const nextExpanded = !expanded;
        toggleAllMembersBtn.dataset.expanded = nextExpanded ? '1' : '0';
        $app.querySelectorAll('#club-members-grid .member-card--overflow').forEach((card) => {
          card.classList.toggle('hidden', !nextExpanded);
        });
        toggleAllMembersBtn.innerHTML = nextExpanded
          ? `<span class="material-icons-round" style="font-size:18px">expand_less</span><span>Show Fewer Members</span>`
          : `<span class="material-icons-round" style="font-size:18px">expand_more</span><span>View All Members (${data.members.length})</span>`;
      };
    }

    const discordAnnounceBtn = document.getElementById('discord-announce-btn');
    if (discordAnnounceBtn) {
      discordAnnounceBtn.onclick = () => {
        openModal('Send Announcement to Discord', `
          <form id="discord-announce-form" class="form-stack">
            <div class="field"><label>Title</label><input type="text" name="title" placeholder="e.g. Weekly Meeting Reminder!" required></div>
            <div class="field"><label>Message</label><textarea name="message" rows="4" placeholder="Write your announcement for the club's Discord channel..." required></textarea></div>
            <div class="field">
              <label>Mention (optional)</label>
              <select name="mention">
                <option value="">No mention</option>
                <option value="@here">@here (online members)</option>
                <option value="@everyone">@everyone</option>
              </select>
            </div>
            <button type="submit" class="btn-discord" style="align-self:flex-start"><span class="material-icons-round" style="font-size:18px">send</span>Send to Discord</button>
          </form>
        `, (close) => {
          document.getElementById('discord-announce-form').onsubmit = async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            try {
              const res = await api('club_discord_announce', {
                method: 'POST',
                body: { title: fd.get('title'), message: fd.get('message'), mention: fd.get('mention') },
              });
              close();
              toast(res.message);
            } catch (err) { toast(err.message, true); }
          };
        });
      };
    }

    document.getElementById('leave-club-btn').onclick = async () => {
      if (isSoleAdmin) {
        toast('Assign another admin before leaving, or delete the club in Admin Settings.', true);
        return;
      }
      if (!confirm(`Leave ${c.clubName}?`)) return;
      try {
        const res = await api('club_leave', { method: 'POST', body: { clubId: Number(c.clubId) } });
        applyBootstrap(res);
        toast('Left club');
        navigate(state.activeClub ? '#/stream' : '#/clubs');
      } catch (err) { toast(err.message, true); }
    };

    const bindJoinRequestButtons = () => {
      $app.querySelectorAll('.req-decision-btn').forEach((btn) => {
        btn.onclick = async () => {
          try {
            await api('club_handle_request', {
              method: 'POST',
              body: { requestId: Number(btn.dataset.id), decision: btn.dataset.decision },
            });
            toast(btn.dataset.decision === 'approve' ? 'Member approved!' : 'Request rejected');
            renderClubProfileView();
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    if (data.isAdmin) {
      const adminPanel = document.getElementById('club-admin-panel');
      const toggleBtn = document.getElementById('toggle-admin-settings-btn');
      const closeBtn = document.getElementById('close-admin-settings-btn');
      const togglePanel = () => adminPanel.classList.toggle('hidden');
      toggleBtn.onclick = togglePanel;
      closeBtn.onclick = () => adminPanel.classList.add('hidden');

      bindIconPicker('edit-club-icon', () => c.clubName);
      document.getElementById('copy-code-btn').onclick = () => {
        navigator.clipboard?.writeText(document.getElementById('club-invite-code').textContent);
        toast('Invite code copied!');
      };
      document.getElementById('regen-code-btn').onclick = async () => {
        const res = await api('club_update', { method: 'POST', body: { regenerateInvite: true } });
        document.getElementById('club-invite-code').textContent = res.inviteCode;
        toast('New invite code generated!');
      };
      document.getElementById('test-discord-webhook-btn').onclick = async () => {
        const webhookUrl = document.getElementById('discord-webhook-input').value.trim();
        try {
          const res = await api('club_discord_test', { method: 'POST', body: { webhookUrl } });
          toast(res.message);
        } catch (err) { toast(err.message, true); }
      };
      document.getElementById('club-settings-form').onsubmit = async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        const settingsObj = {};
        document.querySelectorAll('#discord-event-toggles input[data-setting]').forEach((cb) => {
          settingsObj[cb.dataset.setting] = cb.checked;
        });
        fd.set('discordSettingsJson', JSON.stringify(settingsObj));
        try {
          const res = await api('club_update', {
            method: 'POST',
            body: fd,
            isFormData: true,
          });
          applyBootstrap(res);
          toast('Club settings saved!');
          renderClubProfileView();
        } catch (err) { toast(err.message, true); }
      };

      $app.querySelectorAll('.member-role-select').forEach((sel) => {
        sel.onchange = async (e) => {
          e.stopPropagation();
          const newRole = sel.value;
          const memberName = sel.dataset.name;
          try {
            await api('club_update_member_role', {
              method: 'POST',
              body: { userId: Number(sel.dataset.userId), role: newRole },
            });
            toast(`Updated ${memberName} to ${newRole.charAt(0).toUpperCase() + newRole.slice(1)}`);
            renderClubProfileView();
          } catch (err) {
            toast(err.message, true);
            renderClubProfileView();
          }
        };
      });

      document.getElementById('delete-club-btn').onclick = () => {
        openModal(`Delete ${c.clubName}`, `
          <form id="delete-club-form" class="form-stack">
            <p style="margin:0;color:var(--text-muted);font-size:0.9rem">
              This will permanently delete <strong>${esc(c.clubName)}</strong> along with all of its books, votes, stream posts, discussions, calendar events, and memberships. This cannot be undone.
            </p>
            <div class="field">
              <label>Type <strong>${esc(c.clubName)}</strong> to confirm</label>
              <input type="text" name="confirmName" placeholder="${esc(c.clubName)}" required autocomplete="off">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end">
              <button type="button" class="btn-secondary" id="cancel-delete-club-btn">Cancel</button>
              <button type="submit" class="btn-danger">Permanently Delete Club</button>
            </div>
          </form>
        `, (close) => {
          document.getElementById('cancel-delete-club-btn').onclick = close;
          document.getElementById('delete-club-form').onsubmit = async (e) => {
            e.preventDefault();
            const confirmName = new FormData(e.target).get('confirmName');
            try {
              const res = await api('club_delete', { method: 'POST', body: { confirmName } });
              applyBootstrap(res);
              close();
              toast(`Deleted "${c.clubName}".`);
              navigate(state.activeClub ? '#/stream' : '#/clubs');
            } catch (err) { toast(err.message, true); }
          };
        });
      };

      bindJoinRequestButtons();
    } else if (data.isStaff) {
      const modPanel = document.getElementById('club-mod-panel');
      const toggleModBtn = document.getElementById('toggle-mod-requests-btn');
      const closeModBtn = document.getElementById('close-mod-panel-btn');
      if (toggleModBtn && modPanel) toggleModBtn.onclick = () => modPanel.classList.toggle('hidden');
      if (closeModBtn && modPanel) closeModBtn.onclick = () => modPanel.classList.add('hidden');
      bindJoinRequestButtons();
    }

    if (data.isStaff) {
      $app.querySelectorAll('.unban-member-btn').forEach((btn) => {
        btn.onclick = async () => {
          if (!confirm(`Unban ${btn.dataset.name} from ${c.clubName}?`)) return;
          try {
            const res = await api('club_member_unban', { method: 'POST', body: { userId: Number(btn.dataset.userId) } });
            toast(res.message);
            renderClubProfileView();
          } catch (err) { toast(err.message, true); }
        };
      });

      $app.querySelectorAll('.moderate-member-btn').forEach((btn) => {
        btn.onclick = (e) => {
          e.stopPropagation();
          const target = (data.members || []).find((m) => Number(m.idUsers) === Number(btn.dataset.userId));
          if (!target) return;

          openModal(`Moderate ${target.displayName}`, `
            <div class="form-stack">
              <div style="display:flex;align-items:center;gap:12px;padding-bottom:12px;border-bottom:1px solid var(--border)">
                <img class="avatar" src="${esc(target.profilepic)}" alt="">
                <div style="flex:1;min-width:0">
                  <div style="font-weight:800;font-size:1rem">${esc(target.displayName)}</div>
                  <div style="font-size:0.82rem;color:var(--text-muted)">@${esc(target.uidUsers)} &bull; ${esc(target.role)}</div>
                </div>
                ${target.isTimedOut ? `<span class="badge badge--timeout">Timed Out</span>` : ''}
              </div>

              ${target.isTimedOut ? `
                <div class="timeout-banner" style="margin:0">
                  <span class="material-icons-round">hourglass_top</span>
                  <div style="flex:1">
                    <div style="font-weight:700;font-size:0.88rem">Active Time Out (${esc(target.timeoutRemainingLabel)} left)</div>
                    ${target.timeoutReason ? `<div style="font-size:0.8rem;color:var(--text-muted)">Reason: ${esc(target.timeoutReason)}</div>` : ''}
                    <button type="button" class="btn-secondary" id="mod-lift-timeout-btn" style="margin-top:8px;padding:5px 12px;font-size:0.78rem">Lift Time Out Now</button>
                  </div>
                </div>
              ` : ''}

              <form id="mod-timeout-form" class="mod-section form-stack">
                <div class="mod-section__title">
                  <span class="material-icons-round" style="font-size:18px;color:#ffb648">hourglass_top</span>
                  Time Out Member
                </div>
                <div style="font-size:0.8rem;color:var(--text-muted);margin-top:-4px">
                  Restricts posting, commenting, voting, and creating events in this club for a custom duration.
                </div>
                <div class="duration-presets">
                  <button type="button" class="preset-chip mod-to-preset" data-val="10" data-unit="minutes">10 min</button>
                  <button type="button" class="preset-chip mod-to-preset" data-val="1" data-unit="hours">1 hr</button>
                  <button type="button" class="preset-chip mod-to-preset" data-val="6" data-unit="hours">6 hrs</button>
                  <button type="button" class="preset-chip mod-to-preset" data-val="24" data-unit="hours">24 hrs</button>
                  <button type="button" class="preset-chip mod-to-preset" data-val="3" data-unit="days">3 days</button>
                  <button type="button" class="preset-chip mod-to-preset" data-val="7" data-unit="days">7 days</button>
                </div>
                <div class="field-row">
                  <div class="field">
                    <label>Duration</label>
                    <input type="number" id="mod-to-val" name="durationValue" min="1" max="365" value="1" required>
                  </div>
                  <div class="field">
                    <label>Unit</label>
                    <select id="mod-to-unit" name="durationUnit">
                      <option value="minutes">Minutes</option>
                      <option value="hours" selected>Hours</option>
                      <option value="days">Days</option>
                    </select>
                  </div>
                </div>
                <div class="field">
                  <label>Reason (optional)</label>
                  <input type="text" name="reason" placeholder="e.g. Posted spoilers without a warning" maxlength="255">
                </div>
                <button type="submit" class="btn-gradient" style="align-self:flex-start;padding:7px 16px;font-size:0.84rem">Apply Time Out</button>
              </form>

              <div class="mod-section mod-section--danger form-stack">
                <div class="mod-section__title" style="color:#ff7a86">
                  <span class="material-icons-round" style="font-size:18px">person_remove</span>
                  Remove or Ban from Club
                </div>
                <div class="field">
                  <label>Ban Reason (optional)</label>
                  <input type="text" id="mod-ban-reason" placeholder="Reason shown to staff and in notification" maxlength="255">
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap">
                  <button type="button" class="btn-secondary" id="mod-remove-btn" style="padding:7px 14px;font-size:0.84rem">
                    <span class="material-icons-round" style="font-size:16px">person_remove</span>Remove Member
                  </button>
                  <button type="button" class="btn-danger" id="mod-ban-btn" style="padding:7px 14px;font-size:0.84rem">
                    <span class="material-icons-round" style="font-size:16px;vertical-align:middle;margin-right:4px">block</span>Ban from Club
                  </button>
                </div>
                <div style="font-size:0.76rem;color:var(--text-muted)">
                  <strong>Remove</strong> kicks them out (they can rejoin later). <strong>Ban</strong> removes them and blocks rejoining until unbanned.
                </div>
              </div>
            </div>
          `, (close) => {
            document.querySelectorAll('.mod-to-preset').forEach((chip) => {
              chip.onclick = () => {
                document.getElementById('mod-to-val').value = chip.dataset.val;
                document.getElementById('mod-to-unit').value = chip.dataset.unit;
              };
            });

            const liftBtn = document.getElementById('mod-lift-timeout-btn');
            if (liftBtn) {
              liftBtn.onclick = async () => {
                try {
                  const res = await api('club_member_clear_timeout', { method: 'POST', body: { userId: Number(target.idUsers) } });
                  close();
                  toast(res.message);
                  renderClubProfileView();
                } catch (err) { toast(err.message, true); }
              };
            }

            document.getElementById('mod-timeout-form').onsubmit = async (ev) => {
              ev.preventDefault();
              const fd = new FormData(ev.target);
              try {
                const res = await api('club_member_timeout', {
                  method: 'POST',
                  body: {
                    userId: Number(target.idUsers),
                    durationValue: Number(fd.get('durationValue')),
                    durationUnit: fd.get('durationUnit'),
                    reason: fd.get('reason'),
                  },
                });
                close();
                toast(res.message);
                renderClubProfileView();
              } catch (err) { toast(err.message, true); }
            };

            document.getElementById('mod-remove-btn').onclick = async () => {
              if (!confirm(`Remove ${target.displayName} from ${c.clubName}? They will be able to rejoin later.`)) return;
              try {
                const res = await api('club_member_remove', { method: 'POST', body: { userId: Number(target.idUsers) } });
                close();
                toast(res.message);
                renderClubProfileView();
              } catch (err) { toast(err.message, true); }
            };

            document.getElementById('mod-ban-btn').onclick = async () => {
              if (!confirm(`Ban ${target.displayName} from ${c.clubName}? They will be removed and blocked from rejoining until unbanned.`)) return;
              const reason = document.getElementById('mod-ban-reason').value.trim();
              try {
                const res = await api('club_member_ban', { method: 'POST', body: { userId: Number(target.idUsers), reason } });
                close();
                toast(res.message);
                renderClubProfileView();
              } catch (err) { toast(err.message, true); }
            };
          });
        };
      });
    }
  }

  async function renderClubsDirectoryView() {
    $app.innerHTML = `<div class="empty-state">Loading book clubs...</div>`;
    const data = await api('clubs_list');
    const activeId = state.activeClub ? Number(state.activeClub.clubId) : 0;

    $app.innerHTML = `
      <div class="page-header">
        <div>
          <h2 class="page-title">Book Clubs</h2>
          <p class="page-subtitle">Switch clubs, create your own, join a public club, or join a private club with an invite code.</p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <button class="btn-secondary" id="open-invite-modal-btn"><span class="material-icons-round">vpn_key</span>Join with Code</button>
          <button class="btn-gradient" id="open-create-club-btn"><span class="material-icons-round">add</span>Create Book Club</button>
        </div>
      </div>

      <h3 style="margin:0 0 12px">My Clubs (${data.myClubs.length})</h3>
      ${data.myClubs.length === 0 ? `
        <div class="card empty-state" style="margin-bottom:24px">You haven't joined any book clubs yet. Create one or join a club below!</div>
      ` : `
        <div class="cards-grid" style="margin-bottom:28px">
          ${data.myClubs.map((c) => `
            <div class="card ${Number(c.clubId) === activeId ? 'card--gradient-border' : ''}">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px">
                <div style="display:flex;align-items:center;gap:12px;min-width:0">
                  ${renderClubIcon(c)}
                  <h4 style="margin:0;font-size:1.1rem">${esc(c.clubName)}</h4>
                </div>
                <div style="display:flex;gap:6px;flex-shrink:0">
                  ${Number(c.clubId) === activeId ? `<span class="badge badge--active">Active</span>` : ''}
                  <span class="badge ${Number(c.isPrivate) ? 'badge--private' : 'badge--public'}">${Number(c.isPrivate) ? 'Private' : 'Public'}</span>
                </div>
              </div>
              <p style="color:var(--text-muted);font-size:0.88rem;margin:0 0 12px">${esc(c.clubDescription || 'No description yet.')}</p>
              <div style="font-size:0.8rem;color:var(--text-muted);margin-bottom:14px">${c.memberCount} ${Number(c.memberCount) === 1 ? 'member' : 'members'} &bull; Role: ${esc(c.role)}</div>
              <div style="display:flex;gap:8px">
                ${Number(c.clubId) === activeId
        ? `<a href="#/stream" class="btn-gradient" style="padding:7px 14px;font-size:0.84rem">Open Club</a>`
        : `<button class="btn-gradient switch-club-btn" data-id="${c.clubId}" style="padding:7px 14px;font-size:0.84rem">Switch</button>`}
              </div>
            </div>
          `).join('')}
        </div>
      `}

      <h3 style="margin:0 0 12px">Discover Book Clubs</h3>
      ${data.discoverClubs.length === 0 ? `
        <div class="card empty-state">No other clubs to discover right now.</div>
      ` : `
        <div class="cards-grid">
          ${data.discoverClubs.map((c) => `
            <div class="card">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px">
                <div style="display:flex;align-items:center;gap:12px;min-width:0">
                  ${renderClubIcon(c)}
                  <h4 style="margin:0;font-size:1.1rem">${esc(c.clubName)}</h4>
                </div>
                <span class="badge ${c.isPrivate ? 'badge--private' : 'badge--public'}" style="flex-shrink:0">${c.isPrivate ? 'Private' : 'Public'}</span>
              </div>
              <p style="color:var(--text-muted);font-size:0.88rem;margin:0 0 12px">${esc(c.clubDescription || 'No description yet.')}</p>
              <div style="font-size:0.8rem;color:var(--text-muted);margin-bottom:14px">${c.memberCount} ${c.memberCount === 1 ? 'member' : 'members'}</div>
              ${c.isBanned
            ? `<span class="badge badge--banned">Banned from Club</span>`
            : (!c.isPrivate
              ? `<button class="btn-gradient join-public-btn" data-id="${c.clubId}" style="padding:7px 14px;font-size:0.84rem">Join Public Club</button>`
              : (c.requestStatus === 'pending'
                ? `<span class="badge badge--private">Request Pending</span>`
                : `<button class="btn-secondary request-join-btn" data-id="${c.clubId}">Request to Join</button>`))}
            </div>
          `).join('')}
        </div>
      `}
    `;

    document.getElementById('open-create-club-btn').onclick = () => {
      openModal('Create a New Book Club', `
        <form id="create-club-form" class="form-stack">
          <div class="field"><label>Unique Club Name</label><input type="text" name="clubName" id="create-club-name-input" placeholder="e.g. Midnight Page Turners" maxlength="100" required></div>
          <div class="field">
            <label>Club Icon (optional)</label>
            ${renderIconPickerHtml('', 'Book Club', 'create-club-icon')}
          </div>
          <div class="field"><label>Description</label><textarea name="clubDescription" rows="3" placeholder="What does your club love reading?"></textarea></div>
          <div class="field">
            <label>Privacy</label>
            <select name="isPrivate">
              <option value="0">Public — Anyone can join immediately</option>
              <option value="1">Private — Requires invite code or admin approval</option>
            </select>
          </div>
          <div class="field"><label>Discord Invite Link (optional)</label><input type="url" name="discordInviteUrl" placeholder="https://discord.gg/..."></div>
          <button type="submit" class="btn-gradient">Create Club</button>
        </form>
      `, (close) => {
        const nameInput = document.getElementById('create-club-name-input');
        bindIconPicker('create-club-icon', () => nameInput.value || 'Book Club');
        nameInput.addEventListener('input', () => {
          const hidden = document.getElementById('create-club-icon-hidden');
          const file = document.getElementById('create-club-icon-file');
          if (!hidden.value && !file.files[0]) {
            document.getElementById('create-club-icon-preview').innerHTML = renderClubIcon({ clubName: nameInput.value || 'Book Club', clubIcon: '' }, 'lg');
          }
        });
        document.getElementById('create-club-form').onsubmit = async (e) => {
          e.preventDefault();
          try {
            const res = await api('club_create', {
              method: 'POST',
              body: new FormData(e.target),
              isFormData: true,
            });
            applyBootstrap(res);
            close();
            toast(`Created ${state.activeClub.clubName}!`);
            navigate('#/club');
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    document.getElementById('open-invite-modal-btn').onclick = () => {
      openModal('Join a Private Club', `
        <form id="join-code-form" class="form-stack">
          <div class="field"><label>Invite Code</label><input type="text" name="inviteCode" placeholder="e.g. AB12CD34" required></div>
          <button type="submit" class="btn-gradient">Join Club</button>
        </form>
      `, (close) => {
        document.getElementById('join-code-form').onsubmit = async (e) => {
          e.preventDefault();
          try {
            const res = await api('club_join_code', { method: 'POST', body: { inviteCode: new FormData(e.target).get('inviteCode') } });
            applyBootstrap(res);
            close();
            toast(`Joined ${state.activeClub.clubName}!`);
            navigate('#/stream');
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    $app.querySelectorAll('.switch-club-btn').forEach((btn) => {
      btn.onclick = async () => {
        const res = await api('club_switch', { method: 'POST', body: { clubId: Number(btn.dataset.id) } });
        applyBootstrap(res);
        toast(`Switched to ${state.activeClub.clubName}`);
        navigate('#/stream');
      };
    });

    $app.querySelectorAll('.join-public-btn').forEach((btn) => {
      btn.onclick = async () => {
        try {
          const res = await api('club_join_public', { method: 'POST', body: { clubId: Number(btn.dataset.id) } });
          applyBootstrap(res);
          toast(`Joined ${state.activeClub.clubName}!`);
          navigate('#/stream');
        } catch (err) { toast(err.message, true); }
      };
    });

    $app.querySelectorAll('.request-join-btn').forEach((btn) => {
      btn.onclick = async () => {
        try {
          await api('club_request_join', { method: 'POST', body: { clubId: Number(btn.dataset.id) } });
          toast('Join request sent to club admin!');
          renderClubsDirectoryView();
        } catch (err) { toast(err.message, true); }
      };
    });
  }

  async function renderProfileView(targetUid = null) {
    $app.innerHTML = `<div class="empty-state">Loading profile...</div>`;
    const q = targetUid ? `profile_get&user=${encodeURIComponent(targetUid)}` : 'profile_get';
    const data = await api(q);
    const p = data.profile;
    const links = p.links || { reading: {}, social: {}, websites: [] };

    const READING_PLATFORMS = [
      { key: 'goodreads', label: 'Goodreads', icon: 'menu_book', placeholder: 'https://www.goodreads.com/user/show/...' },
      { key: 'ao3', label: 'AO3 (Archive of Our Own)', icon: 'auto_stories', placeholder: 'https://archiveofourown.org/users/...' },
      { key: 'wattpad', label: 'Wattpad', icon: 'chrome_reader_mode', placeholder: 'https://www.wattpad.com/user/...' },
      { key: 'webtoon', label: 'Webtoon', icon: 'collections_bookmark', placeholder: 'https://www.webtoons.com/...' },
      { key: 'storygraph', label: 'The StoryGraph', icon: 'bar_chart', placeholder: 'https://app.thestorygraph.com/profile/...' },
      { key: 'royalroad', label: 'Royal Road', icon: 'workspace_premium', placeholder: 'https://www.royalroad.com/profile/...' },
    ];

    const SOCIAL_PLATFORMS = [
      { key: 'instagram', label: 'Instagram', icon: 'photo_camera', placeholder: 'https://instagram.com/...' },
      { key: 'tiktok', label: 'TikTok', icon: 'music_note', placeholder: 'https://tiktok.com/@...' },
      { key: 'twitter', label: 'X / Twitter', icon: 'alternate_email', placeholder: 'https://x.com/...' },
      { key: 'bluesky', label: 'Bluesky', icon: 'cloud', placeholder: 'https://bsky.app/profile/...' },
      { key: 'youtube', label: 'YouTube', icon: 'play_circle', placeholder: 'https://youtube.com/@...' },
      { key: 'discord', label: 'Discord', icon: 'headset_mic', placeholder: 'username or https://discord.gg/...' },
    ];

    const activeReading = READING_PLATFORMS.filter((item) => links.reading && links.reading[item.key]);
    const activeSocial = SOCIAL_PLATFORMS.filter((item) => links.social && links.social[item.key]);
    const activeWebsites = (links.websites || []).filter((w) => w && w.url);
    const hasAnyLinks = activeReading.length > 0 || activeSocial.length > 0 || activeWebsites.length > 0;
    const favBooks = p.favoriteBooks || [];
    const favAuthors = p.favoriteAuthors || [];

    const renderSocialPill = (item, val) => {
      if (item.key === 'discord' && !/^https?:\/\//i.test(val)) {
        return `<button type="button" class="profile-link-pill profile-link-pill--social copy-discord-btn" data-handle="${esc(val)}"><span class="material-icons-round">${item.icon}</span>Discord: ${esc(val)}</button>`;
      }
      return `<a href="${esc(val)}" target="_blank" rel="noopener" class="profile-link-pill profile-link-pill--social"><span class="material-icons-round">${item.icon}</span>${esc(item.label)}</a>`;
    };

    $app.innerHTML = `
      <div class="club-banner">
        <div style="display:flex;align-items:center;gap:18px;flex-wrap:wrap">
          <img class="avatar avatar--xl" src="${esc(p.profilepic)}" alt="">
          <div>
            <h2 class="page-title">${esc(p.displayName)}</h2>
            <div style="color:var(--text-muted);font-size:0.9rem">@${esc(p.uidUsers)}</div>
            ${p.about ? `<p style="margin:10px 0 0;max-width:560px">${esc(p.about)}</p>` : ''}
          </div>
        </div>
        ${data.isOwn ? `<button class="btn-gradient" id="edit-profile-btn">Edit Profile</button>` : ''}
      </div>

      ${hasAnyLinks ? `
        <div class="card profile-links-card">
          ${activeReading.length > 0 ? `
            <div>
              <div class="profile-links-group__label">Reading Profiles</div>
              <div class="profile-links-list">
                ${activeReading.map((item) => `
                  <a href="${esc(links.reading[item.key])}" target="_blank" rel="noopener" class="profile-link-pill">
                    <span class="material-icons-round">${item.icon}</span>${esc(item.label)}
                  </a>
                `).join('')}
              </div>
            </div>
          ` : ''}

          ${activeSocial.length > 0 ? `
            <div>
              <div class="profile-links-group__label">Social Profiles</div>
              <div class="profile-links-list">
                ${activeSocial.map((item) => renderSocialPill(item, links.social[item.key])).join('')}
              </div>
            </div>
          ` : ''}

          ${activeWebsites.length > 0 ? `
            <div>
              <div class="profile-links-group__label">Websites</div>
              <div class="profile-links-list">
                ${activeWebsites.map((w) => `
                  <a href="${esc(w.url)}" target="_blank" rel="noopener" class="profile-link-pill profile-link-pill--web">
                    <span class="material-icons-round">language</span>${esc(w.label)}
                  </a>
                `).join('')}
              </div>
            </div>
          ` : ''}
        </div>
      ` : (data.isOwn ? `
        <div class="card" style="margin-bottom:22px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
          <div>
            <strong>Add your reading &amp; social links</strong>
            <div style="font-size:0.84rem;color:var(--text-muted)">Link your Goodreads, AO3, Wattpad, Webtoon, social profiles, or personal websites.</div>
          </div>
          <button class="btn-secondary" id="quick-add-links-btn">Add Links</button>
        </div>
      ` : '')}

      <!-- Favorite Books Showcase -->
      ${(favBooks.length > 0 || data.isOwn) ? `
        <div class="card" style="margin-bottom:22px">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">
            <h3 style="margin:0;display:flex;align-items:center;gap:8px"><span class="material-icons-round" style="color:var(--accent-green)">favorite</span>Favorite Books (${favBooks.length})</h3>
            ${data.isOwn ? `<button class="btn-secondary" id="add-fav-book-btn" style="padding:6px 14px;font-size:0.82rem"><span class="material-icons-round" style="font-size:16px">add</span>Feature a Book</button>` : ''}
          </div>
          ${favBooks.length === 0 ? `
            <p style="color:var(--text-muted);margin:0;font-size:0.9rem">Showcase your all-time favorite reads! Click <strong>Feature a Book</strong> to search and add covers.</p>
          ` : `
            <div class="fav-books-grid">
              ${favBooks.map((b) => `
                <div class="fav-book-card">
                  ${data.isOwn ? `<button type="button" class="fav-book-remove" data-id="${esc(b.id)}" title="Remove"><span class="material-icons-round" style="font-size:15px">close</span></button>` : ''}
                  ${b.infoLink
        ? `<a href="${esc(b.infoLink)}" target="_blank" rel="noopener"><img class="fav-book-card__cover" src="${esc(b.coverUrl || 'img/book-placeholder.svg')}" alt="${esc(b.title)}"></a>`
        : `<img class="fav-book-card__cover" src="${esc(b.coverUrl || 'img/book-placeholder.svg')}" alt="${esc(b.title)}">`}
                  <div class="fav-book-card__meta">
                    <div class="fav-book-card__title">${esc(b.title)}</div>
                    <div class="fav-book-card__author">${esc(b.author)}</div>
                  </div>
                </div>
              `).join('')}
            </div>
          `}
        </div>
      ` : ''}

      <!-- Favorite Authors Showcase -->
      ${(favAuthors.length > 0 || data.isOwn) ? `
        <div class="card" style="margin-bottom:22px">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">
            <h3 style="margin:0;display:flex;align-items:center;gap:8px"><span class="material-icons-round" style="color:var(--accent-cyan)">history_edu</span>Favorite Authors (${favAuthors.length})</h3>
            ${data.isOwn ? `<button class="btn-secondary" id="add-fav-author-btn" style="padding:6px 14px;font-size:0.82rem"><span class="material-icons-round" style="font-size:16px">add</span>Feature an Author</button>` : ''}
          </div>
          ${favAuthors.length === 0 ? `
            <p style="color:var(--text-muted);margin:0;font-size:0.9rem">Highlight the authors you love most so club members can discover your tastes.</p>
          ` : `
            <div class="fav-authors-list">
              ${favAuthors.map((a) => `
                <div class="fav-author-pill">
                  <span class="material-icons-round fav-author-pill__icon">edit_note</span>
                  <strong>${esc(a.name)}</strong>
                  ${a.note ? `<span class="fav-author-pill__note">${esc(a.note)}</span>` : ''}
                  ${data.isOwn ? `<button type="button" class="fav-author-remove" data-id="${esc(a.id)}" title="Remove"><span class="material-icons-round" style="font-size:16px">close</span></button>` : ''}
                </div>
              `).join('')}
            </div>
          `}
        </div>
      ` : ''}

      <div class="cards-grid" style="margin-bottom:24px">
        <div class="card">
          <h3 style="margin-top:0">Clubs (${data.clubs.length})</h3>
          ${data.clubs.length === 0 ? `<p style="color:var(--text-muted)">No clubs joined yet.</p>` : data.clubs.map((c) => `
            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border)">
              <div style="display:flex;align-items:center;gap:10px">
                ${renderClubIcon(c, 'sm')}
                <strong>${esc(c.clubName)}</strong>
              </div>
              <span class="badge ${c.role === 'admin' ? 'badge--admin' : (c.role === 'moderator' ? 'badge--mod' : 'badge--public')}">${esc(c.role)}</span>
            </div>
          `).join('')}
        </div>

        <div class="card">
          <h3 style="margin-top:0">Suggested Books (${data.suggestedBooks.length})</h3>
          ${data.suggestedBooks.length === 0 ? `<p style="color:var(--text-muted)">No books suggested yet.</p>` : data.suggestedBooks.map((b) => `
            <div style="padding:6px 0;border-bottom:1px solid var(--border)">
              <strong>${esc(b.bookTitle)}</strong> <span style="color:var(--text-muted);font-size:0.84rem">by ${esc(b.bookAuthor)}</span>
            </div>
          `).join('')}
        </div>
      </div>
    `;

    $app.querySelectorAll('.copy-discord-btn').forEach((btn) => {
      btn.onclick = () => {
        navigator.clipboard?.writeText(btn.dataset.handle);
        toast(`Copied Discord handle: ${btn.dataset.handle}`);
      };
    });

    if (data.isOwn) {
      const openEditProfileModal = () => {
        const existingWebsites = activeWebsites.length > 0 ? activeWebsites : [{ label: 'Website', url: '' }];
        const websiteRowHtml = (w = { label: '', url: '' }) => `
          <div class="website-input-row">
            <input type="text" class="web-label-input" value="${esc(w.label)}" placeholder="Label (e.g. Blog, Portfolio)">
            <input type="text" class="web-url-input" value="${esc(w.url)}" placeholder="https://example.com">
            <button type="button" class="btn-icon remove-web-row-btn" title="Remove"><span class="material-icons-round">close</span></button>
          </div>
        `;

        openModal('Edit Profile', `
          <form id="edit-profile-form" class="form-stack">
            <div class="field">
              <label>Display Preference</label>
              <select name="displayPreference">
                <option value="name" ${p.displayPreference === 'name' ? 'selected' : ''}>Show Real Name</option>
                <option value="username" ${p.displayPreference !== 'name' ? 'selected' : ''}>Show Username (@${esc(p.uidUsers)})</option>
              </select>
            </div>
            <div class="field-row">
              <div class="field"><label>First Name</label><input type="text" name="firstName" value="${esc(p.firstName)}"></div>
              <div class="field"><label>Last Name</label><input type="text" name="lastName" value="${esc(p.lastName)}"></div>
            </div>
            <div class="field"><label>Profile Picture</label><input type="file" name="profilepic" accept="image/*"></div>
            <div class="field"><label>Short Bio</label><textarea name="about" rows="3">${esc(p.about)}</textarea></div>

            <div class="edit-section-divider">
              <div class="edit-section-title"><span class="material-icons-round" style="font-size:18px;color:var(--accent-green)">auto_stories</span>Reading Site Profiles</div>
              <div class="field-row">
                ${READING_PLATFORMS.map((item) => `
                  <div class="field">
                    <label>${esc(item.label)}</label>
                    <input type="text" name="link_${item.key}" value="${esc(links.reading?.[item.key] || '')}" placeholder="${esc(item.placeholder)}">
                  </div>
                `).join('')}
              </div>
            </div>

            <div class="edit-section-divider">
              <div class="edit-section-title"><span class="material-icons-round" style="font-size:18px;color:var(--accent-cyan)">share</span>Social Profiles</div>
              <div class="field-row">
                ${SOCIAL_PLATFORMS.map((item) => `
                  <div class="field">
                    <label>${esc(item.label)}</label>
                    <input type="text" name="link_${item.key}" value="${esc(links.social?.[item.key] || '')}" placeholder="${esc(item.placeholder)}">
                  </div>
                `).join('')}
              </div>
            </div>

            <div class="edit-section-divider">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                <div class="edit-section-title" style="margin:0"><span class="material-icons-round" style="font-size:18px;color:var(--text-muted)">language</span>Websites (up to 5)</div>
                <button type="button" class="btn-secondary" id="add-website-row-btn" style="padding:4px 10px;font-size:0.78rem">+ Add Website</button>
              </div>
              <div id="websites-rows" class="form-stack" style="gap:8px">
                ${existingWebsites.map((w) => websiteRowHtml(w)).join('')}
              </div>
            </div>

            <button type="submit" class="btn-gradient">Save Changes</button>
          </form>
        `, (close) => {
          const rowsContainer = document.getElementById('websites-rows');
          const bindRemoveButtons = () => {
            rowsContainer.querySelectorAll('.remove-web-row-btn').forEach((btn) => {
              btn.onclick = () => btn.closest('.website-input-row').remove();
            });
          };
          bindRemoveButtons();

          document.getElementById('add-website-row-btn').onclick = () => {
            if (rowsContainer.querySelectorAll('.website-input-row').length >= 5) {
              toast('You can add up to 5 website links.', true);
              return;
            }
            rowsContainer.insertAdjacentHTML('beforeend', websiteRowHtml({ label: '', url: '' }));
            bindRemoveButtons();
          };

          document.getElementById('edit-profile-form').onsubmit = async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const websitesPayload = [];
            rowsContainer.querySelectorAll('.website-input-row').forEach((row) => {
              const url = row.querySelector('.web-url-input').value.trim();
              const label = row.querySelector('.web-label-input').value.trim();
              if (url !== '') {
                websitesPayload.push({ label: label || 'Website', url });
              }
            });
            fd.set('websitesJson', JSON.stringify(websitesPayload));
            try {
              const res = await api('profile_update', { method: 'POST', body: fd, isFormData: true });
              applyBootstrap(res);
              close();
              toast('Profile updated!');
              renderProfileView();
            } catch (err) { toast(err.message, true); }
          };
        });
      };

      document.getElementById('edit-profile-btn').onclick = openEditProfileModal;
      const quickBtn = document.getElementById('quick-add-links-btn');
      if (quickBtn) quickBtn.onclick = openEditProfileModal;

      // Favorite Books handlers
      $app.querySelectorAll('.fav-book-remove').forEach((btn) => {
        btn.onclick = async () => {
          try {
            await api('profile_remove_fav_book', { method: 'POST', body: { id: btn.dataset.id } });
            toast('Removed from favorite books');
            renderProfileView();
          } catch (err) { toast(err.message, true); }
        };
      });

      const addFavBookBtn = document.getElementById('add-fav-book-btn');
      if (addFavBookBtn) {
        addFavBookBtn.onclick = () => {
          openModal('Feature a Favorite Book', `
            <div class="book-search-box" style="margin-bottom:14px">
              <label style="font-size:0.83rem;font-weight:600;color:var(--text-muted)">Search for a book (auto-fills cover art &amp; author)</label>
              <div class="book-search-row">
                <input type="text" id="fav-book-search-input" placeholder="e.g. The Name of the Wind, Pride and Prejudice...">
                <button type="button" class="btn-gradient" id="fav-book-search-btn" style="padding:8px 16px;font-size:0.86rem">Search</button>
              </div>
              <div id="fav-book-search-status" style="font-size:0.8rem;color:var(--text-muted)"></div>
              <div id="fav-book-search-results" class="book-search-results hidden"></div>
            </div>
            <form id="fav-book-form" class="form-stack">
              <input type="hidden" name="coverUrl" id="fav-book-cover-url" value="">
              <input type="hidden" name="infoLink" id="fav-book-info-link" value="">
              <div class="field"><label>Book Title</label><input type="text" name="title" id="fav-book-title" required></div>
              <div class="field"><label>Author</label><input type="text" name="author" id="fav-book-author" required></div>
              <div class="field">
                <label>Cover Art</label>
                <div class="book-cover-preview-row">
                  <img id="fav-book-cover-preview" src="img/book-placeholder.svg" alt="">
                  <div>
                    <label class="btn-secondary" style="cursor:pointer;padding:6px 12px;font-size:0.82rem">
                      <span class="material-icons-round" style="font-size:16px">upload</span>Upload Cover
                      <input type="file" name="coverFile" id="fav-book-cover-file" accept="image/*" class="hidden">
                    </label>
                    <div style="font-size:0.78rem;color:var(--text-muted);margin-top:4px">Search above or upload a custom cover image.</div>
                  </div>
                </div>
              </div>
              <button type="submit" class="btn-gradient">Add to Profile</button>
            </form>
          `, (close) => {
            const sInput = document.getElementById('fav-book-search-input');
            const sBtn = document.getElementById('fav-book-search-btn');
            const sStatus = document.getElementById('fav-book-search-status');
            const sResults = document.getElementById('fav-book-search-results');
            const cUrl = document.getElementById('fav-book-cover-url');
            const cLink = document.getElementById('fav-book-info-link');
            const cPrev = document.getElementById('fav-book-cover-preview');
            const cFile = document.getElementById('fav-book-cover-file');
            const tIn = document.getElementById('fav-book-title');
            const aIn = document.getElementById('fav-book-author');
            let cache = [];
            let timer = null;

            const runSearch = async () => {
              const q = sInput.value.trim();
              if (q.length < 2) return;
              sStatus.textContent = 'Searching books...';
              sResults.classList.add('hidden');
              try {
                const res = await api(`book_search&q=${encodeURIComponent(q)}`);
                cache = res.results || [];
                if (cache.length === 0) {
                  sStatus.textContent = 'No matches found. You can enter the title & author manually.';
                  return;
                }
                sStatus.textContent = `Found ${cache.length} results — click one to fill:`;
                sResults.innerHTML = cache.map((item, idx) => `
                  <button type="button" class="book-search-item" data-idx="${idx}">
                    <img src="${esc(item.coverUrl || 'img/book-placeholder.svg')}" alt="">
                    <div style="min-width:0;flex:1">
                      <div style="font-weight:700;font-size:0.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(item.title)}</div>
                      <div style="font-size:0.8rem;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(item.author)}${item.year ? ` (${esc(item.year)})` : ''}</div>
                    </div>
                  </button>
                `).join('');
                sResults.classList.remove('hidden');
                sResults.querySelectorAll('.book-search-item').forEach((btn) => {
                  btn.onclick = () => {
                    const picked = cache[Number(btn.dataset.idx)];
                    if (!picked) return;
                    tIn.value = picked.title;
                    aIn.value = picked.author;
                    cLink.value = picked.infoLink || '';
                    cFile.value = '';
                    cUrl.value = picked.coverUrl || '';
                    cPrev.src = picked.coverUrl || 'img/book-placeholder.svg';
                    sResults.classList.add('hidden');
                    sStatus.textContent = `Selected "${picked.title}"`;
                  };
                });
              } catch (_) {
                sStatus.textContent = 'Search failed. You can enter the book details manually.';
              }
            };

            sBtn.onclick = runSearch;
            sInput.addEventListener('keydown', (e) => {
              if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); runSearch(); }
            });
            sInput.addEventListener('input', () => {
              clearTimeout(timer);
              if (sInput.value.trim().length >= 3) timer = setTimeout(runSearch, 450);
            });
            cFile.onchange = (e) => {
              const f = e.target.files[0];
              if (f) { cUrl.value = ''; cPrev.src = URL.createObjectURL(f); }
            };

            document.getElementById('fav-book-form').onsubmit = async (e) => {
              e.preventDefault();
              try {
                await api('profile_add_fav_book', { method: 'POST', body: new FormData(e.target), isFormData: true });
                close();
                toast('Added to your favorite books!');
                renderProfileView();
              } catch (err) { toast(err.message, true); }
            };
          });
        };
      }

      // Favorite Authors handlers
      $app.querySelectorAll('.fav-author-remove').forEach((btn) => {
        btn.onclick = async () => {
          try {
            await api('profile_remove_fav_author', { method: 'POST', body: { id: btn.dataset.id } });
            toast('Removed from favorite authors');
            renderProfileView();
          } catch (err) { toast(err.message, true); }
        };
      });

      const addFavAuthorBtn = document.getElementById('add-fav-author-btn');
      if (addFavAuthorBtn) {
        addFavAuthorBtn.onclick = () => {
          openModal('Feature a Favorite Author', `
            <form id="fav-author-form" class="form-stack">
              <div class="field"><label>Author Name</label><input type="text" name="name" placeholder="e.g. Brandon Sanderson, Agatha Christie" maxlength="100" required></div>
              <div class="field"><label>Genre or Favorite Series (optional)</label><input type="text" name="note" placeholder="e.g. Fantasy, Cosmere, Mystery" maxlength="60"></div>
              <button type="submit" class="btn-gradient">Add Author</button>
            </form>
          `, (close) => {
            document.getElementById('fav-author-form').onsubmit = async (e) => {
              e.preventDefault();
              const fd = new FormData(e.target);
              try {
                await api('profile_add_fav_author', {
                  method: 'POST',
                  body: { name: fd.get('name'), note: fd.get('note') },
                });
                close();
                toast('Added to your favorite authors!');
                renderProfileView();
              } catch (err) { toast(err.message, true); }
            };
          });
        };
      }
    }
  }

  async function renderNotificationsView() {
    $app.innerHTML = `<div class="empty-state">Loading notifications...</div>`;
    const data = await api('notifications_list');

    $app.innerHTML = `
      <div class="page-header">
        <div>
          <h2 class="page-title">Notifications</h2>
          <p class="page-subtitle">Stay up to date with replies, likes, and club activity.</p>
        </div>
        <button class="btn-secondary" id="mark-all-read-btn">Mark All as Read</button>
      </div>
      <div class="card">
        ${data.notifications.length === 0 ? `<div class="empty-state">All caught up!</div>` : data.notifications.map((n) => `
          <div style="display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--border);opacity:${n.unread ? '1' : '0.6'}">
            <img class="avatar avatar--sm" src="${esc(n.fromAvatar)}" alt="">
            <div style="flex:1">
              <strong>${esc(n.fromName)}</strong> ${esc(n.message)}
            </div>
            ${n.unread ? `<span class="badge badge--active">New</span>` : ''}
          </div>
        `).join('')}
      </div>
    `;

    document.getElementById('mark-all-read-btn').onclick = async () => {
      await api('notifications_mark_read', { method: 'POST' });
      state.unreadNotifications = 0;
      renderChrome();
      toast('All notifications marked as read');
      renderNotificationsView();
    };
  }

  async function renderRoute() {
    clearActiveTimers();
    const { view, param } = getRoute();

    if (!state.authenticated) {
      renderChrome();
      return renderAuthView();
    }

    if (state.user && state.user.onboardingComplete !== 1) {
      renderChrome();
      return renderOnboardingView();
    }

    renderChrome();

    try {
      switch (view) {
        case 'onboarding': return renderOnboardingView();
        case 'stream': return await renderStreamView();
        case 'feed': return await renderAllClubsFeedView();
        case 'library': return await renderLibraryView();
        case 'discussions': return await renderDiscussionsView(param);
        case 'calendar': return await renderCalendarView();
        case 'club': return await renderClubProfileView();
        case 'clubs': return await renderClubsDirectoryView();
        case 'profile': return await renderProfileView(param);
        case 'notifications': return await renderNotificationsView();
        default: return state.activeClub ? await renderStreamView() : await renderClubsDirectoryView();
      }
    } catch (err) {
      toast(err.message, true);
      $app.innerHTML = `<div class="card empty-state">${esc(err.message)}</div>`;
    }
  }

  async function init() {
    try {
      const data = await api('bootstrap');
      applyBootstrap(data);
      if (!window.location.hash) {
        if (!state.authenticated) window.location.hash = '#/auth';
        else if (!state.user.onboardingComplete) window.location.hash = '#/onboarding';
        else if (!state.activeClub) window.location.hash = '#/clubs';
        else window.location.hash = '#/stream';
      } else {
        renderRoute();
      }
    } catch (err) {
      $app.innerHTML = `<div class="card empty-state">Failed to load app: ${esc(err.message)}</div>`;
    }
  }

  window.addEventListener('hashchange', renderRoute);
  init();
})();
