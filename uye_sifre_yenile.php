<?php
/**
 * Splendora — e-postadaki bağlantıyla yeni şifre belirleme.
 * Kod tek kullanımlıktır; şifre değişince üyenin tüm açık oturumları kapanır, bu cihazda oturum açılır.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'uye.php';

header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');   // bağlantıdaki kod başka sitelere sızmasın

$kod = (string)($_GET['kod'] ?? $_POST['kod'] ?? '');
$kayit = null;
if (preg_match('/^[a-f0-9]{64}$/', $kod)) {
    $s = $db->prepare("SELECT r.id, r.uye_id, u.ad FROM uye_sifre_sifirlama r JOIN uyeler u ON u.uye_id = r.uye_id WHERE r.token_ozet = ? AND r.son_gecerlilik > ?");
    $s->execute([hash('sha256', $kod), date('Y-m-d H:i:s')]);
    $kayit = $s->fetch(PDO::FETCH_ASSOC) ?: null;
}
$hatalar = [];

if ($kayit && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $yeni = (string)($_POST['yeni'] ?? '');
    if (mb_strlen($yeni) < UYE_SIFRE_EN_AZ) $hatalar[] = 'Şifre en az ' . UYE_SIFRE_EN_AZ . ' karakter olmalı.';
    elseif ($yeni !== (string)($_POST['yeni2'] ?? '')) $hatalar[] = 'Şifreler birbiriyle aynı değil.';
    if (!$hatalar) {
        $db->beginTransaction();
        $sil = $db->prepare("DELETE FROM uye_sifre_sifirlama WHERE id = ?");
        $sil->execute([$kayit['id']]);
        if ($sil->rowCount() !== 1) {          // aynı anda iki kez gönderildiyse yalnızca biri geçer
            $db->rollBack();
            header('Location: uye_sifre_yenile.php');
            exit;
        }
        $hash = password_hash($yeni, PASSWORD_DEFAULT);
        $db->prepare("UPDATE uyeler SET sifre = ?, son_giris = ? WHERE uye_id = ?")->execute([$hash, date('Y-m-d H:i:s'), $kayit['uye_id']]);
        $db->prepare("DELETE FROM uye_sifre_sifirlama WHERE uye_id = ?")->execute([$kayit['uye_id']]);
        $db->commit();
        uye_oturum_ac(['uye_id' => $kayit['uye_id'], 'sifre' => $hash]);
        $_SESSION['hesap_mesaj'] = 'Yeni şifreniz kaydedildi ve giriş yaptınız.';
        header('Location: hesap.php');
        exit;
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
    <title>Yeni Şifre | Splendora</title>
    <meta name="robots" content="noindex">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <link rel="stylesheet" href="assets/hesap.css?v=1">
</head>
<body>
<?php include 'header.php'; ?>

<main class="hesap-sayfa">
    <h1>Yeni Şifre Belirleyin</h1>
    <div class="hesap-kart" style="max-width:480px;margin:24px auto 0">
        <?php if (!$kayit): ?>
            <div class="uyari hata">Bu bağlantı geçersiz ya da süresi dolmuş. Bağlantılar 1 saat geçerlidir ve yalnızca bir kez kullanılabilir.</div>
            <a href="uye_sifremi_unuttum.php" class="hesap-btn koyu" style="display:block;text-align:center;text-decoration:none;margin-top:14px">Yeni bağlantı iste</a>
        <?php else: ?>
            <form method="POST" action="uye_sifre_yenile.php">
                <?= csrf_input() ?>
                <input type="hidden" name="kod" value="<?= htmlspecialchars($kod) ?>">
                <p class="aciklama">Merhaba <?= htmlspecialchars($kayit['ad']) ?>, hesabınız için yeni bir şifre yazın.</p>
                <?php if ($hatalar): ?><div class="uyari hata"><?= htmlspecialchars(implode(' ', $hatalar)) ?></div><?php endif; ?>
                <div class="alan"><label for="yeni">Yeni şifre</label><input id="yeni" name="yeni" type="password" required minlength="<?= UYE_SIFRE_EN_AZ ?>" autocomplete="new-password"></div>
                <div class="alan"><label for="yeni2">Yeni şifre (tekrar)</label><input id="yeni2" name="yeni2" type="password" required minlength="<?= UYE_SIFRE_EN_AZ ?>" autocomplete="new-password"></div>
                <button type="submit" class="hesap-btn koyu">Şifreyi kaydet</button>
            </form>
        <?php endif; ?>
    </div>
</main>

<?php include 'footer.php'; ?>
</body>
</html>
