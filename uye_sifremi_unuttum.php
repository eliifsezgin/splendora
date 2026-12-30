<?php
/**
 * Splendora — müşteri "Şifremi unuttum": e-postaya 1 saat geçerli, tek kullanımlık bağlantı gönderir.
 * Hesabın var olup olmadığı ele verilmez: her durumda aynı mesaj gösterilir.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'uye.php';
require_once 'eposta.php';
require_once 'eposta_sablon.php';

header('X-Robots-Tag: noindex');
const SIFIRLAMA_SURE = 3600;

$eposta_hazir = eposta_acik(eposta_ayarlari($db));
$email = '';
$hata = '';
$gonderildi = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $eposta_hazir) {
    csrf_dogrula();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $hata = 'Geçerli bir e-posta adresi girin.';
    } elseif (giris_engelli($db, 'sifirla', $email)) {
        $hata = 'Kısa sürede çok fazla istek yapıldı. Lütfen bir saat sonra tekrar deneyin.';
    } else {
        giris_kaydet($db, 'sifirla', $email);
        $s = $db->prepare("SELECT uye_id, ad FROM uyeler WHERE email = ?");
        $s->execute([$email]);
        if ($uye = $s->fetch(PDO::FETCH_ASSOC)) {
            $kod = bin2hex(random_bytes(32));
            $db->prepare("DELETE FROM uye_sifre_sifirlama WHERE uye_id = ? OR son_gecerlilik < ?")->execute([$uye['uye_id'], date('Y-m-d H:i:s')]);
            $db->prepare("INSERT INTO uye_sifre_sifirlama (uye_id, token_ozet, son_gecerlilik, olusturma) VALUES (?, ?, ?, ?)")
               ->execute([$uye['uye_id'], hash('sha256', $kod), date('Y-m-d H:i:s', time() + SIFIRLAMA_SURE), date('Y-m-d H:i:s')]);
            sifre_sifirlama_eposta($db, $email, $uye['ad'], tam_adres('uye_sifre_yenile.php?kod=' . $kod));
        }
        $gonderildi = true;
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
    <title>Şifremi Unuttum | Splendora</title>
    <meta name="robots" content="noindex">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <link rel="stylesheet" href="assets/hesap.css?v=1">
</head>
<body>
<?php include 'header.php'; ?>

<main class="hesap-sayfa">
    <h1>Şifremi Unuttum</h1>
    <p class="alt-baslik">Üye olurken kullandığınız e-posta adresine yeni şifre belirleme bağlantısı gönderelim.</p>

    <div class="hesap-kart" style="max-width:480px;margin:0 auto">
        <?php if (!$eposta_hazir): ?>
            <div class="uyari">Şifre sıfırlama e-postası şu an gönderilemiyor. Lütfen <a href="iletisim.php" style="color:var(--logo-color)">bize yazın</a>; hesabınızı doğrulayıp yardımcı olalım.</div>
        <?php elseif ($gonderildi): ?>
            <div class="uyari basari">Bu adresle kayıtlı bir hesap varsa birkaç dakika içinde bir e-posta alacaksınız. Bağlantı 1 saat geçerlidir. Gelen kutunuzda göremezseniz <strong>gereksiz / spam</strong> klasörüne de bakın.</div>
            <a href="uye_giris.php" class="hesap-btn koyu" style="display:block;text-align:center;text-decoration:none;margin-top:14px">Giriş sayfasına dön</a>
        <?php else: ?>
            <form method="POST" action="uye_sifremi_unuttum.php">
                <?= csrf_input() ?>
                <?php if ($hata): ?><div class="uyari hata"><?= htmlspecialchars($hata) ?></div><?php endif; ?>
                <div class="alan">
                    <label for="email">E-posta</label>
                    <input id="email" name="email" type="email" required maxlength="150" autocomplete="email" value="<?= htmlspecialchars($email) ?>">
                </div>
                <button type="submit" class="hesap-btn koyu">Bağlantı gönder</button>
                <p style="font-size:12px;color:#999;margin-top:12px;text-align:center"><a href="uye_giris.php" style="color:var(--logo-color)">Giriş sayfasına dön</a></p>
            </form>
        <?php endif; ?>
    </div>
</main>

<?php include 'footer.php'; ?>
</body>
</html>
