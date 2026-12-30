<?php
/**
 * Splendora — Sık Sorulan Sorular ve Takı Bakım Rehberi
 * Kargo, hediye paketi, set indirimi ve hediye çeki yanıtları panel ayarlarından okunur (ayar değişince metin de değişir).
 */
require_once 'guvenlik.php';   // oturum (üst menüdeki hesap simgesi için)
include 'baglan.php';
include 'seo.php';
require_once 'firma.php';
require_once 'kargo.php';
require_once 'hediye_ayar.php';
require_once 'set_ayar.php';
require_once 'hediye_ceki_ayar.php';

$aktif_sayfa = 'sss';
$kargo  = kargo_ayarlari($db);
$hediye = hediye_ayarlari($db);
$set    = set_ayarlari($db);

/* Her soru: [soru, yanıt (HTML; yalnızca güvenli, sabit bağlantılar)]. JSON-LD için etiketler temizlenir. */
$bolumler = [
    'siparis' => ['fa-shopping-bag', 'Sipariş ve Ödeme', [
        ['Hangi ödeme yöntemlerini kullanabilirim?',
         '<strong>Kapıda ödeme</strong> (teslimatta kargo görevlisine nakit veya kartla) ve <strong>Havale / EFT</strong> ile ödeyebilirsiniz. Havale / EFT siparişlerinde hesap bilgileri sipariş sonrasında size iletilir; ödeme hesabımıza geçince siparişiniz hazırlanır.'
         . (hcek_acik($db) ? ' Elinizde bir <a href="hediye_ceki.php">hediye çeki</a> varsa ödeme sayfasındaki “Hediye çekim var” alanına kodunu yazabilirsiniz.' : '')],
        ['Üye olmadan sipariş verebilir miyim?',
         'Evet, üye olmadan da sipariş verebilirsiniz. <a href="uye_giris.php">Üye olursanız</a> adresiniz bir sonraki siparişte hazır gelir ve tüm siparişlerinizi hesabınızdan görürsünüz.'],
        ['Siparişimi nasıl takip ederim?',
         '<a href="siparis_takip.php">Sipariş Takibi</a> sayfasından sipariş numaranız ve e-posta adresinizle durumunu görebilirsiniz. Siparişiniz kargoya verildiğinde kargo firması ve takip numarası da burada görünür.'],
        ['Siparişimi iptal edebilir veya değiştirebilir miyim?',
         'Siparişiniz kargoya verilmeden önce <a href="iletisim.php">bize yazarsanız</a> iptal veya değişiklik yapabiliriz. Kargoya verildikten sonra iade koşulları geçerlidir.'],
    ]],
    'kargo' => ['fa-truck', 'Kargo ve Teslimat', [
        ['Kargo ücreti ne kadar?', htmlspecialchars(kargo_kural_yaz($kargo)) . '. Güncel kargo bedeli sepetinizde ve ödeme sayfasında ayrıca gösterilir.'],
        ['Siparişim ne zaman gelir?', 'Siparişler ' . firma('teslim_suresi') . '.'],
        ['Kargom hasarlı geldi, ne yapmalıyım?',
         'Paket hasarlıysa teslim sırasında kargo görevlisine tutanak tutturmanızı öneririz. Ürün hasarlı veya hatalı çıktıysa fotoğrafıyla birlikte en kısa sürede <a href="iletisim.php">bize bildirin</a>; onarım, değişim, bedel indirimi veya iade seçeneklerinden birini seçebilirsiniz, kargo ücreti bize aittir.'],
    ]],
    'iade' => ['fa-undo-alt', 'İade ve Değişim', [
        ['Ürünü iade edebilir miyim?',
         'Ürünü teslim aldığınız tarihten itibaren <strong>14 gün</strong> içinde gerekçe göstermeden iade edebilirsiniz. Adımlar ve para iadesi süreleri <a href="yasal.php?belge=iade">İade ve Değişim</a> sayfasında.'],
        ['Hangi ürünler iade edilemez?',
         'İsim veya harf yazdırılan, özel ölçüde ya da isteğinize göre hazırlanan <strong>kişiye özel ürünler</strong> ile ambalajı açılmış <strong>küpeler</strong> (hijyen nedeniyle) iade alınamaz.'],
        ['Ölçü veya model değişimi yapabilir miyim?',
         'Evet, 14 gün içinde bizimle iletişime geçin. Değişim, istediğiniz ürünün stokta olması hâlinde yapılır; fiyat farkı varsa size bildirilir.'],
    ]],
    'urun' => ['fa-gem', 'Ürünler ve Ölçü', [
        ['Yüzük ölçümü nasıl bulurum?',
         '<a href="olcu_rehberi.php">Ölçü Rehberi</a>’nde evde ip veya kâğıt şeritle ölçüm yöntemi, yüzük ölçü tablosu ile kolye ve bileklik uzunlukları var.'],
        ['Beğendiğim ürün ya da ölçü tükenmiş, ne yapabilirim?',
         'Ürün sayfasındaki <strong>“Stok gelince haber verelim”</strong> alanına e-postanızı bırakın; ürün yeniden stoğa girdiğinde size haber veririz.'],
        ['Takıya isim veya harf yazdırabilir miyim?',
         'Bu seçenek sunulan ürünlerin sayfasında <strong>“Kişiye özel yazı ekle”</strong> kutusu görünür; yazınızı orada girersiniz. Kişiye özel hazırlanan ürünlerde cayma hakkı kullanılamaz.'],
        ['Ürünler fotoğraftakiyle birebir aynı mı?',
         'El yapımı ürünlerde renk, doğal taş dokusu ve ölçülerde fotoğraflara göre küçük farklılıklar olabilir; her parçayı eşsiz kılan da budur.'],
    ]],
    'hediye' => ['fa-gift', 'Hediye', array_values(array_filter([
        hediye_acik($hediye) ? ['Hediye paketi yapıyor musunuz?',
            'Evet. Ödeme sayfasında “Hediye paketi istiyorum” kutusunu işaretleyin (' . htmlspecialchars(hediye_ucret_yaz($hediye)) . '). Paketin içine koyacağımız kısa bir not yazabilir, fiyat bilgisinin pakete konmamasını isteyebilirsiniz.'] : null,
        hcek_acik($db) ? ['Hediye çeki alabilir miyim?',
            '<a href="hediye_ceki.php">Hediye Çeki</a> sayfasından dilediğiniz tutarda, kişisel mesajlı bir çek alabilirsiniz. Çek aktifleştiği günden itibaren ' . HCEK_GECERLILIK_AY . ' ay geçerlidir ve bakiyesi birden fazla siparişte kullanılabilir.'] : null,
        set_acik($set) ? ['Aynı seriden birkaç parça alırsam indirim var mı?',
            'Evet. Aynı seriden 2 farklı parçaya <strong>' . htmlspecialchars(set_yuzde_yaz($set['iki_yuzde'])) . '</strong>, 3 ve üzeri parçaya <strong>' . htmlspecialchars(set_yuzde_yaz($set['uc_yuzde'])) . '</strong> set indirimi sepette otomatik uygulanır.'] : null,
    ]))],
];

