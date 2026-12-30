<?php
/**
 * Admin panelinin ortak yan menüsü.
 * Kullanım: $aktif_admin = 'ozet' | 'urunler' | 'liste' | 'toplu' | 'ekle' | 'siparisler' | 'mesajlar' | 'yorumlar' | 'kuponlar' | 'kampanya' | 'hesap'; include 'admin_menu.php';
 * $db tanımlı olmalıdır. Yeni sipariş ve okunmamış mesaj sayıları rozet olarak gösterilir.
 */
$aktif_admin = $aktif_admin ?? '';

$menu_sayilar = ['siparisler' => 0, 'mesajlar' => 0, 'yorumlar' => 0, 'liste' => 0, 'talepler' => 0, 'hcek' => 0, 'iade' => 0];
require_once __DIR__ . '/stok_uyari.php';
try {
    $menu_sayilar['liste'] = stok_uyari_sayisi($db);
} catch (PDOException $e) { /* rozet gösterilmez */ }
try {
    // Stoğa girmiş ama bekleyenlerine henüz haber verilmemiş ürün/ölçü sayısı
    $menu_sayilar['talepler'] = (int)$db->query("SELECT COUNT(*) FROM (SELECT t.urun_id, t.secenek_id FROM stok_talepleri t
        JOIN urunler u ON u.urun_id = t.urun_id LEFT JOIN urun_secenekleri s ON s.secenek_id = t.secenek_id
        WHERE t.bildirildi IS NULL AND ((t.secenek_id = 0 AND u.stok > 0) OR (t.secenek_id > 0 AND s.stok > 0))
        GROUP BY t.urun_id, t.secenek_id) x")->fetchColumn();
} catch (PDOException $e) { /* tablo henüz yoksa rozet gösterilmez */ }
try {
    $menu_sayilar['siparisler'] = (int)$db->query("SELECT COUNT(*) FROM siparisler WHERE durum = 'Yeni'")->fetchColumn();
} catch (PDOException $e) { /* sütun henüz yoksa rozet gösterilmez */ }
try {
    $menu_sayilar['mesajlar'] = (int)$db->query("SELECT COUNT(*) FROM mesajlar WHERE okundu = 0")->fetchColumn();
} catch (PDOException $e) { /* tablo henüz yoksa rozet gösterilmez */ }
try {
    $menu_sayilar['hcek'] = (int)$db->query("SELECT COUNT(*) FROM hediye_cekleri WHERE durum = 'Ödeme bekliyor'")->fetchColumn();
} catch (PDOException $e) { /* tablo henüz yoksa rozet gösterilmez */ }
try {
    $menu_sayilar['iade'] = (int)$db->query("SELECT COUNT(*) FROM iade_talepleri WHERE durum = 'Bekliyor'")->fetchColumn();
} catch (PDOException $e) { /* tablo henüz yoksa rozet gösterilmez */ }
try {
    $menu_sayilar['yorumlar'] = (int)$db->query("SELECT COUNT(*) FROM yorumlar WHERE onayli = 0")->fetchColumn();
} catch (PDOException $e) { /* tablo henüz yoksa rozet gösterilmez */ }

