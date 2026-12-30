<?php
/**
 * Splendora — kartla ödeme başlangıcı: iyzico Ödeme Formu oturumu açılır ve müşteri iyzico'nun sayfasına yönlendirilir.
 * Yalnızca siparişi veren kişi (oturumdaki son sipariş) erişebilir.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'odeme_ayar.php';
require_once 'seo.php';

$id = (int)($_GET['s'] ?? 0);
if (!$id || ($_SESSION['son_siparis'] ?? null) !== $id) {
    header('Location: anasayfa.php');
    exit;
}
$q = $db->prepare("SELECT s.*, m.ad, m.soyad, m.email, m.telefon, m.adres, m.il, m.ilce FROM siparisler s JOIN musteriler m ON m.musteri_id = s.musteri_id WHERE s.siparis_id = ?");
$q->execute([$id]);
$s = $q->fetch(PDO::FETCH_ASSOC);
if (!$s || $s['odeme_durumu'] !== 'Bekliyor') {   // ödendi ya da kartlı değil
    header("Location: siparis.php?tamam=$id");
    exit;
}

$ayar = odeme_ayarlari($db);
$hata = '';
$iptal = $s['durum'] === 'İptal';
$basarisiz = isset($_GET['hata']) ? (string)($s['odeme_hata'] ?? '') : '';

// "Ödemeye geç" düğmesi (sayfa ilk açıldığında da otomatik gönderilir): POST + CSRF, böylece bağlantı önizleyicileri oturum açamaz
if (!$iptal && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (!kart_odeme_acik($ayar)) {
        $hata = 'Kartla ödeme şu an kullanılamıyor. Lütfen bizimle iletişime geçin; siparişinizi başka bir ödeme yöntemine çevirebiliriz.';
    } else {
        $tutar = iyzico_tutar($s['toplam_tutar']);
        $telefon = preg_replace('/\D/', '', $s['telefon']);
        $telefon = '+90' . substr($telefon, -10);
        // Şehir: adresin son parçası (ör. "..., Serdivan / Sakarya" → "Sakarya"); bulunamazsa Türkiye
        $sehir = (string)($s['il'] ?? '');
        if ($sehir === '') {   // il alanı eklenmeden önceki siparişler: adresin son parçası
            $parca = preg_split('/[,\/\n]+/u', trim($s['adres']));
            $sehir = trim((string)end($parca));
            if (mb_strlen($sehir) < 2 || mb_strlen($sehir) > 40 || preg_match('/\d/', $sehir)) $sehir = 'Türkiye';
        }
        $adres = ['contactName' => $s['ad'] . ' ' . $s['soyad'], 'city' => $sehir, 'country' => 'Turkey', 'address' => mb_substr($s['adres'], 0, 250)];
        $govde = [
            'locale' => 'tr',
            'conversationId' => 'SPL' . $id . '-' . bin2hex(random_bytes(4)),
            'price' => $tutar,
            'paidPrice' => $tutar,
            'currency' => 'TRY',
            'basketId' => 'S' . $id,
            'paymentGroup' => 'PRODUCT',
            'callbackUrl' => tam_adres('odeme_sonuc.php'),
            'enabledInstallments' => [1],
            'buyer' => [
                'id' => 'M' . $s['musteri_id'],
                'name' => $s['ad'],
                'surname' => $s['soyad'],
                'gsmNumber' => $telefon,
                'email' => $s['email'],
                // T.C. kimlik no sitemizde istenmez; iyzico bu alanı zorunlu tuttuğu için genel değer gönderilir
                'identityNumber' => !empty($s['fatura_tckn']) ? $s['fatura_tckn'] : '11111111111',
                'registrationAddress' => $adres['address'],
                'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                'city' => $sehir,
                'country' => 'Turkey',
            ],
            'shippingAddress' => $adres,
            'billingAddress' => $adres,
            // Tek kalem: indirim, kargo, hediye çeki düşülmüş ödenecek tutar (kalemlerin toplamı = price)
            'basketItems' => [['id' => 'S' . $id, 'name' => "Splendora sipariş #$id", 'category1' => 'Takı', 'itemType' => 'PHYSICAL', 'price' => $tutar]],
        ];
        $c = iyzico_istek($ayar, '/payment/iyzipos/checkoutform/initialize/auth/ecom', $govde);
        $url = (string)($c['paymentPageUrl'] ?? '');
        $guvenli = preg_match('#^https://([a-z0-9-]+\.)*iyzipay\.com/#i', $url) || (defined('IYZICO_TEST_ADRES') && str_starts_with($url, IYZICO_TEST_ADRES));
        if (($c['status'] ?? '') === 'success' && !empty($c['token']) && $guvenli) {
            $db->prepare("UPDATE siparisler SET odeme_token = ?, odeme_hata = NULL WHERE siparis_id = ? AND odeme_durumu = 'Bekliyor'")->execute([$c['token'], $id]);
            header('Location: ' . $url);
            exit;
        }
        error_log("iyzico ödeme başlatılamadı (#$id): " . ($c['errorCode'] ?? '') . ' ' . ($c['errorMessage'] ?? ''));
        $hata = 'Ödeme sayfası açılamadı: ' . ($c['errorMessage'] ?? 'bilinmeyen hata') . ' Lütfen tekrar deneyin.';
    }
}
$sure_dk = max(0, ODEME_ZAMAN_ASIMI_DK - (int)floor((time() - strtotime($s['siparis_tarihi'])) / 60));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Ödeme | Splendora</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        .odeme-sayfa { max-width: 560px; margin: 0 auto; padding: 70px 5% 100px; text-align: center; }
        .odeme-sayfa > i { font-size: 34px; color: var(--logo-color); margin-bottom: 16px; }
        .odeme-sayfa h1 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 28px; color: #2e2222; margin: 0 0 12px; }
        .odeme-sayfa p { font-size: 14px; line-height: 1.8; color: #6b5a5c; margin: 0 0 18px; }
        .tutar-kutu { background: #fff; border: 1px solid var(--border-color); border-radius: 20px; padding: 22px; margin: 0 0 22px; }
        .tutar-kutu strong { display: block; font-family: 'Playfair Display', serif; font-size: 30px; font-weight: 400; color: #2e2222; }
        .tutar-kutu small { font-size: 12px; color: #9a8486; }
        .odeme-dugme { display: inline-flex; align-items: center; gap: 10px; padding: 15px 34px; border: none; border-radius: 30px; background: #4a2f2c; color: #fff; font-family: inherit; font-size: 12px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; cursor: pointer; }
        .odeme-dugme:hover { background: var(--logo-color); }
        .odeme-dugme:disabled { opacity: .6; cursor: wait; }
        .hata { background: #fef2f2; color: #b04a4a; border-radius: 14px; padding: 14px 18px; font-size: 13px; margin: 0 0 20px; line-height: 1.7; }
        .guven { display: flex; justify-content: center; gap: 18px; flex-wrap: wrap; font-size: 11px; color: #9a8486; margin-top: 22px; }
        .guven i { color: var(--logo-color); margin-right: 5px; }
    </style>
</head>
<body>
<?php $aktif_sayfa = ''; include 'header.php'; ?>
<main class="odeme-sayfa">
    <?php if ($iptal): ?>
        <i class="fas fa-hourglass-end"></i>
        <h1>Ödeme süresi doldu</h1>
        <p>#<?= $id ?> numaralı siparişinizin ödemesi tamamlanmadığı için sipariş iptal edildi; kartınızdan herhangi bir tutar çekilmedi.
            Ürünleri yeniden sepete ekleyip yeni bir sipariş verebilirsiniz.</p>
        <a class="odeme-dugme" href="koleksiyon.php">Alışverişe dön</a>
    <?php else: ?>
        <i class="fas fa-lock"></i>
        <h1>Güvenli ödeme</h1>
        <?php if ($hata): ?><div class="hata"><?= htmlspecialchars($hata) ?></div>
        <?php elseif ($basarisiz !== ''): ?><div class="hata"><strong>Ödeme tamamlanamadı.</strong> <?= htmlspecialchars($basarisiz) ?><br>Kartınızdan tutar çekilmedi; tekrar deneyebilirsiniz.</div><?php endif; ?>
        <div class="tutar-kutu">
            <small>Sipariş #<?= $id ?> · ödenecek tutar</small>
            <strong><?= number_format((float)$s['toplam_tutar'], 2, ',', '.') ?> ₺</strong>
            <small>Siparişiniz <?= $sure_dk ?> dakika boyunca sizin için ayrıldı.</small>
        </div>
        <p>Kart bilgilerinizi <strong>iyzico</strong>’nun güvenli ödeme sayfasında gireceksiniz; kart bilgileriniz Splendora’ya hiçbir zaman ulaşmaz.
            Ödeme bitince otomatik olarak sitemize döneceksiniz.</p>
        <form method="POST" id="odemeForm">
            <?= csrf_input() ?>
            <button type="submit" class="odeme-dugme"><i class="fas fa-credit-card"></i> <?= $hata || $basarisiz !== '' ? 'Tekrar dene' : 'Ödemeye geç' ?></button>
        </form>
        <div class="guven"><span><i class="fas fa-shield-alt"></i>3D Secure</span><span><i class="fas fa-lock"></i>256-bit SSL</span><span><i class="fas fa-credit-card"></i>Visa · Mastercard · Troy</span></div>
        <p style="font-size:12px;margin-top:24px">Vazgeçmek veya başka bir ödeme yöntemi seçmek isterseniz <a href="iletisim.php" style="color:#a0646c">bize yazın</a>; ödenmeyen sipariş <?= ODEME_ZAMAN_ASIMI_DK / 60 ?> saat sonra kendiliğinden iptal olur.</p>
        <?php if (!$hata && $basarisiz === '' && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
            <script>
                // İlk açılışta beklemeden iyzico'ya geç (düğme yine de görünür kalır)
                const f = document.getElementById('odemeForm');
                f.querySelector('button').disabled = true;
                f.querySelector('button').innerHTML = '<i class="fas fa-spinner fa-spin"></i> Ödeme sayfası açılıyor…';
                setTimeout(() => f.submit(), 400);
            </script>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php include 'footer.php'; ?>
<script>localStorage.removeItem('splendora_cart');</script>
</body>
</html>