$bakim = [
    ['fa-tint-slash', 'Su ve kimyasallardan uzak tutun', 'Duş, havuz, deniz ve spor öncesinde takılarınızı çıkarın. Klor, tuzlu su ve ter kaplamanın ömrünü kısaltır, taşların parlaklığını azaltır.'],
    ['fa-spray-can', 'Önce parfüm, sonra takı', 'Parfüm, krem, saç spreyi ve makyaj kuruduktan sonra takılarınızı takın. Kozmetik ürünler kararmaya ve lekeye yol açabilir.'],
    ['fa-hand-sparkles', 'Yumuşak bezle silin', 'Kullandıktan sonra takınızı kuru, yumuşak ve tüy bırakmayan bir bezle silin. Aşındırıcı temizleyiciler, diş macunu veya sert fırça kullanmayın.'],
    ['fa-box-open', 'Ayrı ayrı saklayın', 'Her parçayı kendi kesesinde ya da bölmeli bir kutuda saklayın; zincirler birbirine dolanmaz, taşlar birbirini çizmez. Kutuyu nemden ve doğrudan güneşten uzak tutun.'],
    ['fa-circle', 'İnciler son takılır, ilk çıkarılır', 'İnci gözenekli ve hassastır: makyajdan sonra takın, nemli bezle hafifçe silip düz bir yerde kurutun. Kapalı plastik poşet yerine nefes alan bir kesede saklayın.'],
    ['fa-gem', 'Doğal taş ve mineli parçalar', 'Doğal taşlar ve mine darbeye karşı hassastır. Sert yüzeylere çarpmamaya özen gösterin; ani sıcaklık değişimlerinden ve uzun süre güneşte kalmaktan koruyun.'],
    ['fa-moon', 'Uyurken ve spor yaparken çıkarın', 'Uyurken ve spor yaparken takılar çekilip esneyebilir, zincirler kopabilir. Çıkarıp kutusuna koymak ömrünü uzatır.'],
    ['fa-magic', 'Gümüş kararırsa', 'Gümüşün zamanla kararması doğaldır. Gümüş parlatma beziyle nazikçe silerek ilk parlaklığına kavuşturabilirsiniz. Kaplamalı parçalarda parlatıcı kimyasal kullanmayın.'],
];

