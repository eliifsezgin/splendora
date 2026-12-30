<?php
require 'guvenlik.php';   // oturum + csrf
include("baglan.php");
require_once 'giris_siniri.php';
require_once 'iki_adim.php';

/** Giriş tamam: oturumu aç ve panele geç */
function admin_oturum_ac(PDO $db, array $kullanici): void
{
    giris_temizle($db, 'admin', $kullanici['email']);
    unset($_SESSION['iki_adim']);
    session_regenerate_id(true);   // oturum sabitleme saldırısına karşı
    $_SESSION['admin_giris'] = true;
    $_SESSION['admin_email'] = $kullanici['email'];
    header("Location: admin.php");
    exit;
}

// Zaten giriş yaptıysa yönlendir
if (isset($_SESSION['admin_giris'])) {
    header("Location: admin.php");
    exit;
}

$hata = "";
$bilgi = "";
$islem = $_POST['islem'] ?? '';
if (isset($_GET['iptal'])) unset($_SESSION['iki_adim']);

// 2. adım: e-postaya gelen kod
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($islem, ['kod', 'yeniden'], true) && !empty($_SESSION['iki_adim'])) {
    csrf_dogrula();
    $b = $_SESSION['iki_adim'];
    $sorgu = $db->prepare("SELECT * FROM yoneticiler WHERE yonetici_id = ?");
    $sorgu->execute([$b['id']]);
    $kullanici = $sorgu->fetch(PDO::FETCH_ASSOC);
    if (!$kullanici) {
        unset($_SESSION['iki_adim']);
        $hata = 'Oturum geçersiz. Lütfen yeniden giriş yapın.';
    } elseif ($islem === 'yeniden') {
        if (time() - $b['gonderim'] < IKI_ADIM_YENIDEN) {
            $hata = 'Yeni kod için biraz bekleyin (' . (IKI_ADIM_YENIDEN - (time() - $b['gonderim'])) . ' sn).';
        } elseif (giris_engelli($db, 'admin', $kullanici['email'])) {
            $hata = 'Çok fazla hatalı deneme yapıldı. Güvenliğiniz için giriş 15 dakika kapatıldı.';
        } else {
            $bilgi = iki_adim_kod_gonder($db, $kullanici) ? 'Yeni kod gönderildi.' : '';
            if (!$bilgi) $hata = 'Kod gönderilemedi. E-posta ayarlarını kontrol edin.';
        }
    } elseif (giris_engelli($db, 'admin', $kullanici['email'])) {
        unset($_SESSION['iki_adim']);
        $hata = 'Çok fazla hatalı deneme yapıldı. Güvenliğiniz için giriş 15 dakika kapatıldı.';
    } else {
        $sonuc = iki_adim_dogrula((string)($_POST['kod'] ?? ''));
        if ($sonuc === 'tamam') {
            if (($_POST['hatirla'] ?? '') === '1') iki_adim_cihaz_hatirla($db, (int)$kullanici['yonetici_id']);
            admin_oturum_ac($db, $kullanici);
        }
        giris_kaydet($db, 'admin', $kullanici['email']);
        if ($sonuc === 'hatali') {
            $hata = 'Kod hatalı. Kalan deneme: ' . (IKI_ADIM_DENEME - $_SESSION['iki_adim']['deneme']) . '.';
        } else {
            $hata = $sonuc === 'sure' ? 'Kodun süresi doldu. Yeni kod isteyin.' : 'Çok fazla hatalı kod girildi. Yeni kod isteyin.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    unset($_SESSION['iki_adim']);
    $email = trim($_POST['email'] ?? '');
    $sifre = $_POST['sifre'] ?? '';

    if ($email && $sifre && giris_engelli($db, 'admin', $email)) {
        $hata = 'Çok fazla hatalı deneme yapıldı. Güvenliğiniz için giriş 15 dakika kapatıldı.';
    } elseif ($email && $sifre) {
        $sorgu = $db->prepare("SELECT * FROM yoneticiler WHERE email = ?");
        $sorgu->execute([$email]);
        $kullanici = $sorgu->fetch(PDO::FETCH_ASSOC);

        // password_verify ile güvenli şifre kontrolü
        if ($kullanici && password_verify($sifre, $kullanici['sifre'])) {
            if (!iki_adim_gerekli($db, $kullanici)) admin_oturum_ac($db, $kullanici);
            // Şifre doğru ama kod gerekiyor: e-postaya gönder, ikinci adıma geç
            if (!iki_adim_kod_gonder($db, $kullanici)) {
                unset($_SESSION['iki_adim']);
                $hata = 'Doğrulama kodu e-postayla gönderilemedi. E-posta ayarları değiştiyse ya da çalışmıyorsa kodu kapatmak için README.md dosyasındaki “Giriş kodu” bölümüne bakın.';
            }
        } else {
            if (!$kullanici) password_hash($sifre, PASSWORD_DEFAULT);   // süre farkı hesabın varlığını ele vermesin
            giris_kaydet($db, 'admin', $email);
            $hata = "E-posta veya şifre hatalı!";
        }
    } else {
        $hata = "Tüm alanları doldurun.";
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora | Giriş</title>
    <meta name="robots" content="noindex, nofollow">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500&family=Poppins:wght@300;400;500;600&display=swap');

        :root {
            --pink:      #fdf1f3;
            --rose:      #e8c4c7;
            --rose-dark: #c9a2a8;
            --border:    #ecdede;
            --text:      #2e2222;
            --muted:     #999;
            --bg:        #faf8f8;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .login-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 24px;
            padding: 48px 40px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 8px 30px rgba(201,162,168,0.12);
        }

        .login-logo {
            font-family: 'Playfair Display', serif;
            font-size: 26px;
            letter-spacing: 8px;
            color: var(--rose-dark);
            text-transform: uppercase;
            text-align: center;
            margin-bottom: 6px;
        }

        .login-sub {
            text-align: center;
            font-size: 10px;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 36px;
        }

        .error-box {
            background: #fef2f2;
            border: 1px solid #f5c5c5;
            border-radius: 10px;
            padding: 11px 14px;
            font-size: 12px;
            color: #e07070;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-group { margin-bottom: 18px; }

        .form-group label {
            display: block;
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 7px;
        }

        .form-group input {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid var(--border);
            border-radius: 11px;
            font-family: 'Poppins', sans-serif;
            font-size: 13px;
            background: var(--bg);
            color: var(--text);
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .form-group input:focus {
            border-color: var(--rose-dark);
            box-shadow: 0 0 0 3px rgba(201,162,168,0.12);
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            background: var(--rose);
            border: none;
            border-radius: 13px;
            font-family: 'Poppins', sans-serif;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            color: var(--text);
            cursor: pointer;
            transition: all 0.25s;
            margin-top: 6px;
        }

        .btn-login:hover {
            background: #ddb0b4;
            box-shadow: 0 6px 18px rgba(201,162,168,0.35);
            transform: translateY(-2px);
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            font-size: 11px;
            color: var(--muted);
            text-decoration: none;
            letter-spacing: 1px;
            transition: color 0.2s;
        }
        .back-link:hover { color: var(--rose-dark); }
    </style>
</head>
<body>
<div class="login-card">
    <div class="login-logo">Splendora</div>
    <div class="login-sub">Admin Paneli</div>

    <?php if ($hata): ?>
        <div class="error-box"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($hata) ?></div>
    <?php endif; ?>
    <?php if ($bilgi): ?>
        <div class="error-box" style="background:#effaf4;border-color:#cdebdc;color:#2f7a55"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($bilgi) ?></div>
    <?php endif; ?>

    <?php if (!empty($_SESSION['iki_adim'])): ?>
    <p style="font-size:13px;line-height:1.7;color:#666;text-align:center;margin-bottom:22px">
        <i class="fas fa-envelope-open-text" style="color:var(--rose-dark);font-size:22px;display:block;margin-bottom:10px"></i>
        <strong><?= htmlspecialchars(iki_adim_eposta_gizle($_SESSION['iki_adim']['email'])) ?></strong> adresine 6 haneli bir kod gönderdik.
    </p>
    <form method="POST" action="login.php">
        <?= csrf_input() ?>
        <input type="hidden" name="islem" value="kod">
        <div class="form-group">
            <label for="kod">Doğrulama kodu</label>
            <input type="text" id="kod" name="kod" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" required autofocus
                   style="text-align:center;font-size:22px;letter-spacing:8px" placeholder="••••••">
        </div>
        <label style="display:flex;gap:8px;align-items:center;font-size:12px;color:#777;margin-bottom:14px"><input type="checkbox" name="hatirla" value="1"> Bu cihazı <?= IKI_ADIM_CIHAZ_GUN ?> gün hatırla</label>
        <button type="submit" class="btn-login"><i class="fas fa-shield-alt" style="margin-right:8px"></i>Doğrula</button>
    </form>
    <form method="POST" action="login.php" style="text-align:center;margin-top:14px">
        <?= csrf_input() ?>
        <input type="hidden" name="islem" value="yeniden">
        <button type="submit" style="background:none;border:none;color:var(--rose-dark);font-family:inherit;font-size:12px;cursor:pointer;text-decoration:underline">Kod gelmedi, yeniden gönder</button>
    </form>
    <a href="login.php?iptal=1" class="back-link">← Farklı hesapla giriş</a>
    <?php else: ?>
    <form method="POST" action="login.php">
        <div class="form-group">
            <label>E-posta</label>
            <input type="email" name="email" placeholder="admin@splendora.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label>Şifre</label>
            <input type="password" name="sifre" placeholder="••••••••" required>
        </div>
        <button type="submit" class="btn-login">
            <i class="fas fa-sign-in-alt" style="margin-right:8px"></i>Giriş Yap
        </button>
    </form>
    <a href="anasayfa.php" class="back-link">← Siteye Dön</a>
    <?php endif; ?>
</div>
</body>
</html>