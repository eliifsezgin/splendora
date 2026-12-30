<?php
/**
 * Splendora — İletişim sayfası ve formu (mesajlar admin panelindeki "Mesajlar" sayfasına düşer)
 */
require 'guvenlik.php';   // oturum + güvenlik anahtarı
include 'baglan.php';

const KONULAR      = ['Genel Soru', 'Sipariş', 'Ürün Bilgisi', 'Özel Tasarım', 'İş Birliği', 'Diğer'];
const MAKS_MESAJ   = 3;     // 10 dakikada en fazla 3 mesaj
const MESAJ_SURE   = 600;

$form    = ['ad' => '', 'email' => '', 'konu' => KONULAR[0], 'mesaj' => ''];
$hatalar = [];
$gonderildi = ($_GET['durum'] ?? '') === 'gonderildi';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    foreach ($form as $alan => $_) {
        $form[$alan] = trim((string)($_POST[$alan] ?? ''));
    }

    // Tuzak alan: insanlar görmez, botlar doldurur
    $bot = trim((string)($_POST['web_sitesi'] ?? '')) !== '';

    $gonderimler = array_filter($_SESSION['mesaj_gonderimleri'] ?? [], fn($t) => $t > time() - MESAJ_SURE);
    if (count($gonderimler) >= MAKS_MESAJ) {
        $hatalar[] = 'Kısa sürede çok fazla mesaj gönderdiniz. Lütfen birkaç dakika sonra tekrar deneyin.';
    }
    if ($form['ad'] === '' || mb_strlen($form['ad']) > 100)      $hatalar[] = 'Adınızı girin.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 150) {
        $hatalar[] = 'Geçerli bir e-posta adresi girin.';
    }
    if (!in_array($form['konu'], KONULAR, true))                  $hatalar[] = 'Bir konu seçin.';
    if (mb_strlen($form['mesaj']) < 10)                           $hatalar[] = 'Mesajınız en az 10 karakter olmalı.';
    if (mb_strlen($form['mesaj']) > 3000)                         $hatalar[] = 'Mesajınız en fazla 3000 karakter olabilir.';

    if (!$hatalar) {
        if (!$bot) {
            try {
                $db->prepare("INSERT INTO mesajlar (ad, email, konu, mesaj) VALUES (?, ?, ?, ?)")
                   ->execute([$form['ad'], $form['email'], $form['konu'], $form['mesaj']]);
            } catch (PDOException $e) {
                error_log('Mesaj kaydedilemedi: ' . $e->getMessage());
                $hatalar[] = 'Mesajınız gönderilemedi. Lütfen biraz sonra tekrar deneyin.';
            }
        }
        if (!$hatalar) {
            $gonderimler[] = time();
            $_SESSION['mesaj_gonderimleri'] = $gonderimler;
            header('Location: iletisim.php?durum=gonderildi');
            exit;
        }
    }
}

