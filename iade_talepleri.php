<?php
/**
 * Splendora — Admin: iade / değişim talepleri.
 * Akış: Bekliyor → Onaylandı (müşteri ürünü gönderir) → Tamamlandı   ya da   Bekliyor/Onaylandı → Reddedildi.
 * İade tamamlanırken ürünler isteğe bağlı olarak stoğa geri eklenir. Para iadesini siz yaparsınız
 * (kartla ödemede iyzico panelinden, diğerlerinde müşterinin yazdığı IBAN'a); bu sayfa yalnızca kaydı tutar.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'yardimci.php';
require_once 'iade.php';
require_once 'secenek.php';
require_once 'eposta.php';
require_once 'eposta_sablon.php';

$filtre = in_array($_GET['durum'] ?? '', IADE_DURUMLARI, true) ? $_GET['durum'] : '';
$secili = (int)($_GET['id'] ?? 0);

$mesajlar = [
    'onay' => ['', 'Talep onaylandı; müşteriye bilgi verildi.'],
    'red' => ['', 'Talep reddedildi; müşteriye bilgi verildi.'],
    'tamam' => ['', 'Talep tamamlandı.'],
    'stok' => ['', 'Talep tamamlandı ve ürünler stoğa geri eklendi.'],
    'not_gerekli' => ['hata', 'Reddederken müşteriye bir açıklama yazın.'],
    'durum_degisti' => ['hata', 'Talebin durumu bu arada değişmiş; sayfa yenilendi.'],
];
$mesaj = $mesajlar[$_GET['m'] ?? ''] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $id = (int)($_POST['talep_id'] ?? 0);
    $islem = $_POST['islem'] ?? '';
    $not = trim(str_replace("\r\n", "\n", mb_substr((string)($_POST['yonetici_notu'] ?? ''), 0, 1000)));
    $gecis = ['onayla' => [['Bekliyor'], 'Onaylandı', 'onay'], 'reddet' => [['Bekliyor', 'Onaylandı'], 'Reddedildi', 'red'], 'tamamla' => [['Onaylandı'], 'Tamamlandı', 'tamam']][$islem] ?? null;
    if ($gecis) {
        [$izinli, $yeni, $kod] = $gecis;
        if ($islem === 'reddet' && $not === '') { header("Location: iade_talepleri.php?id=$id&m=not_gerekli"); exit; }
        $db->beginTransaction();
        $yer = implode(',', array_fill(0, count($izinli), '?'));
        $u = $db->prepare("UPDATE iade_talepleri SET durum = ?, yonetici_notu = ?, guncelleme = ? WHERE talep_id = ? AND durum IN ($yer)");
        $u->execute(array_merge([$yeni, $not !== '' ? $not : null, date('Y-m-d H:i:s'), $id], $izinli));
        if ($u->rowCount() !== 1) { $db->rollBack(); header("Location: iade_talepleri.php?id=$id&m=durum_degisti"); exit; }
        $stoga = false;
        if ($islem === 'tamamla' && ($_POST['stoga_ekle'] ?? '') === '1') {
            foreach (iade_kalemleri($db, $id) as $k) {
                if (!$k['urun_id']) continue;   // ürün silinmiş
                if (!empty($k['secenek_id'])) {
                    $db->prepare("UPDATE urun_secenekleri SET stok = stok + ? WHERE secenek_id = ? AND urun_id = ?")->execute([$k['adet'], $k['secenek_id'], $k['urun_id']]);
                }
                $db->prepare("UPDATE urunler SET stok = stok + ? WHERE urun_id = ?")->execute([$k['adet'], $k['urun_id']]);
                urun_stogunu_esitle($db, (int)$k['urun_id']);
            }
            $db->prepare("UPDATE iade_talepleri SET stok_iade = 1 WHERE talep_id = ?")->execute([$id]);
            $stoga = true;
        }
        $db->commit();
        if (eposta_acik(eposta_ayarlari($db))) iade_eposta($db, $id);
        if ($stoga) {
            $kod = 'stok';
            try { require_once 'stok_bildirim.php'; stok_talepleri_gonder($db); } catch (Throwable $x) { error_log('Stok bildirimi: ' . $x->getMessage()); }
        }
        header("Location: iade_talepleri.php?id=$id&m=$kod");
        exit;
    }
}

$sayilar = array_fill_keys(IADE_DURUMLARI, 0);
foreach ($db->query("SELECT durum, COUNT(*) FROM iade_talepleri GROUP BY durum")->fetchAll(PDO::FETCH_KEY_PAIR) as $d => $n) $sayilar[$d] = (int)$n;

$taban = "SELECT t.*, s.toplam_tutar, s.odeme_yontemi, s.odeme_durumu, s.siparis_tarihi, m.ad, m.soyad, m.email, m.telefon
        FROM iade_talepleri t JOIN siparisler s ON s.siparis_id = t.siparis_id JOIN musteriler m ON m.musteri_id = s.musteri_id";
$sql = $taban;
$p = [];
if ($filtre !== '') { $sql .= " WHERE t.durum = ?"; $p[] = $filtre; }
$sql .= " ORDER BY CASE t.durum WHEN 'Bekliyor' THEN 0 WHEN 'Onaylandı' THEN 1 ELSE 2 END, t.talep_id DESC LIMIT 200";
$q = $db->prepare($sql);
$q->execute($p);
$talepler = $q->fetchAll(PDO::FETCH_ASSOC);
if ($secili && !in_array($secili, array_map('intval', array_column($talepler, 'talep_id')), true)) {
    $q = $db->prepare($taban . " WHERE t.talep_id = ?");
    $q->execute([$secili]);
    if ($ek = $q->fetch(PDO::FETCH_ASSOC)) array_unshift($talepler, $ek);
}
$kalem_cache = [];
foreach ($talepler as $t) $kalem_cache[$t['talep_id']] = iade_kalemleri($db, (int)$t['talep_id']);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | İade / Değişim</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .uyari { border-radius: 12px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; background: #f0f8f3; color: #2f7a55; }
        .uyari.hata { background: #fef2f2; color: var(--danger); }
        .bilgi { font-size: 12px; color: var(--muted); margin: 0 0 18px; line-height: 1.7; background: var(--white); border: 1px solid var(--border); border-radius: 14px; padding: 14px 18px; }
        .bilgi strong { color: #4a2f2c; }
        .sekmeler { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 16px; }
        .sekmeler a { padding: 9px 16px; border-radius: 20px; text-decoration: none; font-size: 11px; font-weight: 600; letter-spacing: 1px; color: var(--muted); background: var(--white); border: 1px solid var(--border); }
        .sekmeler a.aktif { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .talep { background: var(--white); border: 1px solid var(--border); border-radius: 18px; margin-bottom: 12px; overflow: hidden; }
        .talep.secili { border-color: var(--rose-dark); box-shadow: 0 0 0 3px rgba(201,162,168,.15); }
        .talep summary { display: grid; grid-template-columns: 90px 1fr auto auto; gap: 14px; align-items: center; padding: 16px 20px; cursor: pointer; list-style: none; font-size: 13px; }
        .talep summary::-webkit-details-marker { display: none; }
        .talep summary small { display: block; color: var(--muted); font-size: 11px; margin-top: 2px; }
        .tur { font-family: 'Playfair Display', serif; font-size: 16px; color: #4a2f2c; }
        .rozet { font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; padding: 5px 10px; border-radius: 12px; }
        .rozet.bekliyor { background: #fdf3e1; color: #9a6b13; } .rozet.onay { background: #e9f1fb; color: #2f5f9a; }
        .rozet.red { background: #fbeaea; color: #a94442; } .rozet.tamam { background: #e8f5ee; color: #2f7a55; }
        .detay { padding: 4px 20px 20px; display: grid; grid-template-columns: 1.2fr 1fr; gap: 24px; border-top: 1px solid var(--border); }
        .detay h4 { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin: 16px 0 6px; font-weight: 600; }
        .detay p { font-size: 13px; margin: 0; line-height: 1.6; }
        .kalem { display: flex; gap: 10px; align-items: center; font-size: 13px; padding: 6px 0; }
        .kalem img, .kalem .yer { width: 40px; height: 40px; border-radius: 10px; object-fit: cover; background: #f6eeee; }
        .iban { font-family: monospace; font-size: 14px; letter-spacing: 1px; background: #faf6f5; padding: 8px 10px; border-radius: 8px; display: inline-block; }
        .islem textarea { width: 100%; min-height: 70px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; margin-bottom: 10px; box-sizing: border-box; }
        .islem .dugmeler { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.ana { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .btn.red { color: var(--danger); }
        .islem label.kutu { display: flex; gap: 8px; align-items: center; font-size: 12px; margin-bottom: 10px; color: #4a2f2c; }
        .bos { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 40px; text-align: center; color: var(--muted); font-size: 13px; }
        @media (max-width: 860px) { .detay { grid-template-columns: 1fr; } .talep summary { grid-template-columns: 1fr auto; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'iade'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">İade / Değişim Talepleri</h1></div>
    <div class="content">
        <?php if ($mesaj): ?><div class="uyari <?= $mesaj[0] ?>"><?= htmlspecialchars($mesaj[1]) ?></div><?php endif; ?>
        <p class="bilgi"><i class="fas fa-info-circle"></i> Müşteriler teslimden sonraki <strong><?= IADE_SURE_GUN ?> gün</strong> içinde Hesabım ya da Sipariş Takibi sayfasından talep açar.
            <strong>Onaylayınca</strong> müşteri ürünü gönderir; ürün size ulaşıp kontrol edildikten sonra parayı iade edin ve talebi <strong>Tamamlandı</strong> yapın.
            Para iadesini bu sayfa yapmaz: kartla ödemede iyzico panelinden, diğerlerinde müşterinin yazdığı IBAN'a siz gönderirsiniz.
            <?= eposta_acik(eposta_ayarlari($db)) ? 'Her adımda müşteriye e-posta gider.' : 'E-posta ayarları kapalı olduğu için müşteriye otomatik bilgi gitmez; durumu sipariş sayfasında görür.' ?></p>

        <nav class="sekmeler">
            <a href="iade_talepleri.php" class="<?= $filtre === '' ? 'aktif' : '' ?>">Tümü (<?= array_sum($sayilar) ?>)</a>
            <?php foreach (IADE_DURUMLARI as $d): ?>
                <a href="iade_talepleri.php?durum=<?= urlencode($d) ?>" class="<?= $filtre === $d ? 'aktif' : '' ?>"><?= $d ?> (<?= $sayilar[$d] ?>)</a>
            <?php endforeach; ?>
        </nav>

        <?php if (!$talepler): ?>
            <div class="bos"><i class="fas fa-undo-alt" style="font-size:28px;color:var(--rose-dark);display:block;margin-bottom:10px"></i>Henüz talep yok.</div>
        <?php endif; ?>

        <?php foreach ($talepler as $t): $tid = (int)$t['talep_id']; $kart = ($t['odeme_durumu'] ?? '') === 'Ödendi';
            $tutar = array_sum(array_map(fn($k) => $k['adet'] * $k['birim_fiyat'], $kalem_cache[$tid])); ?>
            <details class="talep <?= $secili === $tid ? 'secili' : '' ?>" id="talep-<?= $tid ?>" <?= $secili === $tid || ($secili === 0 && $t['durum'] === 'Bekliyor') ? 'open' : '' ?>>
                <summary>
                    <span class="tur"><?= htmlspecialchars($t['tur']) ?></span>
                    <span><strong>Sipariş #<?= (int)$t['siparis_id'] ?></strong> · <?= htmlspecialchars($t['ad'] . ' ' . $t['soyad']) ?>
                        <small><?= date('d.m.Y H:i', strtotime($t['olusturma'])) ?> · <?= htmlspecialchars($t['neden']) ?> · <?= count($kalem_cache[$tid]) ?> kalem · <?= fiyat_yaz($tutar) ?></small></span>
                    <span class="rozet <?= iade_rozet($t['durum']) ?>"><?= htmlspecialchars($t['durum']) ?></span>
                    <i class="fas fa-chevron-down" style="color:var(--muted)"></i>
                </summary>
                <div class="detay">
                    <div>
                        <h4>Ürünler</h4>
                        <?php foreach ($kalem_cache[$tid] as $k): ?>
                            <div class="kalem">
                                <?php if (!empty($k['gorsel'])): ?><img src="uploads/<?= htmlspecialchars($k['gorsel']) ?>" alt=""><?php else: ?><span class="yer"></span><?php endif; ?>
                                <span><?= htmlspecialchars(($k['urun_adi'] ?? 'Silinmiş ürün') . ($k['secenek_adi'] ? ' (' . $k['secenek_adi'] . ')' : '')) ?> × <?= (int)$k['adet'] ?> · <?= fiyat_yaz($k['adet'] * $k['birim_fiyat']) ?>
                                <?= !empty($k['kisisel_yazi']) ? '<br><small style="color:var(--muted)">Kişiye özel: “' . htmlspecialchars($k['kisisel_yazi']) . '”</small>' : '' ?></span>
                            </div>
                        <?php endforeach; ?>
                        <h4>Müşterinin açıklaması</h4>
                        <p><?= $t['aciklama'] ? nl2br(htmlspecialchars($t['aciklama'])) : '<span style="color:var(--muted)">—</span>' ?></p>
                        <h4>İletişim</h4>
                        <p><?= htmlspecialchars($t['email']) ?> · <?= htmlspecialchars($t['telefon']) ?></p>
                        <h4>Para iadesi</h4>
                        <?php if ($t['tur'] !== 'İade'): ?>
                            <p>Değişim talebi · para iadesi yok.</p>
                        <?php elseif ($kart): ?>
                            <p><i class="far fa-credit-card"></i> Kartla ödendi: iade iyzico panelinden yapılır (siparişin iyzico ödeme no'su <a href="siparisler.php#siparis-<?= (int)$t['siparis_id'] ?>">sipariş ayrıntısında</a>).</p>
                        <?php elseif ($t['iban']): ?>
                            <p><span class="iban"><?= htmlspecialchars(iban_yaz($t['iban'])) ?></span><br><?= htmlspecialchars($t['iban_ad']) ?> · ödeme: <?= htmlspecialchars($t['odeme_yontemi']) ?></p>
                        <?php else: ?>
                            <p>IBAN yazılmamış; müşteriden isteyin.</p>
                        <?php endif; ?>
                        <?php if ($t['stok_iade']): ?><p style="margin-top:8px;color:#2f7a55;font-size:12px"><i class="fas fa-box"></i> Ürünler stoğa geri eklendi.</p><?php endif; ?>
                    </div>
                    <div class="islem">
                        <h4>Müşteriye not</h4>
                        <?php if (in_array($t['durum'], IADE_ACIK_DURUMLAR, true)): ?>
                            <form method="POST" action="iade_talepleri.php<?= $filtre ? '?durum=' . urlencode($filtre) : '' ?>">
                                <?= csrf_input() ?>
                                <input type="hidden" name="talep_id" value="<?= $tid ?>">
                                <textarea name="yonetici_notu" maxlength="1000" placeholder="<?= $t['durum'] === 'Bekliyor' ? 'Ör. anlaşmalı kargo kodu, gönderim için açıklama… (onayda isteğe bağlı, reddederken zorunlu)' : 'Ör. iadeniz 3 iş günü içinde hesabınıza geçer.' ?>"><?= htmlspecialchars((string)$t['yonetici_notu']) ?></textarea>
                                <?php if ($t['durum'] === 'Onaylandı' && $t['tur'] === 'İade'): ?>
                                    <label class="kutu"><input type="checkbox" name="stoga_ekle" value="1" checked> Ürünleri stoğa geri ekle (satılabilir durumdaysa)</label>
                                <?php endif; ?>
                                <div class="dugmeler">
                                    <?php if ($t['durum'] === 'Bekliyor'): ?>
                                        <button class="btn ana" name="islem" value="onayla"><i class="fas fa-check"></i> Onayla</button>
                                    <?php else: ?>
                                        <button class="btn ana" name="islem" value="tamamla" onclick="return confirm('<?= $t['tur'] === 'İade' ? 'Ürün ulaştı ve para iadesi yapıldı mı? Talep tamamlanacak.' : 'Değişim ürünü gönderildi mi? Talep tamamlanacak.' ?>')"><i class="fas fa-flag-checkered"></i> Tamamlandı</button>
                                    <?php endif; ?>
                                    <button class="btn red" name="islem" value="reddet" onclick="return confirm('Talep reddedilsin mi? Notunuz müşteriye iletilir.')"><i class="fas fa-times"></i> Reddet</button>
                                </div>
                            </form>
                        <?php else: ?>
                            <p><?= $t['yonetici_notu'] ? nl2br(htmlspecialchars($t['yonetici_notu'])) : '<span style="color:var(--muted)">—</span>' ?></p>
                            <p style="margin-top:10px;font-size:11px;color:var(--muted)">Son işlem: <?= date('d.m.Y H:i', strtotime($t['guncelleme'])) ?></p>
                        <?php endif; ?>
                        <p style="margin-top:14px"><a class="btn" href="siparisler.php#siparis-<?= (int)$t['siparis_id'] ?>"><i class="fas fa-receipt"></i> Siparişi aç</a>
                            <a class="btn" href="siparis_yazdir.php?id=<?= (int)$t['siparis_id'] ?>" target="_blank"><i class="fas fa-print"></i> Fiş</a></p>
                    </div>
                </div>
            </details>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>
