<?php
/**
 * Splendora — Admin: hediye çekleri
 * Ödeme bekleyen talepleri aktifleştir, elle çek oluştur, iptal et, kartı yazdır, satışı aç/kapat.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'hediye_ceki_ayar.php';

$tl = fn($t) => number_format((float)$t, 2, ',', '.') . ' ₺';
$filtre = in_array($_GET['filtre'] ?? '', ['bekleyen', 'aktif', 'tumu'], true) ? $_GET['filtre'] : 'bekleyen';
$yeni_form = ['tutar' => '', 'alici_ad' => '', 'gonderen_ad' => 'Splendora', 'mesaj' => '', 'yonetici_notu' => ''];
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $islem = $_POST['islem'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $sonuc = '';
    if ($islem === 'satis') {
        $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = 'hcek_aktif'")->execute();
        $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES ('hcek_aktif', ?, 'Hediye çeki satışı açık', 'hcek')")
           ->execute([($_POST['aktif'] ?? '') === '1' ? '1' : '0']);
        $sonuc = 'satis';
    } elseif ($islem === 'aktiflestir' && $id) {
        $sonuc = hcek_aktiflestir($db, $id) ? 'aktif' : 'degismedi';
        if ($sonuc === 'aktif') {   // satın alana kod sayfası bağlantısı (e-posta ayarları açıksa)
            require_once 'eposta_sablon.php';
            $q = $db->prepare("SELECT * FROM hediye_cekleri WHERE cek_id = ?");
            $q->execute([$id]);
            if ($c = $q->fetch(PDO::FETCH_ASSOC)) hediye_ceki_eposta($db, $c);
        }
    } elseif ($islem === 'iptal' && $id) {
        $q = $db->prepare("UPDATE hediye_cekleri SET durum = 'İptal' WHERE cek_id = ? AND durum <> 'İptal'");
        $q->execute([$id]);
        $sonuc = $q->rowCount() ? 'iptal' : 'degismedi';
    } elseif ($islem === 'olustur') {
        foreach ($yeni_form as $k => $_) $yeni_form[$k] = trim(str_replace("\r\n", "\n", (string)($_POST[$k] ?? '')));
        $tutar = str_replace(',', '.', str_replace([' ', '.'], '', $yeni_form['tutar']));
        if (!is_numeric($tutar) || (float)$tutar < 1 || (float)$tutar > HCEK_EN_COK * 5) $hatalar[] = 'Tutar 1 ile ' . number_format(HCEK_EN_COK * 5, 0, ',', '.') . ' TL arasında olmalı.';
        if (mb_strlen($yeni_form['alici_ad']) < 2 || mb_strlen($yeni_form['alici_ad']) > 60) $hatalar[] = 'Alıcının adını yazın (2-60 karakter).';
        if (mb_strlen($yeni_form['gonderen_ad']) < 2 || mb_strlen($yeni_form['gonderen_ad']) > 60) $hatalar[] = 'Gönderen adını yazın (2-60 karakter).';
        if (mb_strlen($yeni_form['mesaj']) > 250) $hatalar[] = 'Mesaj en fazla 250 karakter olabilir.';
        if (mb_strlen($yeni_form['yonetici_notu']) > 200) $hatalar[] = 'Not en fazla 200 karakter olabilir.';
        if (!$hatalar) {
            $simdi = date('Y-m-d H:i:s');
            $db->prepare("INSERT INTO hediye_cekleri (kod, erisim, tutar, bakiye, durum, alici_ad, gonderen_ad, mesaj, yonetici_notu, odeme_yontemi, olusturma, aktiflesme, son_kullanma)
                          VALUES (?, ?, ?, ?, 'Aktif', ?, ?, ?, ?, 'Panelden', ?, ?, ?)")
               ->execute([hcek_kod_uret($db), bin2hex(random_bytes(16)), round((float)$tutar, 2), round((float)$tutar, 2), $yeni_form['alici_ad'], $yeni_form['gonderen_ad'],
                          $yeni_form['mesaj'] !== '' ? $yeni_form['mesaj'] : null, $yeni_form['yonetici_notu'] !== '' ? $yeni_form['yonetici_notu'] : null,
                          $simdi, $simdi, date('Y-m-d', strtotime('+' . HCEK_GECERLILIK_AY . ' months'))]);
            header('Location: hediye_cekleri.php?filtre=aktif&sonuc=olustu#cek-' . $db->lastInsertId());
            exit;
        }
    }
    if (!$hatalar) {
        header('Location: hediye_cekleri.php?' . http_build_query(['filtre' => $_POST['filtre'] ?? $filtre, 'sonuc' => $sonuc]) . ($id ? "#cek-$id" : ''));
        exit;
    }
}

$satis_acik = hcek_acik($db);
$sayilar = ['bekleyen' => 0, 'aktif' => 0, 'tumu' => 0];
foreach ($db->query("SELECT durum, COUNT(*) FROM hediye_cekleri GROUP BY durum")->fetchAll(PDO::FETCH_KEY_PAIR) as $d => $n) {
    if ($d === 'Ödeme bekliyor') $sayilar['bekleyen'] = (int)$n;
    if ($d === 'Aktif') $sayilar['aktif'] = (int)$n;
    $sayilar['tumu'] += (int)$n;
}
$kosul = ['bekleyen' => "WHERE durum = 'Ödeme bekliyor'", 'aktif' => "WHERE durum = 'Aktif'", 'tumu' => ''][$filtre];
$cekler = $db->query("SELECT * FROM hediye_cekleri $kosul ORDER BY cek_id DESC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);
$hareketler = [];
if ($cekler) {
    $ids = array_column($cekler, 'cek_id');
    $q = $db->prepare("SELECT * FROM hediye_ceki_hareketleri WHERE cek_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY hareket_id");
    $q->execute($ids);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $h) $hareketler[$h['cek_id']][] = $h;
}
$aktif_bakiye = (float)$db->query("SELECT COALESCE(SUM(bakiye), 0) FROM hediye_cekleri WHERE durum = 'Aktif' AND (son_kullanma IS NULL OR son_kullanma >= '" . date('Y-m-d') . "')")->fetchColumn();
$site = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\');
$mesajlar = [
    'satis' => ['ok', 'Satış ayarı kaydedildi.'], 'aktif' => ['ok', 'Hediye çeki aktifleştirildi; müşteri kodu kendi sayfasında görebilir.'],
    'iptal' => ['ok', 'Hediye çeki iptal edildi.'], 'olustu' => ['ok', 'Hediye çeki oluşturuldu.'], 'degismedi' => ['hata', 'Değişiklik yapılmadı (durum zaten farklı).'],
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Hediye Çekleri</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .ust-izgara { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-bottom: 22px; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 20px 22px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 17px; margin: 0 0 6px; }
        .kart > p { font-size: 12px; color: var(--muted); margin: 0 0 12px; line-height: 1.6; }
        .anahtar { display: flex; align-items: center; gap: 10px; padding: 11px 14px; border: 1px solid var(--border); border-radius: 12px; cursor: pointer; font-size: 13px; }
        .anahtar:has(input:checked) { border-color: var(--rose-dark); background: var(--pink); }
        .anahtar input { width: 16px; height: 16px; accent-color: var(--rose-dark); }
        .alanlar { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .alanlar label { display: block; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 5px; }
        .alanlar input, .alanlar textarea { width: 100%; padding: 9px 11px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; box-sizing: border-box; }
        .alanlar .genis { grid-column: 1 / -1; }
        .alanlar textarea { min-height: 56px; resize: vertical; }
        .kaydet { padding: 10px 24px; border: none; border-radius: 12px; background: var(--rose); color: #555; cursor: pointer; font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; margin-top: 12px; }
        .kaydet:hover { background: var(--rose-dark); color: #fff; }
        .uyari { border-radius: 12px; padding: 12px 14px; font-size: 13px; margin-bottom: 16px; }
        .uyari.hata { background: #fef2f2; color: #b23b3b; } .uyari.ok { background: #effaf4; color: #2f7a55; }
        .ozet-satir { font-size: 13px; color: var(--muted); margin-top: 10px; }
        .ozet-satir strong { color: var(--text); }
        .filtreler { display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; }
        .filtre { font-size: 11px; font-weight: 500; letter-spacing: 1px; text-transform: uppercase; padding: 7px 14px; border-radius: 20px; border: 1px solid var(--border); background: var(--white); color: var(--muted); text-decoration: none; }
        .filtre.active, .filtre:hover { background: var(--pink); color: var(--rose-dark); border-color: var(--rose); }
        .cek { background: var(--white); border: 1px solid var(--border); border-radius: 16px; padding: 16px 20px; margin-bottom: 10px; scroll-margin-top: 80px; }
        .cek.bekliyor { border-left: 4px solid #e0b75a; }
        .cek:target { box-shadow: 0 0 0 3px rgba(201,162,168,.3); }
        .cek-ust { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; align-items: center; }
        .cek-kod { font-family: monospace; font-size: 15px; letter-spacing: 2px; font-weight: 600; }
        .cek-kod.gizli { color: var(--muted); font-weight: 400; }
        .rozet { font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; padding: 3px 9px; border-radius: 6px; margin-left: 8px; }
        .rozet.bekliyor { background: #fff4dc; color: #8a6420; } .rozet.aktif { background: #effaf4; color: #2f7a55; } .rozet.iptal, .rozet.doldu { background: #f3f3f3; color: #888; }
        .tutar { font-family: 'Playfair Display', serif; font-size: 18px; }
        .tutar small { font-family: inherit; font-size: 12px; color: var(--muted); }
        .cek-bilgi { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 6px 18px; font-size: 12.5px; color: #555; margin-top: 10px; }
        .cek-bilgi span { color: var(--muted); }
        .cek-bilgi a { color: var(--rose-dark); }
        .cek-mesaj { font-style: italic; font-size: 13px; color: #6b5052; margin-top: 8px; }
        .eylemler { display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap; }
        .eylemler form { display: inline; }
        .eylem { display: inline-flex; align-items: center; gap: 6px; font-family: inherit; font-size: 11px; font-weight: 500; padding: 7px 12px; border-radius: 9px; border: 1px solid var(--border); background: var(--white); color: var(--text); cursor: pointer; text-decoration: none; }
        .eylem:hover { border-color: var(--rose-dark); color: var(--rose-dark); background: var(--pink); }
        .eylem.birincil { background: var(--rose); border-color: var(--rose); color: #555; }
        .eylem.sil:hover { border-color: var(--danger); color: var(--danger); background: #fef2f2; }
        .hareketler { margin-top: 10px; font-size: 12px; color: #666; }
        .hareketler summary { cursor: pointer; color: var(--muted); }
        .hareketler li { margin: 3px 0; }
        .bos { text-align: center; padding: 50px 20px; color: var(--muted); background: var(--white); border: 1px solid var(--border); border-radius: 18px; }
        @media (max-width: 900px) { .ust-izgara, .alanlar { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'hcek'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Hediye Çekleri</h1><span class="stat-pill"><?= $sayilar['bekleyen'] ?> ödeme bekliyor</span></div>
    <div class="content">
        <?php $s = $mesajlar[$_GET['sonuc'] ?? ''] ?? null; if ($s): ?><div class="uyari <?= $s[0] ?>"><?= htmlspecialchars($s[1]) ?></div><?php endif; ?>
        <?php if ($hatalar): ?><div class="uyari hata"><?= htmlspecialchars(implode(' ', $hatalar)) ?></div><?php endif; ?>

        <div class="ust-izgara">
            <form class="kart" method="POST">
                <?= csrf_input() ?><input type="hidden" name="islem" value="satis">
                <h2><i class="fas fa-store" style="color:var(--rose-dark);font-size:14px"></i> Satış</h2>
                <p>Açıkken müşteriler <a href="hediye_ceki.php" target="_blank" style="color:var(--rose-dark)">Hediye Çeki</a> sayfasından Havale / EFT ile çek talep eder.
                   Ödemeyi aldığınızda aşağıdan <strong>Ödeme alındı</strong> deyin; kod müşterinin sayfasında görünür. Çekler aktifleştiği günden itibaren <?= HCEK_GECERLILIK_AY ?> ay geçerlidir.</p>
                <label class="anahtar"><input type="checkbox" name="aktif" value="1" <?= $satis_acik ? 'checked' : '' ?>> Hediye çeki satışı açık</label>
                <button class="kaydet" type="submit">Kaydet</button>
                <p class="ozet-satir">Kullanılmamış aktif bakiye: <strong><?= $tl($aktif_bakiye) ?></strong></p>
            </form>
            <form class="kart" method="POST">
                <?= csrf_input() ?><input type="hidden" name="islem" value="olustur">
                <h2><i class="fas fa-plus" style="color:var(--rose-dark);font-size:14px"></i> Elle hediye çeki oluştur</h2>
                <p>Mağazada satılan, çekilişte verilen ya da gönül alma amaçlı çekler için. Hemen aktif olur.</p>
                <div class="alanlar">
                    <div><label for="yTutar">Tutar (TL)</label><input id="yTutar" name="tutar" inputmode="decimal" required value="<?= htmlspecialchars($yeni_form['tutar']) ?>"></div>
                    <div><label for="yAlici">Kime</label><input id="yAlici" name="alici_ad" maxlength="60" required value="<?= htmlspecialchars($yeni_form['alici_ad']) ?>"></div>
                    <div><label for="yGonderen">Kimden</label><input id="yGonderen" name="gonderen_ad" maxlength="60" required value="<?= htmlspecialchars($yeni_form['gonderen_ad']) ?>"></div>
                    <div><label for="yNot">Not (yalnızca panelde)</label><input id="yNot" name="yonetici_notu" maxlength="200" value="<?= htmlspecialchars($yeni_form['yonetici_notu']) ?>"></div>
                    <div class="genis"><label for="yMesaj">Kart mesajı</label><textarea id="yMesaj" name="mesaj" maxlength="250"><?= htmlspecialchars($yeni_form['mesaj']) ?></textarea></div>
                </div>
                <button class="kaydet" type="submit">Oluştur</button>
            </form>
        </div>

        <div class="filtreler">
            <a href="?filtre=bekleyen" class="filtre <?= $filtre === 'bekleyen' ? 'active' : '' ?>">Ödeme bekleyen <b><?= $sayilar['bekleyen'] ?></b></a>
            <a href="?filtre=aktif" class="filtre <?= $filtre === 'aktif' ? 'active' : '' ?>">Aktif <b><?= $sayilar['aktif'] ?></b></a>
            <a href="?filtre=tumu" class="filtre <?= $filtre === 'tumu' ? 'active' : '' ?>">Tümü <b><?= $sayilar['tumu'] ?></b></a>
        </div>

        <?php if (!$cekler): ?>
            <div class="bos"><i class="fas fa-gift" style="font-size:28px;color:var(--rose);display:block;margin-bottom:10px"></i>
                <?= $filtre === 'bekleyen' ? 'Ödeme bekleyen hediye çeki yok.' : 'Bu listede hediye çeki yok.' ?></div>
        <?php endif; ?>

        <?php foreach ($cekler as $c):
            $doldu = $c['durum'] === 'Aktif' && $c['son_kullanma'] && $c['son_kullanma'] < date('Y-m-d');
            $rozet = $doldu ? ['doldu', 'Süresi doldu'] : (['Ödeme bekliyor' => ['bekliyor', 'Ödeme bekliyor'], 'Aktif' => ['aktif', 'Aktif'], 'İptal' => ['iptal', 'İptal']][$c['durum']] ?? ['iptal', $c['durum']]);
            $musteri_link = $site . '/hediye_ceki.php?t=' . $c['erisim'];
        ?>
            <div class="cek <?= $c['durum'] === 'Ödeme bekliyor' ? 'bekliyor' : '' ?>" id="cek-<?= (int)$c['cek_id'] ?>">
                <div class="cek-ust">
                    <div>
                        <span class="cek-kod <?= $c['durum'] === 'Aktif' ? '' : 'gizli' ?>"><?= htmlspecialchars(hcek_kod_yaz($c['kod'])) ?></span>
                        <span class="rozet <?= $rozet[0] ?>"><?= htmlspecialchars($rozet[1]) ?></span>
                    </div>
                    <div class="tutar"><?= $tl($c['tutar']) ?><?php if ($c['durum'] === 'Aktif'): ?> <small>· kalan <?= $tl($c['bakiye']) ?></small><?php endif; ?></div>
                </div>
                <div class="cek-bilgi">
                    <div><span>Kime / kimden:</span> <?= htmlspecialchars($c['alici_ad']) ?> · <?= htmlspecialchars($c['gonderen_ad']) ?></div>
                    <?php if ($c['email']): ?>
                        <div><span>Alan:</span> <?= htmlspecialchars($c['ad'] . ' ' . $c['soyad']) ?></div>
                        <div><span>İletişim:</span> <a href="mailto:<?= htmlspecialchars($c['email']) ?>"><?= htmlspecialchars($c['email']) ?></a> · <a href="tel:<?= htmlspecialchars($c['telefon']) ?>"><?= htmlspecialchars($c['telefon']) ?></a></div>
                    <?php endif; ?>
                    <div><span>Talep:</span> <?= date('d.m.Y H:i', strtotime($c['olusturma'])) ?> · <?= htmlspecialchars((string)$c['odeme_yontemi']) ?></div>
                    <?php if ($c['son_kullanma']): ?><div><span>Son kullanma:</span> <?= date('d.m.Y', strtotime($c['son_kullanma'])) ?></div><?php endif; ?>
                    <?php if ($c['yonetici_notu']): ?><div><span>Not:</span> <?= htmlspecialchars($c['yonetici_notu']) ?></div><?php endif; ?>
                </div>
                <?php if ($c['mesaj']): ?><div class="cek-mesaj">“<?= nl2br(htmlspecialchars($c['mesaj'])) ?>”</div><?php endif; ?>
                <div class="eylemler">
                    <?php if ($c['durum'] === 'Ödeme bekliyor'): ?>
                        <form method="POST" onsubmit="return confirm('<?= $tl($c['tutar']) ?> ödemeyi aldığınızı onaylıyor musunuz? Çek aktifleşecek.')">
                            <?= csrf_input() ?><input type="hidden" name="islem" value="aktiflestir"><input type="hidden" name="id" value="<?= (int)$c['cek_id'] ?>"><input type="hidden" name="filtre" value="<?= $filtre ?>">
                            <button class="eylem birincil" type="submit"><i class="fas fa-check"></i> Ödeme alındı — aktifleştir</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($c['durum'] === 'Aktif'): ?>
                        <a class="eylem" href="hediye_ceki_yazdir.php?id=<?= (int)$c['cek_id'] ?>" target="_blank"><i class="fas fa-print"></i> Kartı yazdır</a>
                    <?php endif; ?>
                    <?php if ($c['email']): ?>
                        <a class="eylem" href="mailto:<?= htmlspecialchars($c['email']) ?>?subject=<?= rawurlencode('Splendora hediye çekiniz') ?>&body=<?= rawurlencode("Merhaba {$c['ad']},\n\nHediye çekinizin durumunu ve kodunu şu sayfadan görebilirsiniz:\n$musteri_link\n\nSplendora") ?>"><i class="far fa-envelope"></i> E-posta yaz</a>
                    <?php endif; ?>
                    <button type="button" class="eylem" data-kopyala="<?= htmlspecialchars($musteri_link) ?>"><i class="fas fa-link"></i> Müşteri bağlantısını kopyala</button>
                    <?php if ($c['durum'] !== 'İptal'): ?>
                        <form method="POST" onsubmit="return confirm('Bu hediye çeki iptal edilecek ve kullanılamayacak. Emin misin?')">
                            <?= csrf_input() ?><input type="hidden" name="islem" value="iptal"><input type="hidden" name="id" value="<?= (int)$c['cek_id'] ?>"><input type="hidden" name="filtre" value="<?= $filtre ?>">
                            <button class="eylem sil" type="submit"><i class="fas fa-ban"></i> İptal et</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if (!empty($hareketler[$c['cek_id']])): ?>
                    <details class="hareketler"><summary><?= count($hareketler[$c['cek_id']]) ?> hareket</summary><ul>
                        <?php foreach ($hareketler[$c['cek_id']] as $h): ?>
                            <li><?= date('d.m.Y H:i', strtotime($h['tarih'])) ?> · <strong><?= ((float)$h['tutar'] > 0 ? '+' : '−') . $tl(abs((float)$h['tutar'])) ?></strong> · <?= htmlspecialchars($h['aciklama']) ?></li>
                        <?php endforeach; ?>
                    </ul></details>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<script>
document.querySelectorAll('[data-kopyala]').forEach(b => b.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(b.dataset.kopyala); b.innerHTML = '<i class="fas fa-check"></i> Kopyalandı'; }
    catch (e) { prompt('Bağlantıyı kopyalayın:', b.dataset.kopyala); }
}));
</script>
</body>
</html>
