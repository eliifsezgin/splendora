<?php
/**
 * Splendora — Admin: ana sayfadaki "Instagram'da Splendora" galerisi.
 * Fotoğraf yükleme (çoklu), gönderi bağlantısı, açıklama, ürün eşleme, sıralama, gizleme, silme.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'instagram.php';
require_once 'iletisim_ayar.php';

$hatalar = [];
$mesajlar = ['yuklendi' => 'Fotoğraflar eklendi.', 'kaydedildi' => 'Değişiklikler kaydedildi.', 'silindi' => 'Fotoğraf silindi.', 'siralandi' => 'Sıra güncellendi.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $islem = $_POST['islem'] ?? '';
    $id = (int)($_POST['galeri_id'] ?? 0);

    if ($islem === 'yukle') {
        $dosyalar = [];
        foreach ((array)($_FILES['gorseller']['name'] ?? []) as $i => $ad) {
            if ($ad === '' || $ad === null) continue;
            $dosyalar[] = ['name' => $ad, 'type' => $_FILES['gorseller']['type'][$i], 'tmp_name' => $_FILES['gorseller']['tmp_name'][$i],
                           'error' => $_FILES['gorseller']['error'][$i], 'size' => $_FILES['gorseller']['size'][$i]];
        }
        $mevcut = (int)$db->query("SELECT COUNT(*) FROM instagram_galeri")->fetchColumn();
        if (!$dosyalar) $hatalar[] = 'Yüklenecek fotoğraf seçin.';
        elseif ($mevcut + count($dosyalar) > INSTAGRAM_MAKS) $hatalar[] = 'Galeride en fazla ' . INSTAGRAM_MAKS . ' fotoğraf olabilir (şu an ' . $mevcut . ').';
        else {
            // Yeni fotoğraflar en başa eklenir
            $ilk = (int)$db->query("SELECT COALESCE(MIN(sira), 0) FROM instagram_galeri")->fetchColumn();
            $ekle = $db->prepare("INSERT INTO instagram_galeri (gorsel, sira, aktif, tarih) VALUES (?, ?, 1, ?)");
            $eklenen = 0;
            foreach ($dosyalar as $d) {
                $y = gorsel_yukle($d);
                if ($y['hata'] !== '') { $hatalar[] = $d['name'] . ': ' . $y['hata']; continue; }
                $ekle->execute([$y['ad'], $ilk - count($dosyalar) + $eklenen, date('Y-m-d H:i:s')]);
                $eklenen++;
            }
            if ($eklenen && !$hatalar) { header('Location: instagram_galeri.php?m=yuklendi'); exit; }
        }
    } elseif ($islem === 'kaydet' && $id) {
        $link = instagram_gonderi_link((string)($_POST['link'] ?? ''));
        $aciklama = trim(preg_replace('/\s+/u', ' ', (string)($_POST['aciklama'] ?? '')));
        $urun_id = (int)($_POST['urun_id'] ?? 0);
        if ($link === null) $hatalar[] = 'Gönderi bağlantısı instagram.com adresi olmalı.';
        if (mb_strlen($aciklama) > 150) $hatalar[] = 'Açıklama en fazla 150 karakter olabilir.';
        if ($urun_id) {
            $v = $db->prepare("SELECT COUNT(*) FROM urunler WHERE urun_id = ?");
            $v->execute([$urun_id]);
            if (!$v->fetchColumn()) $hatalar[] = 'Seçilen ürün bulunamadı.';
        }
        if (!$hatalar) {
            $db->prepare("UPDATE instagram_galeri SET link = ?, aciklama = ?, urun_id = ?, aktif = ? WHERE galeri_id = ?")
               ->execute([$link ?: null, $aciklama !== '' ? $aciklama : null, $urun_id ?: null, ($_POST['aktif'] ?? '') === '1' ? 1 : 0, $id]);
            header('Location: instagram_galeri.php?m=kaydedildi#g' . $id); exit;
        }
    } elseif ($islem === 'sil' && $id) {
        $s = $db->prepare("SELECT gorsel FROM instagram_galeri WHERE galeri_id = ?");
        $s->execute([$id]);
        if (($g = $s->fetchColumn()) !== false) {
            $db->prepare("DELETE FROM instagram_galeri WHERE galeri_id = ?")->execute([$id]);
            gorsel_sil($g);
        }
        header('Location: instagram_galeri.php?m=silindi'); exit;
    } elseif (in_array($islem, ['yukari', 'asagi'], true) && $id) {
        // Sırayı 0..n olarak yeniden yazıp komşuyla yer değiştir
        $idler = array_map('intval', $db->query("SELECT galeri_id FROM instagram_galeri ORDER BY sira, galeri_id DESC")->fetchAll(PDO::FETCH_COLUMN));
        $i = array_search($id, $idler, true);
        $j = $islem === 'yukari' ? $i - 1 : $i + 1;
        if ($i !== false && isset($idler[$j])) { [$idler[$i], $idler[$j]] = [$idler[$j], $idler[$i]]; }
        $g = $db->prepare("UPDATE instagram_galeri SET sira = ? WHERE galeri_id = ?");
        $db->beginTransaction();
        foreach ($idler as $sira => $gid) $g->execute([$sira, $gid]);
        $db->commit();
        header('Location: instagram_galeri.php?m=siralandi#g' . $id); exit;
    }
}

$galeri = $db->query("SELECT g.*, u.urun_adi FROM instagram_galeri g LEFT JOIN urunler u ON u.urun_id = g.urun_id ORDER BY g.sira, g.galeri_id DESC")->fetchAll(PDO::FETCH_ASSOC);
$urunler = $db->query("SELECT urun_id, urun_adi FROM urunler ORDER BY urun_adi")->fetchAll(PDO::FETCH_KEY_PAIR);
$profil = iletisim_ayarlari($db)['instagram'];
$gorunen = count(array_filter($galeri, fn($g) => $g['aktif']));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Instagram Galerisi</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .uyari { border-radius: 12px; padding: 12px 14px; font-size: 13px; margin-bottom: 16px; }
        .uyari.hata { background: #fef2f2; color: #b23b3b; } .uyari.ok { background: #effaf4; color: #2f7a55; } .uyari.bilgi { background: #fbf3f1; color: #6b5052; }
        .uyari ul { margin: 0; padding-left: 18px; } .uyari a { color: inherit; font-weight: 600; }
        .yukle { background: var(--white); border: 1.5px dashed var(--rose-dark); border-radius: 18px; padding: 22px; display: flex; gap: 16px; align-items: center; flex-wrap: wrap; margin-bottom: 22px; }
        .yukle i.fa-instagram { font-size: 30px; color: var(--rose-dark); }
        .yukle div { flex: 1; min-width: 220px; font-size: 12px; color: var(--muted); line-height: 1.6; }
        .yukle strong { display: block; font-size: 14px; color: #2e2222; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 16px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; }
        .btn.ana { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .btn:hover { border-color: var(--rose-dark); }
        .izgara { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 16px; }
        .oge { background: var(--white); border: 1px solid var(--border); border-radius: 16px; overflow: hidden; display: flex; flex-direction: column; }
        .oge.gizli { opacity: .55; }
        .oge-foto { position: relative; aspect-ratio: 1; background: #f5eeec; }
        .oge-foto img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .oge-no { position: absolute; top: 8px; left: 8px; background: rgba(46,34,34,.75); color: #fff; font-size: 10px; font-weight: 600; padding: 3px 8px; border-radius: 10px; }
        .oge-no.vitrin { background: #4a2f2c; }
        .oge-sira { position: absolute; top: 8px; right: 8px; display: flex; gap: 4px; }
        .oge-sira button { width: 28px; height: 28px; border-radius: 8px; border: none; background: rgba(255,255,255,.92); color: #4a2f2c; cursor: pointer; }
        .oge-sira button:disabled { opacity: .35; cursor: default; }
        .oge form.duzen { padding: 12px; display: grid; gap: 8px; }
        .oge input[type=text], .oge select { width: 100%; padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px; font-family: inherit; font-size: 12px; background: #fff; box-sizing: border-box; }
        .oge-alt { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .oge-alt label { font-size: 12px; display: flex; align-items: center; gap: 6px; cursor: pointer; }
        .oge-alt label input { accent-color: var(--rose-dark); }
        .sil { border: none; background: none; color: var(--muted); cursor: pointer; font-size: 13px; padding: 0 12px 12px; text-align: right; }
        .sil:hover { color: var(--danger); }
        .bos { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 40px; text-align: center; color: var(--muted); font-size: 13px; }
    </style>
</head>
<body>
<?php $aktif_admin = 'instagram'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Instagram Galerisi</h1></div>
    <div class="content">
        <?php if (isset($mesajlar[$_GET['m'] ?? ''])): ?><div class="uyari ok"><i class="fas fa-check-circle"></i> <?= $mesajlar[$_GET['m']] ?></div><?php endif; ?>
        <?php if ($hatalar): ?><div class="uyari hata"><ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <?php if ($profil === ''): ?>
            <div class="uyari bilgi"><i class="fas fa-info-circle"></i> Instagram profil adresiniz girilmemiş; ana sayfadaki “Takip et” düğmesi için <a href="iletisim_ayarlari.php">İletişim &amp; Sosyal</a> sayfasından ekleyin.</div>
        <?php endif; ?>

        <form class="yukle" method="POST" enctype="multipart/form-data">
            <?= csrf_input() ?><input type="hidden" name="islem" value="yukle">
            <i class="fab fa-instagram"></i>
            <div><strong>Fotoğraf ekle</strong>Instagram'da paylaştığınız fotoğrafları yükleyin (birden fazla seçebilirsiniz; JPG, PNG, WEBP, en çok 5 MB).
                Ana sayfada ilk <?= INSTAGRAM_ANASAYFA_SAYI ?> görünür fotoğraf, kare olarak gösterilir.</div>
            <input type="file" name="gorseller[]" accept="image/jpeg,image/png,image/webp" multiple required>
            <button type="submit" class="btn ana"><i class="fas fa-upload"></i> Yükle</button>
        </form>

        <?php if (!$galeri): ?>
            <div class="bos"><i class="fab fa-instagram" style="font-size:30px;color:var(--rose-dark);display:block;margin-bottom:10px"></i>Henüz fotoğraf yok. Fotoğraf ekleyene kadar ana sayfada bu bölüm görünmez.</div>
        <?php else: ?>
            <p style="font-size:12px;color:var(--muted);margin:0 0 14px"><?= count($galeri) ?> fotoğraf · <?= $gorunen ?> görünür · ana sayfada ilk <?= min($gorunen, INSTAGRAM_ANASAYFA_SAYI) ?> tanesi</p>
            <div class="izgara">
                <?php $vitrin_sayac = 0; foreach ($galeri as $i => $g): $vitrinde = $g['aktif'] && ++$vitrin_sayac <= INSTAGRAM_ANASAYFA_SAYI; ?>
                    <div class="oge <?= $g['aktif'] ? '' : 'gizli' ?>" id="g<?= (int)$g['galeri_id'] ?>">
                        <div class="oge-foto">
                            <img src="uploads/<?= htmlspecialchars($g['gorsel']) ?>" alt="" loading="lazy">
                            <span class="oge-no <?= $vitrinde ? 'vitrin' : '' ?>"><?= $vitrinde ? 'Ana sayfada · ' . $vitrin_sayac : ($g['aktif'] ? 'Sırada bekliyor' : 'Gizli') ?></span>
                            <form class="oge-sira" method="POST">
                                <?= csrf_input() ?><input type="hidden" name="galeri_id" value="<?= (int)$g['galeri_id'] ?>">
                                <button type="submit" name="islem" value="yukari" title="Öne al" aria-label="Öne al" <?= $i === 0 ? 'disabled' : '' ?>><i class="fas fa-arrow-left"></i></button>
                                <button type="submit" name="islem" value="asagi" title="Geri al" aria-label="Geri al" <?= $i === count($galeri) - 1 ? 'disabled' : '' ?>><i class="fas fa-arrow-right"></i></button>
                            </form>
                        </div>
                        <form class="duzen" method="POST">
                            <?= csrf_input() ?><input type="hidden" name="islem" value="kaydet"><input type="hidden" name="galeri_id" value="<?= (int)$g['galeri_id'] ?>">
                            <input type="text" name="link" maxlength="255" placeholder="Gönderi bağlantısı (instagram.com/p/…)" value="<?= htmlspecialchars((string)$g['link']) ?>" aria-label="Gönderi bağlantısı">
                            <input type="text" name="aciklama" maxlength="150" placeholder="Kısa açıklama (isteğe bağlı)" value="<?= htmlspecialchars((string)$g['aciklama']) ?>" aria-label="Açıklama">
                            <select name="urun_id" aria-label="Fotoğraftaki ürün">
                                <option value="">Fotoğraftaki ürün (isteğe bağlı)</option>
                                <?php foreach ($urunler as $uid => $uad): ?><option value="<?= (int)$uid ?>" <?= (int)$g['urun_id'] === (int)$uid ? 'selected' : '' ?>><?= htmlspecialchars($uad) ?></option><?php endforeach; ?>
                            </select>
                            <div class="oge-alt">
                                <label><input type="checkbox" name="aktif" value="1" <?= $g['aktif'] ? 'checked' : '' ?>> Sitede göster</label>
                                <button type="submit" class="btn"><i class="fas fa-save"></i> Kaydet</button>
                            </div>
                        </form>
                        <form method="POST" onsubmit="return confirm('Bu fotoğraf silinsin mi?')" style="text-align:right">
                            <?= csrf_input() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="galeri_id" value="<?= (int)$g['galeri_id'] ?>">
                            <button type="submit" class="sil"><i class="fas fa-trash-alt"></i> Sil</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
