<?php
/**
 * Splendora — Admin: ürün yorumları (onayla / gizle / sil)
 * Müşteri yorumları onaylanana kadar sitede görünmez.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'yardimci.php';
require_once 'yorum_foto.php';

$filtre = (($_GET['filtre'] ?? $_POST['filtre'] ?? 'bekleyen') === 'tumu') ? 'tumu' : 'bekleyen';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $id    = (int)($_POST['id'] ?? 0);
    $islem = $_POST['islem'] ?? '';
    if ($id > 0) {
        if ($islem === 'onayla' || $islem === 'gizle') {
            $db->prepare("UPDATE yorumlar SET onayli = ? WHERE yorum_id = ?")->execute([$islem === 'onayla' ? 1 : 0, $id]);
        } elseif ($islem === 'sil') {
            yorum_foto_sil($db, $id);
            $db->prepare("DELETE FROM yorumlar WHERE yorum_id = ?")->execute([$id]);
        } elseif ($islem === 'foto_sil') {
            yorum_foto_sil($db, $id);
        }
    }
    header('Location: yorumlar.php' . ($filtre === 'tumu' ? '?filtre=tumu' : ''));
    exit;
}

$bekleyen = (int)$db->query("SELECT COUNT(*) FROM yorumlar WHERE onayli = 0")->fetchColumn();
$toplam   = (int)$db->query("SELECT COUNT(*) FROM yorumlar")->fetchColumn();
$yorumlar = $db->query("
    SELECT y.*, u.urun_adi, u.gorsel
    FROM yorumlar y JOIN urunler u ON u.urun_id = y.urun_id
    " . ($filtre === 'bekleyen' ? "WHERE y.onayli = 0" : "") . "
    ORDER BY y.onayli ASC, y.yorum_id DESC
")->fetchAll(PDO::FETCH_ASSOC);
$fotolar = yorum_fotolari($db, array_column($yorumlar, 'yorum_id'));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Yorumlar</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .filtreler { display: flex; gap: 8px; margin-bottom: 22px; }
        .filtre {
            font-size: 11px; font-weight: 500; letter-spacing: 1px; text-transform: uppercase; padding: 7px 14px;
            border-radius: 20px; border: 1px solid var(--border); background: var(--white); color: var(--muted); text-decoration: none;
        }
        .filtre.active, .filtre:hover { background: var(--pink); color: var(--rose-dark); border-color: var(--rose); }

        .yorum {
            display: grid; grid-template-columns: 56px 1fr; gap: 16px;
            background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 18px 22px; margin-bottom: 12px;
        }
        .yorum.bekliyor { border-left: 4px solid var(--rose-dark); }
        .yorum img, .yorum .bos-gorsel { width: 56px; height: 56px; border-radius: 12px; object-fit: cover; background: var(--pink); }
        .ust { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .ust a { font-size: 12px; color: var(--muted); text-decoration: none; }
        .ust a:hover { color: var(--rose-dark); }
        .kim { font-size: 14px; font-weight: 600; }
        .yildizlar { color: #d4a840; font-size: 12px; letter-spacing: 1px; margin-left: 8px; }
        .tarih { font-size: 11px; color: var(--muted); }
        .durum { font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; padding: 3px 9px; border-radius: 6px; margin-left: 8px; }
        .durum.yayinda { background: #effaf4; color: #2f7a55; }
        .durum.bekliyor { background: var(--pink); color: var(--rose-dark); }
        .metin { font-size: 14px; line-height: 1.7; color: #444; margin-top: 8px; white-space: pre-line; overflow-wrap: anywhere; }
        .eylemler { display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap; }
        .eylemler form { display: inline; }
        .eylem {
            display: inline-flex; align-items: center; gap: 6px; font-family: inherit; font-size: 11px; font-weight: 500;
            padding: 7px 12px; border-radius: 9px; border: 1px solid var(--border); background: var(--white); color: var(--text); cursor: pointer;
        }
        .eylem:hover { border-color: var(--rose-dark); color: var(--rose-dark); background: var(--pink); }
        .eylem.birincil { background: var(--rose); border-color: var(--rose); color: #555; }
        .eylem.sil:hover { border-color: var(--danger); color: var(--danger); background: #fef2f2; }
        .yorum-fotolar { display: flex; gap: 8px; margin-top: 10px; flex-wrap: wrap; }
        .yorum-fotolar img { width: 84px !important; height: 84px !important; border-radius: 10px; object-fit: cover; border: 1px solid var(--border); }
        .bos { text-align: center; padding: 60px 20px; color: var(--muted); background: var(--white); border: 1px solid var(--border); border-radius: 18px; }
        .bos i { font-size: 32px; color: var(--rose); margin-bottom: 12px; display: block; }
    </style>
</head>
<body>

<?php $aktif_admin = 'yorumlar'; include 'admin_menu.php'; ?>

<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">Yorumlar</h1>
        <span class="stat-pill"><?= $bekleyen ?> onay bekliyor</span>
    </div>

    <div class="content">
        <div class="filtreler">
            <a href="yorumlar.php" class="filtre <?= $filtre === 'bekleyen' ? 'active' : '' ?>">Onay bekleyen <b><?= $bekleyen ?></b></a>
            <a href="yorumlar.php?filtre=tumu" class="filtre <?= $filtre === 'tumu' ? 'active' : '' ?>">Tümü <b><?= $toplam ?></b></a>
        </div>

        <?php if (!$yorumlar): ?>
            <div class="bos">
                <i class="fas fa-comment-dots"></i>
                <?= $filtre === 'bekleyen' ? 'Onay bekleyen yorum yok.' : 'Henüz yorum gelmedi.' ?>
            </div>
        <?php endif; ?>

        <?php foreach ($yorumlar as $y): ?>
            <div class="yorum <?= $y['onayli'] ? '' : 'bekliyor' ?>">
                <?php if (!empty($y['gorsel'])): ?>
                    <img src="uploads/<?= htmlspecialchars($y['gorsel']) ?>" alt="">
                <?php else: ?>
                    <div class="bos-gorsel"></div>
                <?php endif; ?>
                <div>
                    <div class="ust">
                        <div>
                            <span class="kim"><?= htmlspecialchars($y['ad']) ?></span>
                            <?= yildiz_html((float)$y['puan']) ?>
                            <span class="durum <?= $y['onayli'] ? 'yayinda' : 'bekliyor' ?>"><?= $y['onayli'] ? 'Yayında' : 'Onay bekliyor' ?></span>
                        </div>
                        <span class="tarih"><?= date('d.m.Y H:i', strtotime($y['tarih'])) ?></span>
                    </div>
                    <a href="urun.php?id=<?= (int)$y['urun_id'] ?>#yorumlar" target="_blank" style="font-size:12px;color:var(--muted)">
                        <?= htmlspecialchars($y['urun_adi']) ?> <i class="fas fa-external-link-alt" style="font-size:9px"></i>
                    </a>
                    <div class="metin"><?= htmlspecialchars($y['yorum']) ?></div>
                    <?php if (!empty($fotolar[$y['yorum_id']])): ?>
                        <div class="yorum-fotolar">
                            <?php foreach ($fotolar[$y['yorum_id']] as $ft): ?>
                                <a href="uploads/<?= htmlspecialchars($ft) ?>" target="_blank" rel="noopener"><img src="uploads/<?= htmlspecialchars($ft) ?>" alt="Müşteri fotoğrafı"></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="eylemler">
                        <form method="POST">
                            <?= csrf_input() ?>
                            <input type="hidden" name="id" value="<?= (int)$y['yorum_id'] ?>">
                            <input type="hidden" name="islem" value="<?= $y['onayli'] ? 'gizle' : 'onayla' ?>">
                            <input type="hidden" name="filtre" value="<?= $filtre ?>">
                            <button class="eylem <?= $y['onayli'] ? '' : 'birincil' ?>" type="submit">
                                <i class="fas <?= $y['onayli'] ? 'fa-eye-slash' : 'fa-check' ?>"></i>
                                <?= $y['onayli'] ? 'Yayından kaldır' : 'Onayla ve yayınla' ?>
                            </button>
                        </form>
                        <?php if (!empty($fotolar[$y['yorum_id']])): ?>
                            <form method="POST" onsubmit="return confirm('Bu yorumun fotoğrafları kalıcı olarak silinecek; yazısı kalacak. Emin misin?')">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= (int)$y['yorum_id'] ?>">
                                <input type="hidden" name="islem" value="foto_sil">
                                <input type="hidden" name="filtre" value="<?= $filtre ?>">
                                <button class="eylem sil" type="submit"><i class="fas fa-image"></i> Fotoğrafları kaldır</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" onsubmit="return confirm('Bu yorum kalıcı olarak silinecek. Emin misin?')">
                            <?= csrf_input() ?>
                            <input type="hidden" name="id" value="<?= (int)$y['yorum_id'] ?>">
                            <input type="hidden" name="islem" value="sil">
                            <input type="hidden" name="filtre" value="<?= $filtre ?>">
                            <button class="eylem sil" type="submit"><i class="fas fa-trash"></i> Sil</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>
