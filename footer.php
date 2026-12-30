<?php
/**
 * Vitrin sayfalarının ortak alt kısmı: alt bilgi, arama penceresi, sepet paneli,
 * bildirim ve assets/magaza.js. $db (baglan.php) tanımlı olmalıdır.
 */
require_once __DIR__ . '/iletisim_ayar.php';
$iletisim = isset($db) ? iletisim_ayarlari($db) : array_fill_keys(array_keys(ILETISIM_ALANLAR), '');
// WhatsApp: ürün sayfasında mesaja ürün adı ve bağlantısı eklenir
$wa_mesaj = '';
if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'urun.php' && !empty($urun['urun_adi'])) {
    $wa_mesaj = 'Merhaba, "' . $urun['urun_adi'] . '" hakkında bilgi almak istiyorum.'
        . (isset($_SERVER['HTTP_HOST']) ? ' http://' . $_SERVER['HTTP_HOST'] . '/urun.php?id=' . (int)$urun['urun_id'] : '');
}
$wa_link = whatsapp_link($iletisim, $wa_mesaj);
require_once __DIR__ . '/kargo.php';
$kargo_ayar = isset($db) ? kargo_ayarlari($db) : ['ucret' => 0.0, 'esik' => 0.0];

// Arama için satıştaki ürünlerin kısa listesi
$arama_urunleri = [];
if (isset($db)) {
    $arama_urunleri = $db->query("
        SELECT u.urun_id AS id, u.urun_adi AS adi, COALESCE(k.kategori_adi, '') AS kat, u.gorsel, u.stok, u.secenek_turu,
               CASE WHEN u.indirimli_fiyat > 0 AND u.indirimli_fiyat < u.fiyat THEN u.indirimli_fiyat ELSE u.fiyat END AS fiyat,
               u.fiyat AS liste_fiyat
        FROM urunler u LEFT JOIN kategoriler k ON u.kategori_id = k.kategori_id
        WHERE u.stok > 0
    ")->fetchAll(PDO::FETCH_ASSOC);
    // Sayılar JSON'a sayı olarak gitsin (sepete eklerken stok/fiyat hesabı için)
    $arama_urunleri = array_map(fn($u) => [
        'id' => (int)$u['id'], 'adi' => $u['adi'], 'kat' => $u['kat'], 'gorsel' => $u['gorsel'] ?? '',
        'stok' => (int)$u['stok'], 'fiyat' => (float)$u['fiyat'], 'liste_fiyat' => (float)$u['liste_fiyat'],
        'secenekli' => !empty($u['secenek_turu']),
    ], $arama_urunleri);
}
require_once __DIR__ . '/bulten_ayar.php';
?>
<section class="bulten-bant" aria-labelledby="bultenBaslik">
    <div class="bulten-metin">
        <h2 id="bultenBaslik">Işıltıdan ilk siz haberdar olun</h2>
        <p>Yeni koleksiyonlar, sınırlı üretim parçalar ve size özel kampanyalar — ayda birkaç e-posta, fazlası değil.</p>
    </div>
    <form class="bulten-form" id="bultenForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="text" name="web" class="bulten-tuzak" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="bulten-giris">
            <input type="email" name="email" required maxlength="150" placeholder="E-posta adresiniz" aria-label="E-posta adresiniz" autocomplete="email">
            <button type="submit">Katıl</button>
        </div>
        <label class="bulten-riza"><input type="checkbox" name="riza" value="1" required> <span><?= htmlspecialchars(BULTEN_RIZA_METNI) ?> <a href="yasal.php?belge=kvkk">Aydınlatma Metni</a></span></label>
        <div class="bulten-sonuc" id="bultenSonuc" role="status" aria-live="polite"></div>
    </form>
</section>
<footer id="iletisim">
    <div class="footer-left">
        <div class="socials">
            <?= sosyal_simgeler($iletisim) ?>
        </div>
        <div class="location">
            <i class="fas fa-map-marker-alt"></i>
            Adapazarı, Sakarya — Türkiye
        </div>
    </div>

    <nav class="footer-nav">
        <a href="anasayfa.php">Ana Sayfa</a>
        <a href="koleksiyon.php">Koleksiyonlar</a>
        <a href="hakkimizda.php">Hakkımızda</a>
        <a href="iletisim.php">İletişim</a>
        <a href="siparis_takip.php">Sipariş Takibi</a>
        <a href="olcu_rehberi.php">Ölçü Rehberi</a>
        <a href="hediye_ceki.php">Hediye Çeki</a>
        <a href="sss.php">S.S.S. &amp; Bakım</a>
    </nav>

    <div class="footer-cart">
        <i class="fas fa-shopping-bag cart-icon"></i>
        <button class="sepet-pill" onclick="openCart()">Sepetim</button>
    </div>
</footer>
<div class="footer-yasal">
    <nav aria-label="Yasal bilgiler">
        <a href="yasal.php?belge=mesafeli-satis">Mesafeli Satış Sözleşmesi</a>
        <a href="yasal.php?belge=on-bilgilendirme">Ön Bilgilendirme</a>
        <a href="yasal.php?belge=iade">İade ve Değişim</a>
        <a href="yasal.php?belge=kvkk">KVKK Aydınlatma Metni</a>
        <a href="yasal.php?belge=cerez">Çerez Politikası</a>
    </nav>
    <span>© <?= date('Y') ?> Splendora. Tüm hakları saklıdır.</span>
</div>

<!-- ÇEREZ BİLDİRİMİ (yalnızca zorunlu çerez kullanıldığı için bilgilendirme amaçlı) -->
<div class="cerez-bildirim" id="cerezBildirim" role="region" aria-label="Çerez bildirimi" hidden>
    <p><i class="fas fa-cookie-bite"></i> Sitemizde yalnızca sitenin çalışması için gerekli çerezler kullanılır; reklam veya takip çerezi yoktur.
        <a href="yasal.php?belge=cerez">Çerez Politikası</a></p>
    <button type="button" id="cerezTamam">Tamam</button>
</div>

<!-- ARAMA -->
<div class="search-overlay" id="searchOverlay">
    <div class="search-overlay-inner">
        <span class="search-overlay-title">Ne arıyorsunuz?</span>
        <div class="search-input-row">
            <i class="fas fa-search"></i>
            <input type="text" id="searchInput" placeholder="Kolye, yüzük, küpe..." aria-label="Ara">
            <button class="search-close" id="searchClose" aria-label="Kapat"><i class="fas fa-times"></i></button>
        </div>
        <div class="search-results" id="searchResults"></div>
    </div>
</div>

<!-- SEPETİM -->
<div class="cart-overlay" id="cartOverlay" onclick="closeCart()"></div>
<div class="cart-panel" id="cartPanel">
    <div class="cart-panel-header">
        <span class="cart-panel-title">Sepetim</span>
        <button class="cart-close-btn" onclick="closeCart()" aria-label="Kapat"><i class="fas fa-times"></i></button>
    </div>
    <div class="cart-items-wrap" id="cartItemsWrap"></div>
    <div class="cart-panel-footer" id="cartFooter" style="display:none;">
        <div class="cart-kargo" id="cartKargo"></div>
        <div class="cart-total-row">
            <span class="cart-total-label">Toplam</span>
            <span class="cart-total-price" id="cartTotalPrice">0,00 ₺</span>
        </div>
        <button class="btn-checkout" onclick="window.location.href='siparis.php'">
            <i class="fas fa-lock" style="margin-right:8px;font-size:10px;"></i>
            Siparişi Tamamla
        </button>
    </div>
</div>

<!-- FAVORİLERİM -->
<div class="cart-overlay" id="favOverlay" onclick="closeFav()"></div>
<div class="cart-panel" id="favPanel" aria-label="Favorilerim">
    <div class="cart-panel-header">
        <span class="cart-panel-title">Favorilerim</span>
        <button class="cart-close-btn" onclick="closeFav()" aria-label="Kapat"><i class="fas fa-times"></i></button>
    </div>
    <div class="cart-items-wrap" id="favItemsWrap"></div>
</div>

<?php if ($wa_link): ?>
<!-- WHATSAPP -->
<a class="wa-dugme" id="waDugme" href="<?= htmlspecialchars($wa_link) ?>" target="_blank" rel="noopener" aria-label="WhatsApp'tan yazın">
    <i class="fab fa-whatsapp"></i><span class="wa-yazi"><?= $wa_mesaj ? 'Bu ürünü sorun' : 'Bize yazın' ?></span>
</a>
<?php endif; ?>

<!-- BİLDİRİM -->
<div class="add-toast" id="addToast">
    <i class="fas fa-check" style="margin-right:8px;color:#7abf9a;"></i>
    <span>Ürün sepete eklendi</span>
</div>

<script>
window.SPLENDORA_KARGO = <?= json_encode($kargo_ayar) ?>;
window.SPLENDORA_URUNLER = <?= json_encode($arama_urunleri, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php if (!empty($_SESSION['uye_id'])): ?><script>window.SPLENDORA_UYE = <?= json_encode(['id' => (int)$_SESSION['uye_id'], 'csrf' => csrf_token()]) ?>;</script><?php endif; ?>
<script src="assets/magaza.js?v=2"></script>
