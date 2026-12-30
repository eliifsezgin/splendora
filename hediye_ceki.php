<?php
/**
 * Splendora — Hediye çeki
 *  - Satın alma formu (Havale / EFT): kayıt "Ödeme bekliyor" olarak açılır.
 *  - hediye_ceki.php?t=ERİŞİM_ANAHTARI: çekin durumu; ödeme onaylanınca kod, bakiye ve yazdırılabilir kart.
 */
require 'guvenlik.php';
include 'baglan.php';
include 'seo.php';
require_once 'yardimci.php';
require_once 'hediye_ceki_ayar.php';

const HCEK_SATIS_SINIRI = 5;   // bir oturumdan saatte en fazla satın alma kaydı

$aktif_sayfa = 'hediye_ceki';
$tl = fn($t) => number_format((float)$t, 2, ',', '.') . ' ₺';

// ── Durum görünümü ──
$cek = null;
$erisim = (string)($_GET['t'] ?? '');
if ($erisim !== '') {
    if (preg_match('/^[a-f0-9]{32}$/', $erisim)) {
        $q = $db->prepare("SELECT * FROM hediye_cekleri WHERE erisim = ?");
        $q->execute([$erisim]);
        $cek = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$cek) {
        http_response_code(404);
    }
}

// ── Satın alma ──
$satis_acik = hcek_acik($db);
$form = ['tutar' => '500', 'ozel_tutar' => '', 'alici_ad' => '', 'gonderen_ad' => '', 'mesaj' => '', 'ad' => '', 'soyad' => '', 'email' => '', 'telefon' => ''];
$hatalar = [];
if ($erisim === '' && $satis_acik && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    foreach ($form as $k => $_) $form[$k] = trim(str_replace("\r\n", "\n", (string)($_POST[$k] ?? '')));
    $tutar = $form['tutar'] === 'ozel' ? str_replace([' ', '.'], '', $form['ozel_tutar']) : $form['tutar'];
    $tutar = str_replace(',', '.', $tutar);
    if (!is_numeric($tutar) || (float)$tutar < HCEK_EN_AZ || (float)$tutar > HCEK_EN_COK || floor((float)$tutar) != (float)$tutar) {
        $hatalar[] = 'Tutar ' . number_format(HCEK_EN_AZ, 0, ',', '.') . ' ile ' . number_format(HCEK_EN_COK, 0, ',', '.') . ' TL arasında, küsuratsız olmalı.';
    }
    if (mb_strlen($form['alici_ad']) < 2 || mb_strlen($form['alici_ad']) > 60)       $hatalar[] = 'Hediye edilecek kişinin adını yazın (2-60 karakter).';
    if (mb_strlen($form['gonderen_ad']) < 2 || mb_strlen($form['gonderen_ad']) > 60) $hatalar[] = 'Kimden gönderildiğini yazın (2-60 karakter).';
    if (mb_strlen($form['mesaj']) > 250) $hatalar[] = 'Mesaj en fazla 250 karakter olabilir.';
    if ($form['ad'] === '' || mb_strlen($form['ad']) > 50)       $hatalar[] = 'Adınızı girin.';
    if ($form['soyad'] === '' || mb_strlen($form['soyad']) > 50) $hatalar[] = 'Soyadınızı girin.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 150) $hatalar[] = 'Geçerli bir e-posta adresi girin.';
    $telefon_rakam = preg_replace('/\D/', '', $form['telefon']);
    if (strlen($telefon_rakam) < 10 || strlen($telefon_rakam) > 13) $hatalar[] = 'Geçerli bir telefon numarası girin (örn. 05xx xxx xx xx).';
    if (($_POST['onay'] ?? '') !== '1') $hatalar[] = 'Devam etmek için Ön Bilgilendirme Formu ve Mesafeli Satış Sözleşmesi\'ni onaylayın.';
    $_SESSION['hcek_satislari'] = array_filter($_SESSION['hcek_satislari'] ?? [], fn($t) => $t > time() - 3600);
    if (!$hatalar && count($_SESSION['hcek_satislari']) >= HCEK_SATIS_SINIRI) $hatalar[] = 'Kısa sürede çok fazla hediye çeki talebi oluşturdunuz. Lütfen daha sonra tekrar deneyin.';

    if (!$hatalar) {
        $yeni_erisim = bin2hex(random_bytes(16));
        $db->prepare("INSERT INTO hediye_cekleri (kod, erisim, tutar, bakiye, durum, alici_ad, gonderen_ad, mesaj, ad, soyad, email, telefon, odeme_yontemi, olusturma)
                      VALUES (?, ?, ?, ?, 'Ödeme bekliyor', ?, ?, ?, ?, ?, ?, ?, 'Havale / EFT', ?)")
           ->execute([hcek_kod_uret($db), $yeni_erisim, (float)$tutar, (float)$tutar, $form['alici_ad'], $form['gonderen_ad'], $form['mesaj'] !== '' ? $form['mesaj'] : null,
                      $form['ad'], $form['soyad'], $form['email'], $telefon_rakam, date('Y-m-d H:i:s')]);
        $_SESSION['hcek_satislari'][] = time();
        header("Location: hediye_ceki.php?t=$yeni_erisim&yeni=1");
        exit;
    }
}

$baslik = $cek ? 'Hediye Çekiniz | Splendora' : 'Hediye Çeki | Splendora';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title><?= htmlspecialchars($baslik) ?></title>
    <?php if ($erisim !== ''): ?>
        <meta name="robots" content="noindex, nofollow">
    <?php else: ?>
        <?= seo_etiketleri(['baslik' => $baslik, 'aciklama' => 'Sevdiklerinize Splendora hediye çeki: dilediği takıyı kendisi seçsin. 250 TL\'den başlayan tutarlar, kişisel mesajlı hediye kartı.']) ?>
    <?php endif; ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        body { background: #faf8f8; }
        .hc { max-width: 1040px; margin: 0 auto; padding: 50px 4% 80px; }
        .hc > h1 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 32px; text-align: center; color: #2e2222; margin: 0 0 8px; }
        .hc .alt-baslik { text-align: center; color: #8f7f81; font-size: 14px; margin: 0 0 34px; }
        .hc-izgara { display: grid; grid-template-columns: 1fr 380px; gap: 28px; align-items: start; }
        .kart { background: #fff; border: 1px solid var(--border-color); border-radius: 22px; padding: 28px 30px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 20px; color: #2e2222; margin: 0 0 16px; }
        .kart h2:not(:first-child) { margin-top: 26px; }
        .kart label.baslik { display: block; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: #999; margin: 14px 0 7px; }
        .kart input[type=text], .kart input[type=email], .kart input[type=tel], .kart textarea {
            width: 100%; padding: 12px 14px; border: 1px solid var(--border-color); border-radius: 12px; font-family: inherit; font-size: 14px; outline: none; background: #fff; box-sizing: border-box;
        }
        .kart input:focus, .kart textarea:focus { border-color: var(--logo-color); }
        .kart textarea { min-height: 84px; resize: vertical; font-family: 'Cormorant Garamond', serif; font-size: 17px; }
        .iki { display: grid; grid-template-columns: 1fr 1fr; gap: 0 14px; }
        .tutarlar { display: flex; gap: 10px; flex-wrap: wrap; }
        .tutarlar input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .tutarlar label { padding: 12px 18px; border: 1px solid var(--border-color); border-radius: 14px; cursor: pointer; font-family: 'Playfair Display', serif; font-size: 18px; color: #4a3c3e; transition: all .2s; }
        .tutarlar input:checked + label { border-color: var(--logo-color); background: var(--accent-pink); color: #2e2222; }
        .tutarlar input:focus-visible + label { outline: 2px solid var(--logo-color); outline-offset: 2px; }
        .ozel-tutar { margin-top: 10px; max-width: 220px; }
        .ozel-tutar[hidden] { display: none; }
        .not { font-size: 12px; color: #9a8486; margin: 8px 0 0; }
        .onay { display: flex; gap: 10px; align-items: flex-start; font-size: 12.5px; color: #6b5a5c; margin-top: 18px; line-height: 1.6; }
        .onay input { margin-top: 3px; accent-color: var(--logo-color); }
        .onay a { color: #a0646c; }
        .gonder { margin-top: 18px; width: 100%; padding: 15px; border: none; border-radius: 50px; background: #4a3c3e; color: #fff; cursor: pointer; font-family: inherit; font-size: 11px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; }
        .gonder:hover { background: var(--logo-color); }
        .uyari { border-radius: 14px; padding: 13px 16px; font-size: 13px; margin-bottom: 18px; }
        .uyari.hata { background: #fef2f2; color: #b23b3b; border: 1px solid #f5d0d0; }
        .uyari.hata ul { margin: 0; padding-left: 18px; }
        .uyari.ok { background: #effaf4; color: #2f7a55; border: 1px solid #cdebdc; }
        .uyari.bekle { background: #fff8ec; color: #8a6420; border: 1px solid #f1dfb8; }

        /* hediye kartı ön izlemesi */
        .hk { position: relative; border-radius: 22px; padding: 26px 26px 22px; min-height: 230px; color: #4a3c3e; overflow: hidden;
              background: radial-gradient(circle at 85% 15%, rgba(255,255,255,.7), transparent 45%), linear-gradient(135deg, #f6e3e1 0%, #efd3d1 45%, #e8c9c3 100%);
              box-shadow: 0 18px 40px rgba(160, 100, 108, .18); }
        .hk::after { content: ''; position: absolute; inset: 10px; border: 1px solid rgba(255,255,255,.75); border-radius: 16px; pointer-events: none; }
        .hk-ust { display: flex; align-items: center; justify-content: space-between; }
        .hk-ust img { height: 30px; }
        .hk-ust span { font-size: 9px; letter-spacing: 3px; text-transform: uppercase; color: #8a5e64; }
        .hk-tutar { font-family: 'Playfair Display', serif; font-size: 40px; color: #2e2222; margin: 18px 0 4px; }
        .hk-kime { font-family: 'Cormorant Garamond', serif; font-style: italic; font-size: 19px; }
        .hk-mesaj { font-family: 'Cormorant Garamond', serif; font-style: italic; font-size: 16px; color: #6b5052; margin-top: 8px; min-height: 1.2em; white-space: pre-line; overflow-wrap: anywhere; }
        .hk-kod { margin-top: 14px; font-family: 'Poppins', monospace; letter-spacing: 3px; font-size: 13px; color: #8a5e64; }
        .yan-bilgi { margin-top: 18px; font-size: 13px; color: #6b5a5c; line-height: 1.7; }
        .yan-bilgi li { margin-bottom: 4px; }
        .yan-bilgi i { color: var(--logo-color); width: 18px; }

        /* durum sayfası */
        .durum-kart { max-width: 560px; margin: 0 auto; }
        .kod-kutu { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 18px; padding: 14px 18px; border: 1px dashed var(--logo-color); border-radius: 14px; background: #fffaf9; }
        .kod-kutu strong { font-size: 20px; letter-spacing: 3px; color: #2e2222; }
        .kod-kutu button, .dugme { padding: 9px 16px; border: 1px solid #4a3c3e; border-radius: 30px; background: none; cursor: pointer; font-family: inherit; font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: #4a3c3e; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .kod-kutu button:hover, .dugme:hover { background: #4a3c3e; color: #fff; }
        .bilgi-satir { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid var(--border-color); font-size: 14px; }
        .bilgi-satir span:first-child { color: #8f7f81; }
        .eylemler { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 20px; }
        .hc-onizleme { position: sticky; top: calc(var(--header-height) + 20px); }
        @media (max-width: 860px) { .hc-izgara { grid-template-columns: 1fr; } .hc-onizleme { order: -1; position: static; } }
        @media (max-width: 520px) { .iki { grid-template-columns: 1fr; } .kart { padding: 22px 18px; } .hk-tutar { font-size: 32px; } }
    </style>
</head>
<body>

<?php include 'header.php'; ?>

<main class="hc">
<?php if ($erisim !== ''): ?>
    <?php if (!$cek): ?>
        <h1>Hediye çeki bulunamadı</h1>
        <p class="alt-baslik">Bağlantı hatalı ya da eksik olabilir. Yardım için <a href="iletisim.php" style="color:#a0646c">bize yazın</a>.</p>
    <?php else: $aktif = $cek['durum'] === 'Aktif'; $suresi_doldu = $aktif && $cek['son_kullanma'] && $cek['son_kullanma'] < date('Y-m-d'); ?>
        <h1>Hediye Çekiniz</h1>
        <p class="alt-baslik">Bu sayfanın bağlantısını saklayın; çekin durumu ve kodu burada görünür.</p>
        <div class="durum-kart">
            <?php if (isset($_GET['yeni'])): ?>
                <div class="uyari ok"><i class="fas fa-check-circle"></i> Talebiniz alındı, teşekkürler!</div>
            <?php endif; ?>
            <?php if ($cek['durum'] === 'Ödeme bekliyor'): ?>
                <div class="uyari bekle"><i class="fas fa-hourglass-half"></i> <strong>Ödemeniz bekleniyor.</strong> Havale / EFT hesap bilgileri e-posta ya da telefonla size iletilecek.
                    Ödemeniz onaylanınca hediye çeki kodu bu sayfada görünür.</div>
            <?php elseif ($cek['durum'] === 'İptal'): ?>
                <div class="uyari hata">Bu hediye çeki iptal edildi. Sorunuz varsa <a href="iletisim.php">bize yazın</a>.</div>
            <?php elseif ($suresi_doldu): ?>
                <div class="uyari hata">Bu hediye çekinin süresi <?= date('d.m.Y', strtotime($cek['son_kullanma'])) ?> tarihinde doldu.</div>
            <?php endif; ?>

            <div class="hk">
                <div class="hk-ust"><img src="img/yeni/logo-hilal.png?v=5" alt="Splendora"><span>Hediye Çeki</span></div>
                <div class="hk-tutar"><?= $tl($cek['tutar']) ?></div>
                <div class="hk-kime">Sevgili <?= htmlspecialchars($cek['alici_ad']) ?>,</div>
                <div class="hk-mesaj"><?= htmlspecialchars((string)$cek['mesaj']) ?></div>
                <div class="hk-kime" style="text-align:right;font-size:16px">— <?= htmlspecialchars($cek['gonderen_ad']) ?></div>
                <?php if ($aktif): ?><div class="hk-kod"><?= htmlspecialchars(hcek_kod_yaz($cek['kod'])) ?></div><?php endif; ?>
            </div>

            <div class="kart" style="margin-top:22px">
                <?php if ($aktif): ?>
                    <div class="kod-kutu">
                        <strong id="hcKod"><?= htmlspecialchars(hcek_kod_yaz($cek['kod'])) ?></strong>
                        <button type="button" id="hcKopyala"><i class="far fa-copy"></i> Kopyala</button>
                    </div>
                <?php endif; ?>
                <div class="bilgi-satir"><span>Durum</span><span><?= htmlspecialchars($suresi_doldu ? 'Süresi doldu' : $cek['durum']) ?></span></div>
                <div class="bilgi-satir"><span>Tutar</span><span><?= $tl($cek['tutar']) ?></span></div>
                <?php if ($aktif): ?>
                    <div class="bilgi-satir"><span>Kalan bakiye</span><strong><?= $tl($cek['bakiye']) ?></strong></div>
                    <div class="bilgi-satir"><span>Son kullanma</span><span><?= date('d.m.Y', strtotime($cek['son_kullanma'])) ?></span></div>
                <?php endif; ?>
                <div class="eylemler">
                    <?php if ($aktif): ?>
                        <a class="dugme" href="hediye_ceki_yazdir.php?t=<?= htmlspecialchars($cek['erisim']) ?>" target="_blank" rel="noopener"><i class="fas fa-print"></i> Kartı yazdır</a>
                        <a class="dugme" href="koleksiyon.php"><i class="fas fa-gem"></i> Alışverişe başla</a>
                    <?php endif; ?>
                </div>
                <p class="not">Kod, ödeme sayfasındaki “Hediye çeki” alanına yazılır. Tutarın tamamı tek seferde harcanmak zorunda değildir; kalan bakiye sonraki siparişlerde kullanılabilir.</p>
            </div>
        </div>
    <?php endif; ?>

<?php elseif (!$satis_acik): ?>
    <h1>Hediye Çeki</h1>
    <p class="alt-baslik">Hediye çeki satışı şu an kapalı. Bilgi için <a href="iletisim.php" style="color:#a0646c">bize yazın</a>.</p>

<?php else: ?>
    <h1>Hediye Çeki</h1>
    <p class="alt-baslik">Takıyı o seçsin, sevgi sizden olsun.</p>
    <div class="hc-izgara">
        <form method="POST" class="kart" id="hcForm" novalidate>
            <?php if ($hatalar): ?>
                <div class="uyari hata"><ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
            <?= csrf_input() ?>
            <h2>Tutar</h2>
            <div class="tutarlar" role="radiogroup" aria-label="Tutar">
                <?php foreach (HCEK_TUTARLAR as $t): ?>
                    <input type="radio" name="tutar" id="t<?= $t ?>" value="<?= $t ?>" <?= $form['tutar'] === (string)$t ? 'checked' : '' ?>>
                    <label for="t<?= $t ?>"><?= number_format($t, 0, ',', '.') ?> ₺</label>
                <?php endforeach; ?>
                <input type="radio" name="tutar" id="tOzel" value="ozel" <?= $form['tutar'] === 'ozel' ? 'checked' : '' ?>>
                <label for="tOzel">Diğer</label>
            </div>
            <div class="ozel-tutar" id="ozelTutar" <?= $form['tutar'] === 'ozel' ? '' : 'hidden' ?>>
                <input type="text" name="ozel_tutar" inputmode="numeric" placeholder="<?= HCEK_EN_AZ ?> – <?= number_format(HCEK_EN_COK, 0, ',', '.') ?> TL" value="<?= htmlspecialchars($form['ozel_tutar']) ?>" aria-label="Tutar (TL)">
            </div>

            <h2>Kart</h2>
            <div class="iki">
                <div><label class="baslik" for="aliciAd">Kime</label><input type="text" id="aliciAd" name="alici_ad" maxlength="60" required value="<?= htmlspecialchars($form['alici_ad']) ?>" placeholder="Örn: Zeynep"></div>
                <div><label class="baslik" for="gonderenAd">Kimden</label><input type="text" id="gonderenAd" name="gonderen_ad" maxlength="60" required value="<?= htmlspecialchars($form['gonderen_ad']) ?>" placeholder="Örn: Elif"></div>
            </div>
            <label class="baslik" for="hcMesaj">Mesajınız <span style="text-transform:none;letter-spacing:0;font-weight:400">— isteğe bağlı, <span id="mesajSayac"><?= mb_strlen($form['mesaj']) ?></span>/250</span></label>
            <textarea id="hcMesaj" name="mesaj" maxlength="250" placeholder="İyi ki doğdun…"><?= htmlspecialchars($form['mesaj']) ?></textarea>

            <h2>Bilgileriniz</h2>
            <div class="iki">
                <div><label class="baslik" for="hcAd">Ad</label><input type="text" id="hcAd" name="ad" maxlength="50" required autocomplete="given-name" value="<?= htmlspecialchars($form['ad']) ?>"></div>
                <div><label class="baslik" for="hcSoyad">Soyad</label><input type="text" id="hcSoyad" name="soyad" maxlength="50" required autocomplete="family-name" value="<?= htmlspecialchars($form['soyad']) ?>"></div>
                <div><label class="baslik" for="hcEmail">E-posta</label><input type="email" id="hcEmail" name="email" maxlength="150" required autocomplete="email" value="<?= htmlspecialchars($form['email']) ?>"></div>
                <div><label class="baslik" for="hcTel">Telefon</label><input type="tel" id="hcTel" name="telefon" maxlength="20" required autocomplete="tel" placeholder="05xx xxx xx xx" value="<?= htmlspecialchars($form['telefon']) ?>"></div>
            </div>
            <p class="not"><i class="fas fa-university"></i> Ödeme <strong>Havale / EFT</strong> ile alınır; hesap bilgileri size iletilir. Ödeme onaylanınca hediye çeki kodu, size vereceğimiz bağlantıdaki sayfada görünür.</p>
            <label class="onay">
                <input type="checkbox" name="onay" value="1" required>
                <span><a href="yasal.php?belge=on-bilgilendirme" target="_blank" rel="noopener">Ön Bilgilendirme Formu</a>’nu ve
                    <a href="yasal.php?belge=mesafeli-satis" target="_blank" rel="noopener">Mesafeli Satış Sözleşmesi</a>’ni okudum, onaylıyorum.</span>
            </label>
            <button type="submit" class="gonder"><i class="fas fa-gift" style="margin-right:8px"></i> Hediye çeki talebi oluştur</button>
        </form>

        <aside class="hc-onizleme">
            <div class="hk" aria-label="Kart ön izlemesi">
                <div class="hk-ust"><img src="img/yeni/logo-hilal.png?v=5" alt="Splendora"><span>Hediye Çeki</span></div>
                <div class="hk-tutar" id="onTutar">500,00 ₺</div>
                <div class="hk-kime">Sevgili <span id="onKime">…</span>,</div>
                <div class="hk-mesaj" id="onMesaj"></div>
                <div class="hk-kime" style="text-align:right;font-size:16px">— <span id="onKimden">…</span></div>
            </div>
            <ul class="yan-bilgi" style="list-style:none;padding:0">
                <li><i class="fas fa-gem"></i> Sitedeki tüm takılarda geçerlidir.</li>
                <li><i class="fas fa-wallet"></i> Bakiye birden fazla siparişte kullanılabilir.</li>
                <li><i class="far fa-calendar"></i> Aktifleştiği günden itibaren <?= HCEK_GECERLILIK_AY ?> ay geçerlidir.</li>
                <li><i class="fas fa-print"></i> Yazdırılabilir kartla elden de verebilirsiniz.</li>
            </ul>
        </aside>
    </div>
<?php endif; ?>
</main>

<?php include 'footer.php'; ?>
<script>
(() => {
    const kod = document.getElementById('hcKopyala');
    kod?.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(document.getElementById('hcKod').textContent.trim()); kod.innerHTML = '<i class="fas fa-check"></i> Kopyalandı'; }
        catch (e) { kod.textContent = 'Kopyalanamadı'; }
    });
    const form = document.getElementById('hcForm');
    if (!form) return;
    const tl = t => Number(t).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
    const ozel = document.getElementById('ozelTutar');
    const guncelle = () => {
        const secili = form.querySelector('input[name=tutar]:checked');
        ozel.hidden = !secili || secili.value !== 'ozel';
        let t = secili ? (secili.value === 'ozel' ? parseInt(form.ozel_tutar.value.replace(/\D/g, ''), 10) : Number(secili.value)) : 0;
        document.getElementById('onTutar').textContent = t > 0 ? tl(t) : '— ₺';
        document.getElementById('onKime').textContent = form.alici_ad.value.trim() || '…';
        document.getElementById('onKimden').textContent = form.gonderen_ad.value.trim() || '…';
        document.getElementById('onMesaj').textContent = form.mesaj.value;
        document.getElementById('mesajSayac').textContent = form.mesaj.value.length;
    };
    form.addEventListener('input', guncelle);
    form.addEventListener('change', guncelle);
    guncelle();
})();
</script>
</body>
</html>
