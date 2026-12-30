<?php
/**
 * Splendora — Yasal metinler: Ön Bilgilendirme Formu, Mesafeli Satış Sözleşmesi,
 * İade ve Değişim Koşulları, KVKK Aydınlatma Metni, Çerez Politikası.
 * Kullanım: yasal.php?belge=mesafeli-satis
 * Metinler yasal/ klasöründe, firma bilgileri firma.php içindedir.
 */
require_once 'guvenlik.php';   // oturum (üst menüdeki hesap simgesi için)
include 'baglan.php';
include 'seo.php';
require_once 'firma.php';

const YASAL_BELGELER = [
    'on-bilgilendirme' => ['Ön Bilgilendirme Formu',        'Mesafeli satış öncesinde satıcı, ürün, ödeme, teslimat ve cayma hakkı hakkında bilgiler.'],
    'mesafeli-satis'   => ['Mesafeli Satış Sözleşmesi',     'Splendora üzerinden verilen siparişlere uygulanan mesafeli satış sözleşmesi.'],
    'iade'             => ['İade ve Değişim Koşulları',     'Cayma hakkı, iade ve değişim süreci, iade edilemeyen ürünler ve para iadesi.'],
    'kvkk'             => ['KVKK Aydınlatma Metni',         'Kişisel verilerinizin hangi amaçla işlendiği, kimlere aktarıldığı ve haklarınız.'],
    'cerez'            => ['Çerez Politikası',              'Sitede kullanılan çerezler ve tarayıcı depolaması hakkında bilgi.'],
];

$belge = (string)($_GET['belge'] ?? 'mesafeli-satis');
$bulundu = isset(YASAL_BELGELER[$belge]);
if (!$bulundu) {
    http_response_code(404);
    $belge = 'mesafeli-satis';
}
[$baslik, $aciklama] = YASAL_BELGELER[$belge];

$aktif_sayfa = 'yasal';
define('YASAL_SAYFA', true);   // yasal/*.php dosyaları yalnızca buradan açılsın
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title><?= htmlspecialchars($baslik) ?> | Splendora</title>
    <?= seo_etiketleri(['baslik' => $baslik . ' | Splendora', 'aciklama' => $aciklama, 'yol' => 'yasal.php?belge=' . $belge, 'noindex' => !$bulundu]) ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        body { background: #faf8f8; }
        .yasal { max-width: 1120px; margin: 0 auto; padding: 50px 4% 80px; display: grid; grid-template-columns: 250px 1fr; gap: 32px; align-items: start; }

        .yasal-menu { position: sticky; top: calc(var(--header-height) + 20px); background: #fff; border: 1px solid var(--border-color); border-radius: 20px; padding: 14px; }
        .yasal-menu a {
            display: block; padding: 11px 14px; border-radius: 12px; text-decoration: none;
            color: #6b5a5c; font-size: 13px; transition: background .2s, color .2s;
        }
        .yasal-menu a:hover { background: var(--accent-pink); color: #2e2222; }
        .yasal-menu a.aktif { background: var(--main-pink); color: #8f5f66; font-weight: 500; }

        .yasal-metin { background: #fff; border: 1px solid var(--border-color); border-radius: 22px; padding: 40px 46px; min-width: 0; }
        .yasal-metin h1 {
            font-family: 'Playfair Display', serif; font-weight: 400; font-size: 30px; color: #2e2222; margin: 0 0 6px;
        }
        .yasal-metin .tarih { font-size: 12px; color: #a09294; margin: 0 0 26px; }
        .yasal-metin h2 {
            font-family: 'Playfair Display', serif; font-weight: 500; font-size: 18px; color: #3f2c2d;
            margin: 30px 0 10px;
        }
        .yasal-metin p, .yasal-metin li { font-size: 14px; line-height: 1.8; color: #4a3c3e; }
        .yasal-metin p { margin: 0 0 12px; }
        .yasal-metin ul, .yasal-metin ol { margin: 0 0 14px; padding-left: 22px; }
        .yasal-metin a { color: #a0646c; }
        .yasal-metin table { width: 100%; border-collapse: collapse; margin: 6px 0 16px; font-size: 13px; }
        .yasal-metin th, .yasal-metin td { text-align: left; padding: 10px 12px; border: 1px solid var(--border-color); vertical-align: top; line-height: 1.6; }
        .yasal-metin th { background: var(--accent-pink); font-weight: 500; color: #3f2c2d; width: 34%; }

        .taslak-uyari {
            background: #fff8e6; border: 1px solid #f0dca8; color: #7a5b16; border-radius: 14px;
            padding: 12px 16px; font-size: 12.5px; line-height: 1.6; margin-bottom: 24px;
        }
        .taslak-uyari i { margin-right: 6px; }

        @media (max-width: 860px) {
            .yasal { grid-template-columns: 1fr; padding-top: 30px; }
            .yasal-menu { position: static; display: flex; gap: 6px; overflow-x: auto; padding: 8px; border-radius: 16px; }
            .yasal-menu a { white-space: nowrap; flex-shrink: 0; padding: 9px 12px; font-size: 12px; }
            .yasal-metin { padding: 28px 22px; border-radius: 18px; }
            .yasal-metin h1 { font-size: 24px; }
            .yasal-metin th { width: 40%; }
        }
        @media print {
            header, footer, .yasal-menu, .cerez-bildirim { display: none !important; }
            .yasal { display: block; padding: 0; }
            .yasal-metin { border: none; padding: 0; }
        }
    </style>
</head>
<body>

<?php include 'header.php'; ?>

<main class="yasal">
    <div class="yasal-menu" role="navigation" aria-label="Yasal metinler">
        <?php foreach (YASAL_BELGELER as $anahtar => [$menu_ad]): ?>
            <a href="yasal.php?belge=<?= $anahtar ?>" class="<?= $anahtar === $belge ? 'aktif' : '' ?>"<?= $anahtar === $belge ? ' aria-current="page"' : '' ?>><?= $menu_ad ?></a>
        <?php endforeach; ?>
    </div>

    <article class="yasal-metin">
        <?php if (firma_eksik_mi()): ?>
            <div class="taslak-uyari"><i class="fas fa-exclamation-triangle"></i>
                Bu metin taslaktır: köşeli parantez içindeki firma bilgileri henüz doldurulmadı (firma.php).
                Yayına almadan önce bilgileri tamamlayın ve metni bir hukukçuya kontrol ettirin.
            </div>
        <?php endif; ?>
        <h1><?= htmlspecialchars($baslik) ?></h1>
        <p class="tarih">Son güncelleme: <?= YASAL_GUNCELLEME ?></p>
        <?php include __DIR__ . '/yasal/' . $belge . '.php'; ?>
    </article>
</main>

<?php include 'footer.php'; ?>
<script>
// Telefonda yatay kayan menüde seçili belge görünür olsun
document.querySelector('.yasal-menu .aktif')?.scrollIntoView({ block: 'nearest', inline: 'center' });
</script>
</body>
</html>
