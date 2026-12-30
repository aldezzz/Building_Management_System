<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <meta name="bms-fingerprint" content="{{ \App\Support\BuildFingerprint::fingerprint() }}" />
  <meta name="theme-color" content="#F1F5F9" />
  <link rel="manifest" href="/manifest.json" />
  <link rel="icon" href="/img/oneject-logo-color.png" />
  <link rel="icon" type="image/png" href="/img/favicon.png?v=2" />
  <title>Sign In — Building Management System</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet" />
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html, body {
      height: 100%; width: 100%;
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
      background: #F1F5F9; color: #0F172A; overflow-x: hidden;
    }
    .mono { font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }

    /* Clean Light Industrial Building Background + Subtle Blueprint Grid */
    .login-stage {
      position: relative; min-height: 100vh; width: 100%;
      display: flex; align-items: center; justify-content: space-between;
      padding: 32px clamp(20px, 6vw, 84px);
      background: url('/img/gedung_login.jpeg') center center / cover no-repeat;
      isolation: isolate;
    }
    .login-stage::before {
      content: ''; position: absolute; inset: 0; z-index: -2;
      background:
        linear-gradient(108deg, rgba(248, 250, 252, 0.90) 0%, rgba(241, 245, 249, 0.72) 48%, rgba(248, 250, 252, 0.86) 100%),
        radial-gradient(circle at 20% 80%, rgba(14, 165, 233, 0.14), transparent 55%);
    }
    .login-stage::after {
      content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none;
      background-image:
        linear-gradient(rgba(2, 132, 199, 0.08) 1px, transparent 1px),
        linear-gradient(90deg, rgba(2, 132, 199, 0.08) 1px, transparent 1px),
        linear-gradient(rgba(2, 132, 199, 0.03) 1px, transparent 1px),
        linear-gradient(90deg, rgba(2, 132, 199, 0.03) 1px, transparent 1px);
      background-size: 96px 96px, 96px 96px, 24px 24px, 24px 24px;
    }

    .hud-corner {
      position: absolute; width: 22px; height: 22px; pointer-events: none;
      border-color: rgba(2, 132, 199, 0.45); border-style: solid;
    }
    .hud-tl { top: 18px; left: 18px; border-width: 2px 0 0 2px; }
    .hud-tr { top: 18px; right: 18px; border-width: 2px 2px 0 0; }
    .hud-bl { bottom: 18px; left: 18px; border-width: 0 0 2px 2px; }
    .hud-br { bottom: 18px; right: 18px; border-width: 0 2px 2px 0; }

    /* Left Engineering Hero Column */
    .hero-col {
      max-width: 560px; display: flex; flex-direction: column; gap: 18px;
    }
    .status-pill {
      display: inline-flex; align-items: center; gap: 8px; width: fit-content;
      padding: 6px 12px; border-radius: 4px;
      background: rgba(255, 255, 255, 0.85); border: 1px solid rgba(2, 132, 199, 0.25);
      font-size: 11px; letter-spacing: 0.08em; color: #0369A1; text-transform: uppercase;
      font-weight: 600;
    }
    .pulse-dot {
      width: 7px; height: 7px; border-radius: 50%; background: #10B981;
      box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.22);
      animation: pulse 2.2s infinite;
    }
    @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.45; } }

    .hero-title {
      font-size: clamp(26px, 3.2vw, 40px); font-weight: 700; line-height: 1.15;
      letter-spacing: -0.02em; color: #0F172A;
    }
    .hero-title span { color: #0284C7; }
    .hero-sub {
      font-size: 14px; line-height: 1.65; color: #334155; max-width: 490px;
    }
    .eng-specs {
      display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px;
      margin-top: 6px;
    }
    .spec-box {
      background: rgba(255, 255, 255, 0.82); border: 1px solid #CBD5E1;
      border-radius: 6px; padding: 10px 12px;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
    }
    .spec-k { font-size: 10px; text-transform: uppercase; letter-spacing: 0.08em; color: #64748B; font-weight: 600; }
    .spec-v { font-size: 14px; font-weight: 700; color: #0F172A; margin-top: 3px; }

    /* Right Crisp Light Glass Login Card */
    .login-card {
      width: 100%; max-width: 410px;
      background: rgba(255, 255, 255, 0.94);
      backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
      border: 1px solid #CBD5E1;
      border-radius: 8px;
      padding: 32px 30px 26px;
      box-shadow: 0 20px 50px rgba(15, 23, 42, 0.14);
    }
    .brand-head {
      display: flex; flex-direction: column; align-items: center; text-align: center;
      margin-bottom: 24px; padding-bottom: 18px;
      border-bottom: 1px solid #E2E8F0;
    }
    .brand-head img { height: 36px; object-fit: contain; margin-bottom: 10px; }
    .brand-sys {
      font-size: 12px; font-weight: 700; letter-spacing: 0.15em;
      color: #0F172A; text-transform: uppercase;
    }
    .brand-tag {
      font-size: 12px; color: #64748B; margin-top: 4px;
    }

    .form-group { margin-bottom: 16px; }
    .form-label {
      display: block; font-size: 12px; font-weight: 600;
      color: #334155; margin-bottom: 6px;
    }
    .input-wrap { position: relative; }
    .form-input {
      width: 100%; padding: 11px 13px; border-radius: 5px;
      background: #F8FAFC; border: 1px solid #CBD5E1;
      color: #0F172A; font-size: 13.5px; outline: none;
      transition: border-color 0.15s, box-shadow 0.15s, background 0.15s;
    }
    .form-input:focus {
      background: #FFFFFF; border-color: #0284C7;
      box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
    }
    .toggle-pw {
      position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
      background: none; border: none; color: #64748B; cursor: pointer;
      font-size: 11.5px; font-weight: 500; padding: 4px 6px;
    }
    .toggle-pw:hover { color: #0F172A; }

    .err-box {
      display: none; margin-bottom: 14px; padding: 9px 12px; border-radius: 5px;
      background: #FEF2F2; border: 1px solid #FECACA;
      color: #B91C1C; font-size: 12px; line-height: 1.4;
    }
    .btn-submit {
      width: 100%; padding: 11px 16px; border: none; border-radius: 5px;
      background: #0284C7; color: #FFFFFF; font-size: 13.5px; font-weight: 600;
      cursor: pointer; transition: background 0.15s;
    }
    .btn-submit:hover { background: #0369A1; }
    .btn-submit:disabled { opacity: 0.65; cursor: not-allowed; }

    .card-foot {
      margin-top: 18px; padding-top: 16px; border-top: 1px solid #E2E8F0;
      display: flex; align-items: center; justify-content: space-between; gap: 10px;
      flex-wrap: wrap;
    }
    .tv-link {
      display: inline-flex; align-items: center; gap: 6px;
      padding: 6px 11px; border-radius: 4px;
      background: #F0F9FF; border: 1px solid #BAE6FD;
      color: #0369A1; font-size: 11.5px; font-weight: 600; text-decoration: none;
      transition: background 0.15s;
    }
    .tv-link:hover { background: #E0F2FE; }
    .foot-note { font-size: 10.5px; color: #64748B; }

    @media (max-width: 920px) {
      .login-stage { flex-direction: column; justify-content: center; gap: 24px; padding: 24px 16px; }
      .hero-col { display: none; }
    }
  </style>
</head>
<body>
  <main class="login-stage">
    <div class="hud-corner hud-tl"></div>
    <div class="hud-corner hud-tr"></div>
    <div class="hud-corner hud-bl"></div>
    <div class="hud-corner hud-br"></div>

    <section class="hero-col">
      <div class="status-pill mono">
        <span class="pulse-dot"></span>
        <span>ENGINEERING &amp; FACILITY PLATFORM · CIKARANG PLANT</span>
      </div>
      <h1 class="hero-title">
        <span>Engineering</span> &amp; Building Management System
      </h1>
      <p class="hero-sub">
        Platform terpusat untuk monitoring suhu &amp; kelembapan 3D, utilitas gedung, pencatatan lapangan teknisi, serta ringkasan operasional harian.
      </p>
      <div class="eng-specs">
        <div class="spec-box">
          <div class="spec-k">Monitored Zones</div>
          <div class="spec-v mono">14 Zones · 3F</div>
        </div>
        <div class="spec-box">
          <div class="spec-k">Telemetry Sync</div>
          <div class="spec-v mono">PLC DB + MQTT</div>
        </div>
        <div class="spec-box">
          <div class="spec-k">Access Control</div>
          <div class="spec-v mono">Role Checklist</div>
        </div>
      </div>
    </section>

    <section class="login-card">
      <div class="brand-head">
        <img src="/img/oneject-logo-color.png" alt="PT Oneject Indonesia" />
        <div class="brand-sys">Building Management System</div>
        <div class="brand-tag">Silakan masuk untuk melanjutkan</div>
      </div>

      <div id="login-err" class="err-box"></div>

      <form id="login-form" autocomplete="on">
        <div class="form-group">
          <label class="form-label" for="inp-user">Username</label>
          <input id="inp-user" name="username" type="text" class="form-input" placeholder="Masukkan username" required autofocus autocomplete="username" />
        </div>
        <div class="form-group">
          <label class="form-label" for="inp-pass">Password</label>
          <div class="input-wrap">
            <input id="inp-pass" name="password" type="password" class="form-input" placeholder="Masukkan password" required autocomplete="current-password" style="padding-right:54px;" />
            <button type="button" class="toggle-pw" id="btn-toggle-pw">Show</button>
          </div>
        </div>
        <button type="submit" class="btn-submit" id="btn-login">Sign In</button>
      </form>

      <div class="card-foot">
        <a href="/tv" class="tv-link">
          <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="2" y="3" width="20" height="14" rx="2" />
            <line x1="8" y1="21" x2="16" y2="21" />
            <line x1="12" y1="17" x2="12" y2="21" />
          </svg>
          <span>TV Display Mode</span>
        </a>
        <span class="foot-note mono">BMS · PWA Ready</span>
      </div>
    </section>
  </main>

  <script>
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const form = document.getElementById('login-form');
    const errBox = document.getElementById('login-err');
    const btn = document.getElementById('btn-login');
    const pwInp = document.getElementById('inp-pass');
    const toggleBtn = document.getElementById('btn-toggle-pw');

    toggleBtn.addEventListener('click', () => {
      const show = pwInp.type === 'password';
      pwInp.type = show ? 'text' : 'password';
      toggleBtn.textContent = show ? 'Hide' : 'Show';
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      errBox.style.display = 'none';
      btn.disabled = true;
      btn.textContent = 'Signing in...';
      try {
        const res = await fetch('/api/login', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrf,
          },
          body: JSON.stringify({
            username: document.getElementById('inp-user').value.trim(),
            password: pwInp.value,
          }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
          errBox.textContent = data.error || 'Login gagal. Periksa username & password Anda.';
          errBox.style.display = 'block';
          btn.disabled = false;
          btn.textContent = 'Sign In';
          return;
        }
        window.location.href = data.role === 'tv_mode' ? '/?tv=1' : '/';
      } catch (err) {
        errBox.textContent = 'Tidak dapat terhubung ke server BMS.';
        errBox.style.display = 'block';
        btn.disabled = false;
        btn.textContent = 'Sign In';
      }
    });

    // Auto-refresh halaman login jika ada update codingan di server
    (() => {
      const initialFp = document.querySelector('meta[name="bms-fingerprint"]')?.getAttribute('content');
      if (!initialFp) return;
      const userInp = document.getElementById('inp-user');
      let busy = false;
      async function checkUpdate() {
        if (busy || document.hidden) return;
        busy = true;
        try {
          const r = await fetch('/api/version?_t=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' });
          if (!r.ok) return;
          const d = await r.json().catch(() => null);
          if (!d?.fingerprint || d.fingerprint === initialFp) return;
          if (sessionStorage.getItem('bms_reloaded_fp') === d.fingerprint) return;
          if (userInp?.value || pwInp?.value || btn.disabled) return;
          sessionStorage.setItem('bms_reloaded_fp', d.fingerprint);
          const url = new URL(location.href);
          url.searchParams.set('_bms_update', String(Date.now()));
          location.replace(url.href);
        } catch {}
        finally { busy = false; }
      }
      setInterval(checkUpdate, 15000);
      window.addEventListener('focus', checkUpdate);
    })();
  </script>
</body>
</html>
