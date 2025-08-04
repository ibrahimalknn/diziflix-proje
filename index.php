<?php
session_start();
require_once __DIR__ . '/includes/config.php';
include __DIR__ . '/includes/header.php';

header('Content-Type: text/html; charset=utf-8');

// AJAX login / register handling
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auth_action'])) {
    $action = $_POST['auth_action'];

    if ($action === 'login') {
        $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $password = $_POST['password'] ?? '';

        if (!$email || !$password) {
            echo json_encode(['success' => false, 'message' => 'Lütfen geçerli e-posta ve şifre giriniz.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT * FROM kullanicilar WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['sifre_hash'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['ad_soyad'];
        echo json_encode([
          'success' => true,
          'message' => 'Giriş başarılı',
          'user' => [
            'id' => $user['id'],
            'name' => $user['ad_soyad']
          ]
        ]);
        exit;
    } else {
        echo json_encode(['success' => false, 'message' => 'E-posta veya şifre hatalı.']);
        exit;
    }
}

    if ($action === 'register') {
        $name = trim($_POST['name'] ?? '');
        $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $password = $_POST['password'] ?? '';

        if (!$name || !$email || !$password) {
            echo json_encode(['success' => false, 'message' => 'Lütfen tüm alanları doldurun.']);
            exit;
        }

        if (strlen($password) < 6) {
            echo json_encode(['success' => false, 'message' => 'Şifre en az 6 karakter olmalı.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM kullanicilar WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            echo json_encode(['success' => false, 'message' => 'Bu e-posta zaten kayıtlı.']);
            exit;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO kullanicilar (ad_soyad, email, sifre_hash, rol) VALUES (?, ?, ?, 'user')");
        $stmt->execute([$name, $email, $hash]);

        // Direkt giriş yapabiliriz:
        $userId = $pdo->lastInsertId();
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $name;

        echo json_encode(['success' => true, 'message' => 'Kayıt başarılı, yönlendiriliyorsunuz...']);
        exit;
    }
}
$userLoggedIn = isset($_SESSION['user_id']);
$userName = $_SESSION['user_name'] ?? null;

$userInitial = '';
if (!empty($userName)) {
    $userInitial = mb_strtoupper(mb_substr(trim($userName), 0, 1));
}

// Slaytlar
$slaytlar = $pdo->query("SELECT * FROM slaytlar ORDER BY created_at DESC")->fetchAll();
$heroSlide = count($slaytlar) ? $slaytlar[0] : null;

// Hero içeriği ve kategori
$heroContent = null;
$heroCategory = null;
if ($heroSlide) {
    $stmt = $pdo->prepare("SELECT c.*, cat.name AS category_name 
                           FROM contents c 
                           LEFT JOIN categories cat ON cat.id = c.kategori_id 
                           WHERE c.tmdb_id = ? AND c.type = ? LIMIT 1");
    $stmt->execute([$heroSlide['media_id'], $heroSlide['media_type']]);
    $heroContent = $stmt->fetch();
    if ($heroContent) {
        $heroCategory = $heroContent['category_name'];
    }
}

// Diziler, filmler, animeler
$diziler = $pdo->query("SELECT * FROM contents WHERE type = 'tv' ORDER BY created_at DESC LIMIT 20")->fetchAll();
$filmler = $pdo->query("SELECT * FROM contents WHERE type = 'movie' ORDER BY created_at DESC LIMIT 20")->fetchAll();
$animeler = $pdo->query("SELECT * FROM contents WHERE type = 'anime' ORDER BY created_at DESC LIMIT 20")->fetchAll();

// Kategoriler
$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();

// Koleksiyonlar
$collections = $pdo->query("SELECT * FROM koleksiyonlar ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

function poster_url($content, $isMobile = false) {
    if ($isMobile) {
        $path = $content['poster_path'] ?? null;
        if (!$path) return '/assets/placeholder.png';
        if (preg_match('#^https?://#i', $path)) return $path;
        return 'https://image.tmdb.org/t/p/w342' . $path;
    } else {
        $backdrop = $content['backdrop_path'] ?? null;
        if ($backdrop) {
            if (preg_match('#^https?://#i', $backdrop)) return $backdrop;
            return 'https://image.tmdb.org/t/p/w1280' . $backdrop;
        }
        $poster = $content['poster_path'] ?? null;
        if ($poster) {
            if (preg_match('#^https?://#i', $poster)) return $poster;
            return 'https://image.tmdb.org/t/p/w780' . $poster;
        }
        return '/assets/placeholder.png';
    }
}

// Hero arka plan
$mobileBg = $desktopBg = '';
if ($heroSlide) {
    $mobileBg = $heroSlide['poster_path'] ? poster_url($heroSlide, true) : '/assets/placeholder-wide.png';
    $desktopBg = $heroSlide['backdrop_path'] ? poster_url($heroSlide, false) : $mobileBg;
}

// Hero açıklama (overview öncelikli)
$overview = '';
if ($heroContent && !empty($heroContent['overview'])) {
    $overview = $heroContent['overview'];
} elseif (!empty($heroSlide['description'])) {
    $overview = $heroSlide['description'];
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Diziflix</title>
<style>
  @import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700&display=swap');
  :root {
    --bg:#000;
    --nav-bg: rgba(0,0,0,0.95);
    --radius:6px;
    --font-family: 'Montserrat', sans-serif;
    --text-color: #fff;
    --overlay-gradient: linear-gradient(to top, rgba(0,0,0,0.8) 15%, rgba(0,0,0,0) 60%);
  }
  *{box-sizing:border-box;}
  body {
    margin: 0;
    font-family: var(--font-family);
    background: var(--bg);
    color: var(--text-color);
    padding-bottom: 70px;
    overflow-x: hidden;
  }
  a { color: inherit; text-decoration: none; }

  /* AUTH MODAL */
  .auth-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.85);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 20000;
    padding: 20px;
  }
  .auth-overlay.active { display: flex; }
  .auth-box {
    background: #0f0f0f;
    border-radius: 12px;
    width: 100%;
    max-width: 420px;
    padding: 30px 25px 20px;
    position: relative;
    color: #fff;
    font-family: var(--font-family);
    box-shadow: 0 30px 60px rgba(0,0,0,0.7);
  }
  .auth-close {
    position: absolute;
    top: 12px;
    right: 12px;
    background: none;
    border: none;
    font-size: 24px;
    color: #fff;
    cursor: pointer;
    padding: 4px;
    line-height: 1;
  }
  .auth-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
  }
  .auth-tab {
    flex: 1;
    text-align: center;
    padding: 10px 0;
    cursor: pointer;
    font-weight: 700;
    border-bottom: 3px solid transparent;
    user-select: none;
  }
  .auth-tab.active {
    border-color: #e50914;
  }
  .auth-form {
    display: none;
  }
  .auth-form.active {
    display: block;
  }
  .auth-form label {
    display: block;
    font-size: 0.85rem;
    margin-bottom: 6px;
    margin-top: 12px;
  }
  .auth-form input {
    width: 100%;
    padding: 12px 14px;
    border-radius: 8px;
    border: none;
    background: #1f1f1f;
    color: #fff;
    font-size: 1rem;
  }
  .auth-submit {
    margin-top: 20px;
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 8px;
    font-weight: 700;
    font-size: 1rem;
    cursor: pointer;
    background: #e50914;
    color: #fff;
    transition: filter .2s ease;
  }
  .auth-submit:hover { filter: brightness(1.05); }
  .auth-switch {
    margin-top: 12px;
    font-size: 0.85rem;
    text-align: center;
  }
  .auth-switch span {
    color: #e50914;
    cursor: pointer;
    font-weight: 700;
  }
  .auth-error {
    margin-top: 8px;
    color: #ff6b6b;
    font-size: 0.9rem;
  }
  .auth-success {
    margin-top: 8px;
    color: #4ade80;
    font-size: 0.9rem;
  }

  .hero {
    position: relative;
    min-height: 80vh;
    display: flex;
    align-items: flex-end;
    background: var(--overlay-gradient), url('<?= htmlspecialchars($mobileBg) ?>') center center / cover no-repeat;
    padding-top: 60px;
    padding-left: 0;
    padding-right: 30px;
    overflow: hidden;
  }
  @media(min-width:900px){
    .hero {
      background: var(--overlay-gradient), url('<?= htmlspecialchars($desktopBg) ?>') center center / cover no-repeat;
    }
    .bottom-nav { display: none !important; }
  }
  .hero-inner {
    position: relative;
    z-index: 2;
    padding: 20px 30px 120px;
    max-width: 1100px;
    margin-left: 0;
    word-break: break-word;
  }
  .single-category {
    display: inline-block;
    font-size: 14px;
    font-weight: 600;
    padding: 4px 0;
    color: #fff;
    position: relative;
    letter-spacing: 0.5px;
    user-select: none;
    text-transform: uppercase;
  }
  .single-category::after {
    content: '';
    position: absolute;
    left: 0;
    bottom: -4px;
    height: 2px;
    width: 40px;
    background: #e50914;
    border-radius: 1px;
  }
  .hero-title {
    font-size: 4rem;
    font-weight: 800;
    margin: 10px 0;
    word-break: normal;
    max-width: 80%;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  @media (max-width: 600px) {
    .hero-title { font-size: 2rem; white-space: normal; }
  }
  .hero-desc {
    font-size: 1.25rem;
    max-width: 720px;
    opacity: .95;
    margin-bottom: 15px;
    word-break: break-word;
    position: relative;
    line-height: 1.35;
  }
  @media (max-width: 600px) {
    .hero-desc { font-size: 1rem; }
  }
  .hero-actions {
    display: flex;
    gap: 16px;
    margin-top: 10px;
    flex-wrap: wrap;
  }
  .btn {
    border: none;
    border-radius: var(--radius);
    padding: 14px 26px;
    font-weight: 700;
    font-size: 1rem;
    cursor: pointer;
    user-select: none;
    display: flex;
    align-items: center;
    gap: 6px;
    background: rgba(255,255,255,0.1);
    color: #fff;
    transition: transform .15s ease, filter .2s ease;
  }
  .btn-play {
    background: #fff;
    color: #000;
  }
  .btn-play:hover { filter: brightness(1.05); transform: translateY(-1px); }
  .btn-info {
    background: rgba(255,255,255,.15);
    color: #fff;
  }
  .btn-info:hover { filter: brightness(1.1); transform: translateY(-1px); }

  .section {
    padding: 0;
    margin: 60px 0 80px 0;
    max-width: 1200px;
    padding-left: 10px;
  }
  .section > h2 {
    font-size: 1.6rem;
    margin-bottom: 12px;
    user-select:none;
    text-align: left;
    color: #fff;
    font-weight: 700;
  }

  .row {
    display: flex;
    gap: 10px;
    padding-left: 0;
    overflow-x: auto;
    scroll-behavior: smooth;
    -webkit-overflow-scrolling: touch;
    margin-left: 0;
    scrollbar-width: none;
    -ms-overflow-style: none;
  }
  .row::-webkit-scrollbar { display: none; }

  .category-group {
    margin-top: 60px;
    margin-bottom: 50px;
    padding-left: 10px;
  }
	.category-group > h2 {
    font-size: 1.6rem;
    margin-bottom: 12px;
    user-select:none;
    text-align: left;
    color: #fff;
    font-weight: 700;
  }
  .card {
    flex: 0 0 auto;
    width: 320px;
    height: 180px;
    border-radius: 0;
    overflow: hidden;
    cursor: pointer;
    background: #111;
    position: relative;
    user-select:none;
    transition: transform 0.15s ease;
  }
  .card:hover { transform: scale(1.05); }
  .card img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    border-radius: 0;
  }
  .card-title {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    padding: 8px 12px;
    background: rgba(0, 0, 0, 0.5);
    color: #fff;
    font-weight: 600;
    font-family: var(--font-family);
    font-size: 1rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    user-select:none;
    box-sizing: border-box;
  }
  @media (max-width: 600px) {
    .card {
      width: 140px;
      height: 210px;
    }
    .card-title {
      display: none;
    }
  }

  .bottom-nav {
    position: fixed;
    bottom: 0; left: 0; right: 0;
    height: 70px;
    background: var(--nav-bg);
    backdrop-filter: saturate(180%) blur(12px);
    display: flex;
    justify-content: space-around;
    align-items: center;
    border-top: 1px solid rgba(255,255,255,0.15);
    z-index: 12000;
    padding-bottom: env(safe-area-inset-bottom);
  }
  .bottom-nav a,
  .bottom-nav button {
    color: #eee;
    text-decoration: none;
    font-size: 0.85rem;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    flex-grow: 1;
    border: none;
    background: none;
    cursor: pointer;
    padding: 6px 0 4px;
    user-select: none;
    transition: color 0.3s ease;
    font-weight: 700;
    letter-spacing: 0.06em;
    font-family: var(--font-family);
  }
  .bottom-nav a:hover,
  .bottom-nav button:hover,
  .bottom-nav a:focus,
  .bottom-nav button:focus {
    color: #e50914;
    outline: none;
  }
  .bottom-nav svg {
    width: 28px;
    height: 28px;
    margin-bottom: 6px;
    fill: currentColor;
  }
  .profile-btn-icon {
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .profile-btn-icon svg,
  .profile-btn-icon img {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    object-fit: cover;
    fill: currentColor;
  }

  .profile-menu-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.85);
    z-index: 14000;
    align-items: center;
    justify-content: center;
  }
  .profile-menu-overlay.active {
    display: flex;
  }
  .profile-menu-content {
    background: none;
    padding: 25px 30px;
    border-radius: 10px;
    max-width: 320px;
    width: 90%;
    color: white;
    text-align: center;
    font-family: var(--font-family);
    user-select: none;
    position: relative;
  }
  .profile-menu-links {
    display: flex;
    flex-direction: column;
    gap: 12px;
  }
  .profile-menu-links a,
  .profile-menu-links button.logout-btn {
    display: block;
    padding: 12px 0;
    color: white;
    text-decoration: none;
    font-weight: 900;
    font-size: 1.6rem;
    background: none;
    border: none;
    cursor: pointer;
    width: 100%;
    border-radius: 6px;
    transition: background 0.2s ease;
  }
  .profile-menu-links a:hover,
  .profile-menu-links button.logout-btn:hover {
    background: #222;
  }
  .logout-btn {
    color: #e50914;
    font-weight: 700;
  }
  .profile-menu-close {
    position: fixed;
    top: 15px;
    right: 15px;
    font-size: 36px;
    background: none;
    border: none;
    color: white;
    cursor: pointer;
    z-index: 15000;
    user-select: none;
    line-height: 1;
  }
</style>
</head>
<body>

<main>

  <!-- HERO BÖLÜMÜ -->
  <section class="hero" role="banner" aria-label="Ana tanıtım">
    <div class="hero-inner" tabindex="0">
      <?php if ($heroSlide): ?>
        <?php if ($heroCategory): ?>
          <div class="single-category"><?= htmlspecialchars($heroCategory) ?></div>
        <?php endif; ?>
        <h1 class="hero-title"><?= htmlspecialchars($heroContent['title'] ?? 'Diziflix') ?></h1>
        <p class="hero-desc"><?= htmlspecialchars($overview) ?></p>
        <div class="hero-actions">
          <button class="btn btn-play" aria-label="Oynat" onclick="location.href='play.php?id=<?= urlencode($heroSlide['media_id']) ?>&type=<?= urlencode($heroSlide['media_type']) ?>'">▶ Oynat</button>
          <button class="btn btn-info" aria-label="Daha fazla" onclick="location.href='details.php?id=<?= urlencode($heroSlide['media_id']) ?>&type=<?= urlencode($heroSlide['media_type']) ?>'">ℹ Daha fazla</button>
        </div>
      <?php else: ?>
        <h1 class="hero-title">Hoşgeldiniz</h1>
      <?php endif; ?>
    </div>
  </section>

  <!-- KATEGORİLER -->
  <?php foreach($categories as $cat): ?>
    <?php
      $stmt = $pdo->prepare("SELECT * FROM contents WHERE kategori_id = ? ORDER BY created_at DESC LIMIT 15");
      $stmt->execute([$cat['id']]);
      $contents = $stmt->fetchAll();
      if (count($contents) === 0) continue;
    ?>
    <section class="category-group" aria-label="<?= htmlspecialchars($cat['name']) ?>">
      <h2><?= htmlspecialchars($cat['name']) ?></h2>
      <div class="row" role="list">
        <?php foreach ($contents as $content): ?>
          <div class="card" role="listitem" tabindex="0" onclick="location.href='details.php?id=<?= urlencode($content['id']) ?>&type=<?= urlencode($content['type']) ?>'">
            <picture>
              <source media="(max-width: 600px)" srcset="<?= htmlspecialchars(poster_url($content, true)) ?>">
              <img 
                src="<?= htmlspecialchars(poster_url($content, false)) ?>" 
                alt="<?= htmlspecialchars($content['title']) ?>" 
                loading="lazy" 
                decoding="async" 
                data-poster-path="<?= htmlspecialchars(poster_url($content, true)) ?>" 
                data-backdrop-path="<?= htmlspecialchars(poster_url($content, false)) ?>"
              />
            </picture>
            <div class="card-title"><?= htmlspecialchars($content['title']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>

  <!-- KOLEKSİYONLAR -->
  <?php foreach ($collections as $col): ?>
    <?php
      $cmStmt = $pdo->prepare("
        SELECT cm.koleksiyon_id, cm.media_id, cm.media_type, c.* 
        FROM koleksiyon_medya cm
        JOIN contents c ON cm.media_id = c.id AND cm.media_type = c.type
        WHERE cm.koleksiyon_id = ?
        ORDER BY cm.added_at DESC
        LIMIT 15
      ");
      $cmStmt->execute([$col['id']]);
      $medias = $cmStmt->fetchAll(PDO::FETCH_ASSOC);
      if (count($medias) === 0) continue;
    ?>
    <section class="category-group" aria-label="<?= htmlspecialchars($col['ad']) ?>">
      <h2><?= htmlspecialchars($col['ad']) ?></h2>
      <?php if (!empty($col['aciklama'])): ?>
        <p class="collection-desc"><?= htmlspecialchars($col['aciklama']) ?></p>
      <?php endif; ?>
      <div class="row" role="list">
        <?php foreach ($medias as $media): ?>
          <div class="card" role="listitem" tabindex="0"
               onclick="location.href='details.php?id=<?= urlencode($media['id']) ?>&type=<?= urlencode($media['type']) ?>'">
            <picture>
              <source media="(max-width: 600px)" srcset="<?= htmlspecialchars(poster_url($media, true)) ?>">
              <img 
                src="<?= htmlspecialchars(poster_url($media, false)) ?>" 
                alt="<?= htmlspecialchars($media['title'] ?? '') ?>" 
                loading="lazy" 
                decoding="async" 
                data-poster-path="<?= htmlspecialchars(poster_url($media, true)) ?>" 
                data-backdrop-path="<?= htmlspecialchars(poster_url($media, false)) ?>"
              />
            </picture>
            <div class="card-title"><?= htmlspecialchars($media['title'] ?? '') ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>

  <!-- DİZİLER -->
  <section class="section" aria-label="Diziler">
    <h2>Diziler</h2>
    <div class="row" role="list">
      <?php foreach($diziler as $item): ?>
        <div class="card" role="listitem" tabindex="0" onclick="location.href='details.php?id=<?= urlencode($item['id']) ?>&type=<?= urlencode($item['type']) ?>'">
          <picture>
            <source media="(max-width: 600px)" srcset="<?= htmlspecialchars(poster_url($item, true)) ?>">
            <img 
              src="<?= htmlspecialchars(poster_url($item, false)) ?>" 
              alt="<?= htmlspecialchars($item['title']) ?>" 
              loading="lazy" 
              decoding="async" 
              data-poster-path="<?= htmlspecialchars(poster_url($item, true)) ?>" 
              data-backdrop-path="<?= htmlspecialchars(poster_url($item, false)) ?>"
            />
          </picture>
          <div class="card-title"><?= htmlspecialchars($item['title']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- FİLMLER -->
  <section class="section" aria-label="Filmler">
    <h2>Filmler</h2>
    <div class="row" role="list">
      <?php foreach($filmler as $item): ?>
        <div class="card" role="listitem" tabindex="0" onclick="location.href='details.php?id=<?= urlencode($item['id']) ?>&type=<?= urlencode($item['type']) ?>'">
          <picture>
            <source media="(max-width: 600px)" srcset="<?= htmlspecialchars(poster_url($item, true)) ?>">
            <img 
              src="<?= htmlspecialchars(poster_url($item, false)) ?>" 
              alt="<?= htmlspecialchars($item['title']) ?>" 
              loading="lazy" 
              decoding="async" 
              data-poster-path="<?= htmlspecialchars(poster_url($item, true)) ?>" 
              data-backdrop-path="<?= htmlspecialchars(poster_url($item, false)) ?>"
            />
          </picture>
          <div class="card-title"><?= htmlspecialchars($item['title']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ANİMELER -->
  <section class="section" aria-label="Animeler">
    <h2>Animeler</h2>
    <div class="row" role="list">
      <?php foreach($animeler as $item): ?>
        <div class="card" role="listitem" tabindex="0" onclick="location.href='details.php?id=<?= urlencode($item['id']) ?>&type=<?= urlencode($item['type']) ?>'">
          <picture>
            <source media="(max-width: 600px)" srcset="<?= htmlspecialchars(poster_url($item, true)) ?>">
            <img 
              src="<?= htmlspecialchars(poster_url($item, false)) ?>" 
              alt="<?= htmlspecialchars($item['title']) ?>" 
              loading="lazy" 
              decoding="async" 
              data-poster-path="<?= htmlspecialchars(poster_url($item, true)) ?>" 
              data-backdrop-path="<?= htmlspecialchars(poster_url($item, false)) ?>"
            />
          </picture>
          <div class="card-title"><?= htmlspecialchars($item['title']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

</main>

<!-- ALT MENÜ -->
<nav class="bottom-nav" role="navigation" aria-label="Mobil alt menü">
  <a href="/" title="Anasayfa" aria-label="Anasayfa" tabindex="0">
    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="currentColor" >
      <path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/>
    </svg>
    Ana Sayfa
  </a>
  <a href="/yeni-populer" title="Yeni & Popüler" aria-label="Yeni & Popüler" tabindex="0">
    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="currentColor" >
      <path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/>
    </svg>
    Yeni & Popüler
  </a>

  <?php if ($userLoggedIn): ?>
    <button 
      class="profile-btn" 
      aria-haspopup="dialog" 
      aria-expanded="false" 
      aria-controls="profileMenu"
      type="button"
      id="profileButton"
      aria-label="Profilim menüsünü aç"
    >
      <span class="profile-btn-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="currentColor" width="28" height="28" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
          <path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/>
        </svg>
      </span>
      Profilim
    </button>
  <?php else: ?>
    <button id="openAuth" aria-label="Giriş Yap" tabindex="0" style="background:none;border:none;color:#eee;display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:0.85rem;cursor:pointer;font-weight:700;letter-spacing:0.06em;">
      <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="currentColor" width="28" height="28" style="margin-bottom:6px;">
        <path d="M10 17v-3H3v-4h7V7l5 5-5 5zm9-14H5c-1.1 0-2 .9-2 2v4h2V5h14v14H5v-4H3v4c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2z"/>
      </svg>
      Giriş / Kayıt
    </button>
  <?php endif; ?>
</nav>

<!-- AUTH MODAL -->
<div class="auth-overlay" id="authOverlay" role="dialog" aria-modal="true" aria-label="Giriş veya Kayıt">
  <div class="auth-box" aria-labelledby="authTitle">
    <button class="auth-close" aria-label="Kapat" id="closeAuth">&times;</button>
    <div class="auth-tabs">
      <div class="auth-tab active" data-target="loginForm">Giriş Yap</div>
      <div class="auth-tab" data-target="registerForm">Kayıt Ol</div>
    </div>
    <div id="loginForm" class="auth-form active">
      <div id="loginMessage" class="auth-error" style="display:none;"></div>
      <label for="loginEmail">E-posta</label>
      <input type="email" id="loginEmail" name="email" placeholder="sen@ornek.com" required />
      <label for="loginPassword">Şifre</label>
      <input type="password" id="loginPassword" name="password" placeholder="Şifreniz" required />
      <button class="auth-submit" data-action="login">Giriş Yap</button>
      <div class="auth-switch">Hesabın yok mu? <span data-switch="registerForm">Kayıt Ol</span></div>
    </div>
    <div id="registerForm" class="auth-form">
      <div id="registerMessage" class="auth-error" style="display:none;"></div>
      <label for="registerName">Ad Soyad</label>
      <input type="text" id="registerName" name="name" placeholder="Ad Soyad" required />
      <label for="registerEmail">E-posta</label>
      <input type="email" id="registerEmail" name="email" placeholder="sen@ornek.com" required />
      <label for="registerPassword">Şifre</label>
      <input type="password" id="registerPassword" name="password" placeholder="Şifre" required />
      <button class="auth-submit" data-action="register">Kayıt Ol</button>
      <div class="auth-switch">Zaten hesabın var mı? <span data-switch="loginForm">Giriş Yap</span></div>
    </div>
  </div>
</div>

<!-- PROFİL MENÜ -->
<div
  class="profile-menu-overlay"
  id="profileMenu"
  role="dialog"
  aria-modal="true"
  aria-labelledby="profileMenuTitle"
  tabindex="-1"
>
  <div class="profile-menu-content">
    <nav class="profile-menu-links" role="menu">
      <a href="/user/panel.php" role="menuitem" tabindex="0">Profil</a>
      <a href="/user/hesap_ayarlari.php" role="menuitem" tabindex="0">Hesap Ayarları</a>
      <a href="/user/izleme_listesi.php" role="menuitem" tabindex="0">İzleme Listesi</a>
      <a href="/user/bildirimler.php" role="menuitem" tabindex="0">Bildirimler</a>
      <a href="/user/istekler.php" role="menuitem" tabindex="0">İstekler</a>
      <form action="/logout.php" method="post" style="margin:0;">
        <button type="submit" class="logout-btn" role="menuitem" tabindex="0">Çıkış Yap</button>
      </form>
    </nav>
  </div>
  <button class="profile-menu-close" aria-label="Profil menüsünü kapat" id="closeProfileMenu">&times;</button>
</div>

<script>
  (function(){
    const profileBtn = document.getElementById('profileButton');
    const profileMenu = document.getElementById('profileMenu');
    const closeBtn = document.getElementById('closeProfileMenu');

    function openMenu() {
      if (!profileMenu) return;
      profileMenu.classList.add('active');
      if (profileBtn) profileBtn.setAttribute('aria-expanded', 'true');
      profileMenu.focus();
      document.body.style.overflow = 'hidden';
    }
    function closeMenu() {
      if (!profileMenu) return;
      profileMenu.classList.remove('active');
      if (profileBtn) profileBtn.setAttribute('aria-expanded', 'false');
      if (profileBtn) profileBtn.focus();
      document.body.style.overflow = '';
    }

    if (profileBtn) {
      profileBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        if (profileMenu?.classList.contains('active')) {
          closeMenu();
        } else {
          openMenu();
        }
      });
    }

    if (closeBtn) {
      closeBtn.addEventListener('click', closeMenu);
    }

    document.addEventListener('click', (e) => {
      if (profileMenu?.classList.contains('active') && !profileMenu.contains(e.target) && e.target !== profileBtn) {
        closeMenu();
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && profileMenu?.classList.contains('active')) {
        closeMenu();
      }
    });

    function updatePosters() {
      const cards = document.querySelectorAll('.card img');
      const isMobile = window.innerWidth <= 600;
      cards.forEach(img => {
        const poster = img.getAttribute('data-poster-path');
        const backdrop = img.getAttribute('data-backdrop-path');
        if (isMobile && poster) {
          img.src = poster;
        } else if (!isMobile && backdrop) {
          img.src = backdrop;
        }
      });
    }

    window.addEventListener('load', updatePosters);
    window.addEventListener('resize', updatePosters);

    // Auth modal logic
    const authOverlay = document.getElementById('authOverlay');
    const openAuth = document.getElementById('openAuth');
    const closeAuth = document.getElementById('closeAuth');
    const tabs = document.querySelectorAll('.auth-tab');
    const forms = {
      loginForm: document.getElementById('loginForm'),
      registerForm: document.getElementById('registerForm')
    };
    const loginMessage = document.getElementById('loginMessage');
    const registerMessage = document.getElementById('registerMessage');

    function showTab(target) {
      tabs.forEach(t => t.classList.toggle('active', t.dataset.target === target));
      Object.entries(forms).forEach(([k, el]) => {
        el.classList.toggle('active', k === target);
      });
      // clear messages
      loginMessage.style.display = 'none';
      registerMessage.style.display = 'none';
    }

    if (openAuth) {
      openAuth.addEventListener('click', () => {
        authOverlay.classList.add('active');
        showTab('loginForm');
      });
    }
    if (closeAuth) {
      closeAuth.addEventListener('click', () => {
        authOverlay.classList.remove('active');
      });
    }
    tabs.forEach(t => {
      t.addEventListener('click', () => showTab(t.dataset.target));
    });
    document.querySelectorAll('[data-switch]').forEach(el => {
      el.addEventListener('click', () => {
        showTab(el.dataset.switch);
      });
    });

    async function submitAuth(action) {
  let payload = new FormData();
  payload.append('auth_action', action);
  if (action === 'login') {
    payload.append('email', document.getElementById('loginEmail').value);
    payload.append('password', document.getElementById('loginPassword').value);
  } else if (action === 'register') {
    payload.append('name', document.getElementById('registerName').value);
    payload.append('email', document.getElementById('registerEmail').value);
    payload.append('password', document.getElementById('registerPassword').value);
  }
  
  try {
    const res = await fetch(window.location.href, {
      method: 'POST',
      body: payload,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    });
    const data = await res.json();

    if (data.success) {
      // Başarılıysa modalı kapat
      const authOverlay = document.getElementById('authOverlay');
      if (authOverlay) authOverlay.classList.remove('active');

      // Başarı mesajını göster (isteğe bağlı)
      if(action === 'login') {
        const loginMessage = document.getElementById('loginMessage');
        loginMessage.className = 'auth-success';
        loginMessage.textContent = data.message;
        loginMessage.style.display = 'block';
      } else if(action === 'register') {
        const registerMessage = document.getElementById('registerMessage');
        registerMessage.className = 'auth-success';
        registerMessage.textContent = data.message;
        registerMessage.style.display = 'block';
      }
      
      // 100 ms sonra sayfayı yenile
      setTimeout(() => {
        window.location.reload();
      }, 100);
    } else {
      // Başarısızsa hata mesajı göster
      if(action === 'login') {
        const loginMessage = document.getElementById('loginMessage');
        loginMessage.className = 'auth-error';
        loginMessage.textContent = data.message;
        loginMessage.style.display = 'block';
      } else if(action === 'register') {
        const registerMessage = document.getElementById('registerMessage');
        registerMessage.className = 'auth-error';
        registerMessage.textContent = data.message;
        registerMessage.style.display = 'block';
      }
    }

  } catch(err) {
    console.error('Submit auth error:', err);
  }
}


    document.querySelectorAll('.auth-submit').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const action = btn.dataset.action;
        submitAuth(action);
      });
    });

    // close modal on outside click
    authOverlay.addEventListener('click', (e) => {
      if (e.target === authOverlay) {
        authOverlay.classList.remove('active');
      }
    });

    // escape closes auth
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        if (authOverlay.classList.contains('active')) authOverlay.classList.remove('active');
      }
    });
  })();
</script>

</body>
</html>
