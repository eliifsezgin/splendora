<?php
require 'guvenlik.php';
admin_kontrol();

// 1. Veritabanı bağlantısını dahil et
include 'baglan.php';

// 2. Veritabanından ürünleri çek — en son eklenenler önce (ORDER BY DESC)
//    Meydan Okuma: WHERE stok > 0 yerine tüm ürünler görünsün (admin sayfası)
$sorgu = $db->prepare("
    SELECT u.*, k.kategori_adi 
    FROM urunler u 
    LEFT JOIN kategoriler k ON u.kategori_id = k.kategori_id 
    ORDER BY u.urun_id DESC
");
$sorgu->execute();
$urunler = $sorgu->fetchAll(PDO::FETCH_ASSOC);

// Stok uyarıları (ölçü bazında); ?stok=az yalnızca uyarı verenleri gösterir
require_once 'stok_uyari.php';
$stok_uyari = array_column(stok_uyarilari($db), null, 'urun_id');
$stok_filtre = ($_GET['stok'] ?? '') === 'az';
$toplam_urun = count($urunler);
if ($stok_filtre) {
    $sira = array_flip(array_keys($stok_uyari));   // en kritik önce
    $urunler = array_values(array_filter($urunler, fn($u) => isset($stok_uyari[$u['urun_id']])));
    usort($urunler, fn($a, $b) => $sira[$a['urun_id']] <=> $sira[$b['urun_id']]);
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora - Ürün Listesi</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,600;1,400&family=Poppins:wght@300;400;500;600&display=swap');

        :root {
            --pink:      #fdf1f3;
            --rose:      #e8c4c7;
            --rose-dark: #c9a2a8;
            --border:    #ecdede;
            --text:      #2e2222;
            --muted:     #999;
            --bg:        #faf8f8;
            --white:     #ffffff;
            --danger:    #e07070;
            --success:   #7abf9a;
            --warn:      #d4a840;
            --sidebar-w: 220px;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--bg);
            color: var(--text);
            display: flex;
            min-height: 100vh;
        }

        /* ── SIDEBAR ─────────────────────────────── */
        .sidebar {
            width: var(--sidebar-w);
            background: var(--white);
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0; left: 0; bottom: 0;
            z-index: 100;
        }

        .sidebar-logo {
            padding: 28px 24px 22px;
            border-bottom: 1px solid var(--border);
        }

        .sidebar-logo span {
            font-family: 'Playfair Display', serif;
            font-size: 20px;
            letter-spacing: 5px;
            color: var(--rose-dark);
            text-transform: uppercase;
        }

        .sidebar-logo small {
            display: block;
            font-size: 10px;
            letter-spacing: 2px;
            color: var(--muted);
            margin-top: 3px;
            text-transform: uppercase;
        }

        .sidebar-nav { flex: 1; padding: 20px 0; }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 24px;
            font-size: 12px;
            font-weight: 500;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: var(--muted);
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            border-left: 3px solid transparent;
        }

        .nav-item i { font-size: 15px; width: 18px; }

        .nav-item.active {
            color: var(--rose-dark);
            background: var(--pink);
            border-left-color: var(--rose-dark);
            font-weight: 600;
        }

        .nav-item:hover:not(.active) {
            color: var(--rose-dark);
            background: var(--pink);
        }

        .sidebar-footer {
            padding: 18px 24px;
            border-top: 1px solid var(--border);
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 11px;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: var(--muted);
            text-decoration: none;
            transition: color 0.2s;
        }
        .logout-btn:hover { color: var(--danger); }

        /* ── MAIN ────────────────────────────────── */
        .main {
            margin-left: var(--sidebar-w);
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .topbar {
            background: var(--white);
            border-bottom: 1px solid var(--border);
            padding: 16px 36px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 50;
        }

        .topbar-title {
            font-family: 'Playfair Display', serif;
            font-size: 20px;
            font-weight: 400;
        }

        /* İçerik Alanı */
        .content { padding: 36px; }
        
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; gap: 14px; flex-wrap: wrap; }
        .stok-sekmeler { display: flex; gap: 8px; flex-wrap: wrap; }
        .stok-sekmeler a { font-size: 12px; padding: 8px 16px; border-radius: 20px; border: 1px solid var(--border); color: var(--muted); text-decoration: none; background: var(--white); }
        .stok-sekmeler a.aktif { background: var(--pink); color: var(--rose-dark); border-color: var(--rose-dark); font-weight: 600; }
        .stok-sekmeler a i { color: var(--warn); margin-right: 4px; }
        .olcu-uyari { color: #b5546a; font-size: 11px; }
        
        /* Butonlar */
        .btn-add { background: var(--rose-dark); color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: background 0.2s; }
        .btn-add:hover { background: #b89196; }

        /* Tablo */
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 4px 20px rgba(201,162,168,0.08); }
        th { background: var(--pink); padding: 15px; text-align: left; color: var(--rose-dark); font-weight: 600; font-size: 14px; text-transform: uppercase; letter-spacing: 1px; }
        td { padding: 15px; border-bottom: 1px solid var(--border); font-size: 14px; }
        
        /* Resim düzenlemesi */
        img { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; }
        
        .actions a,
        .actions button { margin-right: 10px; color: var(--rose-dark); text-decoration: none; font-size: 0.9rem; font-weight: bold; }
        .actions button { background: none; border: none; padding: 0; cursor: pointer; font-family: inherit; }
        .actions a:hover,
        .actions button:hover { color: var(--danger); }
        .inline-form { display: inline; }
        .bildirim { padding: 12px 16px; border-radius: 12px; font-size: 13px; margin-bottom: 16px; }
        .bildirim.ok   { background: #e8f5ee; color: #5a9e7a; border: 1px solid #c3dece; }
        .bildirim.hata { background: #fef2f2; color: var(--danger); border: 1px solid #f5c5c5; }

        @media (max-width: 900px) {
            .sidebar { display: none; }
            .main    { margin-left: 0; }
        }
    </style>
</head>
<body>

<?php $aktif_admin = 'liste'; include 'admin_menu.php'; ?>

<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">Ürün Listesi</h1>
    </div>

    <div class="content">
        <div class="header">
            <div class="stok-sekmeler">
                <a href="urun_listele.php" class="<?= $stok_filtre ? '' : 'aktif' ?>">Tümü (<?= $toplam_urun ?>)</a>
                <a href="urun_listele.php?stok=az" class="<?= $stok_filtre ? 'aktif' : '' ?>"><i class="fas fa-exclamation-triangle"></i> Stoğu azalan (<?= count($stok_uyari) ?>)</a>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap"><a href="toplu_duzenle.php" class="btn-add" style="background:#fff;color:var(--rose-dark);border:1px solid var(--rose-dark)"><i class="fas fa-table"></i> Toplu Fiyat/Stok Düzenle</a><a href="urun_ekle.php" class="btn-add">+ Yeni Ürün Ekle</a></div>
        </div>
        <?php if ($stok_filtre && !$urunler): ?>
            <p class="bildirim ok">Stoğu azalan ürün yok. Tüm ürünlerde (ve ölçülerinde) <?= AZ_STOK_SINIRI ?> adetten fazla stok var.</p>
        <?php endif; ?>

        <?php if (($_GET['mesaj'] ?? '') === 'silindi'): ?>
            <p class="bildirim ok">Ürün silindi.</p>
        <?php elseif (($_GET['mesaj'] ?? '') === 'siparisli'): ?>
            <p class="bildirim hata">Bu ürün siparişlerde geçtiği için silinemez. Satıştan kaldırmak için "Satıştan Kaldır"ı kullanın.</p>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>Görsel</th>
                    <th>ID</th>
                    <th>Ürün Adı</th>
                    <th>Kategori</th>
                    <th>Fiyat</th>
                    <th>Stok</th>
                    <th>İşlemler</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($urunler as $urun): ?>
                <tr>
                    <td><img src="uploads/<?php echo htmlspecialchars($urun['gorsel']); ?>" alt="Ürün Görseli" onerror="this.style.display='none'"></td>
                    <td><?php echo $urun['urun_id']; ?></td>
                    <td><?php echo htmlspecialchars($urun['urun_adi']); ?></td>
                    <td><?php echo htmlspecialchars($urun['kategori_adi'] ?? '-'); ?></td>
                    <td>
                        <?php if (!empty($urun['indirimli_fiyat']) && $urun['indirimli_fiyat'] > 0 && $urun['indirimli_fiyat'] < $urun['fiyat']): ?>
                            <del style="color:#b5a5a8"><?= number_format($urun['fiyat'], 2, ',', '.') ?> ₺</del><br>
                            <strong style="color:#b5546a"><?= number_format($urun['indirimli_fiyat'], 2, ',', '.') ?> ₺</strong>
                        <?php else: ?>
                            <?= number_format($urun['fiyat'], 2, ',', '.') ?> ₺
                        <?php endif; ?>
                    </td>
                    <td>
                        <span style="color:<?= $urun['stok'] > 3 ? '#7abf9a' : ($urun['stok'] > 0 ? '#d4a840' : '#e07070') ?>; font-weight:600;">
                            <?= $urun['stok'] > 0 ? (int)$urun['stok'] . ' adet' : '❌ Tükendi' ?>
                        </span>
                        <?php if (!empty($urun['secenek_turu'])): ?>
                            <br><small style="color:#999"><?= htmlspecialchars($urun['secenek_turu']) ?> bazında</small>
                            <?php if (!empty($stok_uyari[$urun['urun_id']]['eksikler']) && $urun['stok'] > 0): ?>
                                <br><small class="olcu-uyari"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars(stok_uyari_metni($stok_uyari[$urun['urun_id']])) ?></small>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="actions">
                        <a href="urun_ekle.php?id=<?= (int)$urun['urun_id'] ?>"><?= $urun['stok'] > 0 ? '✏️ Düzenle' : '✏️ Stok Ekle' ?></a>
                        <?php if ($urun['stok'] > 0): ?>
                        <form action="index.php" method="POST" class="inline-form"
                              onsubmit="return confirm('Stok 0 yapılacak ve ürün sitede görünmeyecek. Emin misin?')">
                            <?= csrf_input() ?>
                            <input type="hidden" name="islem" value="stok">
                            <input type="hidden" name="id" value="<?= (int)$urun['urun_id'] ?>">
                            <input type="hidden" name="val" value="0">
                            <input type="hidden" name="geri" value="urun_listele.php">
                            <button type="submit" title="Stoğu 0 yapar, ürün sitede görünmez">👁 Satıştan Kaldır</button>
                        </form>
                        <?php endif; ?>
                        <form action="sil.php" method="POST" class="inline-form"
                              onsubmit="return confirm('Bu ürünü silmek istediğine emin misin?')">
                            <?= csrf_input() ?>
                            <input type="hidden" name="id" value="<?= (int)$urun['urun_id'] ?>">
                            <input type="hidden" name="geri" value="urun_listele.php">
                            <button type="submit" style="color:#e07070">Sil</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>