<?php
/**
 * Splendora — müşterinin iade / değişim talebi.
 *   iade_talep.php?no=12
 * Erişim: siparişin sahibi üye, ya da bu oturumda Sipariş Takibi'nde e-postasıyla siparişi doğrulamış kişi.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'yardimci.php';
require_once 'uye.php';
require_once 'iade.php';

header('X-Robots-Tag: noindex');
$no = (int)ltrim((string)($_GET['no'] ?? $_POST['no'] ?? ''), '#');

$erisim = $no > 0 && in_array($no, $_SESSION['takip_dogrulanan'] ?? [], true);
if (!$erisim && $no > 0 && ($uye = aktif_uye($db))) {
    $k = $db->prepare("SELECT COUNT(*) FROM siparisler WHERE siparis_id = ? AND uye_id = ?");
    $k->execute([$no, $uye['uye_id']]);
    $erisim = (bool)$k->fetchColumn();
}
if (!$erisim) {
    // Doğrulanmamış: sipariş takibine gönder (orada sipariş no + e-posta istenir)
    header('Location: siparis_takip.php' . ($no > 0 ? '?iade=' . $no : ''));
    exit;
}

$s = $db->prepare("SELECT s.*, m.ad, m.soyad, m.email FROM siparisler s JOIN musteriler m ON m.musteri_id = s.musteri_id WHERE s.siparis_id = ?");
$s->execute([$no]);
$siparis = $s->fetch(PDO::FETCH_ASSOC);
if (!$siparis) { header('Location: siparis_takip.php'); exit; }

$d = $db->prepare("SELECT d.detay_id, d.adet, d.birim_fiyat, d.secenek_adi, d.kisisel_yazi, u.urun_id, u.urun_adi, u.gorsel
                   FROM siparis_detaylari d LEFT JOIN urunler u ON u.urun_id = d.urun_id WHERE d.siparis_id = ? ORDER BY d.detay_id");
$d->execute([$no]);
$kalemler = $d->fetchAll(PDO::FETCH_ASSOC);

$talep = iade_son_talep($db, $no);
$engel = iade_uygunluk($db, $siparis);
$kart_odeme = ($siparis['odeme_durumu'] ?? '') === 'Ödendi';
$form = ['tur' => 'İade', 'neden' => '', 'aciklama' => '', 'iban' => '', 'iban_ad' => trim($siparis['ad'] . ' ' . $siparis['soyad']), 'adet' => []];
$hatalar = [];
$mesaj = $_SESSION['iade_mesaj'] ?? '';
unset($_SESSION['iade_mesaj']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $engel === '') {
    csrf_dogrula();
    $form['tur'] = in_array($_POST['tur'] ?? '', IADE_TURLERI, true) ? $_POST['tur'] : '';
    $form['neden'] = in_array($_POST['neden'] ?? '', IADE_NEDENLERI, true) ? $_POST['neden'] : '';
    $form['aciklama'] = trim(str_replace("\r\n", "\n", (string)($_POST['aciklama'] ?? '')));
    $form['iban'] = (string)($_POST['iban'] ?? '');
    $form['iban_ad'] = trim(preg_replace('/\s+/u', ' ', (string)($_POST['iban_ad'] ?? '')));
    $secilen = [];
    foreach ($kalemler as $k) {
        $a = (int)($_POST['adet'][$k['detay_id']] ?? 0);
        $form['adet'][$k['detay_id']] = $a;
        if ($a <= 0) continue;
        if (!empty($k['kisisel_yazi']) && $form['tur'] === 'İade') { $hatalar[] = 'Kişiye özel yazılı ürünler iade alınamaz.'; continue; }
        $secilen[$k['detay_id']] = min($a, (int)$k['adet']);
    }
    if ($form['tur'] === '') $hatalar[] = 'İade mi değişim mi istediğinizi seçin.';
    if ($form['neden'] === '') $hatalar[] = 'Bir neden seçin.';
    if (!$secilen && !$hatalar) $hatalar[] = 'En az bir ürün seçin.';
    if ($form['neden'] === 'Diğer' && mb_strlen($form['aciklama']) < 5) $hatalar[] = '“Diğer” seçtiyseniz nedeni kısaca yazın.';
    if ($form['tur'] === 'Değişim' && mb_strlen($form['aciklama']) < 3) $hatalar[] = 'Değişim için hangi ölçü / ürünü istediğinizi açıklamaya yazın.';
    if (mb_strlen($form['aciklama']) > 1000) $hatalar[] = 'Açıklama en fazla 1000 karakter olabilir.';
    $iban = '';
    if ($form['tur'] === 'İade' && !$kart_odeme) {
        $iban = iban_temizle($form['iban']);
        if ($iban === '') $hatalar[] = 'Para iadesi için geçerli bir TR IBAN yazın (TR ile başlayan 26 karakter).';
        if (mb_strlen($form['iban_ad']) < 3 || mb_strlen($form['iban_ad']) > 100) $hatalar[] = 'Hesap sahibinin adını yazın.';
    }
    if (!$hatalar) {
        $db->beginTransaction();
        if (iade_acik_talep($db, $no)) {   // çift tıklama / iki sekme
            $db->rollBack();
            header("Location: iade_talep.php?no=$no");
            exit;
        }
        $simdi = date('Y-m-d H:i:s');
        $db->prepare("INSERT INTO iade_talepleri (siparis_id, tur, neden, aciklama, iban, iban_ad, durum, olusturma, guncelleme) VALUES (?, ?, ?, ?, ?, ?, 'Bekliyor', ?, ?)")
           ->execute([$no, $form['tur'], $form['neden'], $form['aciklama'] ?: null, $iban ?: null, $iban ? $form['iban_ad'] : null, $simdi, $simdi]);
        $tid = (int)$db->lastInsertId();
        $e = $db->prepare("INSERT INTO iade_talep_kalemleri (talep_id, detay_id, adet) VALUES (?, ?, ?)");
        foreach ($secilen as $did => $a) $e->execute([$tid, $did, $a]);
        $db->commit();
        require_once 'eposta.php';
        require_once 'eposta_sablon.php';
        if (eposta_acik(eposta_ayarlari($db))) iade_eposta($db, $tid, true);
        $_SESSION['iade_mesaj'] = 'Talebiniz alındı. Durumunu bu sayfadan takip edebilirsiniz.';
        header("Location: iade_talep.php?no=$no");
        exit;
    }
}
$talep_kalemleri = $talep ? iade_kalemleri($db, (int)$talep['talep_id']) : [];
$talep_formu = $engel === '';
$aktif_sayfa = 'takip';
require_once 'firma.php';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>İade / Değişim — Sipariş #<?= $no ?> | Splendora</title>
    <meta name="robots" content="noindex">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <link rel="stylesheet" href="assets/hesap.css?v=1">
    <style>
        .iade-sayfa { max-width: 760px; }
        .iade-kalem { display: grid; grid-template-columns: 56px 1fr auto; gap: 14px; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--border-color); }
        .iade-kalem:last-of-type { border-bottom: 0; }
        .iade-kalem img, .iade-kalem .yer { width: 56px; height: 56px; border-radius: 12px; object-fit: cover; background: #f6eeee; }
        .iade-kalem strong { display: block; font-size: 14px; font-weight: 500; }
        .iade-kalem small { color: #999; font-size: 12px; }
        .iade-kalem select { padding: 8px 10px; border: 1px solid var(--border-color); border-radius: 10px; font-family: inherit; background: #faf8f8; }
        .iade-kalem .kilit { font-size: 11px; color: #b0898c; max-width: 140px; text-align: right; }
        .secim { display: flex; gap: 10px; margin-bottom: 16px; }
        .secim label { flex: 1; display: flex; gap: 10px; align-items: center; padding: 12px 14px; border: 1px solid var(--border-color); border-radius: 12px; cursor: pointer; font-size: 13px; background: #faf8f8; }
        .secim label:has(input:checked) { border-color: var(--logo-color); background: #fff; }
        .secim input { accent-color: var(--logo-color); }
        .durum-kutu { display: flex; gap: 14px; align-items: flex-start; }
        .durum-kutu > i { font-size: 22px; color: var(--logo-color); margin-top: 3px; }
        .iade-rozet { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 11px; letter-spacing: 1px; text-transform: uppercase; }
        .iade-rozet.bekliyor { background: #fdf3e1; color: #9a6b13; }
        .iade-rozet.onay { background: #e9f1fb; color: #2f5f9a; }
        .iade-rozet.red { background: #fbeaea; color: #a94442; }
        .iade-rozet.tamam { background: #e8f5ee; color: #2f7a55; }
        .not-kutu { margin-top: 14px; padding: 14px 16px; border-radius: 14px; background: #fbf3f1; font-size: 13px; line-height: 1.7; color: #4a3c3e; white-space: pre-line; }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
<?php include 'header.php'; ?>

<main class="hesap-sayfa iade-sayfa">
    <h1>İade / Değişim</h1>
    <p class="alt-baslik">Sipariş #<?= $no ?> · <?= date('d.m.Y', strtotime($siparis['siparis_tarihi'])) ?> · <a href="siparis_takip.php?no=<?= $no ?>" style="color:var(--logo-color)">Siparişe dön</a></p>

    <?php if ($mesaj): ?><div class="uyari basari"><?= htmlspecialchars($mesaj) ?></div><?php endif; ?>

    <?php if ($talep): ?>
        <div class="hesap-kart">
            <div class="durum-kutu">
                <i class="fas fa-undo-alt"></i>
                <div style="flex:1">
                    <h2 style="margin-bottom:6px"><?= htmlspecialchars($talep['tur']) ?> talebi <span class="iade-rozet <?= iade_rozet($talep['durum']) ?>"><?= htmlspecialchars($talep['durum']) ?></span></h2>
                    <p class="aciklama" style="margin-bottom:10px"><?= date('d.m.Y H:i', strtotime($talep['olusturma'])) ?> · <?= htmlspecialchars($talep['neden']) ?></p>
                    <p style="font-size:14px;margin:0 0 10px"><?= htmlspecialchars(iade_durum_aciklama($talep)) ?></p>
                    <?php foreach ($talep_kalemleri as $k): ?>
                        <div style="font-size:13px;color:#6b5052">· <?= htmlspecialchars(($k['urun_adi'] ?? 'Ürün') . ($k['secenek_adi'] ? ' (' . $k['secenek_adi'] . ')' : '')) ?> × <?= (int)$k['adet'] ?></div>
                    <?php endforeach; ?>
                    <?php if ($talep['yonetici_notu']): ?><div class="not-kutu"><strong>Mağazanın notu</strong><br><?= htmlspecialchars($talep['yonetici_notu']) ?></div><?php endif; ?>
                    <?php if ($talep['durum'] === 'Onaylandı'): ?>
                        <div class="not-kutu">Ürünü faturası ve orijinal kutusuyla birlikte <?= firma('iade_kargo') ?> ile <?= firma('adres') ?> adresine gönderin. Paketin üzerine sipariş numaranızı (#<?= $no ?>) yazmayı unutmayın.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($engel !== '' && !($talep && in_array($talep['durum'], IADE_ACIK_DURUMLAR, true))): ?>
        <div class="uyari"><?= htmlspecialchars($engel) ?><?php if ($siparis['durum'] === 'Teslim Edildi'): ?> <a href="iletisim.php" style="color:var(--logo-color)">İletişim</a><?php endif; ?></div>
    <?php endif; ?>

    <?php if ($talep_formu): ?>
        <form method="POST" action="iade_talep.php?no=<?= $no ?>" class="hesap-kart" id="iadeFormu">
            <?= csrf_input() ?>
            <input type="hidden" name="no" value="<?= $no ?>">
            <h2><?= $talep ? 'Yeni talep oluştur' : 'Talep oluştur' ?></h2>
            <p class="aciklama">Teslimden itibaren <?= IADE_SURE_GUN ?> gün içinde talep oluşturabilirsiniz · son gün <?= date('d.m.Y', iade_son_gun($siparis)) ?>. <a href="yasal.php?belge=iade" target="_blank" style="color:var(--logo-color)">İade ve değişim koşulları</a></p>
            <?php if ($hatalar): ?><div class="uyari hata"><ul><?php foreach (array_unique($hatalar) as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

            <div class="secim">
                <?php foreach (IADE_TURLERI as $t): ?>
                    <label><input type="radio" name="tur" value="<?= $t ?>" <?= $form['tur'] === $t ? 'checked' : '' ?> required>
                        <span><strong><?= $t ?></strong><br><small style="color:#999"><?= $t === 'İade' ? 'Ürünü gönderin, ödemeniz iade edilsin' : 'Başka ölçü ya da ürünle değiştirelim' ?></small></span></label>
                <?php endforeach; ?>
            </div>

            <div class="alan"><label>Ürünler ve adet</label>
                <?php foreach ($kalemler as $k): $kisisel = !empty($k['kisisel_yazi']); ?>
                    <div class="iade-kalem" data-kisisel="<?= $kisisel ? 1 : 0 ?>">
                        <?php if (!empty($k['gorsel'])): ?><img src="uploads/<?= htmlspecialchars($k['gorsel']) ?>" alt=""><?php else: ?><span class="yer"></span><?php endif; ?>
                        <div><strong><?= htmlspecialchars($k['urun_adi'] ?? 'Ürün') ?></strong>
                            <small><?= $k['secenek_adi'] ? htmlspecialchars($k['secenek_adi']) . ' · ' : '' ?><?= (int)$k['adet'] ?> × <?= fiyat_yaz($k['birim_fiyat']) ?><?= $kisisel ? ' · Yazı: “' . htmlspecialchars($k['kisisel_yazi']) . '”' : '' ?></small></div>
                        <div>
                            <select name="adet[<?= (int)$k['detay_id'] ?>]" aria-label="<?= htmlspecialchars($k['urun_adi'] ?? 'Ürün') ?> adedi">
                                <?php for ($i = 0; $i <= (int)$k['adet']; $i++): ?><option value="<?= $i ?>" <?= ($form['adet'][$k['detay_id']] ?? 0) === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?>
                            </select>
                            <?php if ($kisisel): ?><div class="kilit">Kişiye özel: yalnızca değişim / hatalı ürün</div><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="alan"><label for="neden">Neden</label>
                <select id="neden" name="neden" required>
                    <option value="">Seçin</option>
                    <?php foreach (IADE_NEDENLERI as $n): ?><option <?= $form['neden'] === $n ? 'selected' : '' ?>><?= htmlspecialchars($n) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="alan"><label for="aciklama">Açıklama</label>
                <textarea id="aciklama" name="aciklama" maxlength="1000" placeholder="Değişimde istediğiniz ölçü / ürün, hasarlı üründe sorunun ne olduğu…"><?= htmlspecialchars($form['aciklama']) ?></textarea>
                <small>Hasarlı ya da hatalı ürünlerde fotoğrafı <a href="iletisim.php" style="color:var(--logo-color)">iletişim formundan</a> ya da e-postayla iletebilirsiniz.</small></div>

            <?php if (!$kart_odeme): ?>
                <div id="ibanAlanlari">
                    <div class="iki-alan">
                        <div class="alan"><label for="iban">İade için IBAN</label><input id="iban" name="iban" maxlength="34" placeholder="TR00 0000 0000 0000 0000 0000 00" autocomplete="off" value="<?= htmlspecialchars($form['iban']) ?>"></div>
                        <div class="alan"><label for="iban_ad">Hesap sahibi</label><input id="iban_ad" name="iban_ad" maxlength="100" value="<?= htmlspecialchars($form['iban_ad']) ?>"></div>
                    </div>
                    <p class="aciklama" style="margin-top:-6px">Siparişiniz <?= htmlspecialchars($siparis['odeme_yontemi']) ?> ile ödendiği için para iadesi bu hesaba yapılır.</p>
                </div>
            <?php else: ?>
                <p class="aciklama" id="ibanAlanlari"><i class="far fa-credit-card"></i> Kartla ödediğiniz için iade, ödeme yaptığınız karta yapılır.</p>
            <?php endif; ?>

            <button type="submit" class="hesap-btn koyu" style="max-width:280px">Talebi gönder</button>
        </form>
        <script>
        (() => {
            const f = document.getElementById('iadeFormu');
            const guncelle = () => {
                const iade = (f.querySelector('input[name=tur]:checked') || {}).value === 'İade';
                const ib = document.getElementById('ibanAlanlari'); if (ib) ib.hidden = !iade;
                ['iban', 'iban_ad'].forEach(id => { const el = document.getElementById(id); if (el) el.required = iade; });
                f.querySelectorAll('.iade-kalem[data-kisisel="1"] select').forEach(s => { s.disabled = iade; if (iade) s.value = '0'; });
            };
            f.querySelectorAll('input[name=tur]').forEach(r => r.addEventListener('change', guncelle)); guncelle();
        })();
        </script>
    <?php endif; ?>
</main>

<?php include 'footer.php'; ?>
</body>
</html>
