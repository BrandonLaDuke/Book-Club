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
          ${navLink('club', 'groups', 'Club Profile')}
        </div>
      ` : ''}

      <div class="nav-group">
        <div class="nav-group__label">Account</div>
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
        ${state.userClubs.length > 1 ? `<select id="mobile-club-select" class="club-switcher-select" style="background:var(--surface-2);color:var(--text);border:1px solid var(--border);border-radius:8px;padding:5px 8px;max-width:150px">${clubOptions}</select>` : ''}
        <a href="#/profile"><img class="avatar avatar--sm" src="${esc(state.user.profilepic)}" alt=""></a>
      </div>
    `;

    $mobileBottom.innerHTML = `
      <a href="#/stream" class="${view === 'stream' ? 'active' : ''}"><span class="material-icons-round">dynamic_feed</span>Stream</a>
      <a href="#/library" class="${view === 'library' ? 'active' : ''}"><span class="material-icons-round">local_library</span>Library</a>
      <a href="#/discussions" class="${view === 'discussions' ? 'active' : ''}"><span class="material-icons-round">forum</span>Board</a>
      <a href="#/club" class="${view === 'club' ? 'active' : ''}"><span class="material-icons-round">groups</span>Club</a>
      <a href="#/clubs" class="${view === 'clubs' ? 'active' : ''}"><span class="material-icons-round">explore</span>Clubs</a>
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
        <div class="auth-layout">
          <div class="auth-hero">
            <span class="badge badge--active" style="margin-bottom:14px">Book Club Community</span>
            <h1>Read together, <span class="gradient-text">your way.</span></h1>
            <p>Create your own public or private book club, track reading goals, share updates in the club stream, and spark conversations on the discussion board.</p>
            <div class="auth-features">
              <div class="auth-feature"><span class="material-icons-round">groups</span>Public &amp; Private Clubs</div>
              <div class="auth-feature"><span class="material-icons-round">local_library</span>Shared Club Library</div>
              <div class="auth-feature"><span class="material-icons-round">forum</span>Discussion Boards</div>
              <div class="auth-feature"><span class="material-icons-round">hub</span>Optional Discord Integration</div>
            </div>
          </div>

          <div class="card card--gradient-border">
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

  async function renderStreamView() {
    if (!state.activeClub) return navigate('#/clubs');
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
          <p class="page-subtitle">Share reading updates, quotes, and moments with your club.</p>
        </div>
        ${club.discordInviteUrl ? `<a href="${esc(club.discordInviteUrl)}" target="_blank" rel="noopener" class="btn-discord"><span class="material-icons-round">headset_mic</span>Join Club Discord</a>` : ''}
      </div>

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

          ${data.posts.length === 0 ? `<div class="card empty-state">No posts in this club yet. Start the conversation above!</div>` : data.posts.map((p) => `
            <article class="card post-card" data-post-id="${p.postId}">
              <div class="post-card__head">
                <img class="avatar" src="${esc(p.authorAvatar)}" alt="" onclick="window.location.hash='#/profile/${esc(p.uidUsers)}'" style="cursor:pointer">
                <div style="flex:1">
                  <div class="post-card__author" onclick="window.location.hash='#/profile/${esc(p.uidUsers)}'">${esc(p.authorName)}</div>
                  <div class="post-card__time">${formatDate(p.timeStamp)}</div>
                </div>
                ${p.isOwner ? `
                  <button class="btn-icon edit-post-btn" data-id="${p.postId}" data-text="${esc(p.postText)}" title="Edit"><span class="material-icons-round">edit</span></button>
                  <button class="btn-icon delete-post-btn" data-id="${p.postId}" title="Delete"><span class="material-icons-round">delete</span></button>
                ` : ''}
              </div>
              ${p.postText ? `<p class="post-card__body">${esc(p.postText)}</p>` : ''}
              ${p.postImg ? `<img class="post-card__img" src="${esc(p.postImg)}" alt="">` : ''}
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
                    <img class="avatar avatar--sm" src="${esc(c.authorAvatar)}" alt="">
                    <div>
                      <strong style="font-size:0.84rem">${esc(c.authorName)}</strong>
                      <div style="font-size:0.88rem">${esc(c.commentText)}</div>
                    </div>
                  </div>
                `).join('')}
                <form class="comment-form" data-id="${p.postId}">
                  <input type="text" name="commentText" placeholder="Write a comment..." required>
                  <button type="submit" class="btn-secondary">Send</button>
                </form>
              </div>
            </article>
          `).join('')}
        </div>

        <div class="stream-col">
          <div class="card card--gradient-border">
            <span class="badge badge--active" style="margin-bottom:10px">Currently Reading</span>
            ${cur ? `
              <div style="display:flex;gap:14px;align-items:center">
                <img src="${esc(cur.coverArtURL || 'img/books.jpg')}" style="width:74px;height:110px;object-fit:cover;border-radius:8px" alt="">
                <div>
                  <h4 style="margin:0 0 4px">${esc(cur.bookTitle)}</h4>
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
                <img src="${esc(next.coverArtURL || 'img/books.jpg')}" style="width:56px;height:84px;object-fit:cover;border-radius:6px" alt="">
                <div>
                  <div style="font-weight:700">${esc(next.bookTitle)}</div>
                  <div style="font-size:0.82rem;color:var(--text-muted)">by ${esc(next.bookAuthor)}</div>
                </div>
              </div>
            </div>
          ` : ''}

          ${club.discordServerId ? `
            <div class="card" style="padding:0;overflow:hidden">
              <iframe src="https://discord.com/widget?id=${encodeURIComponent(club.discordServerId)}&theme=dark" width="100%" height="360" allowtransparency="true" frameborder="0" sandbox="allow-popups allow-popups-to-escape-sandbox allow-same-origin allow-scripts"></iframe>
            </div>
          ` : ''}
        </div>
      </div>
    `;

    document.getElementById('post-composer-form').onsubmit = async (e) => {
      e.preventDefault();
      const postText = new FormData(e.target).get('postText');
      try {
        await api('post_create', { method: 'POST', body: { postText } });
        toast('Posted to club stream!');
        renderStreamView();
      } catch (err) { toast(err.message, true); }
    };

    $app.querySelectorAll('.like-btn').forEach((btn) => {
      btn.onclick = async () => {
        try {
          const res = await api('post_toggle_like', { method: 'POST', body: { postId: Number(btn.dataset.id) } });
          btn.classList.toggle('liked', res.liked);
          btn.querySelector('.like-count').textContent = res.likeCount;
        } catch (err) { toast(err.message, true); }
      };
    });

    $app.querySelectorAll('.comment-form').forEach((form) => {
      form.onsubmit = async (e) => {
        e.preventDefault();
        const text = form.querySelector('input').value.trim();
        if (!text) return;
        try {
          await api('post_comment', { method: 'POST', body: { postId: Number(form.dataset.id), commentText: text } });
          renderStreamView();
        } catch (err) { toast(err.message, true); }
      };
    });

    $app.querySelectorAll('.delete-post-btn').forEach((btn) => {
      btn.onclick = async () => {
        if (!confirm('Delete this post?')) return;
        await api('post_delete', { method: 'POST', body: { postId: Number(btn.dataset.id) } });
        toast('Post deleted');
        renderStreamView();
      };
    });

    $app.querySelectorAll('.edit-post-btn').forEach((btn) => {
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
            renderStreamView();
          };
        });
      };
    });
  }

  async function renderLibraryView() {
    if (!state.activeClub) return navigate('#/clubs');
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
          <img class="book-tile__cover open-book-btn" data-id="${b.bookId}" src="${esc(b.coverArtURL || 'img/books.jpg')}" alt="">
          <div class="book-tile__info">
            <div class="book-tile__title open-book-btn" data-id="${b.bookId}">${esc(b.bookTitle)}</div>
            <div class="book-tile__author">by ${esc(b.bookAuthor)}</div>
            <div style="font-size:0.76rem;color:var(--text-muted)">Suggested by ${esc(b.suggestedByName)}</div>
            ${b.avgRating > 0 ? `<div class="stars-row" style="font-size:0.85rem">★ ${b.avgRating}</div>` : ''}
            ${showSuggestionActions && inPoll ? `<span class="badge badge--active" style="align-self:flex-start;margin-top:6px">In Active Vote</span>` : ''}
            ${showSuggestionActions && !inPoll && (b.isSuggester || data.isAdmin) ? `<button class="btn-danger remove-suggestion-btn" data-id="${b.bookId}" style="margin-top:8px;padding:5px 10px;font-size:0.76rem;align-self:flex-start">Remove</button>` : ''}
            ${showStart && data.isAdmin ? `<button class="btn-gradient start-book-btn" data-id="${b.bookId}" style="margin-top:8px;padding:6px 12px;font-size:0.8rem">Start Reading</button>` : ''}
          </div>
        </div>
      `;
    };

    $app.innerHTML = `
      <div class="page-header">
        <div>
          <h2 class="page-title">${esc(state.activeClub.clubName)} Library</h2>
          <p class="page-subtitle">Suggest books for voting, vote on the next read, and track your club's queue.</p>
        </div>
        <button class="btn-gradient" id="add-book-modal-btn"><span class="material-icons-round">add</span>Suggest a Book</button>
      </div>

      ${cur ? `
        <div class="card card--gradient-border currently-reading-hero">
          <img class="book-cover-lg open-book-btn" data-id="${cur.bookId}" src="${esc(cur.coverArtURL || 'img/books.jpg')}" alt="" style="cursor:pointer">
          <div style="flex:1">
            <span class="badge badge--active" style="margin-bottom:8px">Currently Reading</span>
            <h3 style="margin:0 0 4px;font-size:1.45rem;cursor:pointer" class="open-book-btn" data-id="${cur.bookId}">${esc(cur.bookTitle)}</h3>
            <div style="color:var(--text-muted);margin-bottom:10px">by ${esc(cur.bookAuthor)} &bull; Suggested by ${esc(cur.suggestedByName)}</div>
            <div style="margin-bottom:12px"><strong>Current Goal:</strong> ${esc(goalText)}</div>
            <div style="display:flex;flex-wrap:wrap;gap:10px">
              <button class="btn-secondary" id="update-goal-btn" data-id="${cur.bookId}">Update Reading Goal</button>
              <button class="btn-gradient open-book-btn" data-id="${cur.bookId}">Ratings &amp; Comments</button>
            </div>
          </div>
        </div>
      ` : ''}

      <!-- Reading Queue Section -->
      <div class="section-head-row">
        <h3>Reading Queue (${data.queue.length})</h3>
        ${!activePoll ? `<button class="btn-gradient initiate-vote-btn" style="padding:7px 16px;font-size:0.85rem"><span class="material-icons-round" style="font-size:18px">how_to_vote</span>Initiate Vote for Next Book</button>` : `<span class="badge badge--active">Vote Currently Open</span>`}
      </div>
      ${data.queue.length === 0 ? `<div class="card empty-state">No books in the queue yet. Suggest books below and start a vote to pick your next read!</div>` : `<div class="books-grid">${data.queue.map((b) => bookCard(b, { showStart: true })).join('')}</div>`}

      <!-- Voting & Suggestions Section -->
      <div class="section-head-row" style="margin-top:32px">
        <h3>Voting &amp; Book Suggestions (${suggestions.length})</h3>
        ${!activePoll && suggestions.length > 0 ? `<button class="btn-secondary initiate-vote-btn" style="padding:7px 14px;font-size:0.84rem"><span class="material-icons-round" style="font-size:17px">timer</span>Start Timed Vote</button>` : ''}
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

      <!-- Finished Books -->
      <div class="section-head-row" style="margin-top:32px">
        <h3>Finished Books (${data.finished.length})</h3>
      </div>
      ${data.finished.length === 0 ? `<div class="card empty-state">Finished books will appear here.</div>` : `<div class="books-grid">${data.finished.map((b) => bookCard(b)).join('')}</div>`}
    `;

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
                  <img src="${esc(b.coverArtURL || 'img/books.jpg')}" alt="">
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
            renderLibraryView();
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    $app.querySelectorAll('.initiate-vote-btn').forEach((btn) => {
      btn.onclick = openStartVoteModal;
    });

    $app.querySelectorAll('.remove-suggestion-btn').forEach((btn) => {
      btn.onclick = async () => {
        if (!confirm('Remove this book suggestion?')) return;
        try {
          await api('book_remove_suggestion', { method: 'POST', body: { bookId: Number(btn.dataset.id) } });
          toast('Suggestion removed');
          renderLibraryView();
        } catch (err) { toast(err.message, true); }
      };
    });

    document.getElementById('add-book-modal-btn').onclick = () => {
      openModal('Suggest a Book for Voting', `
        <div class="book-search-box" style="margin-bottom:16px">
          <label style="font-size:0.83rem;font-weight:600;color:var(--text-muted)">Search by Title, Author, or ISBN (auto-fills cover &amp; details)</label>
          <div class="book-search-row">
            <input type="text" id="book-search-input" placeholder="e.g. Dune, Project Hail Mary, The Hobbit...">
            <button type="button" class="btn-gradient" id="book-search-btn" style="padding:8px 16px;font-size:0.86rem">Search</button>
          </div>
          <div id="book-search-status" style="font-size:0.8rem;color:var(--text-muted)"></div>
          <div id="book-search-results" class="book-search-results hidden"></div>
        </div>

        <form id="add-book-form" class="form-stack">
          <input type="hidden" name="coverArtUrl" id="book-cover-url-input" value="">
          <div class="field"><label>Book Title</label><input type="text" name="bookTitle" id="book-title-input" required></div>
          <div class="field"><label>Author</label><input type="text" name="bookAuthor" id="book-author-input" required></div>
          <div class="field">
            <label>Cover Art</label>
            <div class="book-cover-preview-row">
              <img id="book-cover-preview" src="img/books.jpg" alt="Cover preview">
              <div style="flex:1;display:flex;flex-direction:column;gap:6px">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                  <label class="btn-secondary" style="cursor:pointer;padding:6px 12px;font-size:0.82rem">
                    <span class="material-icons-round" style="font-size:16px">upload</span>Upload Custom Cover
                    <input type="file" name="coverArt" id="book-cover-file" accept="image/*" class="hidden">
                  </label>
                  <button type="button" class="btn-secondary" id="book-cover-clear" style="padding:6px 12px;font-size:0.82rem">Reset</button>
                </div>
                <div id="book-cover-hint" style="font-size:0.78rem;color:var(--text-muted)">Search above to fetch cover art automatically, or upload your own.</div>
              </div>
            </div>
          </div>
          <div class="field"><label>Where to Buy / Info URL (optional)</label><input type="url" name="whereToBuy" id="book-buy-input" placeholder="https://..."></div>
          <div class="field"><label>Short Summary (optional)</label><textarea name="bookDescription" id="book-desc-input" rows="3"></textarea></div>
          <button type="submit" class="btn-gradient">Submit Book to Voting Section</button>
        </form>
      `, (close) => {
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
                <img src="${esc(item.coverUrl || 'img/books.jpg')}" alt="">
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
                  coverPreview.src = 'img/books.jpg';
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
          coverPreview.src = 'img/books.jpg';
          coverHint.textContent = 'Reset to default cover.';
        };

        document.getElementById('add-book-form').onsubmit = async (e) => {
          e.preventDefault();
          try {
            await api('book_add', { method: 'POST', body: new FormData(e.target), isFormData: true });
            close();
            toast('Book submitted to the Voting section!');
            renderLibraryView();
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
            <button type="submit" class="btn-gradient">Save Goal</button>
          </form>
        `, (close) => {
          document.getElementById('goal-form').onsubmit = async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            await api('book_update_goal', {
              method: 'POST',
              body: { bookId: Number(goalBtn.dataset.id), goalType: fd.get('goalType'), goalValue: fd.get('goalValue') },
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
          <img src="${esc(b.coverArtURL || 'img/books.jpg')}" style="width:96px;height:142px;object-fit:cover;border-radius:8px;flex-shrink:0" alt="">
          <div>
            <div style="color:var(--text-muted);margin-bottom:6px">by ${esc(b.bookAuthor)}</div>
            <div style="margin-bottom:8px">Average Rating: <strong>★ ${b.avgRating || 'No ratings yet'}</strong></div>
            <div>Your Rating: <span id="book-star-picker">${starsHtml}</span></div>
            ${b.whereToBuy ? `<a href="${esc(b.whereToBuy)}" target="_blank" rel="noopener" class="btn-secondary" style="margin-top:10px;font-size:0.8rem">Get Book</a>` : ''}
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

  async function renderDiscussionsView(threadId = null) {
    if (!state.activeClub) return navigate('#/clubs');
    if (threadId) {
      return renderDiscussionDetail(Number(threadId));
    }

    $app.innerHTML = `<div class="empty-state">Loading discussion board...</div>`;
    const data = await api('discussions_list');

    $app.innerHTML = `
      <div class="page-header">
        <div>
          <h2 class="page-title">${esc(state.activeClub.clubName)} Discussion Board</h2>
          <p class="page-subtitle">Deep-dive chapter threads, book nominations, and club polls.</p>
        </div>
        <button class="btn-gradient" id="new-thread-btn"><span class="material-icons-round">add_comment</span>New Topic</button>
      </div>

      ${data.threads.length === 0 ? `
        <div class="card empty-state">No discussion topics yet. Start the first thread for your club!</div>
      ` : `
        <div class="thread-list">
          ${data.threads.map((t) => `
            <div class="thread-row" data-id="${t.threadId}">
              <div style="display:flex;align-items:center;gap:14px;min-width:0">
                <img class="avatar" src="${esc(t.authorAvatar)}" alt="">
                <div style="min-width:0">
                  <div class="thread-row__title">${esc(t.title)}</div>
                  <div class="thread-row__meta">Started by ${esc(t.authorName)} &bull; ${formatDate(t.createdAt)}</div>
                </div>
              </div>
              <div class="thread-replies-pill">${t.replyCount} ${t.replyCount === 1 ? 'reply' : 'replies'}</div>
            </div>
          `).join('')}
        </div>
      `}
    `;

    document.getElementById('new-thread-btn').onclick = () => {
      openModal('Start a New Discussion Topic', `
        <form id="new-thread-form" class="form-stack">
          <div class="field"><label>Topic Title</label><input type="text" name="title" placeholder="e.g. Chapter 4-6 Theories &amp; Thoughts" required></div>
          <div class="field"><label>Discussion Body</label><textarea name="body" rows="5" placeholder="Kick off the conversation..." required></textarea></div>
          <button type="submit" class="btn-gradient">Publish Topic</button>
        </form>
      `, (close) => {
        document.getElementById('new-thread-form').onsubmit = async (e) => {
          e.preventDefault();
          const fd = new FormData(e.target);
          try {
            const res = await api('discussion_create', {
              method: 'POST',
              body: { title: fd.get('title'), body: fd.get('body') },
            });
            close();
            toast('Discussion topic created!');
            navigate(`#/discussions/${res.threadId}`);
          } catch (err) { toast(err.message, true); }
        };
      });
    };

    $app.querySelectorAll('.thread-row').forEach((row) => {
      row.onclick = () => navigate(`#/discussions/${row.dataset.id}`);
    });
  }

  async function renderDiscussionDetail(threadId) {
    $app.innerHTML = `<div class="empty-state">Loading topic...</div>`;
    const data = await api(`discussion_detail&threadId=${threadId}`);
    const t = data.thread;

    $app.innerHTML = `
      <div style="margin-bottom:14px">
        <a href="#/discussions" class="btn-secondary"><span class="material-icons-round" style="font-size:18px">arrow_back</span>Back to Board</a>
      </div>

      <div class="card card--gradient-border" style="margin-bottom:18px">
        <div class="post-card__head">
          <img class="avatar" src="${esc(t.authorAvatar)}" alt="">
          <div style="flex:1">
            <h2 style="margin:0 0 2px;font-size:1.35rem">${esc(t.title)}</h2>
            <div class="post-card__time">by ${esc(t.authorName)} &bull; ${formatDate(t.createdAt)}</div>
          </div>
          ${t.canDelete ? `<button class="btn-danger" id="delete-thread-btn">Delete Topic</button>` : ''}
        </div>
        <p class="post-card__body" style="margin-bottom:0">${esc(t.body)}</p>
      </div>

      <h3 style="margin:18px 0 12px">Replies (${data.replies.length})</h3>
      <div class="form-stack" style="margin-bottom:18px">
        ${data.replies.length === 0 ? `<div class="card empty-state">No replies yet. Be the first to respond!</div>` : data.replies.map((r) => `
          <div class="card" style="padding:14px 16px">
            <div class="post-card__head" style="margin-bottom:8px">
              <img class="avatar avatar--sm" src="${esc(r.authorAvatar)}" alt="">
              <div>
                <strong style="font-size:0.9rem">${esc(r.authorName)}</strong>
                <div class="post-card__time">${formatDate(r.createdAt)}</div>
              </div>
            </div>
            <p class="post-card__body" style="margin:0">${esc(r.body)}</p>
          </div>
        `).join('')}
      </div>

      <div class="card">
        <form id="reply-form" class="form-stack">
          <div class="field">
            <label>Add a Reply</label>
            <textarea name="body" rows="3" placeholder="Share your response..." required></textarea>
          </div>
          <button type="submit" class="btn-gradient" style="align-self:flex-start">Post Reply</button>
        </form>
      </div>
    `;

    const delBtn = document.getElementById('delete-thread-btn');
    if (delBtn) {
      delBtn.onclick = async () => {
        if (!confirm('Delete this discussion topic and all replies?')) return;
        await api('discussion_delete', { method: 'POST', body: { threadId } });
        toast('Topic deleted');
        navigate('#/discussions');
      };
    }

    document.getElementById('reply-form').onsubmit = async (e) => {
      e.preventDefault();
      const body = new FormData(e.target).get('body');
      try {
        await api('discussion_reply', { method: 'POST', body: { threadId, body } });
        toast('Reply posted!');
        renderDiscussionDetail(threadId);
      } catch (err) { toast(err.message, true); }
    };
  }

  async function renderClubProfileView() {
    if (!state.activeClub) return navigate('#/clubs');
    $app.innerHTML = `<div class="empty-state">Loading club profile...</div>`;
    const data = await api('club_profile');
    const c = data.club;
    const pendingCount = (data.pendingRequests || []).length;
    const adminCount = (data.members || []).filter((m) => m.role === 'admin').length;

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

    $app.innerHTML = `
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
          ${data.isAdmin ? `
            <button class="btn-secondary" id="toggle-admin-settings-btn">
              <span class="material-icons-round" style="font-size:18px">settings</span>
              <span>Admin Settings</span>
              ${pendingCount > 0 ? `<span class="nav-badge" style="margin-left:4px">${pendingCount}</span>` : ''}
            </button>
          ` : (data.isStaff && pendingCount > 0 ? `
            <button class="btn-secondary" id="toggle-mod-requests-btn">
              <span class="material-icons-round" style="font-size:18px">person_add</span>
              <span>Join Requests</span>
              <span class="nav-badge" style="margin-left:4px">${pendingCount}</span>
            </button>
          ` : '')}
          <button class="btn-danger" id="leave-club-btn">Leave Club</button>
        </div>
      </div>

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
            <div style="padding-top:8px;border-top:1px solid var(--border)">
              <strong style="font-size:0.9rem">Optional Discord Integration</strong>
              <p style="font-size:0.8rem;color:var(--text-muted);margin:4px 0 10px">Leave blank if this club does not use Discord.</p>
              <div class="field-row">
                <div class="field"><label>Discord Invite Link</label><input type="url" name="discordInviteUrl" value="${esc(c.discordInviteUrl)}" placeholder="https://discord.gg/..."></div>
                <div class="field"><label>Discord Server ID (for live widget)</label><input type="text" name="discordServerId" value="${esc(c.discordServerId)}" placeholder="e.g. 671506431072632842"></div>
              </div>
              <div class="field" style="margin-top:10px"><label>Discord Webhook URL (for book &amp; discussion alerts)</label><input type="url" name="discordWebhookUrl" value="${esc(c.discordWebhookUrl)}" placeholder="https://discord.com/api/webhooks/..."></div>
            </div>
            <button type="submit" class="btn-gradient" style="align-self:flex-start">Save Club Settings</button>
          </form>

          ${pendingRequestsHtml}
        </div>
      ` : (data.isStaff && pendingCount > 0 ? `
        <div class="card hidden" id="club-mod-panel" style="margin-bottom:22px">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <h3 style="margin:0">Moderator Tools</h3>
            <button type="button" class="btn-icon" id="close-mod-panel-btn" title="Hide"><span class="material-icons-round">expand_less</span></button>
          </div>
          ${pendingRequestsHtml}
        </div>
      ` : '')}

      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">
          <h3 style="margin:0">Members (${data.members.length})</h3>
          ${data.isAdmin ? `<span style="font-size:0.8rem;color:var(--text-muted)">Admins can promote members to Moderator or Admin below</span>` : ''}
        </div>
        <div class="members-grid">
          ${data.members.map((m) => {
            const isSelf = Number(m.idUsers) === Number(data.currentUserId);
            const canEditRole = data.isAdmin && !(isSelf && m.role === 'admin' && adminCount <= 1);
            return `
              <div class="member-card member-card--manage" onclick="window.location.hash='#/profile/${esc(m.uidUsers)}'">
                <div class="member-card__info">
                  <img class="avatar" src="${esc(m.profilepic)}" alt="">
                  <div style="min-width:0">
                    <div style="font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(m.displayName)}</div>
                    <div style="font-size:0.78rem;color:var(--text-muted)">@${esc(m.uidUsers)}</div>
                    ${roleBadgeHtml(m.role)}
                  </div>
                </div>
                ${canEditRole ? `
                  <select class="member-role-select" data-user-id="${m.idUsers}" data-name="${esc(m.displayName)}" onclick="event.stopPropagation()" aria-label="Role for ${esc(m.displayName)}">
                    <option value="member" ${m.role === 'member' ? 'selected' : ''}>Member</option>
                    <option value="moderator" ${m.role === 'moderator' ? 'selected' : ''}>Moderator</option>
                    <option value="admin" ${m.role === 'admin' ? 'selected' : ''}>Admin</option>
                  </select>
                ` : ''}
              </div>
            `;
          }).join('')}
        </div>
      </div>
    `;

    document.getElementById('leave-club-btn').onclick = async () => {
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
      document.getElementById('club-settings-form').onsubmit = async (e) => {
        e.preventDefault();
        try {
          const res = await api('club_update', {
            method: 'POST',
            body: new FormData(e.target),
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

      bindJoinRequestButtons();
    } else if (data.isStaff && pendingCount > 0) {
      const modPanel = document.getElementById('club-mod-panel');
      document.getElementById('toggle-mod-requests-btn').onclick = () => modPanel.classList.toggle('hidden');
      document.getElementById('close-mod-panel-btn').onclick = () => modPanel.classList.add('hidden');
      bindJoinRequestButtons();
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
              ${!c.isPrivate
            ? `<button class="btn-gradient join-public-btn" data-id="${c.clubId}" style="padding:7px 14px;font-size:0.84rem">Join Public Club</button>`
            : (c.requestStatus === 'pending'
              ? `<span class="badge badge--private">Request Pending</span>`
              : `<button class="btn-secondary request-join-btn" data-id="${c.clubId}">Request to Join</button>`)}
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
        ? `<a href="${esc(b.infoLink)}" target="_blank" rel="noopener"><img class="fav-book-card__cover" src="${esc(b.coverUrl || 'img/books.jpg')}" alt="${esc(b.title)}"></a>`
        : `<img class="fav-book-card__cover" src="${esc(b.coverUrl || 'img/books.jpg')}" alt="${esc(b.title)}">`}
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
                  <img id="fav-book-cover-preview" src="img/books.jpg" alt="">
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
                    <img src="${esc(item.coverUrl || 'img/books.jpg')}" alt="">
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
                    cPrev.src = picked.coverUrl || 'img/books.jpg';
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
        case 'library': return await renderLibraryView();
        case 'discussions': return await renderDiscussionsView(param);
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
