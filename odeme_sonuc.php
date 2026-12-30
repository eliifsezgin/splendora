<?php
/**
 * Splendora — iyzico'nun ödeme sonrası döndüğü adres (callbackUrl).
 * iyzico tarayıcıyı buraya POST ile "token" göndererek yollar. Gelen veriye güvenilmez:
 * sonuç imzalı istekle iyzico'ya sorulur, imza + sepet no + tutar + para birimi doğrulanır.
 *
 * Bilerek oturum AÇILMAZ (guvenlik.php yüklenmez): iyzico'dan gelen bu çapraz site POST'unda
 * oturum çerezi gönderilmez; oturum açmak müşterinin mevcut oturumunu (sepet onayı) silerdi.
 * Yönlendirilen sonraki GET isteğinde çerez normal şekilde gelir.
 */
include 'baglan.php';
require_once 'odeme_ayar.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$token = (string)($_POST['token'] ?? '');
$sayfa = function (int $kod, string $baslik, string $mesaj) {
    http_response_code($kod);
    echo '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
       . '<title>Ödeme | Splendora</title></head><body style="font-family:Poppins,Arial,sans-serif;background:#faf6f4;color:#2e2222;text-align:center;padding:80px 20px">'
       . '<h1 style="font-family:Georgia,serif;font-weight:400">' . htmlspecialchars($baslik) . '</h1><p style="color:#6b5a5c;line-height:1.8">' . htmlspecialchars($mesaj) . '</p>'
       . '<p><a href="anasayfa.php" style="color:#a0646c">Ana sayfaya dön</a> · <a href="iletisim.php" style="color:#a0646c">Bize yazın</a></p></body></html>';
    exit;
};
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !preg_match('/^[A-Za-z0-9\-_]{10,120}$/', $token)) {
    $sayfa(400, 'Geçersiz istek', 'Bu sayfa yalnızca ödeme tamamlandığında kullanılır.');
}

$q = $db->prepare("SELECT siparis_id, toplam_tutar, durum, odeme_durumu FROM siparisler WHERE odeme_token = ?");
$q->execute([$token]);
$s = $q->fetch(PDO::FETCH_ASSOC);
if (!$s) $sayfa(404, 'Ödeme bulunamadı', 'Bu ödemeye ait sipariş bulunamadı. Kartınızdan tutar çekildiyse lütfen bizimle iletişime geçin.');
$id = (int)$s['siparis_id'];
if ($s['odeme_durumu'] === 'Ödendi') {   // sayfa yenilendi / iki kez geldi
    header("Location: siparis.php?tamam=$id");
    exit;
}

$ayar = odeme_ayarlari($db);
$c = iyzico_istek($ayar, '/payment/iyzipos/checkoutform/auth/ecom/detail/', ['locale' => 'tr', 'token' => $token]);

$sorun = '';
if (($c['status'] ?? '') !== 'success') {
    $sorun = (string)($c['errorMessage'] ?? 'Ödeme sonucu alınamadı.');
} elseif (($c['paymentStatus'] ?? '') !== 'SUCCESS') {
    $sorun = (string)($c['errorMessage'] ?? 'Ödeme onaylanmadı.');
} elseif (!iyzico_sonuc_imzasi_dogru($ayar, $c)) {
    $sorun = 'Ödeme yanıtı doğrulanamadı.';
    error_log("iyzico imza uyuşmadı (#$id)");
} elseif (($c['basketId'] ?? '') !== 'S' . $id || ($c['currency'] ?? '') !== 'TRY' || (string)($c['token'] ?? '') !== $token) {
    $sorun = 'Ödeme bu siparişle eşleşmedi.';
    error_log("iyzico sepet/para birimi uyuşmadı (#$id): " . ($c['basketId'] ?? '') . ' ' . ($c['currency'] ?? ''));
} elseif ((float)($c['paidPrice'] ?? 0) + 0.009 < (float)$s['toplam_tutar']) {
    $sorun = 'Ödenen tutar sipariş tutarıyla eşleşmedi.';
    error_log("iyzico tutar uyuşmadı (#$id): ödenen " . ($c['paidPrice'] ?? '?') . ', sipariş ' . $s['toplam_tutar']);
} elseif (isset($c['fraudStatus']) && (int)$c['fraudStatus'] === -1) {
    $sorun = 'Ödeme güvenlik kontrolünden geçemedi.';
}

if ($sorun !== '') {
    $db->prepare("UPDATE siparisler SET odeme_hata = ? WHERE siparis_id = ? AND odeme_durumu = 'Bekliyor'")->execute([mb_substr($sorun, 0, 250), $id]);
    header("Location: odeme.php?s=$id&hata=1");
    exit;
}

// Başarılı: yalnızca bir kez "ödendi" yapılır (aynı anda iki istek gelirse e-postalar tek gider)
$guncelle = $db->prepare("UPDATE siparisler SET odeme_durumu = 'Ödendi', odeme_ref = ?, odeme_tarihi = ?, odeme_hata = ? WHERE siparis_id = ? AND odeme_durumu = 'Bekliyor'");
$not = $s['durum'] === 'İptal' ? 'DİKKAT: Sipariş süre dolduğu için iptal edildikten sonra ödeme alındı — iade edin veya siparişi yeniden açın.' : null;
$guncelle->execute([mb_substr((string)($c['paymentId'] ?? ''), 0, 40), date('Y-m-d H:i:s'), $not, $id]);
if ($guncelle->rowCount() === 1) {
    require_once 'eposta_sablon.php';
    if ($s['durum'] !== 'İptal') siparis_eposta_musteri($db, $id);
    siparis_eposta_yonetici($db, $id);
}
header("Location: siparis.php?tamam=$id");
exit;
