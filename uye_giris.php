<?php
/**
 * Splendora — Müşteri girişi ve üyelik (tek sayfada iki form).
 * ?git=sayfa.php → girişten sonra o sayfaya döner (yalnızca site içi).
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'uye.php';

header('X-Robots-Tag: noindex');
$git = guvenli_donus($_GET['git'] ?? $_POST['git'] ?? null);
if (aktif_uye($db)) { header('Location: ' . $git); exit; }

$hatalar = ['giris' => [], 'kayit' => []];
$giris_email = '';
$kayit = ['ad' => '', 'soyad' => '', 'email' => '', 'telefon' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $islem = $_POST['islem'] ?? '';

    if ($islem === 'giris') {
        $giris_email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $sifre = (string)($_POST['sifre'] ?? '');
        if (uye_deneme_asildi($db, $giris_email)) {
            $hatalar['giris'][] = 'Çok fazla hatalı deneme yaptınız. Lütfen 15 dakika sonra tekrar deneyin.';
        } else {
            $s = $db->prepare("SELECT * FROM uyeler WHERE email = ?");
            $s->execute([$giris_email]);
            $uye = $s->fetch(PDO::FETCH_ASSOC);
            if ($uye && password_verify($sifre, $uye['sifre'])) {
                if (password_needs_rehash($uye['sifre'], PASSWORD_DEFAULT)) {
                    $db->prepare("UPDATE uyeler SET sifre = ? WHERE uye_id = ?")->execute([password_hash($sifre, PASSWORD_DEFAULT), $uye['uye_id']]);
                }
                $db->prepare("UPDATE uyeler SET son_giris = ? WHERE uye_id = ?")->execute([date('Y-m-d H:i:s'), $uye['uye_id']]);
                giris_temizle($db, 'uye', $giris_email);
                uye_oturum_ac($uye);
                header('Location: ' . $git);
                exit;
            }
            if (!$uye) password_hash($sifre, PASSWORD_DEFAULT);   // süre farkı e-postanın kayıtlı olup olmadığını ele vermesin
            uye_hatali_deneme($db, $giris_email);
            $hatalar['giris'][] = 'E-posta adresi ya da şifre hatalı.';
        }
    }

    if ($islem === 'kayit') {
        foreach ($kayit as $k => $_) $kayit[$k] = trim((string)($_POST[$k] ?? ''));
        $kayit['email'] = mb_strtolower($kayit['email']);
        $sifre  = (string)($_POST['sifre'] ?? '');
        $sifre2 = (string)($_POST['sifre2'] ?? '');
        $telefon = $kayit['telefon'] === '' ? '' : telefon_temizle($kayit['telefon']);

        if ($kayit['ad'] === '' || mb_strlen($kayit['ad']) > 100)       $hatalar['kayit'][] = 'Adınızı girin.';
        if ($kayit['soyad'] === '' || mb_strlen($kayit['soyad']) > 100) $hatalar['kayit'][] = 'Soyadınızı girin.';
        if (!filter_var($kayit['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($kayit['email']) > 150) $hatalar['kayit'][] = 'Geçerli bir e-posta adresi girin.';
        if ($kayit['telefon'] !== '' && $telefon === '') $hatalar['kayit'][] = 'Telefon numarası geçersiz (boş bırakabilirsiniz).';
        if (mb_strlen($sifre) < UYE_SIFRE_EN_AZ) $hatalar['kayit'][] = 'Şifre en az ' . UYE_SIFRE_EN_AZ . ' karakter olmalı.';
        elseif ($sifre !== $sifre2) $hatalar['kayit'][] = 'Şifreler birbiriyle aynı değil.';
        if (($_POST['kvkk'] ?? '') !== '1') $hatalar['kayit'][] = 'Üyelik için KVKK Aydınlatma Metni\'ni okuduğunuzu onaylayın.';

        if (!$hatalar['kayit']) {
            $var = $db->prepare("SELECT COUNT(*) FROM uyeler WHERE email = ?");
            $var->execute([$kayit['email']]);
            if ($var->fetchColumn()) {
                $hatalar['kayit'][] = 'Bu e-posta adresiyle zaten bir hesap var. Soldan giriş yapabilirsiniz.';
            } else {
                $db->prepare("INSERT INTO uyeler (ad, soyad, email, telefon, sifre, kayit_tarihi, son_giris) VALUES (?, ?, ?, ?, ?, ?, ?)")
                   ->execute([$kayit['ad'], $kayit['soyad'], $kayit['email'], $telefon, $sifre_hash = password_hash($sifre, PASSWORD_DEFAULT), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
                uye_oturum_ac(['uye_id' => (int)$db->lastInsertId(), 'sifre' => $sifre_hash]);
                $_SESSION['hesap_mesaj'] = 'Hoş geldiniz! Hesabınız oluşturuldu.';
                header('Location: ' . $git);
                exit;
            }
        }
    }
}
$aktif_sayfa = 'hesap';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Giriş Yap / Üye Ol | Splendora</title>
    <meta name="robots" content="noindex">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <link rel="stylesheet" href="assets/hesap.css?v=1">
</head>
<body>
<?php include 'header.php'; ?>

<main class="hesap-sayfa">
    <h1>Hesabım</h1>
    <p class="alt-baslik">Siparişlerinizi takip etmek ve bilgilerinizi bir sonraki alışverişte hazır bulmak için giriş yapın.</p>

    <?php if (isset($_GET['silindi'])): ?><div class="uyari basari" style="max-width:760px;margin:0 auto 20px">Üyeliğiniz silindi. Bizi tercih ettiğiniz için teşekkür ederiz.</div><?php endif; ?>
    <div class="giris-izgara">
        <form method="POST" class="hesap-kart" action="uye_giris.php" id="girisFormu">
            <?= csrf_input() ?>
            <input type="hidden" name="islem" value="giris">
            <input type="hidden" name="git" value="<?= htmlspecialchars($git) ?>">
            <h2>Giriş Yap</h2>
            <p class="aciklama">Daha önce üye olduysanız e-posta adresiniz ve şifrenizle girin.</p>
            <?php if ($hatalar['giris']): ?>
                <div class="uyari hata"><?= htmlspecialchars(implode(' ', $hatalar['giris'])) ?></div>
            <?php endif; ?>
            <div class="alan">
                <label for="girisEmail">E-posta</label>
                <input id="girisEmail" name="email" type="email" required autocomplete="email" value="<?= htmlspecialchars($giris_email) ?>">
            </div>
            <div class="alan">
                <label for="girisSifre">Şifre</label>
                <input id="girisSifre" name="sifre" type="password" required autocomplete="current-password">
                <small><a href="uye_sifremi_unuttum.php" style="color:var(--logo-color)">Şifremi unuttum</a></small>
            </div>
            <button type="submit" class="hesap-btn koyu">Giriş Yap</button>
        </form>

        <form method="POST" class="hesap-kart" action="uye_giris.php" id="kayitFormu">
            <?= csrf_input() ?>
            <input type="hidden" name="islem" value="kayit">
            <input type="hidden" name="git" value="<?= htmlspecialchars($git) ?>">
            <h2>Üye Ol</h2>
            <p class="aciklama">Siparişlerinizi tek yerden görün, adresinizi her seferinde yeniden yazmayın.</p>
            <?php if ($hatalar['kayit']): ?>
                <div class="uyari hata"><ul><?php foreach ($hatalar['kayit'] as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
            <div class="iki-alan">
                <div class="alan"><label for="kAd">Ad</label><input id="kAd" name="ad" required maxlength="100" autocomplete="given-name" value="<?= htmlspecialchars($kayit['ad']) ?>"></div>
                <div class="alan"><label for="kSoyad">Soyad</label><input id="kSoyad" name="soyad" required maxlength="100" autocomplete="family-name" value="<?= htmlspecialchars($kayit['soyad']) ?>"></div>
            </div>
            <div class="alan"><label for="kEmail">E-posta</label><input id="kEmail" name="email" type="email" required maxlength="150" autocomplete="email" value="<?= htmlspecialchars($kayit['email']) ?>"></div>
            <div class="alan"><label for="kTel">Telefon <span style="text-transform:none;letter-spacing:0">(isteğe bağlı)</span></label><input id="kTel" name="telefon" type="tel" autocomplete="tel" placeholder="05xx xxx xx xx" value="<?= htmlspecialchars($kayit['telefon']) ?>"></div>
            <div class="iki-alan">
                <div class="alan"><label for="kSifre">Şifre</label><input id="kSifre" name="sifre" type="password" required minlength="<?= UYE_SIFRE_EN_AZ ?>" autocomplete="new-password"></div>
                <div class="alan"><label for="kSifre2">Şifre (tekrar)</label><input id="kSifre2" name="sifre2" type="password" required minlength="<?= UYE_SIFRE_EN_AZ ?>" autocomplete="new-password"></div>
            </div>
            <label class="onay-satir"><input type="checkbox" name="kvkk" value="1" required>
                <span><a href="yasal.php?belge=kvkk" target="_blank">KVKK Aydınlatma Metni</a>'ni okudum; kişisel verilerimin üyelik ve sipariş işlemleri için işlenmesini kabul ediyorum.</span></label>
            <button type="submit" class="hesap-btn">Üye Ol</button>
        </form>
    </div>
</main>

<?php include 'footer.php'; ?>
</body>
</html>
