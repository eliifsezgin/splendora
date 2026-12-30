<?php require_once 'guvenlik.php'; include 'baglan.php'; require_once 'yardimci.php'; include 'seo.php'; ?>
<?php
// Tüm ürünleri + kategorileri çek
$urunler_tumu = $db->query("
    SELECT u.*, k.kategori_adi
    FROM urunler u
    LEFT JOIN kategoriler k ON u.kategori_id = k.kategori_id
    WHERE u.stok > 0
    ORDER BY u.urun_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$kategoriler = $db->query("SELECT * FROM kategoriler ORDER BY kategori_id")->fetchAll(PDO::FETCH_ASSOC);

// Kampanya alanı (yönetim panelinden düzenlenir: kampanya.php)
require_once 'kampanya_ayar.php';
$kampanya = kampanya_gosterim(kampanya_ayarlari($db), count(array_filter($urunler_tumu, 'indirimde')) > 0);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora | El Yapımı Takı — Yüzük, Küpe, Kolye, Bileklik</title>
    <?= seo_etiketleri(['baslik' => 'Splendora | El Yapımı Takı', 'yol' => 'anasayfa.php']) ?>
    <?= json_ld(['@type' => 'Organization', 'name' => SITE_ADI, 'url' => site_adresi(), 'logo' => tam_adres('img/yeni/logo-hilal.png')]) ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        /* Üst menü, arama, sepet ve alt bilgi stilleri assets/magaza.css içinde */

        /* --- HERO --- */

        .hero-container { padding: 24px 4% 0; }

        .hero-banner {
            position: relative;
            min-height: 420px;
            border-radius: 32px;
            overflow: hidden;
            background:
                radial-gradient(ellipse at 18% 30%, rgba(255,255,255,.55) 0, transparent 55%),
                linear-gradient(100deg, #f7e4e2 0%, #f2d7d4 45%, #edcfcb 100%);
            display: flex;
            align-items: center;
            box-shadow: 0 18px 50px rgba(176, 120, 110, .12);
        }

        .hero-foto {
            position: absolute; top: 0; right: 0; bottom: 0;
            width: 60%; height: 100%;
            object-fit: cover; object-position: 60% center;
            -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 26%);
                    mask-image: linear-gradient(90deg, transparent 0, #000 26%);
        }

        .hero-left { position: relative; z-index: 1; padding: 56px 0 56px 64px; max-width: 560px; }

        .hero-ust {
            display: inline-flex; align-items: center; gap: 14px;
            font-size: 11px; font-weight: 500; letter-spacing: 5px; text-transform: uppercase; color: #6b5052;
        }
        .hero-ust::before { content: ''; width: 34px; height: 1.5px; background: var(--altin); }

        .hero-baslik {
            font-family: 'Playfair Display', serif;
            font-weight: 400;
            font-size: clamp(40px, 5vw, 64px);
            line-height: 1.05;
            margin: 22px 0 16px;
            color: #3f2c2d;
            overflow-wrap: break-word;
        }
        .hero-baslik.kisa { white-space: nowrap; }
        .hero-baslik span { color: #b87e86; font-weight: 400; font-style: italic; margin-right: 14px; }

        .hero-promo-desc {
            font-family: 'Cormorant Garamond', serif;
            font-size: 19px;
            color: #4a3c3e;
            line-height: 1.6;
            max-width: 380px;
            margin: 0 0 30px;
        }

        .hero-btn {
            display: inline-flex; align-items: center; gap: 12px;
            padding: 16px 32px; border-radius: 50px;
            background: #4a2f2c; color: #fff; text-decoration: none;
            font-size: 11px; font-weight: 500; letter-spacing: 2.5px; text-transform: uppercase;
            box-shadow: 0 10px 24px rgba(74, 47, 44, .22);
            transition: background .3s, transform .3s, box-shadow .3s;
        }
        .hero-btn:hover { background: #6b4440; transform: translateY(-2px); box-shadow: 0 14px 30px rgba(74, 47, 44, .28); }
        .hero-btn i { transition: transform .3s; }
        .hero-btn:hover i { transform: translateX(4px); }

        /* --- GÜVEN ŞERİDİ --- */
        .guven-seridi {
            display: grid; grid-template-columns: repeat(4, 1fr);
            margin: 0 4%; padding: 30px 0 10px;
        }
        .guven-seridi a, .guven-seridi div {
            display: flex; align-items: center; justify-content: center; gap: 16px;
            padding: 6px 16px;
            text-decoration: none; color: inherit;
            position: relative;
        }
        .guven-seridi > * + *::before {
            content: ''; position: absolute; left: 0; top: 50%; transform: translateY(-50%);
            width: 1px; height: 38px; background: var(--altin); opacity: .55;
        }
        .guven-seridi i { font-size: 24px; color: #a8736a; flex-shrink: 0; transition: transform .3s; }
        .guven-seridi a:hover i { transform: translateY(-2px); color: var(--logo-color); }
        .guven-seridi strong { display: block; font-size: 13px; font-weight: 500; color: #3f2c2d; letter-spacing: .3px; }
        .guven-seridi small { display: none; }

        /* --- BÖLÜM BAŞLIKLARI --- */
        section {
            scroll-margin-top: var(--header-height);
            padding: 56px 4% 64px;
        }

        .bolum-ust { display: none; }

        .section-title {
            text-align: center;
            font-family: 'Playfair Display', serif;
            font-size: 30px;
            letter-spacing: 1px;
            margin: 0 0 36px;
            font-weight: 400;
            color: #3f2c2d;
        }

        .section-title::before {
            content: '✦';
            display: flex; align-items: center; justify-content: center;
            font-size: 12px; color: var(--altin);
            margin: 0 auto 16px;
            background: linear-gradient(var(--altin), var(--altin)) left center / calc(50% - 18px) 1px no-repeat,
                        linear-gradient(var(--altin), var(--altin)) right center / calc(50% - 18px) 1px no-repeat;
            width: 190px;
        }

        /* --- KATEGORİLER --- */
        #kategoriler { padding-top: 40px; }
        .cat-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }

        .cat-card {
            display: flex; flex-direction: column;
            background: #f9ede6;
            border-radius: 24px;
            overflow: hidden;
            text-decoration: none;
            color: inherit;
            cursor: pointer;
            border: 2px solid transparent;
            transition: transform .35s ease, box-shadow .35s ease, border-color .35s ease;
        }

        .cat-card:hover, .cat-card.active-cat {
            transform: translateY(-6px);
            box-shadow: 0 16px 36px rgba(176, 120, 110, .18);
        }
        .cat-card.active-cat { border-color: var(--logo-color); }

        .cat-foto { aspect-ratio: 4 / 3; overflow: hidden; }
        .cat-foto img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .6s ease; }
        .cat-card:hover .cat-foto img { transform: scale(1.06); }

        .cat-card h3 {
            display: flex; align-items: center; justify-content: center; gap: 12px;
            font-family: 'Playfair Display', serif;
            font-size: 22px;
            letter-spacing: .5px;
            margin: 0;
            padding: 18px 10px 20px;
            font-weight: 400;
            color: #3f2c2d;
        }
        .cat-card h3 i { font-size: 15px; transition: transform .3s; }
        .cat-card:hover h3 i { transform: translateX(5px); }

        /* --- ÜRÜNLER --- */
        #koleksiyonlar { background: linear-gradient(180deg, #fdfafb 0%, #fff 100%); }
        #instagram { background: linear-gradient(180deg, #fff 0%, #fbf3f2 100%); }
        .insta-alt { text-align: center; margin: -18px 0 34px; font-family: 'Cormorant Garamond', serif; font-size: 18px; color: #6b5052; }
        .insta-alt a { color: var(--logo-color); text-decoration: none; font-family: 'Poppins', sans-serif; font-size: 13px; font-weight: 500; letter-spacing: .5px; }
        .insta-izgara { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; max-width: 1180px; margin: 0 auto; }
        .insta-kare { position: relative; margin: 0; aspect-ratio: 1; border-radius: 18px; overflow: hidden; background: #f5eeec; }
        .insta-kare img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .7s cubic-bezier(.2,.7,.2,1); }
        .insta-ana { display: block; width: 100%; height: 100%; color: #fff; }
        .insta-perde { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 18px; text-align: center;
            background: rgba(46, 34, 34, .42); opacity: 0; transition: opacity .35s; }
        .insta-perde i { font-size: 26px; }
        .insta-perde small { font-family: 'Cormorant Garamond', serif; font-size: 16px; line-height: 1.35; max-width: 90%; }
        .insta-kare:hover img, .insta-kare:focus-within img { transform: scale(1.06); }
        .insta-kare:hover .insta-perde, .insta-ana:focus-visible .insta-perde { opacity: 1; }
        .insta-urun { position: absolute; left: 10px; right: 10px; bottom: 10px; padding: 8px 12px; border-radius: 30px; background: rgba(255,255,255,.94); color: #4a2f2c;
            font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; text-decoration: none; text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            transform: translateY(8px); opacity: 0; transition: opacity .35s, transform .35s; }
        .insta-kare:hover .insta-urun, .insta-urun:focus-visible { opacity: 1; transform: none; }
        @media (max-width: 900px) { .insta-izgara { grid-template-columns: repeat(3, 1fr); gap: 10px; } }
        @media (max-width: 600px) {
            .insta-izgara { grid-template-columns: repeat(2, 1fr); gap: 8px; }
            .insta-kare { border-radius: 14px; }
            .insta-urun { opacity: 1; transform: none; font-size: 9px; padding: 6px 8px; }   /* dokunmatikte hover yok */
        }

        /* Filtre düğmeleri ve ürün kartları: assets/magaza.css */
        .tumu-link { text-align: center; margin-top: 42px; }
        .tumu-link a { display: inline-flex; align-items: center; gap: 10px; padding: 14px 30px; border-radius: 50px; border: 1px solid #4a3c3e; color: #4a3c3e; text-decoration: none; font-size: 11px; font-weight: 500; letter-spacing: 2.5px; text-transform: uppercase; transition: all .3s; }
        .tumu-link a:hover { background: #4a3c3e; color: #fff; }

        @media (max-width: 1100px) {
            nav ul { gap: 28px; }
            .guven-seridi { grid-template-columns: repeat(2, 1fr); row-gap: 22px; }
            .guven-seridi > :nth-child(3)::before { display: none; }
        }

        @media (max-width: 900px) {
            header nav { display: none; }
            .cat-grid { grid-template-columns: repeat(2, 1fr); }
            footer { flex-direction: column; gap: 25px; text-align: center; }
            .footer-left { align-items: center; }
            /* Tablet / dar pencere: tasarımdaki gibi yazı solda, fotoğraf sağda kalır */
            .hero-banner { min-height: 340px; border-radius: 28px; }
            .hero-foto { width: 64%; object-position: 58% center; }
            .hero-left { padding: 40px 0 40px 36px; max-width: 50%; }
            .hero-ust { font-size: 10px; letter-spacing: 4px; }
            .hero-baslik { font-size: clamp(34px, 5.6vw, 48px); margin: 16px 0 12px; }
            .hero-baslik span { margin-right: 10px; }
            .hero-promo-desc { font-size: 17px; max-width: 250px; margin-bottom: 24px; }
            .hero-btn { padding: 14px 24px; letter-spacing: 2px; }
            .cart-panel { width: 100vw; }
        }

        @media (max-width: 720px) {
            .hero-foto { width: 58%; object-position: 62% center; }
            .hero-left { padding-left: 28px; }
            .hero-baslik { font-size: 34px; }
            .hero-promo-desc { max-width: 200px; font-size: 16px; }
        }

        /* Telefon: fotoğraf üstte, yazı altta */
        @media (max-width: 600px) {
            .hero-banner { flex-direction: column; align-items: stretch; min-height: 0; }
            .hero-foto { position: relative; width: 100%; height: 240px; order: -1; object-position: 55% 65%; -webkit-mask-image: linear-gradient(180deg, #000 70%, transparent 100%); mask-image: linear-gradient(180deg, #000 70%, transparent 100%); }
            .hero-left { padding: 6px 26px 36px; max-width: none; text-align: center; }
            .hero-promo-desc { margin-left: auto; margin-right: auto; max-width: 380px; }
        }

        @media (max-width: 576px) {
            .hero-container { padding: 16px 4% 6px; }
            .hero-banner { border-radius: 28px; }
            .hero-foto { height: 210px; }
            .hero-baslik { font-size: 42px; }
            .guven-seridi a, .guven-seridi div { flex-direction: column; text-align: center; gap: 8px; }
            .guven-seridi i { font-size: 21px; }
            .cat-grid { gap: 10px; }
            .cat-card { border-radius: 18px; }
            .cat-card h3 { font-size: 17px; padding: 12px 6px 14px; gap: 8px; }
            .section-title { font-size: 24px; }
            section { padding: 48px 4%; }
            .footer-nav { flex-direction: column; gap: 14px; }
        }
    </style>
</head>
<body>

<!-- HEADER -->
<?php $aktif_sayfa = 'anasayfa'; include 'header.php'; ?>

<!-- HERO -->
<div class="hero-container">
    <div class="hero-banner">
        <?php $varsayilan_foto = $kampanya['gorsel_yolu'] === KAMPANYA_VARSAYILAN_GORSEL; ?>
        <img src="<?= htmlspecialchars($kampanya['gorsel_yolu']) ?>" alt="<?= $varsayilan_foto ? 'Pembe sakura çiçekli altın hilal kolye' : htmlspecialchars(trim($kampanya['vurgu'] . ' ' . $kampanya['baslik'])) ?>" class="hero-foto"<?= $varsayilan_foto ? ' width="755" height="404"' : '' ?>>
        <div class="hero-left">
            <?php if ($kampanya['ust'] !== ''): ?><span class="hero-ust"><?= htmlspecialchars($kampanya['ust']) ?></span><?php endif; ?>
            <h1 class="hero-baslik<?= mb_strlen($kampanya["vurgu"] . $kampanya["baslik"]) <= 14 ? " kisa" : "" ?>"><?php if ($kampanya['vurgu'] !== ''): ?><span><?= htmlspecialchars($kampanya['vurgu']) ?></span><?php endif; ?><?= htmlspecialchars($kampanya['baslik']) ?></h1>
            <?php if ($kampanya['aciklama'] !== ''): ?><p class="hero-promo-desc"><?= htmlspecialchars($kampanya['aciklama']) ?></p><?php endif; ?>
            <a href="<?= htmlspecialchars($kampanya['link']) ?>" class="hero-btn"><?= htmlspecialchars($kampanya['buton_yazi']) ?> <i class="fas fa-arrow-right"></i></a>
        </div>
    </div>
</div>

<!-- GÜVEN ŞERİDİ -->
<div class="guven-seridi">
    <a href="hakkimizda.php"><i class="far fa-hand-paper"></i><strong>El yapımı</strong></a>
    <div><i class="fas fa-box-open"></i><strong>Kapıda ödeme</strong></div>
    <a href="siparis_takip.php"><i class="fas fa-shipping-fast"></i><strong>Sipariş takibi</strong></a>
    <a href="iletisim.php"><i class="fas fa-pencil-alt"></i><strong>Özel tasarım</strong></a>
</div>

<!-- KATEGORİLER -->
<section id="kategoriler">
    <h2 class="section-title">Kategorilerimiz</h2>
    <div class="cat-grid">
        <a href="#koleksiyonlar" class="cat-card" data-kat="0" onclick="filterByKat(0, this)">
            <div class="cat-foto"><img src="img/yeni/kat-yuzuk-sakura.webp" alt="" width="880" height="645" loading="lazy"></div>
            <h3>Yüzük <i class="fas fa-arrow-right"></i></h3>
        </a>
        <a href="#koleksiyonlar" class="cat-card" data-kat="1" onclick="filterByKat(1, this)">
            <div class="cat-foto"><img src="img/yeni/kat-kupe-sakura.webp" alt="" width="880" height="645" loading="lazy"></div>
            <h3>Küpe <i class="fas fa-arrow-right"></i></h3>
        </a>
        <a href="#koleksiyonlar" class="cat-card" data-kat="2" onclick="filterByKat(2, this)">
            <div class="cat-foto"><img src="img/yeni/kat-kolye-sakura.webp" alt="" width="880" height="645" loading="lazy"></div>
            <h3>Kolye <i class="fas fa-arrow-right"></i></h3>
        </a>
        <a href="#koleksiyonlar" class="cat-card" data-kat="3" onclick="filterByKat(3, this)">
            <div class="cat-foto"><img src="img/yeni/kat-bileklik-sakura.webp" alt="" width="880" height="645" loading="lazy"></div>
            <h3>Bileklik <i class="fas fa-arrow-right"></i></h3>
        </a>
    </div>
</section>

<!-- ÜRÜNLER -->
<section id="koleksiyonlar">
    <h2 class="section-title">Öne Çıkan Ürünler</h2>

    <!-- Filtre butonları -->
    <div class="prod-filter">
        <button class="prod-filter-btn active" data-filter="hepsi" onclick="filterProds('hepsi', this)">Tümü</button>
        <?php foreach ($kategoriler as $k): ?>
        <button class="prod-filter-btn" data-filter="<?= $k['kategori_id'] ?>" onclick="filterProds('<?= $k['kategori_id'] ?>', this)">
            <?= htmlspecialchars($k['kategori_adi']) ?>
        </button>
        <?php endforeach; ?>
    </div>

    <div class="prod-grid" id="prodGrid">
        <?php if (empty($urunler_tumu)): ?>
            <div class="prod-empty">
                <i class="fas fa-gem"></i>
                <p>Henüz ürün eklenmedi.</p>
            </div>
        <?php else: ?>
            <?php foreach ($urunler_tumu as $u): ?>
                <?php include 'urun_karti.php'; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <div class="tumu-link"><a href="koleksiyon.php">Tüm koleksiyonu gör <i class="fas fa-arrow-right"></i></a></div>
</section>

<?php
// INSTAGRAM GALERİSİ (panelden yüklenen fotoğraflar; fotoğraf yoksa bölüm görünmez)
require_once 'instagram.php';
require_once 'iletisim_ayar.php';
$insta = instagram_vitrin($db);
$insta_profil = iletisim_ayarlari($db)['instagram'];
$insta_kullanici = instagram_kullanici($insta_profil);
?>
<section class="son-bakilan" id="sonBakilan" data-haric="0" hidden aria-labelledby="sonBakilanBaslik">
    <div class="son-bakilan-ust">
        <h2 id="sonBakilanBaslik">Son baktıklarınız</h2>
        <button type="button" id="sonBakilanTemizle">Listeyi temizle</button>
    </div>
    <div class="son-bakilan-serit" id="sonBakilanSerit"></div>
</section>

<?php if ($insta): ?>
<section id="instagram" aria-labelledby="instaBaslik">
    <h2 class="section-title" id="instaBaslik">Instagram'da Splendora</h2>
    <p class="insta-alt">
        <?php if ($insta_profil !== ''): ?>
            <a href="<?= htmlspecialchars($insta_profil) ?>" target="_blank" rel="noopener"><i class="fab fa-instagram"></i> <?= $insta_kullanici !== '' ? '@' . htmlspecialchars($insta_kullanici) : 'Instagram' ?></a> · Atölyeden kareler, yeni tasarımlar ve sizden gelenler
        <?php else: ?>
            Atölyeden kareler, yeni tasarımlar ve sizden gelenler
        <?php endif; ?>
    </p>
    <div class="insta-izgara">
        <?php foreach ($insta as $g):
            $hedef = $g['link'] ?: ($insta_profil ?: ($g['urun_id'] ? 'urun.php?id=' . (int)$g['urun_id'] : ''));
            $dis = $hedef !== '' && !str_starts_with($hedef, 'urun.php'); ?>
            <figure class="insta-kare">
                <?php if ($hedef !== ''): ?><a class="insta-ana" href="<?= htmlspecialchars($hedef) ?>"<?= $dis ? ' target="_blank" rel="noopener"' : '' ?> aria-label="<?= htmlspecialchars($g['aciklama'] ?: 'Instagram gönderisi') ?>"><?php endif; ?>
                    <img src="uploads/<?= htmlspecialchars($g['gorsel']) ?>" alt="<?= htmlspecialchars($g['aciklama'] ?: ($g['urun_adi'] ?: 'Splendora Instagram')) ?>" loading="lazy">
                    <span class="insta-perde"><i class="fab fa-instagram"></i><?php if ($g['aciklama']): ?><small><?= htmlspecialchars($g['aciklama']) ?></small><?php endif; ?></span>
                <?php if ($hedef !== ''): ?></a><?php endif; ?>
                <?php if ($g['urun_id']): ?><a class="insta-urun" href="urun.php?id=<?= (int)$g['urun_id'] ?>"><?= htmlspecialchars($g['urun_adi']) ?> <i class="fas fa-arrow-right"></i></a><?php endif; ?>
            </figure>
        <?php endforeach; ?>
    </div>
    <?php if ($insta_profil !== ''): ?>
        <div class="tumu-link"><a href="<?= htmlspecialchars($insta_profil) ?>" target="_blank" rel="noopener">Bizi Instagram'da takip edin <i class="fas fa-arrow-right"></i></a></div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php include 'footer.php'; ?>

<script>
/* ══════════════════════════════════════════
   KATEGORİ FİLTRE — kategori kartları
══════════════════════════════════════════ */
const katNames = <?= json_encode(array_column($kategoriler, 'kategori_adi')) ?>;

function filterByKat(idx, el) {
    // aktif stil
    document.querySelectorAll('.cat-card').forEach(c => c.classList.remove('active-cat'));
    el.classList.add('active-cat');

    // karşılık gelen kategori id'sini bul (sıra indexine göre)
    const katBtn = document.querySelectorAll('.prod-filter-btn')[idx + 1]; // +1 çünkü "Tümü" var
    if (katBtn) {
        const filterId = katBtn.dataset.filter;
        filterProds(filterId, katBtn);
    }
}

/* ══════════════════════════════════════════
   ÜRÜN FİLTRE
══════════════════════════════════════════ */
function filterProds(filterVal, btnEl) {
    // Buton aktif durumu
    document.querySelectorAll('.prod-filter-btn').forEach(b => b.classList.remove('active'));
    btnEl.classList.add('active');

    // Kart göster/gizle
    const cards = document.querySelectorAll('#prodGrid .prod-card');
    let anyVisible = false;

    cards.forEach(card => {
        if (filterVal === 'hepsi' || card.dataset.kat == filterVal) {
            card.style.display = '';
            anyVisible = true;
        } else {
            card.style.display = 'none';
        }
    });

    // Boş durum
    let emptyEl = document.querySelector('#prodGrid .prod-empty');
    if (!anyVisible) {
        if (!emptyEl) {
            emptyEl = document.createElement('div');
            emptyEl.className = 'prod-empty';
            emptyEl.innerHTML = '<i class="fas fa-gem"></i><p>Bu kategoride ürün bulunamadı.</p>';
            document.getElementById('prodGrid').appendChild(emptyEl);
        }
        emptyEl.style.display = '';
    } else if (emptyEl) {
        emptyEl.style.display = 'none';
    }

    // Kategori kartlarının aktif stilini güncelle (filtre tabından tıklandıysa)
    if (filterVal !== 'hepsi') {
        // ilgili kat kartını aktif yap
        const filterBtns = document.querySelectorAll('.prod-filter-btn');
        filterBtns.forEach((b, i) => {
            if (b.dataset.filter == filterVal) {
                const catCards = document.querySelectorAll('.cat-card');
                if (catCards[i - 1]) {
                    catCards.forEach(c => c.classList.remove('active-cat'));
                    catCards[i - 1].classList.add('active-cat');
                }
            }
        });
    } else {
        document.querySelectorAll('.cat-card').forEach(c => c.classList.remove('active-cat'));
    }
}

</script>

</body>
</html>