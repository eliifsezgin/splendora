<?php
/**
 * Splendora — Müşteri hesabı: siparişlerim, bilgilerim (teslimat adresi), şifre.
 * (Yönetici hesabı ayrı sayfadadır: hesabim.php)
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'yardimci.php';
require_once 'uye.php';
require_once 'adres_fatura.php';

header('X-Robots-Tag: noindex');
$uye = uye_kontrol($db);
$sekme = in_array($_GET['sekme'] ?? '', ['favoriler', 'bilgiler', 'sifre'], true) ? $_GET['sekme'] : 'siparisler';
$mesaj = $_SESSION['hesap_mesaj'] ?? '';
unset($_SESSION['hesap_mesaj']);
$hatalar = [];
$sil_hata = '';
$form = ['ad' => $uye['ad'], 'soyad' => $uye['soyad'], 'telefon' => $uye['telefon'], 'il' => (string)($uye['il'] ?? ''), 'ilce' => (string)($uye['ilce'] ?? ''), 'adres' => (string)$uye['adres']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $islem = $_POST['islem'] ?? '';

    if ($islem === 'bilgiler') {
        $sekme = 'bilgiler';
        foreach ($form as $k => $_) $form[$k] = trim((string)($_POST[$k] ?? ''));
        $telefon = $form['telefon'] === '' ? '' : telefon_temizle($form['telefon']);
        if ($form['ad'] === '' || mb_strlen($form['ad']) > 100)       $hatalar[] = 'Adınızı girin.';
        if ($form['soyad'] === '' || mb_strlen($form['soyad']) > 100) $hatalar[] = 'Soyadınızı girin.';
        if ($form['telefon'] !== '' && $telefon === '') $hatalar[] = 'Telefon numarası geçersiz.';
        if ($form['adres'] !== '' && mb_strlen($form['adres']) < 10) $hatalar[] = 'Adresi eksiksiz yazın ya da boş bırakın.';
        if (mb_strlen($form['adres']) > 500) $hatalar[] = 'Adres en fazla 500 karakter olabilir.';
        if ($form['il'] !== '' && !in_array($form['il'], ILLER, true)) $hatalar[] = 'Listeden bir il seçin.';
        if ($form['ilce'] !== '' && ilce_temizle($form['ilce']) === '') $hatalar[] = 'İlçe adı geçersiz.';
        if (!$hatalar) {
            $db->prepare("UPDATE uyeler SET ad = ?, soyad = ?, telefon = ?, adres = ?, il = ?, ilce = ? WHERE uye_id = ?")
               ->execute([$form['ad'], $form['soyad'], $telefon, $form['adres'] !== '' ? $form['adres'] : null, $form['il'] ?: null, ilce_temizle($form['ilce']) ?: null, $uye['uye_id']]);
            $_SESSION['hesap_mesaj'] = 'Bilgileriniz kaydedildi. Bir sonraki siparişinizde form bunlarla dolu gelecek.';
            header('Location: hesap.php?sekme=bilgiler');
            exit;
        }
    }

    if ($islem === 'hesap_sil') {
        $sekme = 'sifre';
        $s = $db->prepare("SELECT sifre FROM uyeler WHERE uye_id = ?");
        $s->execute([$uye['uye_id']]);
        if (uye_deneme_asildi($db, $uye['email'])) {
            $sil_hata = 'Çok fazla hatalı deneme yaptınız. Lütfen 15 dakika sonra tekrar deneyin.';
        } elseif (!password_verify((string)($_POST['sil_sifre'] ?? ''), (string)$s->fetchColumn())) {
            uye_hatali_deneme($db, $uye['email']);
            $sil_hata = 'Şifreniz hatalı.';
        } elseif (($_POST['sil_onay'] ?? '') !== '1') {
            $sil_hata = 'Hesabın silineceğini onaylayan kutuyu işaretleyin.';
        } else {
            require_once 'eposta.php';
            require_once 'eposta_sablon.php';
            if (eposta_acik(eposta_ayarlari($db))) hesap_silindi_eposta($db, $uye['email'], $uye['ad']);
            uye_hesabini_sil($db, (int)$uye['uye_id'], $uye['email']);
            uye_oturum_kapat();
            header('Location: uye_giris.php?silindi=1');
            exit;
        }
    }

    if ($islem === 'sifre') {
        $sekme = 'sifre';
        $s = $db->prepare("SELECT sifre FROM uyeler WHERE uye_id = ?");
        $s->execute([$uye['uye_id']]);
        $yeni = (string)($_POST['yeni'] ?? '');
        if (uye_deneme_asildi($db, $uye['email'])) {
            $hatalar[] = 'Çok fazla hatalı deneme yaptınız. Lütfen 15 dakika sonra tekrar deneyin.';
        } elseif (!password_verify((string)($_POST['mevcut'] ?? ''), (string)$s->fetchColumn())) {
            uye_hatali_deneme($db, $uye['email']);
            $hatalar[] = 'Mevcut şifreniz hatalı.';
        } elseif (mb_strlen($yeni) < UYE_SIFRE_EN_AZ) {
            $hatalar[] = 'Yeni şifre en az ' . UYE_SIFRE_EN_AZ . ' karakter olmalı.';
        } elseif ($yeni !== (string)($_POST['yeni2'] ?? '')) {
            $hatalar[] = 'Yeni şifreler birbiriyle aynı değil.';
        } else {
            $yeni_hash = password_hash($yeni, PASSWORD_DEFAULT);
            $db->prepare("UPDATE uyeler SET sifre = ? WHERE uye_id = ?")->execute([$yeni_hash, $uye['uye_id']]);
            $db->prepare("DELETE FROM uye_sifre_sifirlama WHERE uye_id = ?")->execute([$uye['uye_id']]);
            session_regenerate_id(true);
            $_SESSION['uye_surum'] = uye_sifre_surumu($yeni_hash);   // bu cihaz açık kalır, diğerleri kapanır
            $_SESSION['hesap_mesaj'] = 'Şifreniz değiştirildi.';
            header('Location: hesap.php?sekme=sifre');
            exit;
        }
    }
}

// Favoriler (hesapta saklananlar)
$favori_urunler = [];
if ($sekme === 'favoriler') {
    $q = $db->prepare("SELECT u.*, k.kategori_adi FROM uye_favoriler f JOIN urunler u ON u.urun_id = f.urun_id LEFT JOIN kategoriler k ON k.kategori_id = u.kategori_id WHERE f.uye_id = ? ORDER BY f.eklenme DESC");
    $q->execute([$uye['uye_id']]);
    $favori_urunler = $q->fetchAll(PDO::FETCH_ASSOC);
}

// Siparişler (en yeni önce) ve her siparişin ilk üç ürün görseli
$siparisler = [];
if ($sekme === 'siparisler') {
    $s = $db->prepare("SELECT s.siparis_id, s.siparis_tarihi, s.toplam_tutar, s.durum, s.kargo_firmasi, s.kargo_takip_no,
                                (SELECT i.tur FROM iade_talepleri i WHERE i.siparis_id = s.siparis_id ORDER BY i.talep_id DESC LIMIT 1) AS iade_tur,
                                (SELECT i.durum FROM iade_talepleri i WHERE i.siparis_id = s.siparis_id ORDER BY i.talep_id DESC LIMIT 1) AS iade_durum
                         FROM siparisler s WHERE s.uye_id = ? ORDER BY s.siparis_id DESC");
    $s->execute([$uye['uye_id']]);
    $siparisler = $s->fetchAll(PDO::FETCH_ASSOC);
    if ($siparisler) {
        $idler = array_column($siparisler, 'siparis_id');
        $d = $db->prepare("SELECT d.siparis_id, d.adet, u.gorsel FROM siparis_detaylari d LEFT JOIN urunler u ON u.urun_id = d.urun_id
                           WHERE d.siparis_id IN (" . implode(',', array_fill(0, count($idler), '?')) . ") ORDER BY d.detay_id");
        $d->execute($idler);
        $kalem = [];
        foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $r) $kalem[$r['siparis_id']][] = $r;
        foreach ($siparisler as &$sp) {
            $sp['kalemler'] = $kalem[$sp['siparis_id']] ?? [];
            $sp['adet'] = array_sum(array_column($sp['kalemler'], 'adet'));
        }
        unset($sp);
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
    <title>Hesabım | Splendora</title>
    <meta name="robots" content="noindex">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <link rel="stylesheet" href="assets/hesap.css?v=1">
</head>
<body>
<?php include 'header.php'; ?>

<main class="hesap-sayfa">
    <div class="hesap-ust">
        <div class="selam">Merhaba, <?= htmlspecialchars($uye['ad']) ?>
            <small><?= htmlspecialchars($uye['email']) ?> · <?= date('Y', strtotime($uye['kayit_tarihi'])) ?> yılından beri üye</small>
        </div>
        <form method="POST" action="uye_cikis.php">
            <?= csrf_input() ?>
            <button type="submit" class="hesap-btn ince"><i class="fas fa-sign-out-alt"></i> Çıkış Yap</button>
        </form>
    </div>

    <nav class="hesap-sekmeler" aria-label="Hesap bölümleri">
        <a href="hesap.php" class="<?= $sekme === 'siparisler' ? 'aktif' : '' ?>">Siparişlerim</a>
        <a href="hesap.php?sekme=favoriler" class="<?= $sekme === 'favoriler' ? 'aktif' : '' ?>">Favorilerim</a>
        <a href="hesap.php?sekme=bilgiler" class="<?= $sekme === 'bilgiler' ? 'aktif' : '' ?>">Bilgilerim</a>
        <a href="hesap.php?sekme=sifre" class="<?= $sekme === 'sifre' ? 'aktif' : '' ?>">Şifre</a>
    </nav>

    <?php if ($mesaj): ?><div class="uyari basari"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($mesaj) ?></div><?php endif; ?>
    <?php if ($hatalar): ?><div class="uyari hata"><ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

    <?php if ($sekme === 'siparisler'): ?>
        <div class="hesap-kart">
            <?php if (!$siparisler): ?>
                <div class="bos-durum">
                    <i class="fas fa-shopping-bag"></i>
                    Henüz bu hesapla verilmiş bir siparişiniz yok.<br>
                    <a href="koleksiyon.php" class="hesap-btn ince" style="margin-top:18px">Koleksiyonu keşfet</a>
                </div>
            <?php else: foreach ($siparisler as $sp): $fazla = count($sp['kalemler']) - 3; ?>
                <a class="siparis-satir" href="siparis_takip.php?no=<?= (int)$sp['siparis_id'] ?>">
                    <span class="siparis-gorseller">
                        <?php foreach (array_slice($sp['kalemler'], 0, 3) as $k): ?>
                            <?php if ($k['gorsel']): ?><img src="uploads/<?= htmlspecialchars($k['gorsel']) ?>" alt=""><?php else: ?><span><i class="fas fa-gem"></i></span><?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($fazla > 0): ?><span>+<?= $fazla ?></span><?php endif; ?>
                    </span>
                    <span class="siparis-no">Sipariş #<?= (int)$sp['siparis_id'] ?>
                        <small><?= date('d.m.Y', strtotime($sp['siparis_tarihi'])) ?> · <?= (int)$sp['adet'] ?> ürün<?= !empty($sp['kargo_takip_no']) && $sp['durum'] !== 'İptal' ? ' · <i class="fas fa-truck"></i> ' . htmlspecialchars($sp['kargo_firmasi'] . ' ' . $sp['kargo_takip_no']) : '' ?><?= !empty($sp['iade_tur']) ? ' · <i class="fas fa-undo-alt"></i> ' . htmlspecialchars($sp['iade_tur'] . ': ' . $sp['iade_durum']) : '' ?></small></span>
                    <span class="durum-rozet <?= htmlspecialchars(explode(' ', $sp['durum'])[0]) ?>"><?= htmlspecialchars($sp['durum'] === 'Yeni' ? 'Alındı' : $sp['durum']) ?></span>
                    <span class="siparis-tutar"><?= fiyat_yaz($sp['toplam_tutar']) ?></span>
                </a>
            <?php endforeach; endif; ?>
        </div>

    <?php elseif ($sekme === 'favoriler'): ?>
        <?php if (!$favori_urunler): ?>
            <div class="hesap-kart"><div class="bos-durum"><i class="far fa-heart"></i>Henüz favori ürününüz yok. Ürünlerdeki kalbe dokunarak ekleyebilirsiniz; listeniz telefonunuzda ve bilgisayarınızda aynı görünür.<br>
                <a href="koleksiyon.php" class="hesap-btn ince" style="margin-top:18px">Koleksiyonu keşfet</a></div></div>
        <?php else: ?>
            <div class="prod-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
                <?php foreach ($favori_urunler as $u): include 'urun_karti.php'; endforeach; ?>
            </div>
        <?php endif; ?>

    <?php elseif ($sekme === 'bilgiler'): ?>
        <form method="POST" class="hesap-kart" action="hesap.php?sekme=bilgiler">
            <?= csrf_input() ?>
            <input type="hidden" name="islem" value="bilgiler">
            <h2>Bilgilerim</h2>
            <p class="aciklama">Burada kayıtlı bilgiler sipariş formunu otomatik doldurur.</p>
            <div class="iki-alan">
                <div class="alan"><label for="ad">Ad</label><input id="ad" name="ad" required maxlength="100" value="<?= htmlspecialchars($form['ad']) ?>"></div>
                <div class="alan"><label for="soyad">Soyad</label><input id="soyad" name="soyad" required maxlength="100" value="<?= htmlspecialchars($form['soyad']) ?>"></div>
            </div>
            <div class="iki-alan">
                <div class="alan"><label>E-posta</label><input value="<?= htmlspecialchars($uye['email']) ?>" readonly><small>E-posta adresinizi değiştirmek için bize yazın.</small></div>
                <div class="alan"><label for="telefon">Telefon</label><input id="telefon" name="telefon" type="tel" placeholder="05xx xxx xx xx" value="<?= htmlspecialchars($form['telefon']) ?>"></div>
            </div>
            <div class="iki-alan">
                <div class="alan"><label for="il">İl</label><select id="il" name="il"><?= il_secenekleri($form['il']) ?></select></div>
                <div class="alan"><label for="ilce">İlçe</label><input id="ilce" name="ilce" maxlength="40" value="<?= htmlspecialchars($form['ilce']) ?>"></div>
            </div>
            <div class="alan"><label for="adres">Açık adres</label><textarea id="adres" name="adres" maxlength="500" placeholder="Mahalle, cadde/sokak, bina no, daire no"><?= htmlspecialchars($form['adres']) ?></textarea></div>
            <button type="submit" class="hesap-btn koyu" style="max-width:260px">Kaydet</button>
        </form>

    <?php else: ?>
        <form method="POST" class="hesap-kart" action="hesap.php?sekme=sifre" style="max-width:520px">
            <?= csrf_input() ?>
            <input type="hidden" name="islem" value="sifre">
            <h2>Şifre Değiştir</h2>
            <p class="aciklama">Yeni şifreniz en az <?= UYE_SIFRE_EN_AZ ?> karakter olmalı.</p>
            <div class="alan"><label for="mevcut">Mevcut şifre</label><input id="mevcut" name="mevcut" type="password" required autocomplete="current-password"></div>
            <div class="alan"><label for="yeni">Yeni şifre</label><input id="yeni" name="yeni" type="password" required minlength="<?= UYE_SIFRE_EN_AZ ?>" autocomplete="new-password"></div>
            <div class="alan"><label for="yeni2">Yeni şifre (tekrar)</label><input id="yeni2" name="yeni2" type="password" required minlength="<?= UYE_SIFRE_EN_AZ ?>" autocomplete="new-password"></div>
            <button type="submit" class="hesap-btn koyu">Şifreyi Değiştir</button>
        </form>

        <form method="POST" class="hesap-kart" action="hesap.php?sekme=sifre" style="max-width:520px;margin-top:22px" onsubmit="return confirm('Hesabınız kalıcı olarak silinecek. Emin misiniz?')">
            <?= csrf_input() ?>
            <input type="hidden" name="islem" value="hesap_sil">
            <h2>Hesabımı Sil</h2>
            <p class="aciklama">Üyeliğiniz, kayıtlı adresiniz, favorileriniz ve bekleyen stok bildirimleriniz silinir; e-bülten aboneliğiniz sonlandırılır.
                Verdiğiniz siparişlerin fatura ve teslimat kayıtları yasal zorunluluk nedeniyle 10 yıl saklanır. Bu işlem geri alınamaz.</p>
            <?php if ($sil_hata): ?><div class="uyari hata"><?= htmlspecialchars($sil_hata) ?></div><?php endif; ?>
            <div class="alan"><label for="sil_sifre">Şifreniz</label><input id="sil_sifre" name="sil_sifre" type="password" required autocomplete="current-password"></div>
            <label class="onay-satir"><input type="checkbox" name="sil_onay" value="1" required> <span>Hesabımın kalıcı olarak silineceğini anladım.</span></label>
            <button type="submit" class="hesap-btn" style="background:#fff;color:#b54848;border:1px solid #f0c9c9">Hesabımı Sil</button>
        </form>
    <?php endif; ?>
</main>

<?php include 'footer.php'; ?>
</body>
</html>
