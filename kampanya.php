<?php
/**
 * Splendora — Admin: ana sayfa kampanya alanı (yazılar, buton, fotoğraf, yayın durumu, bitiş tarihi)
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'kampanya_ayar.php';

$kategoriler = $db->query("SELECT kategori_id, kategori_adi FROM kategoriler ORDER BY kategori_id")->fetchAll(PDO::FETCH_KEY_PAIR);
$hedefler = ['otomatik' => 'Otomatik (indirimli ürün varsa indirimdekiler)', 'indirim' => 'İndirimdeki ürünler', 'koleksiyon' => 'Tüm koleksiyon'];
foreach ($kategoriler as $kid => $kad) $hedefler["kat:$kid"] = "Kategori: $kad";

const KAMPANYA_SINIR = ['ust' => 40, 'vurgu' => 12, 'baslik' => 30, 'aciklama' => 140, 'buton_yazi' => 30];

$ayar = kampanya_ayarlari($db);
$form = $ayar;
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    foreach (array_keys(KAMPANYA_SINIR) as $alan) {
        $form[$alan] = trim(preg_replace('/\s+/u', ' ', (string)($_POST[$alan] ?? '')));
    }
    $form['aktif'] = ($_POST['aktif'] ?? '') === '1' ? '1' : '0';
    $form['buton_link'] = (string)($_POST['buton_link'] ?? 'otomatik');
    $form['bitis'] = trim((string)($_POST['bitis'] ?? ''));

    foreach (KAMPANYA_SINIR as $alan => $sinir) {
        if (mb_strlen($form[$alan]) > $sinir) $hatalar[] = "Bir alan çok uzun (en fazla $sinir karakter).";
    }
    if ($form['baslik'] === '')     $hatalar[] = 'Başlık boş olamaz.';
    if ($form['buton_yazi'] === '') $hatalar[] = 'Buton yazısı boş olamaz.';
    if (!isset($hedefler[$form['buton_link']])) $hatalar[] = 'Geçerli bir buton hedefi seçin.';
    if ($form['bitis'] !== '') {
        $t = DateTime::createFromFormat('!Y-m-d', $form['bitis']);
        if (!$t || $t->format('Y-m-d') !== $form['bitis']) $hatalar[] = 'Bitiş tarihi geçersiz.';
        elseif ($form['bitis'] < date('Y-m-d'))           $hatalar[] = 'Bitiş tarihi geçmiş bir gün olamaz (süresiz için boş bırakın).';
    }
    $hatalar = array_values(array_unique($hatalar));

    // Fotoğraf: yeni yükleme ya da varsayılana dönüş
    $yeni_gorsel = '';
    $eski_gorsel = $ayar['gorsel'];
    if (!$hatalar && !empty($_FILES['gorsel']['name'])) {
        $y = gorsel_yukle($_FILES['gorsel']);
        if ($y['hata'] !== '') $hatalar[] = 'Fotoğraf: ' . $y['hata'];
        else $yeni_gorsel = $y['ad'];
    }
    if ($yeni_gorsel !== '')                         $form['gorsel'] = $yeni_gorsel;
    elseif (($_POST['varsayilan_gorsel'] ?? '') === '1') $form['gorsel'] = '';

    if (!$hatalar) {
        try {
            kampanya_kaydet($db, $form);
            if ($eski_gorsel !== '' && $eski_gorsel !== $form['gorsel']) gorsel_sil($eski_gorsel);
            header('Location: kampanya.php?mesaj=kaydedildi');
            exit;
        } catch (PDOException $e) {
            gorsel_sil($yeni_gorsel);
            error_log('Kampanya kaydedilemedi: ' . $e->getMessage());
            $hatalar[] = 'Kaydedilemedi. Veritabanı güncel mi? (guncelleme_6_kampanya.sql)';
        }
    }
    if ($hatalar) $form['gorsel'] = $ayar['gorsel'];   // hata varsa kayıtlı fotoğraf gösterilsin
}

$durum = kampanya_yayinda($ayar) ? ['ok', 'Yayında'] : ($ayar['aktif'] === '1' ? ['bitti', 'Süresi doldu'] : ['kapali', 'Kapalı']);
$onizleme_gorsel = $form['gorsel'] !== '' ? 'uploads/' . basename($form['gorsel']) : KAMPANYA_VARSAYILAN_GORSEL;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Kampanya Alanı</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;1,400&family=Cormorant+Garamond:wght@400&display=swap');
        .izgara { display: grid; grid-template-columns: 380px 1fr; gap: 22px; align-items: start; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 22px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 18px; margin: 0 0 14px; }
        .alan { margin-bottom: 12px; }
        .alan > label { display: block; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
        .alan input[type=text], .alan input[type=date], .alan select, .alan textarea {
            width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; background: #fff;
        }
        .alan textarea { resize: vertical; min-height: 64px; }
        .alan input:focus, .alan select:focus, .alan textarea:focus { outline: none; border-color: var(--rose-dark); }
        .iki { display: grid; grid-template-columns: 1fr 1.4fr; gap: 10px; } .iki.esit { grid-template-columns: 1fr 1fr; }
        .ipucu { font-size: 11px; color: var(--muted); margin-top: 4px; line-height: 1.5; }
        .anahtar { display: flex; align-items: center; gap: 10px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; cursor: pointer; font-size: 13px; margin-bottom: 14px; }
        .anahtar:has(input:checked) { border-color: var(--rose-dark); background: var(--pink); }
        .anahtar input { width: 16px; height: 16px; accent-color: var(--rose-dark); }
        .gorsel-satir { display: flex; gap: 12px; align-items: center; }
        .gorsel-satir img { width: 92px; height: 56px; object-fit: cover; border-radius: 10px; border: 1px solid var(--border); flex-shrink: 0; }
        .gorsel-satir input[type=file] { font-size: 12px; min-width: 0; }
        .kucuk-secim { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--muted); margin-top: 8px; cursor: pointer; }
        .kaydet {
            width: 100%; padding: 12px; border: none; border-radius: 12px; background: var(--rose); color: #555; cursor: pointer;
            font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; margin-top: 6px;
        }
        .kaydet:hover { background: var(--rose-dark); color: #fff; }
        .uyari { border-radius: 12px; padding: 12px 14px; font-size: 13px; margin-bottom: 14px; }
        .uyari.hata { background: #fef2f2; color: #b23b3b; border: 1px solid #f5d0d0; }
        .uyari.ok { background: #effaf4; color: #2f7a55; border: 1px solid #cdebdc; }
        .uyari ul { margin: 0; padding-left: 18px; }
        .durum { font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; padding: 5px 12px; border-radius: 20px; }
        .durum.ok { background: #effaf4; color: #2f7a55; }
        .durum.bitti { background: #fff6e0; color: #a07b10; }
        .durum.kapali { background: #f3f0f0; color: #888; }

        /* Önizleme: ana sayfadaki kampanya alanının küçültülmüş kopyası */
        .onizleme-ust { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 10px; }
        .onizleme-ust a { font-size: 12px; color: var(--rose-dark); text-decoration: none; }
        .hero-banner {
            position: relative; min-height: 300px; border-radius: 26px; overflow: hidden; display: flex; align-items: center;
            background: radial-gradient(ellipse at 18% 30%, rgba(255,255,255,.55) 0, transparent 55%), linear-gradient(100deg, #f7e4e2 0%, #f2d7d4 45%, #edcfcb 100%);
        }
        .hero-foto {
            position: absolute; top: 0; right: 0; bottom: 0; width: 60%; height: 100%; object-fit: cover; object-position: 60% center;
            -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 26%); mask-image: linear-gradient(90deg, transparent 0, #000 26%);
        }
        .hero-left { position: relative; z-index: 1; padding: 36px 0 36px 40px; max-width: 48%; }
        .hero-ust { display: inline-flex; align-items: center; gap: 12px; font-size: 10px; font-weight: 500; letter-spacing: 4px; text-transform: uppercase; color: #6b5052; }
        .hero-ust::before { content: ''; width: 28px; height: 1.5px; background: #cfae78; }
        .hero-ust:empty { display: none; }
        .hero-baslik { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 44px; line-height: 1.05; margin: 16px 0 12px; color: #3f2c2d; }
        .hero-baslik span { color: #b87e86; font-style: italic; margin-right: 10px; }
        .hero-baslik span:empty { display: none; }
        .hero-promo-desc { font-family: 'Cormorant Garamond', serif; font-size: 17px; color: #4a3c3e; line-height: 1.5; margin: 0 0 22px; }
        .hero-btn { display: inline-flex; align-items: center; gap: 10px; padding: 13px 24px; border-radius: 50px; background: #4a2f2c; color: #fff; font-size: 10px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; }
        .kapali-not { font-size: 12px; color: var(--muted); margin-top: 10px; }

        @media (max-width: 1100px) { .izgara { grid-template-columns: 1fr; } }
        @media (max-width: 600px) { .hero-foto { opacity: .35; width: 100%; } .hero-left { max-width: none; padding: 28px 24px; } .hero-baslik { font-size: 34px; } }
    </style>
</head>
<body>

<?php $aktif_admin = 'kampanya'; include 'admin_menu.php'; ?>

<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">Kampanya Alanı</h1>
        <span class="durum <?= $durum[0] ?>"><?= $durum[1] ?></span>
    </div>

    <div class="content">
        <?php if (($_GET['mesaj'] ?? '') === 'kaydedildi'): ?>
            <div class="uyari ok"><i class="fas fa-check-circle"></i> Kaydedildi. Ana sayfa güncellendi.</div>
        <?php endif; ?>

        <div class="izgara">
            <form class="kart" method="POST" enctype="multipart/form-data" id="kampanyaFormu">
                <h2>Ana sayfadaki büyük alan</h2>
                <?php if ($hatalar): ?>
                    <div class="uyari hata"><ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>
                <?= csrf_input() ?>

                <label class="anahtar">
                    <input type="checkbox" name="aktif" value="1" id="aktif" <?= $form['aktif'] === '1' ? 'checked' : '' ?>>
                    Kampanya yayında
                </label>

                <div class="iki">
                    <div class="alan">
                        <label for="vurgu">Vurgulu yazı</label>
                        <input type="text" id="vurgu" name="vurgu" maxlength="<?= KAMPANYA_SINIR['vurgu'] ?>" placeholder="ör. %40" value="<?= htmlspecialchars($form['vurgu']) ?>">
                    </div>
                    <div class="alan">
                        <label for="baslik">Başlık</label>
                        <input type="text" id="baslik" name="baslik" maxlength="<?= KAMPANYA_SINIR['baslik'] ?>" required placeholder="ör. İndirim" value="<?= htmlspecialchars($form['baslik']) ?>">
                    </div>
                </div>
                <div class="alan">
                    <label for="ust">Üst yazı</label>
                    <input type="text" id="ust" name="ust" maxlength="<?= KAMPANYA_SINIR['ust'] ?>" placeholder="ör. Sezon Sonu" value="<?= htmlspecialchars($form['ust']) ?>">
                </div>
                <div class="alan">
                    <label for="aciklama">Açıklama</label>
                    <textarea id="aciklama" name="aciklama" maxlength="<?= KAMPANYA_SINIR['aciklama'] ?>" placeholder="ör. Seçili tasarımlarda sezon sonuna özel."><?= htmlspecialchars($form['aciklama']) ?></textarea>
                </div>
                <div class="iki esit">
                    <div class="alan">
                        <label for="buton_yazi">Buton yazısı</label>
                        <input type="text" id="buton_yazi" name="buton_yazi" maxlength="<?= KAMPANYA_SINIR['buton_yazi'] ?>" required value="<?= htmlspecialchars($form['buton_yazi']) ?>">
                    </div>
                    <div class="alan">
                        <label for="buton_link">Buton nereye gitsin?</label>
                        <select id="buton_link" name="buton_link">
                            <?php foreach ($hedefler as $deger => $ad): ?>
                                <option value="<?= htmlspecialchars($deger) ?>" <?= $form['buton_link'] === $deger ? 'selected' : '' ?>><?= htmlspecialchars($ad) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="alan">
                    <label for="bitis">Son gün <span style="text-transform:none;letter-spacing:0;font-weight:400">— isteğe bağlı</span></label>
                    <input type="date" id="bitis" name="bitis" min="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($form['bitis']) ?>">
                    <div class="ipucu">Bu günün sonunda kampanya kendiliğinden kalkar; yerine marka alanı görünür. Boş: süresiz.</div>
                </div>
                <div class="alan">
                    <label for="gorsel">Fotoğraf</label>
                    <div class="gorsel-satir">
                        <img src="<?= htmlspecialchars($onizleme_gorsel) ?>" alt="Mevcut kampanya fotoğrafı" id="gorselKucuk">
                        <input type="file" id="gorsel" name="gorsel" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="ipucu">Yatay bir fotoğraf seçin; ürün sağ tarafta olursa yazıyla çakışmaz. JPG, PNG veya WEBP, en fazla 5 MB.</div>
                    <?php if ($form['gorsel'] !== ''): ?>
                        <label class="kucuk-secim"><input type="checkbox" name="varsayilan_gorsel" value="1" id="varsayilanGorsel"> Varsayılan fotoğrafa dön</label>
                    <?php endif; ?>
                </div>
                <button class="kaydet" type="submit"><i class="fas fa-check" style="margin-right:6px"></i> Kaydet</button>
            </form>

            <div class="kart">
                <div class="onizleme-ust">
                    <h2 style="margin:0">Önizleme</h2>
                    <a href="anasayfa.php" target="_blank" rel="noopener">Ana sayfada gör <i class="fas fa-external-link-alt"></i></a>
                </div>
                <div class="hero-banner">
                    <img src="<?= htmlspecialchars($onizleme_gorsel) ?>" alt="" class="hero-foto" id="onFoto">
                    <div class="hero-left">
                        <span class="hero-ust" id="onUst"></span>
                        <h3 class="hero-baslik"><span id="onVurgu"></span><b id="onBaslik" style="font-weight:400"></b></h3>
                        <p class="hero-promo-desc" id="onAciklama"></p>
                        <span class="hero-btn"><span id="onButon"></span> <i class="fas fa-arrow-right"></i></span>
                    </div>
                </div>
                <p class="kapali-not" id="kapaliNot" hidden>Kampanya kapalı: ana sayfada yukarıdaki marka alanı görünür. Yazılarınız kayıtlı kalır.</p>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const KAPALI = <?= json_encode(KAMPANYA_KAPALI, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    const VARSAYILAN_GORSEL = <?= json_encode(KAMPANYA_VARSAYILAN_GORSEL) ?>;
    const KAYITLI_GORSEL = <?= json_encode($onizleme_gorsel) ?>;
    const $ = id => document.getElementById(id);
    const bugun = <?= json_encode(date('Y-m-d')) ?>;

    function guncelle() {
        const acik = $('aktif').checked && (!$('bitis').value || $('bitis').value >= bugun);
        const d = acik
            ? { ust: $('ust').value, vurgu: $('vurgu').value, baslik: $('baslik').value, aciklama: $('aciklama').value, buton_yazi: $('buton_yazi').value }
            : KAPALI;
        $('onUst').textContent = d.ust;
        $('onVurgu').textContent = d.vurgu;
        $('onBaslik').textContent = d.baslik;
        $('onAciklama').textContent = d.aciklama;
        $('onButon').textContent = d.buton_yazi;
        $('kapaliNot').hidden = acik;
    }
    document.getElementById('kampanyaFormu').addEventListener('input', guncelle);
    document.getElementById('kampanyaFormu').addEventListener('change', guncelle);

    // Seçilen fotoğrafı hemen önizle
    $('gorsel').addEventListener('change', e => {
        const dosya = e.target.files[0];
        const adres = dosya ? URL.createObjectURL(dosya) : KAYITLI_GORSEL;
        $('onFoto').src = adres; $('gorselKucuk').src = adres;
        if (dosya && $('varsayilanGorsel')) $('varsayilanGorsel').checked = false;
    });
    $('varsayilanGorsel')?.addEventListener('change', e => {
        const adres = e.target.checked ? VARSAYILAN_GORSEL : KAYITLI_GORSEL;
        $('onFoto').src = adres; $('gorselKucuk').src = adres;
    });
    guncelle();
})();
</script>
</body>
</html>
