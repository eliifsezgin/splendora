<?php
/**
 * Splendora — Sipariş takibi (müşteri, sipariş no + e-posta ile siparişinin durumunu görür)
 */
require 'guvenlik.php';   // oturum + güvenlik anahtarı
include 'baglan.php';
require_once 'yardimci.php';
require_once 'uye.php';
require_once 'iade.php';

const ADIMLAR      = ['Yeni', 'Hazırlanıyor', 'Kargoda', 'Teslim Edildi'];
const ADIM_IKON    = ['fa-receipt', 'fa-box-open', 'fa-truck', 'fa-check'];
const MAKS_DENEME  = 10;          // 10 dakikada en fazla 10 sorgu
const DENEME_SURE  = 600;

$no    = trim((string)($_POST['no'] ?? $_GET['no'] ?? $_GET['iade'] ?? ''));
$iade_istegi = isset($_GET['iade']) || !empty($_POST['iade']);
$email = trim((string)($_POST['email'] ?? ''));
$hata  = '';
$siparis = null;
$kalemler = [];

// Siparişi az önce veren kişi onay sayfasından gelirse e-posta sormadan göster
$kendi_siparisi = $no !== '' && ((int)$no === ($_SESSION['son_siparis'] ?? -1) || ($_SERVER['REQUEST_METHOD'] === 'GET' && in_array((int)ltrim($no, '#'), $_SESSION['takip_dogrulanan'] ?? [], true)));   // bu oturumda e-postayla doğrulandıysa bağlantıyla da açılır
// Giriş yapmış üye kendi hesabındaki siparişleri de e-posta sormadan görür
if (!$kendi_siparisi && $no !== '' && ($uye = aktif_uye($db))) {
    $k = $db->prepare("SELECT COUNT(*) FROM siparisler WHERE siparis_id = ? AND uye_id = ?");
    $k->execute([(int)ltrim($no, '#'), $uye['uye_id']]);
    $kendi_siparisi = (bool)$k->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' || $kendi_siparisi) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_dogrula();

        // Basit deneme sınırı (sipariş numaralarını tahmin etmeyi zorlaştırır)
        $denemeler = array_filter($_SESSION['takip_denemeleri'] ?? [], fn($t) => $t > time() - DENEME_SURE);
        if (count($denemeler) >= MAKS_DENEME) {
            $hata = 'Çok fazla deneme yaptınız. Lütfen birkaç dakika sonra tekrar deneyin.';
        }
        $denemeler[] = time();
        $_SESSION['takip_denemeleri'] = $denemeler;
    }

    $siparis_no = (int)ltrim($no, '#');
    if ($hata === '' && $siparis_no <= 0) {
        $hata = 'Geçerli bir sipariş numarası girin.';
    } elseif ($hata === '' && !$kendi_siparisi && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $hata = 'Siparişte kullandığınız e-posta adresini girin.';
    }

    if ($hata === '') {
        $sql = "SELECT s.*, m.ad, m.soyad, m.email, m.adres
                FROM siparisler s JOIN musteriler m ON s.musteri_id = m.musteri_id
                WHERE s.siparis_id = ?";
        $p = [$siparis_no];
        if (!$kendi_siparisi) {
            $sql .= " AND LOWER(m.email) = LOWER(?)";
            $p[] = $email;
        }
        $s = $db->prepare($sql);
        $s->execute($p);
        $siparis = $s->fetch(PDO::FETCH_ASSOC);

        if (!$siparis) {
            // Hangisinin yanlış olduğunu söylemiyoruz: başkasının siparişi doğrulanamasın
            $hata = 'Bu bilgilerle eşleşen bir sipariş bulunamadı. Sipariş numarasını ve e-posta adresini kontrol edin.';
        } else {
            $d = $db->prepare("SELECT d.adet, d.birim_fiyat, d.secenek_adi, d.kisisel_yazi, u.urun_id, u.urun_adi, u.gorsel
                               FROM siparis_detaylari d LEFT JOIN urunler u ON d.urun_id = u.urun_id
                               WHERE d.siparis_id = ?");
            $d->execute([$siparis_no]);
            $kalemler = $d->fetchAll(PDO::FETCH_ASSOC);
            // Bu oturumda doğrulanan sipariş: iade talebi sayfası e-postayı yeniden sormaz
            $dogrulanan = $_SESSION['takip_dogrulanan'] ?? [];
            if (!in_array($siparis_no, $dogrulanan, true)) $_SESSION['takip_dogrulanan'] = array_slice(array_merge($dogrulanan, [$siparis_no]), -10);
            if ($iade_istegi && $_SERVER['REQUEST_METHOD'] === 'POST') { header('Location: iade_talep.php?no=' . $siparis_no); exit; }
        }
    }
}