$aktif_sayfa = 'iletisim';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>İletişim | Splendora</title>
    <?php include_once 'seo.php'; ?>
    <?= seo_etiketleri(['baslik' => 'İletişim | Splendora', 'aciklama' => 'Splendora ile iletişime geçin: sipariş, ürün ve özel tasarım soruları.']) ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        body { background: #faf8f8; }
        .iletisim { max-width: 1060px; margin: 0 auto; padding: 50px 4% 80px; }
        .iletisim h1 {
            font-family: 'Playfair Display', serif; font-weight: 400; font-size: 30px; letter-spacing: 3px;
            text-transform: uppercase; text-align: center; color: #2e2222; margin: 0 0 8px;
        }
        .alt-baslik { text-align: center; color: #999; font-size: 13px; margin: 0 0 36px; }

        .izgara { display: grid; grid-template-columns: 340px 1fr; gap: 24px; align-items: start; }
        .kart { background: #fff; border: 1px solid var(--border-color); border-radius: 22px; padding: 30px; }

        .bilgi { display: flex; gap: 14px; margin-bottom: 24px; }
        .bilgi:last-child { margin-bottom: 0; }
        .bilgi i {
            width: 42px; height: 42px; border-radius: 12px; background: var(--main-pink); color: var(--logo-color);
            display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 15px;
        }
        .bilgi h3 { font-size: 10px; letter-spacing: 2px; text-transform: uppercase; color: #999; margin: 0 0 4px; font-weight: 500; }
        .bilgi p { margin: 0; font-size: 14px; color: #2e2222; line-height: 1.6; }
        .bilgi a { color: inherit; }

        .satir { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .alan { margin-bottom: 16px; }
        .alan label { display: block; font-size: 10px; letter-spacing: 2px; text-transform: uppercase; color: #999; margin-bottom: 6px; }
        .alan input, .alan select, .alan textarea {
            width: 100%; padding: 13px 14px; border: 1px solid var(--border-color); border-radius: 12px;
            font-family: inherit; font-size: 14px; background: #faf8f8; color: var(--text-color);
        }
        .alan input:focus, .alan select:focus, .alan textarea:focus { outline: none; border-color: var(--logo-color); background: #fff; }
        .alan textarea { min-height: 160px; resize: vertical; }
        .sayac { text-align: right; font-size: 11px; color: #bbb; margin-top: 4px; }
        .tuzak { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }

        .btn {
            width: 100%; height: 52px; background: var(--button-bg); border: none; border-radius: 14px; cursor: pointer;
            font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 3px; text-transform: uppercase; color: #555;
            transition: all .3s;
        }
        .btn:hover { background: #ddb0b4; box-shadow: 0 6px 18px rgba(201,162,168,.35); }

        .hata { background: #fef2f2; border: 1px solid #f5c6c6; color: #b54848; border-radius: 14px; padding: 14px 18px; font-size: 13px; margin-bottom: 18px; }
        .hata ul { margin: 0; padding-left: 18px; }
        .basari { text-align: center; padding: 30px 10px; }
        .basari i {
            width: 64px; height: 64px; border-radius: 50%; background: #e8f5ee; color: #7abf9a; font-size: 24px;
            display: inline-flex; align-items: center; justify-content: center; margin-bottom: 16px;
        }
        .basari h2 { font-family: 'Playfair Display', serif; font-weight: 400; margin: 0 0 8px; color: #2e2222; }
        .basari p { color: #888; font-size: 14px; margin: 0 0 20px; }
        .basari a { color: var(--logo-color); font-size: 13px; }

        @media (max-width: 860px) {
            .izgara { grid-template-columns: 1fr; }
            .satir { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<?php include 'header.php'; ?>

<main class="iletisim">
    <h1>İletişim</h1>
    <p class="alt-baslik">Sorularınız, özel tasarım talepleriniz ya da siparişinizle ilgili her konuda bize yazın.</p>

    <div class="izgara">
        <aside class="kart">
            <div class="bilgi">
                <i class="fas fa-map-marker-alt"></i>
                <div><h3>Atölye</h3><p>Adapazarı, Sakarya<br>Türkiye</p></div>
            </div>
            <div class="bilgi">
                <i class="fas fa-clock"></i>
                <div><h3>Yanıt süresi</h3><p>Mesajlarınıza genellikle 1 iş günü içinde dönüyoruz.</p></div>
            </div>
            <div class="bilgi">
                <i class="fas fa-truck"></i>
                <div><h3>Siparişiniz mi var?</h3><p>Durumunu <a href="siparis_takip.php">Sipariş Takibi</a> sayfasından görebilirsiniz.</p></div>
            </div>
            <?php require_once 'iletisim_ayar.php'; $ilt = iletisim_ayarlari($db); ?>
            <?php if ($ilt['whatsapp'] !== ''): ?>
            <div class="bilgi">
                <i class="fab fa-whatsapp"></i>
                <div><h3>WhatsApp</h3><p><a href="<?= htmlspecialchars(whatsapp_link($ilt)) ?>" target="_blank" rel="noopener"><?= htmlspecialchars(whatsapp_goster($ilt['whatsapp'])) ?></a><br>Hızlı sorularınız için bize yazın.</p></div>
            </div>
            <?php endif; ?>
            <?php if ($ilt['telefon'] !== '' || $ilt['email'] !== ''): ?>
            <div class="bilgi">
                <i class="fas fa-phone"></i>
                <div><h3>Telefon ve e-posta</h3><p>
                    <?php if ($ilt['telefon'] !== ''): ?><a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $ilt['telefon'])) ?>"><?= htmlspecialchars($ilt['telefon']) ?></a><br><?php endif; ?>
                    <?php if ($ilt['email'] !== ''): ?><a href="mailto:<?= htmlspecialchars($ilt['email']) ?>"><?= htmlspecialchars($ilt['email']) ?></a><?php endif; ?>
                </p></div>
            </div>
            <?php endif; ?>
            <div class="bilgi">
                <i class="fab fa-instagram"></i>
                <div><h3>Sosyal medya</h3><p class="sosyal-linkler">
                    <?php $sosyaller = array_filter(['Instagram' => $ilt['instagram'], 'Pinterest' => $ilt['pinterest'], 'TikTok' => $ilt['tiktok']]); ?>
                    <?php if ($sosyaller): ?>
                        <?= implode(' · ', array_map(fn($ad, $l) => '<a href="' . htmlspecialchars($l) . '" target="_blank" rel="noopener">' . $ad . '</a>', array_keys($sosyaller), $sosyaller)) ?>
                    <?php else: ?>Instagram · Pinterest · TikTok<?php endif; ?>
                </p></div>
            </div>
        </aside>

        <section class="kart">
            <?php if ($gonderildi): ?>
                <div class="basari">
                    <i class="fas fa-check"></i>
                    <h2>Mesajınız bize ulaştı</h2>
                    <p>Teşekkürler! En kısa sürede e-posta adresinize dönüş yapacağız.</p>
                    <a href="anasayfa.php">← Alışverişe dön</a>
                </div>
            <?php else: ?>
                <?php if ($hatalar): ?>
                    <div class="hata"><ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <form method="POST" action="iletisim.php">
                    <?= csrf_input() ?>
                    <div class="tuzak" aria-hidden="true">
                        <label>Web siteniz <input type="text" name="web_sitesi" tabindex="-1" autocomplete="off"></label>
                    </div>

                    <div class="satir">
                        <div class="alan">
                            <label for="ad">Adınız</label>
                            <input id="ad" name="ad" required maxlength="100" autocomplete="name" value="<?= htmlspecialchars($form['ad']) ?>">
                        </div>
                        <div class="alan">
                            <label for="email">E-posta</label>
                            <input id="email" name="email" type="email" required maxlength="150" autocomplete="email" value="<?= htmlspecialchars($form['email']) ?>">
                        </div>
                    </div>
                    <div class="alan">
                        <label for="konu">Konu</label>
                        <select id="konu" name="konu">
                            <?php foreach (KONULAR as $k): ?>
                                <option <?= $form['konu'] === $k ? 'selected' : '' ?>><?= htmlspecialchars($k) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="alan">
                        <label for="mesaj">Mesajınız</label>
                        <textarea id="mesaj" name="mesaj" required minlength="10" maxlength="3000"
                                  placeholder="Size nasıl yardımcı olabiliriz?"><?= htmlspecialchars($form['mesaj']) ?></textarea>
                        <div class="sayac"><span id="sayac">0</span> / 3000</div>
                    </div>
                    <button type="submit" class="btn"><i class="fas fa-paper-plane" style="margin-right:8px"></i>Gönder</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php include 'footer.php'; ?>

<script>
const mesajKutusu = document.getElementById('mesaj');
if (mesajKutusu) {
    const sayac = document.getElementById('sayac');
    const guncelle = () => sayac.textContent = mesajKutusu.value.length;
    mesajKutusu.addEventListener('input', guncelle);
    guncelle();
}
</script>

</body>
</html>
