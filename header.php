<?php
/**
 * Vitrin sayfalarının ortak üst menüsü.
 * Kullanım: $aktif_sayfa = 'anasayfa' | 'hakkimizda' | 'iletisim' | ...; include 'header.php';
 * Sayfanın <head> bölümünde assets/magaza.css, sonunda footer.php olmalıdır.
 */
$aktif_sayfa = $aktif_sayfa ?? '';
if (isset($db) && $db instanceof PDO && http_response_code() === 200) {   // çerezsiz ziyaret sayacı; hata sayfayı etkilemez
    try {
        require_once __DIR__ . '/ziyaret_kaydi.php';
        ziyaret_kaydet($db, basename($_SERVER['SCRIPT_NAME'] ?? 'diger', '.php'), $istatistik_ek ?? []);
    } catch (Throwable $e) { error_log('Ziyaret kaydı: ' . $e->getMessage()); }
}
$uye_girisli = !empty($_SESSION['uye_id']);
$ust_menu = [
    'anasayfa'      => ['anasayfa.php', 'Ana Sayfa'],
    'kategoriler'   => ['anasayfa.php#kategoriler', 'Kategoriler'],
    'koleksiyonlar' => ['koleksiyon.php', 'Koleksiyonlar'],
    'hakkimizda'    => ['hakkimizda.php', 'Hakkımızda'],
    'iletisim'      => ['iletisim.php', 'İletişim'],
];
?>
<header>
    <button type="button" class="mobil-menu-btn" id="mobilMenuBtn" aria-label="Menüyü aç" aria-expanded="false" aria-controls="mobilMenu">
        <i class="fas fa-bars"></i>
    </button>
    <a href="anasayfa.php" class="logo"><img src="img/yeni/logo-hilal.png?v=5" alt="" class="logo-isaret" width="38" height="38">Splendora</a>
    <nav>
        <ul>
            <?php foreach ($ust_menu as $menu_anahtar => [$menu_link, $menu_ad]): ?>
                <li><a href="<?= $menu_link ?>" class="<?= $aktif_sayfa === $menu_anahtar ? 'aktif' : '' ?>"><?= $menu_ad ?></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <div class="header-right">
        <i class="fas fa-search" id="searchIconBtn" title="Ara" role="button" tabindex="0"></i>
        <a href="<?= $uye_girisli ? 'hesap.php' : 'uye_giris.php' ?>" class="hesap-ikon<?= $uye_girisli ? ' girisli' : '' ?>" title="<?= $uye_girisli ? 'Hesabım' : 'Giriş yap / Üye ol' ?>" aria-label="<?= $uye_girisli ? 'Hesabım' : 'Giriş yap / Üye ol' ?>"><i class="<?= $uye_girisli ? 'fas' : 'far' ?> fa-user"></i></a>
        <div class="cart-btn-wrap" id="favOpenBtn" title="Favorilerim" role="button" tabindex="0" aria-label="Favorilerim">
            <i class="far fa-heart"></i>
            <span class="cart-badge" id="favBadge">0</span>
        </div>
        <div class="cart-btn-wrap" id="cartOpenBtn" title="Sepetim" role="button" tabindex="0">
            <i class="fas fa-shopping-bag"></i>
            <span class="cart-badge" id="cartBadge">0</span>
        </div>
    </div>
</header>

<!-- MOBİL MENÜ (900px altında) -->
<div class="mobil-menu-perde" id="mobilMenuPerde"></div>
<aside class="mobil-menu" id="mobilMenu" aria-label="Site menüsü" aria-hidden="true">
    <div class="mobil-menu-ust">
        <span class="mobil-menu-logo"><img src="img/yeni/logo-hilal.png?v=5" alt="" width="30" height="30">Splendora</span>
        <button type="button" class="mobil-menu-kapat" id="mobilMenuKapat" aria-label="Menüyü kapat"><i class="fas fa-times"></i></button>
    </div>
    <nav class="mobil-menu-linkler">
        <?php foreach ($ust_menu as $menu_anahtar => [$menu_link, $menu_ad]): ?>
            <a href="<?= $menu_link ?>" class="<?= $aktif_sayfa === $menu_anahtar ? 'aktif' : '' ?>"><?= $menu_ad ?></a>
        <?php endforeach; ?>
        <a href="<?= $uye_girisli ? 'hesap.php' : 'uye_giris.php' ?>" class="<?= $aktif_sayfa === 'hesap' ? 'aktif' : '' ?>"><?= $uye_girisli ? 'Hesabım' : 'Giriş Yap / Üye Ol' ?></a>
        <a href="siparis_takip.php" class="<?= $aktif_sayfa === 'takip' ? 'aktif' : '' ?>">Sipariş Takibi</a>
        <a href="#" onclick="mobilMenuKapat(); openFav(); return false;">Favorilerim</a>
    </nav>
    <div class="mobil-menu-alt">
        <button type="button" class="mobil-menu-sepet" onclick="mobilMenuKapat(); openCart();">
            <i class="fas fa-shopping-bag"></i> Sepetim
        </button>
        <div class="mobil-menu-sosyal">
            <?php require_once __DIR__ . '/iletisim_ayar.php'; ?>
            <?= sosyal_simgeler(isset($db) ? iletisim_ayarlari($db) : array_fill_keys(array_keys(ILETISIM_ALANLAR), '')) ?>
        </div>
    </div>
</aside>