$admin_menu = [
    'ozet'       => ['admin.php',        'fa-chart-pie',   'Özet'],
    'urunler'    => ['index.php',        'fa-gem',         'Ürün Yönetimi'],
    'liste'      => ['urun_listele.php', 'fa-list',        'Ürün Listesi'],
    'toplu'      => ['toplu_duzenle.php', 'fa-table',      'Toplu Düzenle'],
    'ekle'       => ['urun_ekle.php',    'fa-plus-circle', 'Ürün Ekle'],
    'siparisler' => ['siparisler.php',   'fa-receipt',     'Siparişler'],
    'iade'       => ['iade_talepleri.php', 'fa-undo-alt',    'İade / Değişim'],
    'musteriler' => ['musteriler.php',   'fa-users',        'Müşteriler'],
    'istatistik' => ['istatistikler.php', 'fa-chart-bar',   'İstatistikler'],
    'rapor'      => ['satis_raporu.php', 'fa-chart-line',  'Satış Raporu'],
    'mesajlar'   => ['mesajlar.php',     'fa-envelope',    'Mesajlar'],
    'yorumlar'   => ['yorumlar.php',     'fa-comment-dots', 'Yorumlar'],
    'talepler'   => ['stok_talepleri.php', 'fa-bell',       'Stok Talepleri'],
    'kuponlar'   => ['kuponlar.php',     'fa-ticket-alt',   'Kuponlar'],
    'hcek'       => ['hediye_cekleri.php', 'fa-gift',       'Hediye Çekleri'],
    'odeme'      => ['odeme_ayarlari.php', 'fa-credit-card', 'Ödeme ve E-posta'],
    'bulten'     => ['bulten_aboneleri.php', 'fa-envelope-open-text', 'E-bülten'],
    'kampanya'   => ['kampanya.php',     'fa-bullhorn',     'Kampanya Alanı'],
    'instagram'  => ['instagram_galeri.php', 'fab fa-instagram', 'Instagram Galerisi'],
    'set'        => ['set_indirimi.php', 'fa-layer-group',  'Set İndirimi'],
    'hediye'     => ['hediye_paketi.php', 'fa-sliders-h',   'Sipariş Ayarları'],
    'iletisim'   => ['iletisim_ayarlari.php', 'fa-address-book', 'İletişim & Sosyal'],
    'yedek'      => ['yedek.php',        'fa-download',     'Yedek İndir'],
];
?>
<style>
    .nav-item .menu-rozet {
        margin-left: auto; background: var(--rose-dark, #c9a2a8); color: #fff; font-size: 10px; font-weight: 600;
        min-width: 20px; height: 20px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center;
        padding: 0 6px; letter-spacing: 0;
    }
    .nav-item .menu-rozet.stok { background: #f3e2b8; color: #8a6a14; }
    .sidebar-kullanici { display: block; font-size: 10px; color: var(--muted, #999); margin-bottom: 10px; word-break: break-all; text-decoration: none; }
    .sidebar-kullanici:hover, .sidebar-kullanici.aktif { color: var(--rose-dark, #c9a2a8); }

    /* Telefonda yan menü soldan açılır (sayfaların kendi "display:none" kuralını geçersiz kılar) */
    .admin-menu-btn, .admin-menu-perde { display: none; }
    @media (max-width: 900px) {
        .sidebar {
            display: flex !important; width: min(260px, 84vw) !important; z-index: 3000 !important;
            transform: translateX(-100%); transition: transform .3s cubic-bezier(.4, 0, .2, 1);
            box-shadow: 8px 0 30px rgba(46, 34, 34, .12);
        }
        .sidebar.acik { transform: translateX(0); }
        .main { margin-left: 0 !important; }
        .topbar { padding-left: 64px !important; }
        .admin-menu-btn {
            display: flex; align-items: center; justify-content: center; position: fixed; top: 15px; left: 14px; z-index: 2900;
            width: 40px; height: 40px; border-radius: 12px; border: 1px solid var(--border, #ecdede); background: var(--white, #fff);
            color: var(--rose-dark, #c9a2a8); font-size: 16px; cursor: pointer;
        }
        .admin-menu-perde {
            display: block; position: fixed; inset: 0; z-index: 2950; background: rgba(46, 34, 34, .35);
            opacity: 0; pointer-events: none; transition: opacity .3s;
        }
        .admin-menu-perde.acik { opacity: 1; pointer-events: auto; }
    }
</style>
<button type="button" class="admin-menu-btn" id="adminMenuBtn" aria-label="Menüyü aç" aria-expanded="false">
    <i class="fas fa-bars"></i>
    <?php if (array_sum(array_diff_key($menu_sayilar, ['liste' => 0]))): ?>
        <span style="position:absolute;top:-4px;right:-4px;width:10px;height:10px;border-radius:50%;background:var(--rose-dark,#c9a2a8);border:2px solid #fff"></span>
    <?php endif; ?>
</button>
<div class="admin-menu-perde" id="adminMenuPerde"></div>
<aside class="sidebar" id="adminSidebar">
    <div class="sidebar-logo">
        <span>Splendora</span>
        <small>Admin Paneli</small>
    </div>
    <nav class="sidebar-nav">
        <?php foreach ($admin_menu as $menu_anahtar => [$menu_link, $menu_ikon, $menu_ad]): ?>
            <a href="<?= $menu_link ?>" class="nav-item <?= $aktif_admin === $menu_anahtar ? 'active' : '' ?>">
                <i class="<?= str_starts_with($menu_ikon, 'fab ') ? $menu_ikon : 'fas ' . $menu_ikon ?>"></i> <?= $menu_ad ?>
                <?php if (!empty($menu_sayilar[$menu_anahtar])): ?>
                    <span class="menu-rozet<?= $menu_anahtar === 'liste' ? ' stok' : '' ?>"<?= $menu_anahtar === 'liste' ? ' title="Stoğu azalan veya tükenen ürün"' : ($menu_anahtar === 'talepler' ? ' title="Stoğa giren, haber bekleyen ürün"' : '') ?>><?= (int)$menu_sayilar[$menu_anahtar] ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
        <?php if (!empty($_SESSION['admin_email'])): ?>
            <a href="hesabim.php" class="sidebar-kullanici <?= $aktif_admin === 'hesap' ? 'aktif' : '' ?>" title="Hesabım / şifre değiştir"><i class="fas fa-user-circle"></i> <?= htmlspecialchars($_SESSION['admin_email']) ?> <i class="fas fa-cog" style="margin-left:4px"></i></a>
        <?php endif; ?>
        <a href="logout.php" class="logout-btn">
            <i class="fas fa-sign-out-alt"></i> Çıkış Yap
        </a>
    </div>
</aside>
<script>
(function () {
    const menu = document.getElementById('adminSidebar');
    const perde = document.getElementById('adminMenuPerde');
    const btn = document.getElementById('adminMenuBtn');
    const ac = acik => {
        menu.classList.toggle('acik', acik);
        perde.classList.toggle('acik', acik);
        btn.setAttribute('aria-expanded', acik ? 'true' : 'false');
    };
    btn.addEventListener('click', () => ac(true));
    perde.addEventListener('click', () => ac(false));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') ac(false); });
    window.matchMedia('(min-width: 901px)').addEventListener('change', e => { if (e.matches) ac(false); });
})();
</script>
