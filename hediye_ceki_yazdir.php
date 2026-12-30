<?php
/**
 * Splendora — Yazdırılabilir hediye çeki kartı (A5 yatay)
 * Müşteri: ?t=ERİŞİM_ANAHTARI · Yönetici: ?id=ÇEK_NO. Yalnızca aktif çekler yazdırılır.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'hediye_ceki_ayar.php';

$cek = null;
if (isset($_GET['id'])) {
    admin_kontrol();
    $q = $db->prepare("SELECT * FROM hediye_cekleri WHERE cek_id = ?");
    $q->execute([(int)$_GET['id']]);
    $cek = $q->fetch(PDO::FETCH_ASSOC) ?: null;
} elseif (preg_match('/^[a-f0-9]{32}$/', (string)($_GET['t'] ?? ''))) {
    $q = $db->prepare("SELECT * FROM hediye_cekleri WHERE erisim = ?");
    $q->execute([$_GET['t']]);
    $cek = $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$cek || $cek['durum'] !== 'Aktif') {
    http_response_code(404);
    exit('Hediye çeki bulunamadı ya da henüz aktif değil.');
}
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <title>Hediye Çeki — <?= $e($cek['alici_ad']) ?> | Splendora</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500&family=Poppins:wght@300;400;500&family=Cormorant+Garamond:ital,wght@0,400;1,400&display=swap');
        body { margin: 0; background: #eee5e3; font-family: 'Poppins', sans-serif; color: #4a3c3e; }
        .arac { text-align: center; padding: 16px; }
        .arac button { padding: 10px 26px; border: none; border-radius: 30px; background: #4a3c3e; color: #fff; cursor: pointer; font-family: inherit; font-size: 12px; letter-spacing: 1.5px; text-transform: uppercase; }
        .kart { width: 210mm; height: 148mm; margin: 0 auto 30px; box-sizing: border-box; position: relative; padding: 16mm 18mm; overflow: hidden;
                background: radial-gradient(circle at 88% 12%, rgba(255,255,255,.75), transparent 42%), linear-gradient(135deg, #f8e8e6 0%, #f0d7d4 50%, #e9cbc5 100%); }
        .kart::after { content: ''; position: absolute; inset: 7mm; border: 1px solid rgba(255,255,255,.85); border-radius: 6mm; pointer-events: none; }
        .ust { display: flex; justify-content: space-between; align-items: center; }
        .ust img { height: 16mm; }
        .ust span { font-size: 9pt; letter-spacing: 5px; text-transform: uppercase; color: #8a5e64; }
        .tutar { font-family: 'Playfair Display', serif; font-size: 40pt; color: #2e2222; margin: 9mm 0 3mm; }
        .kime { font-family: 'Cormorant Garamond', serif; font-style: italic; font-size: 19pt; }
        .mesaj { font-family: 'Cormorant Garamond', serif; font-style: italic; font-size: 15pt; color: #6b5052; margin: 3mm 0; max-width: 150mm; white-space: pre-line; }
        .kimden { position: absolute; right: 18mm; bottom: 34mm; font-family: 'Cormorant Garamond', serif; font-style: italic; font-size: 16pt; }
        .alt { position: absolute; left: 18mm; right: 18mm; bottom: 14mm; display: flex; justify-content: space-between; align-items: flex-end; font-size: 8pt; color: #8a5e64; }
        .kod { font-size: 16pt; letter-spacing: 4px; color: #2e2222; font-weight: 500; }
        @page { size: A5 landscape; margin: 0; }
        @media print { body { background: none; } .arac { display: none; } .kart { margin: 0; } }
    </style>
</head>
<body>
<div class="arac"><button onclick="window.print()">Yazdır</button></div>
<div class="kart">
    <div class="ust"><img src="img/yeni/logo-hilal.png?v=5" alt="Splendora"><span>Hediye Çeki</span></div>
    <div class="tutar"><?= number_format((float)$cek['tutar'], 0, ',', '.') ?> ₺</div>
    <div class="kime">Sevgili <?= $e($cek['alici_ad']) ?>,</div>
    <?php if ($cek['mesaj']): ?><div class="mesaj"><?= $e($cek['mesaj']) ?></div><?php endif; ?>
    <div class="kimden">— <?= $e($cek['gonderen_ad']) ?></div>
    <div class="alt">
        <div>Kod<br><span class="kod"><?= $e(hcek_kod_yaz($cek['kod'])) ?></span></div>
        <div style="text-align:right">Son kullanma: <?= date('d.m.Y', strtotime($cek['son_kullanma'])) ?><br>Ödeme sayfasındaki “Hediye çeki” alanına yazın.</div>
    </div>
</div>
</body>
</html>
