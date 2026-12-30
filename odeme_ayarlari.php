<?php
/**
 * Splendora — Admin: kartla ödeme (iyzico) ve e-posta (SMTP) ayarları.
 * Gizli değerler (iyzico gizli anahtarı, SMTP şifresi) sayfaya hiçbir zaman geri yazılmaz:
 * alan boş bırakılırsa kayıtlı değer korunur.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'odeme_ayar.php';
require_once 'eposta_sablon.php';

$mesaj = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $islem = $_POST['islem'] ?? '';
    $odeme = odeme_ayarlari($db);
    $eposta = eposta_ayarlari($db);
    $git = function (string $kod, string $ek = '') { header('Location: odeme_ayarlari.php?m=' . $kod . $ek); exit; };

    if ($islem === 'odeme') {
        $api = trim((string)($_POST['api_key'] ?? ''));
        $gizli = trim((string)($_POST['secret_key'] ?? ''));
        if ($gizli === '') $gizli = $odeme['secret_key'];   // boş = kayıtlıyı koru
        if (!empty($_POST['anahtar_sil'])) { $api = ''; $gizli = ''; }
        $ortam = ($_POST['ortam'] ?? '') === 'canli' ? 'canli' : 'sandbox';
        $aktif = !empty($_POST['aktif']) ? '1' : '0';
        if (($api !== '' && !preg_match('/^[A-Za-z0-9\-_.]{8,100}$/', $api)) || ($gizli !== '' && !preg_match('/^[A-Za-z0-9\-_.]{8,100}$/', $gizli))) $git('anahtar_hata');
        if ($aktif === '1' && ($api === '' || $gizli === '')) $git('anahtar_eksik');
        odeme_ayar_kaydet($db, ['aktif' => $aktif, 'ortam' => $ortam, 'api_key' => $api, 'secret_key' => $gizli]);
        $git('odeme_kaydedildi');
    }
    if ($islem === 'odeme_dene') {
        if ($odeme['api_key'] === '' || $odeme['secret_key'] === '') $git('anahtar_eksik');
        [$ok, $yazi] = iyzico_baglanti_dene($odeme);
        $_SESSION['ayar_sonuc'] = [$ok ? 'ok' : 'hata', $yazi];
        $git('sonuc');
    }
    if ($islem === 'eposta') {
        $yeni = [
            'aktif' => !empty($_POST['aktif']) ? '1' : '0',
            'sunucu' => trim((string)($_POST['sunucu'] ?? '')),
            'port' => (string)(int)($_POST['port'] ?? 587),
            'guvenlik' => array_key_exists($_POST['guvenlik'] ?? '', EPOSTA_GUVENLIK) ? $_POST['guvenlik'] : 'tls',
            'kullanici' => trim((string)($_POST['kullanici'] ?? '')),
            'sifre' => (string)($_POST['sifre'] ?? ''),
            'gonderen' => mb_strtolower(trim((string)($_POST['gonderen'] ?? ''))),
            'gonderen_ad' => mb_substr(eposta_baslik_temizle((string)($_POST['gonderen_ad'] ?? '')), 0, 60),
            'bildirim' => mb_strtolower(trim((string)($_POST['bildirim'] ?? ''))),
        ];
        if ($yeni['sifre'] === '') $yeni['sifre'] = $eposta['sifre'];
        if (!empty($_POST['sifre_sil'])) $yeni['sifre'] = '';
        if ($yeni['sunucu'] !== '' && !preg_match('/^[A-Za-z0-9.\-]{3,100}$/', $yeni['sunucu'])) $git('sunucu_hata');
        if ((int)$yeni['port'] < 1 || (int)$yeni['port'] > 65535) $git('port_hata');
        if ($yeni['gonderen'] !== '' && !filter_var($yeni['gonderen'], FILTER_VALIDATE_EMAIL)) $git('gonderen_hata');
        if ($yeni['bildirim'] !== '' && !filter_var($yeni['bildirim'], FILTER_VALIDATE_EMAIL)) $git('bildirim_hata');
        if ($yeni['aktif'] === '1' && ($yeni['sunucu'] === '' || $yeni['gonderen'] === '')) $git('eposta_eksik');
        eposta_ayar_kaydet($db, $yeni);
        $git('eposta_kaydedildi');
    }
    if ($islem === 'eposta_dene') {
        $alici = mb_strtolower(trim((string)($_POST['alici'] ?? '')));
        if (!filter_var($alici, FILTER_VALIDATE_EMAIL)) $git('alici_hata');
        if ($eposta['sunucu'] === '' || $eposta['gonderen'] === '') $git('eposta_eksik');
        $ok = deneme_epostasi($db, $alici);
        $son = $db->query("SELECT hata FROM eposta_kayitlari ORDER BY kayit_id DESC LIMIT 1")->fetchColumn();
        $_SESSION['ayar_sonuc'] = $ok ? ['ok', "Deneme e-postası $alici adresine gönderildi. Gelen kutunuzu (ve istenmeyen klasörünü) kontrol edin."]
                                      : ['hata', 'Gönderilemedi: ' . ($son ?: 'bilinmeyen hata')];
        $git('sonuc');
    }
}

$mesajlar = [
    'odeme_kaydedildi' => ['ok', 'Ödeme ayarları kaydedildi.'], 'eposta_kaydedildi' => ['ok', 'E-posta ayarları kaydedildi.'],
    'anahtar_hata' => ['hata', 'Anahtarlar yalnızca harf, rakam ve - _ . içerebilir; iyzico panelinden olduğu gibi kopyalayın.'],
    'anahtar_eksik' => ['hata', 'Kartla ödemeyi açmak/denemek için API anahtarı ve gizli anahtarın ikisi de girilmeli.'],
    'sunucu_hata' => ['hata', 'SMTP sunucusu geçersiz (ör. smtp.gmail.com).'], 'port_hata' => ['hata', 'Port 1–65535 arasında olmalı.'],
    'gonderen_hata' => ['hata', 'Gönderen adresi geçerli bir e-posta olmalı.'], 'bildirim_hata' => ['hata', 'Bildirim adresi geçerli bir e-posta olmalı.'],
    'eposta_eksik' => ['hata', 'Önce SMTP sunucusu ve gönderen adresini girip kaydedin.'], 'alici_hata' => ['hata', 'Deneme için geçerli bir e-posta adresi yazın.'],
];
if (($_GET['m'] ?? '') === 'sonuc' && isset($_SESSION['ayar_sonuc'])) $mesaj = $_SESSION['ayar_sonuc'];
elseif (isset($mesajlar[$_GET['m'] ?? ''])) $mesaj = $mesajlar[$_GET['m']];
unset($_SESSION['ayar_sonuc']);

$odeme = odeme_ayarlari($db);
$eposta = eposta_ayarlari($db);
$kayitlar = [];
try { $kayitlar = $db->query("SELECT * FROM eposta_kayitlari ORDER BY kayit_id DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC); } catch (PDOException $e) {}
$https = str_starts_with(site_adresi(), 'https://');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Ödeme ve E-posta</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .uyari { border-radius: 12px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; background: #f0f8f3; color: #2f7a55; line-height: 1.6; }
        .uyari.hata { background: #fef2f2; color: var(--danger); }
        .uyari.sari { background: #fdf7e8; color: #8a6a1c; }
        .izgara { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; align-items: start; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 22px 24px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 20px; margin: 0 0 4px; color: #4a2f2c; }
        .kart h2 i { color: var(--rose-dark); font-size: 16px; margin-right: 8px; }
        .durum { display: inline-block; font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; padding: 4px 10px; border-radius: 10px; margin-bottom: 14px; }
        .durum.acik { background: #e8f5ee; color: #2f7a55; }
        .durum.kapali { background: #f4efee; color: var(--muted); }
        .bilgi { font-size: 12px; color: var(--muted); line-height: 1.7; margin: 0 0 16px; }
        .bilgi a { color: var(--rose-dark); }
        .alan { margin-bottom: 14px; }
        .alan label { display: block; font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); font-weight: 600; margin-bottom: 6px; }
        .alan input[type=text], .alan input[type=email], .alan input[type=password], .alan input[type=number], .alan select { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; }
        .alan small { display: block; font-size: 11px; color: var(--muted); margin-top: 5px; }
        .yan { display: grid; grid-template-columns: 2fr 1fr; gap: 10px; }
        .onay { display: flex; gap: 8px; align-items: center; font-size: 13px; margin-bottom: 14px; cursor: pointer; }
        .onay input { accent-color: #4a2f2c; }
        .radyo { display: flex; gap: 14px; font-size: 13px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 16px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; }
        .btn.ana { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .dugmeler { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 6px; }
        .ayrac { border: none; border-top: 1px solid var(--border); margin: 18px 0; }
        .satir-form { display: flex; gap: 8px; }
        .satir-form input { flex: 1; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 8px; }
        th, td { padding: 8px 6px; text-align: left; border-bottom: 1px solid var(--border); }
        th { font-size: 10px; letter-spacing: 1px; text-transform: uppercase; color: var(--muted); }
        .ok { color: #2f7a55; } .hata-y { color: var(--danger); }
        ol.adimlar { font-size: 12px; color: #6b5a5c; line-height: 1.8; padding-left: 18px; margin: 0 0 16px; }
        @media (max-width: 1000px) { .izgara { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'odeme'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Ödeme ve E-posta</h1></div>
    <div class="content">
        <?php if ($mesaj): ?><div class="uyari <?= $mesaj[0] === 'hata' ? 'hata' : '' ?>"><?= htmlspecialchars($mesaj[1]) ?></div><?php endif; ?>

        <div class="izgara">
            <!-- ── KARTLA ÖDEME ── -->
            <section class="kart">
                <h2><i class="fas fa-credit-card"></i>Kartla ödeme (iyzico)</h2>
                <span class="durum <?= kart_odeme_acik($odeme) ? 'acik' : 'kapali' ?>"><?= kart_odeme_acik($odeme) ? 'Açık · ' . ($odeme['ortam'] === 'canli' ? 'canlı' : 'test ortamı') : 'Kapalı' ?></span>
                <ol class="adimlar">
                    <li>Önce test için <a href="https://sandbox-merchant.iyzipay.com" target="_blank" rel="noopener">sandbox-merchant.iyzipay.com</a> adresinden ücretsiz test hesabı açın.</li>
                    <li>Panelde <em>Ayarlar → Firma Ayarları</em> bölümündeki <strong>API Anahtarı</strong> ve <strong>Güvenlik Anahtarı</strong>nı aşağıya yapıştırın.</li>
                    <li>“Bağlantıyı dene” ile kontrol edin, kartla ödemeyi açın ve test kartıyla bir sipariş verin.</li>
                    <li>Gerçek satışa geçerken iyzico’dan canlı hesap onayı alın, canlı anahtarları girip ortamı “Canlı” yapın.</li>
                </ol>
                <?php if (!$https): ?><div class="uyari sari"><i class="fas fa-exclamation-triangle"></i> Site şu an <strong>https</strong> ile açılmıyor. iyzico dönüş adresinin SSL sertifikalı olmasını ister: test ortamında çoğunlukla çalışır ama canlıya geçmeden önce site https ile yayında olmalı.</div><?php endif; ?>
                <form method="POST">
                    <?= csrf_input() ?><input type="hidden" name="islem" value="odeme">
                    <label class="onay"><input type="checkbox" name="aktif" value="1" <?= $odeme['aktif'] === '1' ? 'checked' : '' ?>> Ödeme sayfasında “<?= ODEME_KART ?>” seçeneğini göster</label>
                    <div class="alan">
                        <label>Ortam</label>
                        <div class="radyo">
                            <label><input type="radio" name="ortam" value="sandbox" <?= $odeme['ortam'] !== 'canli' ? 'checked' : '' ?>> Test (sandbox)</label>
                            <label><input type="radio" name="ortam" value="canli" <?= $odeme['ortam'] === 'canli' ? 'checked' : '' ?>> Canlı — gerçek para</label>
                        </div>
                    </div>
                    <div class="alan">
                        <label for="api">API anahtarı</label>
                        <input type="text" id="api" name="api_key" value="<?= htmlspecialchars($odeme['api_key']) ?>" autocomplete="off" spellcheck="false">
                    </div>
                    <div class="alan">
                        <label for="gizli">Güvenlik (gizli) anahtarı</label>
                        <input type="password" id="gizli" name="secret_key" value="" autocomplete="new-password" placeholder="<?= $odeme['secret_key'] !== '' ? 'Kayıtlı: ' . htmlspecialchars(anahtar_maskele($odeme['secret_key'])) . ' — değiştirmek için yazın' : 'Gizli anahtarı yapıştırın' ?>">
                        <small>Güvenlik için kayıtlı anahtar sayfada gösterilmez; boş bırakırsanız değişmez.</small>
                    </div>
                    <?php if ($odeme['api_key'] !== '' || $odeme['secret_key'] !== ''): ?>
                        <label class="onay"><input type="checkbox" name="anahtar_sil" value="1"> Kayıtlı anahtarları sil</label>
                    <?php endif; ?>
                    <div class="dugmeler"><button class="btn ana" type="submit"><i class="fas fa-save"></i> Kaydet</button></div>
                </form>
                <form method="POST" style="margin-top:8px">
                    <?= csrf_input() ?><input type="hidden" name="islem" value="odeme_dene">
                    <button class="btn" type="submit"><i class="fas fa-plug"></i> Bağlantıyı dene</button>
                </form>
                <hr class="ayrac">
                <p class="bilgi"><strong>Test kartları</strong> (yalnızca test ortamında): başarılı <code>5528 7900 0000 0008</code>, yetersiz bakiye <code>4111 1111 1111 1129</code>. Son kullanma ileri bir tarih, CVC herhangi 3 rakam.<br>
                    Ödenmeyen kartlı siparişler <?= ODEME_ZAMAN_ASIMI_DK / 60 ?> saat sonra otomatik iptal edilir ve stok geri döner. Kartla ödenmiş bir siparişi iptal ederseniz para iadesini iyzico panelinden yapın.</p>
            </section>

            <!-- ── E-POSTA ── -->
            <section class="kart">
                <h2><i class="fas fa-envelope"></i>Sipariş e-postaları</h2>
                <span class="durum <?= eposta_acik($eposta) ? 'acik' : 'kapali' ?>"><?= eposta_acik($eposta) ? 'Açık' : 'Kapalı' ?></span>
                <p class="bilgi">Açıkken müşteriye <strong>sipariş alındı</strong>, <strong>kargoya verildi</strong> ve <strong>iptal</strong> e-postaları; satın alana <strong>hediye çeki hazır</strong> e-postası; stok gelince haber bekleyenlere <strong>ürün geldi</strong>, iade talebi açanlara <strong>talep durumu</strong>, üyelere <strong>şifre sıfırlama</strong> e-postası; size de <strong>yeni sipariş</strong>, <strong>yeni iade talebi</strong> ve <strong>stok azalıyor</strong> bildirimleri gider.
                    Gmail kullanacaksanız: sunucu <code>smtp.gmail.com</code>, port 587, STARTTLS; şifre yerine Google hesabınızda iki adımlı doğrulamayı açıp oluşturacağınız <strong>uygulama şifresi</strong>ni girin.
                    Alan adınız olunca hosting firmanızın e-posta hesabını kullanmanız teslim oranını artırır.</p>
                <form method="POST">
                    <?= csrf_input() ?><input type="hidden" name="islem" value="eposta">
                    <label class="onay"><input type="checkbox" name="aktif" value="1" <?= $eposta['aktif'] === '1' ? 'checked' : '' ?>> E-posta gönderimini aç</label>
                    <div class="yan">
                        <div class="alan"><label for="sunucu">SMTP sunucusu</label><input type="text" id="sunucu" name="sunucu" value="<?= htmlspecialchars($eposta['sunucu']) ?>" placeholder="smtp.gmail.com" spellcheck="false"></div>
                        <div class="alan"><label for="port">Port</label><input type="number" id="port" name="port" value="<?= htmlspecialchars($eposta['port']) ?>" min="1" max="65535"></div>
                    </div>
                    <div class="alan"><label for="guvenlik">Şifreleme</label>
                        <select id="guvenlik" name="guvenlik"><?php foreach (EPOSTA_GUVENLIK as $k => $ad): ?><option value="<?= $k ?>" <?= $eposta['guvenlik'] === $k ? 'selected' : '' ?>><?= $ad ?></option><?php endforeach; ?></select></div>
                    <div class="alan"><label for="kullanici">Kullanıcı adı</label><input type="text" id="kullanici" name="kullanici" value="<?= htmlspecialchars($eposta['kullanici']) ?>" autocomplete="off" spellcheck="false"><small>Genellikle e-posta adresinizin kendisi.</small></div>
                    <div class="alan"><label for="sifre">Şifre / uygulama şifresi</label>
                        <input type="password" id="sifre" name="sifre" value="" autocomplete="new-password" placeholder="<?= $eposta['sifre'] !== '' ? 'Kayıtlı — değiştirmek için yazın' : '' ?>">
                        <small>Kayıtlı şifre sayfada gösterilmez; boş bırakırsanız değişmez.</small></div>
                    <?php if ($eposta['sifre'] !== ''): ?><label class="onay"><input type="checkbox" name="sifre_sil" value="1"> Kayıtlı şifreyi sil</label><?php endif; ?>
                    <div class="yan">
                        <div class="alan"><label for="gonderen">Gönderen adresi</label><input type="email" id="gonderen" name="gonderen" value="<?= htmlspecialchars($eposta['gonderen']) ?>"></div>
                        <div class="alan"><label for="gonderen_ad">Gönderen adı</label><input type="text" id="gonderen_ad" name="gonderen_ad" value="<?= htmlspecialchars($eposta['gonderen_ad']) ?>" maxlength="60"></div>
                    </div>
                    <div class="alan"><label for="bildirim">Mağaza bildirimleri bu adrese gelsin</label><input type="email" id="bildirim" name="bildirim" value="<?= htmlspecialchars($eposta['bildirim']) ?>"><small>Yeni sipariş, iade talebi ve stok uyarıları. Boş bırakırsanız size bildirim gitmez.</small></div>
                    <div class="dugmeler"><button class="btn ana" type="submit"><i class="fas fa-save"></i> Kaydet</button></div>
                </form>
                <hr class="ayrac">
                <form method="POST" class="satir-form">
                    <?= csrf_input() ?><input type="hidden" name="islem" value="eposta_dene">
                    <input type="email" name="alici" placeholder="Deneme e-postası gönderilecek adres" value="<?= htmlspecialchars($eposta['bildirim']) ?>" aria-label="Deneme alıcısı">
                    <button class="btn" type="submit"><i class="fas fa-paper-plane"></i> Deneme gönder</button>
                </form>
                <?php if ($kayitlar): ?>
                    <table>
                        <tr><th>Tarih</th><th>Alıcı</th><th>Konu</th><th>Durum</th></tr>
                        <?php foreach ($kayitlar as $k): ?>
                            <tr><td><?= date('d.m H:i', strtotime($k['tarih'])) ?></td><td><?= htmlspecialchars($k['alici']) ?></td><td><?= htmlspecialchars($k['konu']) ?></td>
                                <td class="<?= $k['durum'] === 'Gönderildi' ? 'ok' : 'hata-y' ?>" title="<?= htmlspecialchars((string)$k['hata']) ?>"><?= $k['durum'] === 'Gönderildi' ? '✓' : '✕ ' . htmlspecialchars(mb_substr((string)$k['hata'], 0, 60)) ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>
</body>
</html>
