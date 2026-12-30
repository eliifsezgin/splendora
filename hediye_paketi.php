<?php
/**
 * Splendora — Admin: Sipariş Ayarları — kargo ücreti / ücretsiz kargo sınırı ve hediye paketi seçeneği
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'hediye_ayar.php';
require_once 'kargo.php';

$ayar = hediye_ayarlari($db);
$form = $ayar;
$hatalar = [];
$kargo = kargo_ayarlari($db);
$kform = ['ucret' => (string)$kargo['ucret'], 'esik' => (string)$kargo['esik']];
$khatalar = [];
$tutar_oku = function (string $ad, float $en_cok) {
    $ham = str_replace(' ', '', trim((string)($_POST[$ad] ?? '0')));
    // Türkçe yazım: "1.500" / "1.500,50" binlik noktalı; "59,90" virgüllü kuruş
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $ham)) $ham = str_replace('.', '', $ham);
    $ham = str_replace(',', '.', $ham);
    if ($ham === '') $ham = '0';
    return is_numeric($ham) && (float)$ham >= 0 && (float)$ham <= $en_cok ? round((float)$ham, 2) : null;
};
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['bolum'] ?? '') === 'kargo') {
    csrf_dogrula();
    $kform = ['ucret' => (string)($_POST['kargo_ucret'] ?? ''), 'esik' => (string)($_POST['kargo_esik'] ?? '')];
    $ku = $tutar_oku('kargo_ucret', 1000);
    $ke = $tutar_oku('kargo_esik', 100000);
    if ($ku === null) $khatalar[] = 'Kargo ücreti 0 ile 1000 TL arasında olmalı (ücretsiz kargo için 0).';
    if ($ke === null) $khatalar[] = 'Ücretsiz kargo sınırı 0 ile 100.000 TL arasında olmalı (sınır yoksa 0).';
    if (!$khatalar) {
        kargo_ayar_kaydet($db, $ku, $ke);
        header('Location: hediye_paketi.php?kargo=1');
        exit;
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $form['aktif'] = ($_POST['aktif'] ?? '') === '1' ? '1' : '0';
    $ham = str_replace(',', '.', trim((string)($_POST['ucret'] ?? '0')));
    if ($ham === '') $ham = '0';
    if (!is_numeric($ham) || (float)$ham < 0 || (float)$ham > 1000) $hatalar[] = 'Ücret 0 ile 1000 TL arasında olmalı (ücretsiz için 0).';
    else $form['ucret'] = (string)round((float)$ham, 2);
    if (!$hatalar) {
        hediye_kaydet($db, $form);
        header('Location: hediye_paketi.php?kaydedildi=1');
        exit;
    }
}
$son_q = $db->prepare("SELECT COUNT(*) FROM siparisler WHERE hediye_paketi = 1 AND siparis_tarihi >= ?");
$son_q->execute([date("Y-m-d", strtotime("-30 days"))]);
$son = (int)$son_q->fetchColumn();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Sipariş Ayarları</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 22px; max-width: 560px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 18px; margin: 0 0 6px; }
        .kart > p { font-size: 12px; color: var(--muted); margin: 0 0 16px; line-height: 1.6; }
        .anahtar { display: flex; align-items: center; gap: 10px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; cursor: pointer; font-size: 13px; margin-bottom: 14px; }
        .anahtar:has(input:checked) { border-color: var(--rose-dark); background: var(--pink); }
        .anahtar input { width: 16px; height: 16px; accent-color: var(--rose-dark); }
        .alan label { display: block; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
        .alan input { width: 160px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; }
        .ipucu { font-size: 11px; color: var(--muted); margin-top: 4px; }
        .kaydet { padding: 12px 34px; border: none; border-radius: 12px; background: var(--rose); color: #555; cursor: pointer; font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; margin-top: 18px; }
        .kaydet:hover { background: var(--rose-dark); color: #fff; }
        .uyari { border-radius: 12px; padding: 12px 14px; font-size: 13px; margin-bottom: 16px; max-width: 560px; }
        .uyari.hata { background: #fef2f2; color: #b23b3b; } .uyari.ok { background: #effaf4; color: #2f7a55; }
        .ozet { font-size: 12px; color: var(--muted); margin-top: 18px; max-width: 560px; }
        .ozet a { color: var(--rose-dark); }
    </style>
</head>
<body>
<?php $aktif_admin = 'hediye'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Sipariş Ayarları</h1></div>
    <div class="content">
        <?php if (isset($_GET['kargo'])): ?><div class="uyari ok"><i class="fas fa-check-circle"></i> Kargo ayarları kaydedildi.</div><?php endif; ?>
        <?php if ($khatalar): ?><div class="uyari hata"><?= htmlspecialchars(implode(' ', $khatalar)) ?></div><?php endif; ?>
        <form class="kart" method="POST" style="margin-bottom:18px">
            <?= csrf_input() ?><input type="hidden" name="bolum" value="kargo">
            <h2><i class="fas fa-truck" style="color:var(--rose-dark);font-size:15px"></i> Kargo ücreti</h2>
            <p>Siparişe eklenecek kargo bedeli. Ürün tutarı (indirimlerden önce) sınırı geçerse kargo ücretsiz olur; sepette “Ücretsiz kargoya X ₺ kaldı” çubuğu görünür.
               Kargoyu her zaman ücretsiz göndermek için ücreti 0 bırakın.</p>
            <div style="display:flex;gap:16px;flex-wrap:wrap">
                <div class="alan"><label for="kargo_ucret">Kargo ücreti (TL)</label>
                    <input type="text" id="kargo_ucret" name="kargo_ucret" inputmode="decimal" value="<?= htmlspecialchars(str_replace('.', ',', $kform['ucret'])) ?>"></div>
                <div class="alan"><label for="kargo_esik">Ücretsiz kargo sınırı (TL)</label>
                    <input type="text" id="kargo_esik" name="kargo_esik" inputmode="decimal" value="<?= htmlspecialchars(str_replace('.', ',', $kform['esik'])) ?>">
                    <div class="ipucu">Sınır yoksa 0.</div></div>
            </div>
            <p class="ipucu" style="margin-top:10px">Şu an müşteriye görünen: <strong><?= htmlspecialchars(kargo_kural_yaz($kargo)) ?></strong></p>
            <button type="submit" class="kaydet"><i class="fas fa-save" style="margin-right:6px"></i> Kaydet</button>
        </form>

        <?php if (isset($_GET['kaydedildi'])): ?><div class="uyari ok"><i class="fas fa-check-circle"></i> Kaydedildi.</div><?php endif; ?>
        <?php if ($hatalar): ?><div class="uyari hata"><?= htmlspecialchars(implode(' ', $hatalar)) ?></div><?php endif; ?>
        <form class="kart" method="POST">
            <?= csrf_input() ?>
            <h2><i class="fas fa-gift" style="color:var(--rose-dark);font-size:15px"></i> Hediye paketi</h2>
            <p>Müşteri “Hediye paketi istiyorum” derse kısa bir not yazabilir ve paketin içine fiyatlı fiş konmamasını isteyebilir.
               Bu siparişler listede <strong>Hediye</strong> etiketiyle görünür; yazdırılan fişte not ayrı bir kartta çıkar.</p>
            <label class="anahtar"><input type="checkbox" name="aktif" value="1" <?= $form['aktif'] === '1' ? 'checked' : '' ?>> Hediye paketi seçeneği açık</label>
            <div class="alan">
                <label for="ucret">Paket ücreti (TL)</label>
                <input type="text" id="ucret" name="ucret" inputmode="decimal" value="<?= htmlspecialchars(str_replace('.', ',', $form['ucret'])) ?>">
                <div class="ipucu">Ücretsiz sunmak için 0 bırakın.</div>
            </div>
            <button type="submit" class="kaydet"><i class="fas fa-save" style="margin-right:6px"></i> Kaydet</button>
        </form>
        <p class="ozet"><i class="fas fa-gift"></i> Son 30 günde <strong><?= $son ?></strong> hediye paketli sipariş. <a href="siparisler.php">Siparişlere git</a></p>
    </div>
</div>
</body>
</html>