$adim = $siparis ? array_search($siparis['durum'], ADIMLAR, true) : false;
$aktif_sayfa = 'takip';

/** E-postayı kısmen gizler: zeynep@example.com → ze****@example.com */
function eposta_gizle(string $e): string
{
    [$ad, $alan] = array_pad(explode('@', $e, 2), 2, '');
    return mb_substr($ad, 0, 2) . str_repeat('*', max(2, mb_strlen($ad) - 2)) . '@' . $alan;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Sipariş Takibi | Splendora</title>
    <?php include_once 'seo.php'; ?>
    <?= seo_etiketleri(['baslik' => 'Sipariş Takibi | Splendora', 'aciklama' => 'Sipariş numaranız ve telefonunuzla siparişinizin durumunu öğrenin.']) ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        body { background: #faf8f8; }
        .takip { max-width: 760px; margin: 0 auto; padding: 50px 4% 80px; }
        .takip h1 {
            font-family: 'Playfair Display', serif; font-weight: 400; font-size: 30px; letter-spacing: 3px;
            text-transform: uppercase; text-align: center; color: #2e2222; margin: 0 0 8px;
        }
        .takip .alt-baslik { text-align: center; color: #999; font-size: 13px; margin: 0 0 30px; }

        .kart { background: #fff; border: 1px solid var(--border-color); border-radius: 22px; padding: 28px; margin-bottom: 20px; }

        .sorgu { display: grid; grid-template-columns: 160px 1fr auto; gap: 12px; align-items: end; }
        .alan label { display: block; font-size: 10px; letter-spacing: 2px; text-transform: uppercase; color: #999; margin-bottom: 6px; }
        .alan input {
            width: 100%; padding: 13px 14px; border: 1px solid var(--border-color); border-radius: 12px;
            font-family: inherit; font-size: 14px; background: #faf8f8;
        }
        .alan input:focus { outline: none; border-color: var(--logo-color); background: #fff; }
        .btn {
            height: 48px; padding: 0 28px; background: var(--button-bg); border: none; border-radius: 12px; cursor: pointer;
            font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 2.5px; text-transform: uppercase; color: #555;
        }
        .btn:hover { background: #ddb0b4; }

        .hata { background: #fef2f2; border: 1px solid #f5c6c6; color: #b54848; border-radius: 14px; padding: 14px 18px; font-size: 13px; margin-bottom: 20px; }

        .ust-bilgi { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 30px; }
        .ust-bilgi h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 22px; margin: 0; color: #2e2222; }
        .ust-bilgi small { display: block; font-size: 12px; color: #999; margin-top: 4px; }

        .adimlar { display: flex; justify-content: space-between; position: relative; margin: 10px 0 6px; }
        .adimlar::before {
            content: ''; position: absolute; top: 21px; left: 12%; right: 12%; height: 2px; background: var(--border-color);
        }
        .adimlar .ilerleme {
            position: absolute; top: 21px; left: 12%; height: 2px; background: var(--logo-color); transition: width .6s;
        }
        .adim { flex: 1; text-align: center; position: relative; z-index: 1; }
        .adim .daire {
            width: 44px; height: 44px; border-radius: 50%; margin: 0 auto 10px; display: flex; align-items: center; justify-content: center;
            background: #fff; border: 2px solid var(--border-color); color: #ccc; font-size: 15px;
        }
        .adim.tamam .daire { background: var(--logo-color); border-color: var(--logo-color); color: #fff; }
        .adim.simdi .daire { box-shadow: 0 0 0 6px rgba(201,162,168,.2); }
        .adim span { font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: #aaa; }
        .adim.tamam span { color: #2e2222; font-weight: 500; }
        .kargo-kutu { margin-top: 22px; padding: 16px 18px; border-radius: 16px; background: #fbf3f1; border: 1px solid #f0dcd8; }
        .kargo-bilgi { display: flex; align-items: center; gap: 14px; }
        .kargo-bilgi > i { width: 42px; height: 42px; border-radius: 50%; background: #fff; color: var(--logo-color); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .kargo-bilgi div { flex: 1; min-width: 0; }
        .kargo-bilgi small { display: block; font-size: 11px; color: #8a6b6d; }
        .kargo-bilgi strong { display: block; font-size: 17px; letter-spacing: 1.5px; color: #2e2222; word-break: break-all; margin-top: 2px; }
        .kargo-kopyala { border: 1px solid #ecd9d5; background: #fff; border-radius: 10px; padding: 8px 12px; font-family: inherit; font-size: 11px; color: #4a2f2c; cursor: pointer; white-space: nowrap; }
        .kargo-takip { display: inline-flex; align-items: center; gap: 8px; margin-top: 14px; padding: 11px 20px; border-radius: 30px; background: #2e2222; color: #fff; text-decoration: none; font-size: 11px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; }
        .kargo-ipucu { font-size: 11px; color: #8a6b6d; margin: 8px 0 0; }

        .iptal { background: #fef2f2; color: #b54848; border-radius: 14px; padding: 16px 18px; font-size: 14px; }

        .kalem { display: flex; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid var(--border-color); font-size: 13px; }
        .kalem:last-of-type { border-bottom: none; }
        .kalem img, .kalem .yer { width: 50px; height: 50px; border-radius: 10px; object-fit: cover; background: #f5eeec; flex-shrink: 0; }
        .kalem a { color: inherit; text-decoration: none; }
        .kalem a:hover { color: var(--logo-color); }
        .kalem .ad { flex: 1; }
        .kalem .ad small { display: block; color: #999; font-size: 11px; }
        .toplam { display: flex; justify-content: space-between; font-weight: 600; font-size: 15px; padding-top: 14px; border-top: 1px solid var(--border-color); margin-top: 6px; color: #2e2222; }
        .kart h3 { font-size: 11px; letter-spacing: 2px; text-transform: uppercase; color: var(--logo-color); margin: 0 0 12px; font-weight: 600; }
        .bilgi-satir { font-size: 13px; color: #666; line-height: 1.7; white-space: pre-line; }

        @media (max-width: 640px) {
            .sorgu { grid-template-columns: 1fr; }
            .adim span { font-size: 9px; }
        }
    </style>
</head>
<body>

<?php include 'header.php'; ?>

<main class="takip">
    <h1>Sipariş Takibi</h1>
    <p class="alt-baslik">Siparişinizin durumunu öğrenmek için sipariş numaranızı ve e-posta adresinizi girin.</p>

    <?php if ($hata): ?>
        <div class="hata"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($hata) ?></div>
    <?php endif; ?>

    <form method="POST" action="siparis_takip.php" class="kart sorgu">
        <?= csrf_input() ?>
        <div class="alan">
            <label for="no">Sipariş No</label>
            <input id="no" name="no" inputmode="numeric" placeholder="Örn. 12" required value="<?= htmlspecialchars($no) ?>">
        </div>
        <div class="alan">
            <label for="email">E-posta</label>
            <input id="email" name="email" type="email" placeholder="Siparişte kullandığınız adres" required
                   value="<?= htmlspecialchars($email) ?>" autocomplete="email">
        </div>
        <?php if ($iade_istegi): ?><input type="hidden" name="iade" value="1"><p style="grid-column:1/-1;margin:0;font-size:13px;color:#8a6b6d"><i class="fas fa-undo-alt"></i> İade / değişim talebi için önce siparişinizi doğrulayın.</p><?php endif; ?>
        <button type="submit" class="btn">Sorgula</button>
    </form>

    <?php if ($siparis): ?>
        <div class="kart">
            <div class="ust-bilgi">
                <div>
                    <h2>Sipariş #<?= (int)$siparis['siparis_id'] ?></h2>
                    <small><?= date('d.m.Y H:i', strtotime($siparis['siparis_tarihi'])) ?> · <?= htmlspecialchars(eposta_gizle($siparis['email'])) ?></small>
                </div>
                <div style="text-align:right">
                    <h2><?= fiyat_yaz($siparis['toplam_tutar']) ?></h2>
                    <small><?= htmlspecialchars($siparis['odeme_yontemi']) ?><?= ($siparis['odeme_durumu'] ?? '') === 'Ödendi' ? ' · ödendi' : (($siparis['odeme_durumu'] ?? '') === 'Bekliyor' && $siparis['durum'] !== 'İptal' ? ' · ödeme bekleniyor' : '') ?></small>
                </div>
            </div>

            <?php if ($siparis['durum'] === 'İptal'): ?>
                <div class="iptal"><i class="fas fa-ban"></i> Bu sipariş iptal edildi. Sorularınız için <a href="iletisim.php" style="color:inherit">bize yazın</a>.</div>
            <?php else: ?>
                <?php $oran = $adim === false ? 0 : $adim / (count(ADIMLAR) - 1); ?>
                <div class="adimlar">
                    <div class="ilerleme" style="width: <?= round($oran * 76, 2) ?>%"></div>
                    <?php foreach (ADIMLAR as $i => $ad): ?>
                        <div class="adim <?= $adim !== false && $i <= $adim ? 'tamam' : '' ?> <?= $i === $adim ? 'simdi' : '' ?>">
                            <div class="daire"><i class="fas <?= ADIM_IKON[$i] ?>"></i></div>
                            <span><?= $ad === 'Yeni' ? 'Alındı' : $ad ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($siparis['kargo_takip_no']) && $siparis['durum'] !== 'İptal'): require_once 'kargo.php'; $kargo_adres = kargo_takip_adresi($siparis); ?>
                <div class="kargo-kutu">
                    <div class="kargo-bilgi">
                        <i class="fas fa-truck"></i>
                        <div><small><?= htmlspecialchars($siparis['kargo_firmasi']) ?><?= !empty($siparis['kargo_tarihi']) ? ' · ' . date('d.m.Y', strtotime($siparis['kargo_tarihi'])) . ' tarihinde kargoya verildi' : '' ?></small>
                            <strong id="kargoNo"><?= htmlspecialchars($siparis['kargo_takip_no']) ?></strong></div>
                        <button type="button" class="kargo-kopyala" id="kargoKopyala" aria-label="Takip numarasını kopyala"><i class="far fa-copy"></i> Kopyala</button>
                    </div>
                    <?php if ($kargo_adres !== ''): ?>
                        <a class="kargo-takip" href="<?= htmlspecialchars($kargo_adres) ?>" target="_blank" rel="noopener">
                            <?= !empty($siparis['kargo_link']) ? 'Kargonu takip et' : htmlspecialchars($siparis['kargo_firmasi']) . ' sitesinde sorgula' ?> <i class="fas fa-arrow-right"></i></a>
                        <?php if (empty($siparis['kargo_link'])): ?><p class="kargo-ipucu">Takip numarasını kopyalayıp kargo firmasının gönderi sorgulama sayfasına yapıştırabilirsiniz.</p><?php endif; ?>
                    <?php endif; ?>
                </div>
                <script>
                document.getElementById('kargoKopyala').addEventListener('click', async e => {
                    const b = e.currentTarget;
                    try { await navigator.clipboard.writeText(document.getElementById('kargoNo').textContent.trim()); b.innerHTML = '<i class="fas fa-check"></i> Kopyalandı'; }
                    catch (err) { getSelection().selectAllChildren(document.getElementById('kargoNo')); }
                    setTimeout(() => { b.innerHTML = '<i class="far fa-copy"></i> Kopyala'; }, 2000);
                });
                </script>
            <?php endif; ?>
        </div>

        <div class="kart">
            <h3>Ürünler</h3>
            <?php foreach ($kalemler as $k): ?>
                <div class="kalem">
                    <?php if (!empty($k['gorsel'])): ?><img src="uploads/<?= htmlspecialchars($k['gorsel']) ?>" alt=""><?php else: ?><span class="yer"></span><?php endif; ?>
                    <div class="ad">
                        <?php if ($k['urun_id']): ?>
                            <a href="urun.php?id=<?= (int)$k['urun_id'] ?>"><?= htmlspecialchars($k['urun_adi']) ?></a>
                        <?php else: ?>
                            Ürün
                        <?php endif; ?>
                        <?php if (!empty($k['secenek_adi'])): ?><small><?= htmlspecialchars($k['secenek_adi']) ?></small><?php endif; ?>
                        <?php if (!empty($k['kisisel_yazi'])): ?><small style="font-family:'Cormorant Garamond',serif;font-style:italic;font-size:14px">Yazı: “<?= htmlspecialchars($k['kisisel_yazi']) ?>”</small><?php endif; ?>
                        <small><?= (int)$k['adet'] ?> × <?= fiyat_yaz($k['birim_fiyat']) ?></small>
                    </div>
                    <span><?= fiyat_yaz($k['adet'] * $k['birim_fiyat']) ?></span>
                </div>
            <?php endforeach; ?>
            <?php if ((float)($siparis['set_indirimi'] ?? 0) > 0): ?>
                <div class="toplam" style="font-size:13px;font-weight:400;color:#2f7a55"><span>Set indirimi</span><span>−<?= fiyat_yaz($siparis['set_indirimi']) ?></span></div>
            <?php endif; ?>
            <?php if ((float)($siparis['indirim_tutari'] ?? 0) > 0): ?>
                <div class="toplam" style="font-size:13px;font-weight:400;color:#2f7a55"><span>İndirim (<?= htmlspecialchars($siparis['kupon_kodu']) ?>)</span><span>−<?= fiyat_yaz($siparis['indirim_tutari']) ?></span></div>
            <?php endif; ?>
            <?php if ((float)($siparis['hediye_ucreti'] ?? 0) > 0): ?>
                <div class="toplam" style="font-size:13px;font-weight:400"><span>Hediye paketi</span><span>+<?= fiyat_yaz($siparis['hediye_ucreti']) ?></span></div>
            <?php endif; ?>
            <?php if ((float)($siparis['hediye_ceki_tutari'] ?? 0) > 0): ?>
                <div class="toplam" style="font-size:13px;font-weight:400;color:#2f7a55"><span>Hediye çeki</span><span>−<?= fiyat_yaz($siparis['hediye_ceki_tutari']) ?></span></div>
            <?php endif; ?>
            <?php if ((float)($siparis['kargo_ucreti'] ?? 0) > 0): ?>
                <div class="toplam" style="font-size:13px;font-weight:400"><span>Kargo</span><span>+<?= fiyat_yaz($siparis['kargo_ucreti']) ?></span></div>
            <?php endif; ?>
            <div class="toplam"><span>Toplam</span><span><?= fiyat_yaz($siparis['toplam_tutar']) ?></span></div>
            <?php if (!empty($siparis['hediye_paketi'])): ?>
                <p style="margin:14px 0 0;padding:11px 14px;border-radius:12px;background:#fbf3f1;font-size:13px;color:#6b5052"><i class="fas fa-gift" style="color:var(--logo-color);margin-right:4px"></i> Hediye paketiyle hazırlanıyor<?= !empty($siparis['hediye_notu']) ? ' · notunuz pakete eklenecek' : '' ?>.</p>
            <?php endif; ?>
        </div>

        <?php $iade_talebi = iade_son_talep($db, (int)$siparis['siparis_id']); $iade_engel = iade_uygunluk($db, $siparis); ?>
        <?php if ($iade_talebi || $iade_engel === ''): ?>
            <div class="kart iade-kart">
                <h3>İade / Değişim</h3>
                <?php if ($iade_talebi): ?>
                    <p class="bilgi-satir"><?= htmlspecialchars($iade_talebi['tur']) ?> talebiniz: <strong><?= htmlspecialchars($iade_talebi['durum']) ?></strong> · <?= htmlspecialchars(iade_durum_aciklama($iade_talebi)) ?></p>
                <?php else: ?>
                    <p class="bilgi-satir">Ürününüzü <?= date('d.m.Y', iade_son_gun($siparis)) ?> tarihine kadar iade edebilir ya da değiştirebilirsiniz.</p>
                <?php endif; ?>
                <a class="btn" style="display:inline-flex;align-items:center;gap:8px;margin-top:12px;text-decoration:none;color:inherit" href="iade_talep.php?no=<?= (int)$siparis['siparis_id'] ?>"><i class="fas fa-undo-alt"></i> <?= $iade_talebi ? 'Talebi görüntüle' : 'İade / değişim talebi oluştur' ?></a>
            </div>
        <?php endif; ?>

        <div class="kart">
            <h3>Teslimat</h3>
            <p class="bilgi-satir"><?= htmlspecialchars($siparis['ad'] . ' ' . $siparis['soyad']) ?>
<?= htmlspecialchars($siparis['adres']) ?></p>
        </div>
    <?php endif; ?>
</main>

<?php include 'footer.php'; ?>

</body>
</html>