$faq_ld = [];
foreach ($bolumler as [, , $sorular]) {
    foreach ($sorular as [$s, $y]) {
        $faq_ld[] = ['@type' => 'Question', 'name' => $s, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => html_entity_decode(strip_tags($y), ENT_QUOTES, 'UTF-8')]];
    }
}
$soru_no = 0;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Sık Sorulan Sorular ve Takı Bakımı | Splendora</title>
    <?= seo_etiketleri(['baslik' => 'Sık Sorulan Sorular ve Takı Bakımı | Splendora', 'aciklama' => 'Ödeme, kargo, iade, ölçü ve hediye hakkında sık sorulan sorular; takılarınızın ışıltısını koruyacak bakım ve saklama önerileri.']) ?>
    <?= json_ld(['@type' => 'FAQPage', 'mainEntity' => $faq_ld]) ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        body { background: #faf8f8; }
        .sss { max-width: 900px; margin: 0 auto; padding: 50px 4% 80px; }
        .sss > h1 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 32px; text-align: center; color: #2e2222; margin: 0 0 8px; }
        .sss .alt-baslik { text-align: center; color: #8f7f81; font-size: 14px; margin: 0 0 26px; }
        .sekmeler { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; margin-bottom: 30px; }
        .sekmeler a { padding: 10px 18px; border-radius: 30px; border: 1px solid var(--border-color); background: #fff; color: #6b5a5c; font-size: 13px; text-decoration: none; transition: all .2s; }
        .sekmeler a:hover { border-color: var(--logo-color); color: #2e2222; }
        .sekmeler i { color: var(--logo-color); margin-right: 6px; }
        .bolum { background: #fff; border: 1px solid var(--border-color); border-radius: 22px; padding: 28px 32px; margin-bottom: 22px; scroll-margin-top: calc(var(--header-height) + 20px); }
        .bolum:target { border-color: var(--logo-color); box-shadow: 0 0 0 4px rgba(201,162,168,.15); }
        .bolum > h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 22px; color: #2e2222; margin: 0 0 12px; }
        .bolum > h2 i { color: var(--logo-color); font-size: 17px; margin-right: 10px; }
        .soru { border-bottom: 1px solid var(--border-color); }
        .soru:last-child { border-bottom: none; }
        .soru summary { list-style: none; cursor: pointer; display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 16px 2px; font-size: 14.5px; font-weight: 500; color: #2e2222; }
        .soru summary::-webkit-details-marker { display: none; }
        .soru summary::after { content: '+'; font-family: 'Playfair Display', serif; font-size: 22px; color: var(--logo-color); transition: transform .25s; flex-shrink: 0; }
        .soru[open] summary::after { transform: rotate(45deg); }
        .soru summary:focus-visible { outline: 2px solid var(--logo-color); outline-offset: 2px; border-radius: 6px; }
        .soru p { margin: 0 0 16px; font-size: 14px; line-height: 1.8; color: #4a3c3e; }
        .soru a { color: #a0646c; }
        .bakim-giris { font-family: 'Cormorant Garamond', serif; font-style: italic; font-size: 19px; color: #6b5052; text-align: center; margin: 0 0 20px; }
        .bakim-izgara { display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px; }
        .bakim-kart { display: flex; gap: 14px; padding: 18px; border-radius: 16px; background: #fffaf9; border: 1px solid #f2e6e3; }
        .bakim-kart > i { flex: 0 0 40px; height: 40px; border-radius: 50%; background: var(--accent-pink); color: #a0646c; display: flex; align-items: center; justify-content: center; font-size: 15px; }
        .bakim-kart h3 { font-size: 14px; font-weight: 500; color: #2e2222; margin: 2px 0 6px; }
        .bakim-kart p { margin: 0; font-size: 13px; line-height: 1.7; color: #6b5a5c; }
        .yardim { text-align: center; font-size: 14px; color: #6b5a5c; margin-top: 30px; }
        .yardim a { color: #a0646c; }
        @media (max-width: 640px) {
            .sss > h1 { font-size: 26px; }
            .bolum { padding: 22px 18px; border-radius: 18px; }
            .bakim-izgara { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<?php include 'header.php'; ?>

<main class="sss">
    <h1>Sık Sorulan Sorular</h1>
    <p class="alt-baslik">Aradığınız yanıtı bulamazsanız bize yazın, memnuniyetle yardımcı oluruz.</p>

    <nav class="sekmeler" aria-label="Konular">
        <?php foreach ($bolumler as $kimlik => [$ikon, $baslik, $sorular]): if (!$sorular) continue; ?>
            <a href="#<?= $kimlik ?>"><i class="fas <?= $ikon ?>"></i><?= htmlspecialchars($baslik) ?></a>
        <?php endforeach; ?>
        <a href="#bakim"><i class="fas fa-spa"></i>Takı Bakımı</a>
    </nav>

    <?php foreach ($bolumler as $kimlik => [$ikon, $baslik, $sorular]): if (!$sorular) continue; ?>
        <section class="bolum" id="<?= $kimlik ?>">
            <h2><i class="fas <?= $ikon ?>"></i><?= htmlspecialchars($baslik) ?></h2>
            <?php foreach ($sorular as [$soru, $yanit]): $soru_no++; ?>
                <details class="soru" id="soru-<?= $soru_no ?>">
                    <summary><?= htmlspecialchars($soru) ?></summary>
                    <p><?= $yanit ?></p>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <section class="bolum" id="bakim">
        <h2><i class="fas fa-spa"></i>Takı Bakım Rehberi</h2>
        <p class="bakim-giris">Küçük bir özen, takılarınızın ışıltısını yıllarca korur.</p>
        <div class="bakim-izgara">
            <?php foreach ($bakim as [$ikon, $baslik, $metin]): ?>
                <div class="bakim-kart">
                    <i class="fas <?= $ikon ?>" aria-hidden="true"></i>
                    <div><h3><?= htmlspecialchars($baslik) ?></h3><p><?= htmlspecialchars($metin) ?></p></div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <p class="yardim">Başka bir sorunuz mu var? <a href="iletisim.php">İletişim sayfasından</a> bize ulaşın.</p>
</main>

<?php include 'footer.php'; ?>
<script>
// Bağlantıyla gelinen soruyu (#soru-3) açık göster
(() => {
    const hedef = location.hash && document.querySelector(location.hash);
    if (hedef && hedef.tagName === 'DETAILS') hedef.open = true;
})();
</script>
</body>
</html>
