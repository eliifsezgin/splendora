<?php
/**
 * Splendora — Admin: "stok gelince haber ver" talepleri.
 * Ürün/ölçü başına bekleyen kişiler; stoğa girenler en üstte. E-posta altyapısı kurulana kadar
 * "E-postayla haber ver" düğmesi bilgisayardaki e-posta programında toplu (gizli alıcılı) bir mesaj açar.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'stok_bildirim.php';
$otomatik = eposta_acik(eposta_ayarlari($db));

$sekme = ($_GET['sekme'] ?? '') === 'gecmis' ? 'gecmis' : 'bekleyen';
$mesaj = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $urun_id = (int)($_POST['urun_id'] ?? 0);
    $secenek_id = max(0, (int)($_POST['secenek_id'] ?? 0));
    if (($_POST['islem'] ?? '') === 'bildirildi') {
        $s = $db->prepare("UPDATE stok_talepleri SET bildirildi = ? WHERE urun_id = ? AND secenek_id = ? AND bildirildi IS NULL");
        $s->execute([date('Y-m-d H:i:s'), $urun_id, $secenek_id]);
        header('Location: stok_talepleri.php?isaretlendi=' . $s->rowCount());
        exit;
    }
    if (($_POST['islem'] ?? '') === 'gonder' && $otomatik) {
        [$g, $k] = stok_talepleri_gonder($db);
        header('Location: stok_talepleri.php?gonderildi=' . $g . '&kalan=' . $k);
        exit;
    }
    if (($_POST['islem'] ?? '') === 'sil') {
        $db->prepare("DELETE FROM stok_talepleri WHERE talep_id = ?")->execute([(int)($_POST['talep_id'] ?? 0)]);
        header('Location: stok_talepleri.php?silindi=1');
        exit;
    }
}
if (isset($_GET['isaretlendi'])) $mesaj = (int)$_GET['isaretlendi'] . ' talep "haber verildi" olarak işaretlendi.';
if (isset($_GET['silindi']))     $mesaj = 'Talep silindi.';
if (isset($_GET['gonderildi']))  $mesaj = (int)$_GET['gonderildi'] . ' kişiye e-posta gönderildi.' . ((int)($_GET['kalan'] ?? 0) > 0 ? ' ' . (int)$_GET['kalan'] . ' kişi kaldı (e-posta ayarlarını ve kayıtları kontrol edin ya da tekrar deneyin).' : '');
$hazir_bekleyen = $otomatik ? count(stok_bildirim_bekleyenler($db)) : 0;

// Bekleyen talepler: ürün + ölçü grubu
$gruplar = [];
$satirlar = $db->query("
    SELECT t.talep_id, t.urun_id, t.secenek_id, t.email, t.tarih, t.uye_id,
           u.urun_adi, u.gorsel, u.stok AS urun_stok, s.ad AS secenek_adi, s.stok AS secenek_stok
    FROM stok_talepleri t
    JOIN urunler u ON u.urun_id = t.urun_id
    LEFT JOIN urun_secenekleri s ON s.secenek_id = t.secenek_id
    WHERE t.bildirildi IS NULL
    ORDER BY t.tarih
")->fetchAll(PDO::FETCH_ASSOC);
foreach ($satirlar as $r) {
    $k = $r['urun_id'] . ':' . $r['secenek_id'];
    if (!isset($gruplar[$k])) {
        $stok = $r['secenek_id'] ? (int)$r['secenek_stok'] : (int)$r['urun_stok'];
        $gruplar[$k] = ['urun_id' => (int)$r['urun_id'], 'secenek_id' => (int)$r['secenek_id'], 'urun_adi' => $r['urun_adi'],
                        'secenek_adi' => $r['secenek_adi'], 'gorsel' => $r['gorsel'], 'stok' => $stok, 'kisiler' => []];
    }
    $gruplar[$k]['kisiler'][] = $r;
}
uasort($gruplar, fn($a, $b) => [($b['stok'] > 0), count($b['kisiler'])] <=> [($a['stok'] > 0), count($a['kisiler'])]);

$gecmis = $sekme === 'gecmis' ? $db->query("
    SELECT t.email, t.tarih, t.bildirildi, u.urun_adi, s.ad AS secenek_adi
    FROM stok_talepleri t JOIN urunler u ON u.urun_id = t.urun_id LEFT JOIN urun_secenekleri s ON s.secenek_id = t.secenek_id
    WHERE t.bildirildi IS NOT NULL ORDER BY t.bildirildi DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) : [];

/** E-posta programında açılacak toplu mesaj (alıcılar gizli: BCC) */
function haber_linki(array $g): string
{
    $ad = $g['urun_adi'] . ($g['secenek_adi'] ? ' (' . $g['secenek_adi'] . ')' : '');
    $link = (isset($_SERVER['HTTP_HOST']) ? 'http://' . $_SERVER['HTTP_HOST'] . '/' : '') . 'urun.php?id=' . $g['urun_id'];
    $govde = "Merhaba,\n\nHaber vermemizi istediğiniz $ad yeniden stoklarımızda!\nStoklar sınırlı; dilerseniz hemen inceleyebilirsiniz:\n$link\n\nSevgiyle,\nSplendora";
    return 'mailto:?bcc=' . rawurlencode(implode(',', array_column($g['kisiler'], 'email')))
         . '&subject=' . rawurlencode("$ad yeniden stokta! — Splendora") . '&body=' . rawurlencode($govde);
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Stok Talepleri</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .sekmeler { display: flex; gap: 6px; margin-bottom: 18px; }
        .sekmeler a { padding: 9px 18px; border-radius: 20px; text-decoration: none; font-size: 11px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); background: var(--white); border: 1px solid var(--border); }
        .sekmeler a.aktif { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .uyari { border-radius: 12px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; background: #f0f8f3; color: #2f7a55; }
        .bilgi { font-size: 12px; color: var(--muted); margin: 0 0 18px; line-height: 1.6; }
        .grup { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 18px 20px; margin-bottom: 14px; }
        .grup.hazir { border-color: #b9dcc6; box-shadow: 0 0 0 3px #eef8f2; }
        .grup-ust { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
        .grup-ust img, .grup-ust .yer { width: 54px; height: 54px; border-radius: 12px; object-fit: cover; background: #f5eeec; }
        .grup-ad { flex: 1; min-width: 200px; }
        .grup-ad strong { display: block; font-size: 14px; }
        .grup-ad small { font-size: 12px; color: var(--muted); }
        .rozet { font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; padding: 5px 10px; border-radius: 12px; }
        .rozet.var { background: #e8f5ee; color: #2f7a55; }
        .rozet.yok { background: #fef2f2; color: var(--danger); }
        .bekleyen { font-family: 'Playfair Display', serif; font-size: 22px; color: #4a2f2c; text-align: center; min-width: 70px; }
        .bekleyen small { display: block; font-family: 'Poppins', sans-serif; font-size: 10px; color: var(--muted); letter-spacing: 1px; text-transform: uppercase; }
        .islemler { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.ana { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .btn:hover { border-color: var(--rose-dark); }
        details { margin-top: 12px; font-size: 12px; }
        summary { cursor: pointer; color: var(--rose-dark); }
        .kisi { display: flex; align-items: center; gap: 10px; padding: 7px 0; border-bottom: 1px solid var(--border); }
        .kisi:last-child { border-bottom: none; }
        .kisi span { flex: 1; }
        .kisi small { color: var(--muted); }
        .kisi button { border: none; background: none; color: var(--muted); cursor: pointer; }
        .kisi button:hover { color: var(--danger); }
        .bos { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 40px; text-align: center; color: var(--muted); font-size: 13px; }
        table { width: 100%; border-collapse: collapse; background: var(--white); border-radius: 18px; overflow: hidden; font-size: 13px; }
        th, td { padding: 11px 14px; text-align: left; border-bottom: 1px solid var(--border); }
        th { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); }
    </style>
</head>
<body>
<?php $aktif_admin = 'talepler'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Stok Talepleri</h1></div>
    <div class="content">
        <nav class="sekmeler">
            <a href="stok_talepleri.php" class="<?= $sekme === 'bekleyen' ? 'aktif' : '' ?>">Bekleyen (<?= count($satirlar) ?>)</a>
            <a href="stok_talepleri.php?sekme=gecmis" class="<?= $sekme === 'gecmis' ? 'aktif' : '' ?>">Haber verilenler</a>
        </nav>
        <?php if ($mesaj): ?><div class="uyari"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($mesaj) ?></div><?php endif; ?>

        <?php if ($sekme === 'bekleyen'): ?>
            <?php if ($otomatik): ?>
                <p class="bilgi"><i class="fas fa-magic"></i> <strong>Otomatik bildirim açık.</strong> Bir ürünün stoğunu artırdığınızda (ürün düzenleme, toplu düzenleme ya da sipariş iptali) bekleyen herkese e-posta kendiliğinden gider ve talep “Haber verilenler” sekmesine geçer.</p>
                <?php if ($hazir_bekleyen): ?>
                    <form method="POST" class="bilgi" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
                        <?= csrf_input() ?><input type="hidden" name="islem" value="gonder">
                        <span>Stoğu gelmiş ama henüz haber verilmemiş <strong><?= $hazir_bekleyen ?></strong> kişi var.</span>
                        <button type="submit" class="btn ana"><i class="fas fa-paper-plane"></i> Şimdi gönder</button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
            <p class="bilgi">Tükenen ürünler için müşterilerin bıraktığı e-postalar. Ürün stoğa girince yeşil çerçeveyle en üste çıkar:
                "E-postayla haber ver" e-posta programınızda alıcıları gizli bir mesaj açar; gönderdikten sonra "Haber verildi" olarak işaretleyin.
                <a href="odeme_ayarlari.php" style="color:var(--rose-dark)">E-posta ayarlarını</a> girerseniz bu işlem otomatik olur.</p>
            <?php endif; ?>
            <?php if (!$gruplar): ?>
                <div class="bos"><i class="fas fa-bell" style="font-size:28px;color:var(--rose-dark);display:block;margin-bottom:10px"></i>Bekleyen talep yok.</div>
            <?php endif; ?>
            <?php foreach ($gruplar as $g): $hazir = $g['stok'] > 0; ?>
                <div class="grup <?= $hazir ? 'hazir' : '' ?>">
                    <div class="grup-ust">
                        <?php if ($g['gorsel']): ?><img src="uploads/<?= htmlspecialchars($g['gorsel']) ?>" alt=""><?php else: ?><span class="yer"></span><?php endif; ?>
                        <div class="grup-ad">
                            <strong><?= htmlspecialchars($g['urun_adi']) ?><?= $g['secenek_adi'] ? ' · ' . htmlspecialchars($g['secenek_adi']) : '' ?></strong>
                            <small>İlk talep: <?= date('d.m.Y', strtotime($g['kisiler'][0]['tarih'])) ?></small>
                        </div>
                        <span class="rozet <?= $hazir ? 'var' : 'yok' ?>"><?= $hazir ? 'Stoğa girdi · ' . $g['stok'] . ' adet' : 'Hâlâ tükendi' ?></span>
                        <div class="bekleyen"><?= count($g['kisiler']) ?><small>bekleyen</small></div>
                        <div class="islemler">
                            <a class="btn <?= $hazir ? 'ana' : '' ?>" href="<?= htmlspecialchars(haber_linki($g)) ?>"><i class="fas fa-envelope"></i> E-postayla haber ver</a>
                            <form method="POST" onsubmit="return confirm('Bu ürün için bekleyen <?= count($g['kisiler']) ?> kişi haber verildi olarak işaretlensin mi?')">
                                <?= csrf_input() ?>
                                <input type="hidden" name="islem" value="bildirildi">
                                <input type="hidden" name="urun_id" value="<?= $g['urun_id'] ?>">
                                <input type="hidden" name="secenek_id" value="<?= $g['secenek_id'] ?>">
                                <button type="submit" class="btn"><i class="fas fa-check"></i> Haber verildi</button>
                            </form>
                        </div>
                    </div>
                    <details>
                        <summary>Kişileri göster</summary>
                        <?php foreach ($g['kisiler'] as $k): ?>
                            <div class="kisi">
                                <span><?= htmlspecialchars($k['email']) ?><?= $k['uye_id'] ? ' <small>(üye)</small>' : '' ?></span>
                                <small><?= date('d.m.Y H:i', strtotime($k['tarih'])) ?></small>
                                <form method="POST" onsubmit="return confirm('Bu talep silinsin mi?')">
                                    <?= csrf_input() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="talep_id" value="<?= (int)$k['talep_id'] ?>">
                                    <button type="submit" title="Sil" aria-label="Talebi sil"><i class="fas fa-trash-alt"></i></button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </details>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <?php if (!$gecmis): ?>
                <div class="bos">Henüz haber verilen talep yok.</div>
            <?php else: ?>
                <table>
                    <tr><th>Ürün</th><th>E-posta</th><th>Talep</th><th>Haber verildi</th></tr>
                    <?php foreach ($gecmis as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars($r['urun_adi']) ?><?= $r['secenek_adi'] ? ' · ' . htmlspecialchars($r['secenek_adi']) : '' ?></td>
                            <td><?= htmlspecialchars($r['email']) ?></td>
                            <td><?= date('d.m.Y', strtotime($r['tarih'])) ?></td>
                            <td><?= date('d.m.Y H:i', strtotime($r['bildirildi'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
