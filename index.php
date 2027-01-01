<?php
require_once __DIR__ . '/config/session.php';

if (isset($_SESSION['user_id'])) {
  $role = strtolower($_SESSION['role'] ?? '');
  if ($role === 'admin') {
    header('Location: admin/dashboard.php');
  } else {
    header('Location: mahasiswa/dashboard.php');
  }
  exit;
}

if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$loginUrl    = 'auth/login.php';
$registerUrl = 'auth/register.php';
$daftarProdi = [
  'Teknik Informatika',
  'Sistem Informasi',
  'Teknik Elektro',
  'Teknik Industri',
  'Teknik Mesin',
  'Teknik Sipil',
  'Matematika',
  'Statistika',
  'Manajemen',
  'Akuntansi'
];

$flashSuccess   = $_SESSION['flash']['success'] ?? '';
$loginError     = $_SESSION['flash']['login_error'] ?? '';
$loginOldEmail  = $_SESSION['flash']['login_email'] ?? '';
$registerErrors = $_SESSION['flash']['register_errors'] ?? [];
$registerOld    = $_SESSION['flash']['register_old'] ?? [];
$openRegister   = !empty($registerErrors);

unset(
  $_SESSION['flash']['success'],
  $_SESSION['flash']['login_error'],
  $_SESSION['flash']['login_email'],
  $_SESSION['flash']['register_errors'],
  $_SESSION['flash']['register_old']
);
$cpEmail = 'admin@peers.ac.id';
$cpWa    = '6281234567890';
$cpLabel = '0812-3456-7890';
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PEERS &mdash; Peer Education and Resource Sharing</title>
  <meta name="description" content="PEERS adalah platform arsip materi kuliah dan tutoring sebaya untuk mendukung pembelajaran mahasiswa.">

  <!-- Google Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Nunito+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- Bootstrap -->
  <link href="assets/landing/bootstrap.min.css" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <!-- AOS -->
  <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
  <link href="assets/landing/style.css" rel="stylesheet">
  <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
  <style>
    html {
      overflow-y: scroll;
    }

    /* Kurangi gap kanan-kiri berlebih di monitor lebar */
    @media (min-width: 1200px) {
      .container {
        max-width: 92% !important;
        width: 1480px;
      }
    }

    /* Card fixed lebar 540px, Register pakai 2 kolom jadi tingginya setara Login! */
    .auth-card-fixed {
      width: 100%;
      max-width: 540px;
      margin-left: auto;
      display: flex;
      flex-direction: column;
    }

    .auth-tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      background: #f1f5f9;
      padding: 4px;
      border-radius: 999px;
      margin-bottom: 1.25rem;
      flex-shrink: 0;
    }

    .auth-tab-btn {
      border: none;
      background: transparent;
      padding: 9px 14px;
      border-radius: 999px;
      font-family: var(--font-display);
      font-weight: 600;
      font-size: 0.9rem;
      color: #5b6b7c;
      cursor: pointer;
      transition: all 0.22s ease;
    }

    .auth-tab-btn.active {
      background: linear-gradient(135deg, var(--clr-primary), var(--clr-primary-dark));
      color: #fff;
      box-shadow: 0 6px 14px -4px rgba(22, 163, 74, 0.45);
    }

    /* Stack grid: tinggi kedua panel selalu sama persis -> bagian bawah (#about) 0px geser! */
    .auth-panels-stack {
      display: grid;
      align-items: center;
    }

    .auth-panel {
      grid-area: 1 / 1;
      opacity: 1;
      visibility: visible;
      transition: opacity 0.2s ease;
    }

    .auth-panel.is-hidden {
      opacity: 0;
      visibility: hidden;
      pointer-events: none;
    }

    .auth-switch-link {
      background: none;
      border: none;
      padding: 0;
      color: var(--clr-primary-dark);
      font-weight: 700;
      cursor: pointer;
      text-decoration: underline;
    }

    .hero {
      padding: 112px 0 40px !important;
    }

    @media (max-width: 991.98px) {
      .auth-card-fixed {
        margin: 0 auto;
      }
    }
  </style>
</head>

<body>

  <!-- PRELOADER -->
  <div id="preloader" aria-hidden="true">
    <div class="preload-ring"><i class="bi bi-mortarboard-fill preload-heart"></i></div>
    <div class="preload-text">MEMUAT PEERS&hellip;</div>
  </div>

  <!-- NAVBAR -->
  <nav class="navbar navbar-expand-lg navbar-hw" id="mainNav">
    <div class="container">
      <a class="navbar-brand hw-logo" href="#home">
        <span class="hw-logo-mark"><i class="bi bi-mortarboard-fill"></i></span>
        <span class="brand-stack">
          <span class="brand-name">PEERS</span>
          <span class="brand-sub">Peer Education and Resource Sharing</span>
        </span>
      </a>
      <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu" aria-label="Toggle navigation">
        <i class="bi bi-list fs-2"></i>
      </button>
      <div class="collapse navbar-collapse" id="navMenu">
        <ul class="navbar-nav nav-hw ms-auto align-items-lg-center gap-lg-2 mt-3 mt-lg-0">
          <li class="nav-item"><a class="nav-link" href="#about">About</a></li>
          <li class="nav-item"><a class="nav-link" href="#fitur">Fitur</a></li>
          <li class="nav-item"><a class="nav-link" href="#panduan">Panduan</a></li>
          <li class="nav-item ms-lg-2">
            <a href="#home" onclick="showAuthPanel('login')" class="nav-link text-dark fs-4 py-0 d-inline-flex align-items-center" title="Masuk ke Akun" aria-label="Masuk ke Akun">
              <i class="bi bi-person-fill"></i>
            </a>
          </li>
        </ul>
      </div>
    </div>
  </nav>

  <!-- HERO -->
  <header class="hero" id="home">
    <div class="hero-glow"></div>
    <span class="blob blob-2"></span>
    <span class="blob blob-3"></span>
    <div class="container position-relative">
      <div class="row align-items-center g-5">
        <div class="col-lg-6" data-aos="fade-right">
          <h1 class="hero-title mt-2">Arsip Materi Kuliah dan <span class="accent-underline">Tutoring Sebaya<svg viewBox="0 0 200 14" preserveAspectRatio="none">
                <path d="M2 10 Q 50 2 100 8 T 198 6" stroke="#F59E0B" stroke-width="5" fill="none" stroke-linecap="round" />
              </svg></span></h1>
          <p class="hero-lead mt-4">Akses catatan perkuliahan terverifikasi, berbagi sumber belajar, dan ikuti sesi bimbingan sebaya secara terstruktur. Silakan masuk atau daftar untuk mengakses fitur penuh.</p>
          <div class="d-flex flex-wrap gap-3 mt-4">
            <a href="#panduan" class="btn-hw-outline"><i class="bi bi-compass"></i> Lihat Panduan</a>
          </div>
        </div>

        <div class="col-lg-6" data-aos="fade-left" data-aos-delay="120">
          <div class="contact-card auth-card-fixed p-4 p-md-4">

            <!-- TAB TOGGLE -->
            <div class="auth-tabs" role="tablist">
              <button type="button" id="tabLogin" class="auth-tab-btn <?= $openRegister ? '' : 'active' ?>" onclick="showAuthPanel('login')">Masuk</button>
              <button type="button" id="tabRegister" class="auth-tab-btn <?= $openRegister ? 'active' : '' ?>" onclick="showAuthPanel('register')">Daftar</button>
            </div>

            <?php if (isset($_GET['timeout'])): ?>
              <div class="alert alert-warning small py-2 mb-3">Sesi kamu sudah berakhir. Silakan masuk kembali.</div>
            <?php endif; ?>
            <?php if ($flashSuccess): ?>
              <div class="alert alert-success small py-2 mb-3"><?= htmlspecialchars($flashSuccess) ?></div>
            <?php endif; ?>

            <!-- GRID STACK: tinggi Register 2-kolom ≈ tinggi Login, jadi TIDAK ada gap & TIDAK ada geser -->
            <div class="auth-panels-stack">

              <!-- PANEL LOGIN -->
              <div id="loginPanel" class="auth-panel <?= $openRegister ? 'is-hidden' : '' ?>">
                <h4 class="font-display fw-bold text-center mb-3">Masuk ke Akun</h4>
                <?php if ($loginError): ?>
                  <div class="alert alert-danger small py-2 mb-3"><?= htmlspecialchars($loginError) ?></div>
                <?php endif; ?>
                <form action="<?= htmlspecialchars($loginUrl) ?>" method="POST">
                  <div class="mb-3">
                    <label for="loginEmail" class="form-label small fw-semibold mb-1">Email Kampus</label>
                    <input type="email" class="form-control" id="loginEmail" name="email" value="<?= htmlspecialchars($loginOldEmail) ?>" placeholder="Masukkan email kamu" required>
                  </div>
                  <div class="mb-3">
                    <label for="loginPassword" class="form-label small fw-semibold mb-1">Kata Sandi</label>
                    <input type="password" class="form-control" id="loginPassword" name="password" placeholder="Masukkan kata sandi" required>
                  </div>
                  <div class="mb-4 form-check">
                    <input type="checkbox" class="form-check-input" id="rememberMe" name="remember_me">
                    <label class="form-check-label small text-muted" for="rememberMe">Ingat saya selama 7 hari</label>
                  </div>
                  <button type="submit" name="submit" value="1" class="btn-hw-primary w-100 justify-content-center mb-3">
                    Masuk <i class="bi bi-box-arrow-in-right"></i>
                  </button>
                </form>
                <div class="text-center small text-muted">
                  Belum punya akun?
                  <button type="button" class="auth-switch-link" onclick="showAuthPanel('register')">Daftar di sini</button>
                </div>
              </div>

              <!-- PANEL REGISTER (2 KOLOM -> RINGKAS & SETARA TINGGI LOGIN) -->
              <div id="registerPanel" class="auth-panel <?= $openRegister ? '' : 'is-hidden' ?>">
                <h4 class="font-display fw-bold text-center mb-3">Daftar Akun Mahasiswa</h4>
                <?php if ($registerErrors): ?>
                  <div class="alert alert-danger small py-2 mb-2">
                    <ul class="mb-0 ps-3">
                      <?php foreach ($registerErrors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                <?php endif; ?>
                <form action="<?= htmlspecialchars($registerUrl) ?>" method="POST">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                  <div class="row g-2 mb-2">
                    <div class="col-6">
                      <label class="form-label small fw-semibold mb-1">NIM</label>
                      <input type="text" class="form-control form-control-sm" name="nim_nip" maxlength="30" value="<?= htmlspecialchars($registerOld['nim'] ?? '') ?>" placeholder="NIM/NIDN/NIDK/NUPTK" required>
                    </div>
                    <div class="col-6">
                      <label class="form-label small fw-semibold mb-1">Angkatan</label>
                      <input type="number" class="form-control form-control-sm" name="angkatan" min="2000" max="<?= (int) date('Y') + 1 ?>" value="<?= htmlspecialchars($registerOld['angkatan'] ?? (string) date('Y')) ?>" required>
                    </div>
                  </div>
                  <div class="row g-2 mb-2">
                    <div class="col-6">
                      <label class="form-label small fw-semibold mb-1">Nama Lengkap</label>
                      <input type="text" class="form-control form-control-sm" name="nama" maxlength="100" value="<?= htmlspecialchars($registerOld['nama'] ?? '') ?>" placeholder="Nama lengkap" required>
                    </div>
                    <div class="col-6">
                      <label class="form-label small fw-semibold mb-1">Email Kampus</label>
                      <input type="email" class="form-control form-control-sm" name="email" maxlength="150" value="<?= htmlspecialchars($registerOld['email'] ?? '') ?>" placeholder="nama@kampus.ac.id" required>
                    </div>
                  </div>
                  <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Program Studi</label>
                    <select name="prodi" class="form-select form-select-sm" required>
                      <option value="">-- Pilih Prodi --</option>
                      <?php foreach ($daftarProdi as $p): ?>
                        <option value="<?= htmlspecialchars($p) ?>" <?= ($registerOld['prodi'] ?? '') === $p ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="row g-2 mb-3">
                    <div class="col-6">
                      <label class="form-label small fw-semibold mb-1">Kata Sandi</label>
                      <input type="password" class="form-control form-control-sm" name="password" minlength="8" placeholder="Min. 8 karakter" required>
                    </div>
                    <div class="col-6">
                      <label class="form-label small fw-semibold mb-1">Konfirmasi</label>
                      <input type="password" class="form-control form-control-sm" name="password_confirm" minlength="8" placeholder="Ulangi sandi" required>
                    </div>
                  </div>
                  <button type="submit" name="submit" value="1" class="btn-hw-primary w-100 justify-content-center mb-2">
                    Daftar Sekarang <i class="bi bi-person-plus-fill"></i>
                  </button>
                </form>
                <div class="text-center small text-muted">
                  Sudah punya akun?
                  <button type="button" class="auth-switch-link" onclick="showAuthPanel('login')">Masuk di sini</button>
                </div>
              </div>

            </div>
          </div>
        </div>
      </div>
    </div>
  </header>

  <!-- ABOUT -->
  <section class="section-pad" id="about">
    <div class="container contact-card about-card">
      <div class="row align-items-center g-4">
        <div class="col-lg-6" data-aos="fade-right">
          <span class="eyebrow"><i class="bi bi-info-circle-fill"></i> About</span>
          <h2 class="section-title mt-3 mb-3" style="font-size:clamp(1.6rem,2.8vw,2.2rem);">Belajar bersama dan berbagi materi secara terarah.</h2>
          <p class="section-sub mb-0">PEERS (<em>Peer Education and Resource Sharing</em>) adalah ruang belajar kolaboratif yang menyatukan arsip materi kuliah dan sesi tutoring sebaya dengan alur akses berbasis peran pengguna.</p>
        </div>
        <div class="col-lg-6" data-aos="fade-left">
          <ul class="about-list mb-0">
            <li><span class="ic"><i class="bi bi-folder2-open"></i></span>
              <div><strong>Pengarsipan Materi</strong>
                <div class="text-muted small">Dokumen dan catatan kuliah tersimpan rapi per topik atau mata kuliah.</div>
              </div>
            </li>
            <li><span class="ic"><i class="bi bi-calendar-event"></i></span>
              <div><strong>Jadwal Tutoring</strong>
                <div class="text-muted small">Sesi belajar bersama tutor sebaya terorganisir dengan jelas.</div>
              </div>
            </li>
            <li><span class="ic"><i class="bi bi-person-badge"></i></span>
              <div><strong>Peran Pengguna Jelas</strong>
                <div class="text-muted small">Disesuaikan untuk kebutuhan Mahasiswa, Tutor, dan Admin.</div>
              </div>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- FITUR -->
  <section class="section-pad" id="fitur" style="background:var(--clr-bg);">
    <div class="container">
      <div class="text-center mx-auto mb-5" style="max-width:600px;" data-aos="fade-up">
        <span class="eyebrow"><i class="bi bi-grid-fill"></i> Key Features</span>
        <h2 class="section-title mt-3" style="font-size:clamp(1.7rem,3vw,2.3rem);">Fitur Utama PEERS</h2>
      </div>
      <div class="row g-4">
        <div class="col-md-4" data-aos="fade-up">
          <div class="why-card h-100">
            <div class="why-ic"><i class="bi bi-archive-fill"></i></div>
            <h5 class="font-display fw-bold">Arsip Materi Terstruktur</h5>
            <p class="text-muted mb-0">Cari dan kelola materi kuliah dengan lebih mudah tanpa tercecer.</p>
          </div>
        </div>
        <div class="col-md-4" data-aos="fade-up" data-aos-delay="80">
          <div class="why-card h-100">
            <div class="why-ic"><i class="bi bi-people-fill"></i></div>
            <h5 class="font-display fw-bold">Tutoring Sebaya</h5>
            <p class="text-muted mb-0">Diskusi dan pendampingan belajar bersama rekan yang relevan.</p>
          </div>
        </div>
        <div class="col-md-4" data-aos="fade-up" data-aos-delay="160">
          <div class="why-card h-100">
            <div class="why-ic"><i class="bi bi-shield-lock-fill"></i></div>
            <h5 class="font-display fw-bold">Akses Terkontrol</h5>
            <p class="text-muted mb-0">Hak akses dan pengelolaan akun disesuaikan dengan peran masing-masing.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- PANDUAN -->
  <section class="section-pad bg-white" id="panduan">
    <div class="container contact-card p-4 p-md-5">
      <div class="text-center mx-auto mb-5" style="max-width: 780px;" data-aos="fade-up">
        <span class="eyebrow"><i class="bi bi-list-ol"></i> How It Works</span>
        <h2 class="section-title mt-3" style="font-size: clamp(1.45rem, 2.5vw, 2.05rem);">Langkah Singkat Menggunakan PEERS</h2>
      </div>
      <div class="hiw-wrap">
        <div class="hiw-line"></div>
        <div class="row g-4">
          <div class="col-md-4 hiw-step" data-aos="fade-up">
            <div class="hiw-num">1</div>
            <h5 class="font-display fw-bold">Masuk ke Akun</h5>
            <p class="text-muted mb-0">Login menggunakan akun terdaftar atau daftar terlebih dahulu.</p>
          </div>
          <div class="col-md-4 hiw-step" data-aos="fade-up" data-aos-delay="120">
            <div class="hiw-num">2</div>
            <h5 class="font-display fw-bold">Pilih Materi atau Sesi</h5>
            <p class="text-muted mb-0">Akses arsip materi kuliah atau cek jadwal tutoring sesuai kebutuhan.</p>
          </div>
          <div class="col-md-4 hiw-step" data-aos="fade-up" data-aos-delay="240">
            <div class="hiw-num">3</div>
            <h5 class="font-display fw-bold">Belajar dan Berbagi</h5>
            <p class="text-muted mb-0">Gunakan dan kelola sumber belajar secara berkelanjutan di platform.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- FOOTER -->
  <footer class="footer-hw py-4">
    <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
      <div class="small text-center text-md-start">
        &copy; <?= date('Y') ?> PEERS &mdash; Peer Education and Resource Sharing.
      </div>
      <div style="display:flex; gap:1.25rem; flex-wrap:wrap; align-items:center;">
        <span style="color:#94a3b8;">Contact Person:</span>
        <a href="mailto:<?= htmlspecialchars($cpEmail); ?>" style="display:inline-flex; align-items:center; gap:0.35rem;">
          <i class="bi bi-envelope-fill"></i> <?= htmlspecialchars($cpEmail); ?>
        </a>
        <a href="https://wa.me/<?= htmlspecialchars($cpWa); ?>" target="_blank" rel="noopener" style="display:inline-flex; align-items:center; gap:0.35rem;">
          <i class="bi bi-whatsapp"></i> <?= htmlspecialchars($cpLabel); ?>
        </a>
      </div>
    </div>
  </footer>

  <!-- SCROLL TO TOP -->
  <div id="scrollTop" role="button" aria-label="Scroll to top" tabindex="0">
    <svg viewBox="0 0 52 52">
      <circle cx="26" cy="26" r="23"></circle>
      <circle class="progress" cx="26" cy="26" r="23"></circle>
    </svg>
    <i class="bi bi-arrow-up"></i>
  </div>

  <script src="assets/landing/bootstrap.bundle.min.js"></script>
  <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
  <script src="assets/landing/script.js"></script>
  <script>
    function showAuthPanel(panel) {
      var login = document.getElementById('loginPanel');
      var reg = document.getElementById('registerPanel');
      var tabLogin = document.getElementById('tabLogin');
      var tabRegister = document.getElementById('tabRegister');

      if (panel === 'register') {
        login.classList.add('is-hidden');
        reg.classList.remove('is-hidden');
        tabLogin.classList.remove('active');
        tabRegister.classList.add('active');
      } else {
        reg.classList.add('is-hidden');
        login.classList.remove('is-hidden');
        tabRegister.classList.remove('active');
        tabLogin.classList.add('active');
      }
    }
    if (window.location.hash === '#register') {
      showAuthPanel('register');
    }
  </script>

</body>

</html>