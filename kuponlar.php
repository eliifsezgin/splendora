<?php
/**
 * Splendora — Admin: indirim kuponları (oluştur / durdur / sil)
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'kupon.php';

$hatalar = [];
$form = ['kod' => '', 'tur' => 'yuzde', 'deger' => '', 'min_tutar' => '', 'kullanim_limiti' => '', 'bitis_tarihi' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $islem = $_POST['islem'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($islem === 'durum' && $id > 0) {
        $db->prepare("UPDATE kuponlar SET aktif = 1 - aktif WHERE kupon_id = ?")->execute([$id]);
        header('Location: kuponlar.php');
        exit;
    }
    if ($islem === 'sil' && $id > 0) {
        // Siparişlerde kod metin olarak saklandığı için silmek geçmişi bozmaz
        $db->prepare("DELETE FROM kuponlar WHERE kupon_id = ?")->execute([$id]);
        header('Location: kuponlar.php?mesaj=silindi');
        exit;
    }
    if ($islem === 'ekle') {
        foreach ($form as $a => $_) $form[$a] = trim((string)($_POST[$a] ?? ''));
        $form['kod'] = kupon_kodu_temizle($form['kod']);
        $deger = str_replace(',', '.', $form['deger']);
        $min   = str_replace(',', '.', $form['min_tutar']);

        if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $form['kod'])) {
            $hatalar[] = 'Kod 3-30 karakter olmalı; yalnızca harf (Türkçe karakter olmadan), rakam, - ve _ kullanılabilir.';
        } elseif (kupon_bul($db, $form['kod'])) {
            $hatalar[] = 'Bu kod zaten var.';
        }
        if (!in_array($form['tur'], ['yuzde', 'tutar'], true)) $hatalar[] = 'İndirim türünü seçin.';
        if (!is_numeric($deger) || $deger <= 0) {
            $hatalar[] = 'İndirim değeri pozitif bir sayı olmalı.';
        } elseif ($form['tur'] === 'yuzde' && $deger > 90) {
            $hatalar[] = 'Yüzde indirim en fazla %90 olabilir.';
        }
        if ($min !== '' && (!is_numeric($min) || $min < 0)) $hatalar[] = 'En az sepet tutarı 0 veya pozitif olmalı.';
        $limit = $form['kullanim_limiti'] === '' ? null : filter_var($form['kullanim_limiti'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($limit === false) $hatalar[] = 'Kullanım sınırı 1 veya daha büyük bir tam sayı olmalı (sınırsız için boş bırakın).';
        $bitis = null;
        if ($form['bitis_tarihi'] !== '') {
            $t = DateTime::createFromFormat('!Y-m-d', $form['bitis_tarihi']);
            if (!$t || $t->format('Y-m-d') !== $form['bitis_tarihi']) $hatalar[] = 'Bitiş tarihi geçersiz.';
            elseif ($form['bitis_tarihi'] < date('Y-m-d'))           $hatalar[] = 'Bitiş tarihi geçmişte olamaz.';
            else $bitis = $form['bitis_tarihi'];
        }

        if (!$hatalar) {
            $db->prepare("INSERT INTO kuponlar (kod, tur, deger, min_tutar, kullanim_limiti, bitis_tarihi) VALUES (?, ?, ?, ?, ?, ?)")
               ->execute([$form['kod'], $form['tur'], round((float)$deger, 2), $min === '' ? 0 : round((float)$min, 2), $limit, $bitis]);
            header('Location: kuponlar.php?mesaj=eklendi');
            exit;
        }
    }
}

$kuponlar = $db->query("SELECT * FROM kuponlar ORDER BY aktif DESC, kupon_id DESC")->fetchAll(PDO::FETCH_ASSOC);
$ozet = $db->query("SELECT kupon_kodu, COUNT(*) AS adet, SUM(indirim_tutari) AS toplam FROM siparisler
                    WHERE kupon_kodu IS NOT NULL AND durum <> 'İptal' GROUP BY kupon_kodu")->fetchAll(PDO::FETCH_ASSOC);
$ozet = array_column($ozet, null, 'kupon_kodu');

function kupon_durumu(array $k): array
{
    if (!$k['aktif']) return ['durduruldu', 'Durduruldu'];
    if ($k['bitis_tarihi'] && $k['bitis_tarihi'] < date('Y-m-d')) return ['bitti', 'Süresi doldu'];
    if ($k['kullanim_limiti'] !== null && $k['kullanim_sayisi'] >= $k['kullanim_limiti']) return ['bitti', 'Hakkı doldu'];
    return ['aktif', 'Aktif'];
}
$tl = fn($t) => number_format((float)$t, 2, ',', '.') . ' ₺';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Kuponlar</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .izgara { display: grid; grid-template-columns: 340px 1fr; gap: 22px; align-items: start; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 22px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 18px; margin: 0 0 14px; }
        .alan { margin-bottom: 12px; }
        .alan label { display: block; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
        .alan input, .alan select {
            width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; background: #fff;
        }
        .alan input:focus, .alan select:focus { outline: none; border-color: var(--rose-dark); }
        #kod { text-transform: uppercase; letter-spacing: 1px; }
        .iki { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .ipucu { font-size: 11px; color: var(--muted); margin-top: 4px; }
        .kaydet {
            width: 100%; padding: 12px; border: none; border-radius: 12px; background: var(--rose); color: #555; cursor: pointer;
            font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; margin-top: 6px;
        }
        .kaydet:hover { background: var(--rose-dark); color: #fff; }
        .uyari { border-radius: 12px; padding: 12px 14px; font-size: 13px; margin-bottom: 14px; }
        .uyari.hata { background: #fef2f2; color: #b23b3b; border: 1px solid #f5d0d0; }
        .uyari.ok { background: #effaf4; color: #2f7a55; border: 1px solid #cdebdc; }
        .uyari ul { margin: 0; padding-left: 18px; }

        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { text-align: left; font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); font-weight: 600; padding: 0 10px 10px; border-bottom: 1px solid var(--border); }
        td { padding: 12px 10px; border-bottom: 1px solid var(--border); vertical-align: middle; }
        tr:last-child td { border-bottom: none; }
        .kod { font-family: monospace; font-size: 14px; font-weight: 600; letter-spacing: 1px; }
        .alt { display: block; font-size: 11px; color: var(--muted); margin-top: 2px; }
        .rozet { font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; padding: 3px 9px; border-radius: 6px; white-space: nowrap; }
        .rozet.aktif { background: #effaf4; color: #2f7a55; }
        .rozet.bitti { background: #f3f0f0; color: #888; }
        .rozet.durduruldu { background: var(--pink); color: var(--rose-dark); }
        .eylemler { display: flex; gap: 6px; justify-content: flex-end; }
        .eylemler form { display: inline; }
        .eylem {
            font-family: inherit; font-size: 11px; padding: 6px 10px; border-radius: 8px; border: 1px solid var(--border); background: #fff; cursor: pointer; color: var(--text);
        }
        .eylem:hover { border-color: var(--rose-dark); color: var(--rose-dark); }
        .eylem.sil:hover { border-color: var(--danger); color: var(--danger); }
        .bos { text-align: center; color: var(--muted); padding: 40px 10px; }
        .bos i { font-size: 30px; color: var(--rose); display: block; margin-bottom: 10px; }
        .tablo-sar { overflow-x: auto; }
        @media (max-width: 1000px) { .izgara { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<?php $aktif_admin = 'kuponlar'; include 'admin_menu.php'; ?>

<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">İndirim Kuponları</h1>
        <span class="stat-pill"><?= count(array_filter($kuponlar, fn($k) => kupon_durumu($k)[0] === 'aktif')) ?> aktif kupon</span>
    </div>

    <div class="content">
        <?php if (($_GET['mesaj'] ?? '') === 'eklendi'): ?>
            <div class="uyari ok"><i class="fas fa-check-circle"></i> Kupon oluşturuldu. Müşteriler kodu ödeme sayfasında girebilir.</div>
        <?php elseif (($_GET['mesaj'] ?? '') === 'silindi'): ?>
            <div class="uyari ok">Kupon silindi. Daha önce bu kodla verilen siparişler etkilenmez.</div>
        <?php endif; ?>

        <div class="izgara">
            <form class="kart" method="POST">
                <h2>Yeni kupon</h2>
                <?php if ($hatalar): ?>
                    <div class="uyari hata"><ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>
                <?= csrf_input() ?>
                <input type="hidden" name="islem" value="ekle">
                <div class="alan">
                    <label for="kod">Kod</label>
                    <input id="kod" name="kod" required maxlength="30" pattern="[A-Za-z0-9_\-]{3,30}" placeholder="ör. HOSGELDIN10" value="<?= htmlspecialchars($form['kod']) ?>">
                    <div class="ipucu">Müşteri bu kodu ödeme sayfasında yazar. Türkçe karakter kullanmayın.</div>
                </div>
                <div class="iki">
                    <div class="alan">
                        <label for="tur">Tür</label>
                        <select id="tur" name="tur">
                            <option value="yuzde" <?= $form['tur'] === 'yuzde' ? 'selected' : '' ?>>Yüzde (%)</option>
                            <option value="tutar" <?= $form['tur'] === 'tutar' ? 'selected' : '' ?>>Tutar (₺)</option>
                        </select>
                    </div>
                    <div class="alan">
                        <label for="deger">İndirim</label>
                        <input id="deger" name="deger" type="number" step="0.01" min="0.01" required placeholder="10" value="<?= htmlspecialchars($form['deger']) ?>">
                    </div>
                </div>
                <div class="alan">
                    <label for="min_tutar">En az sepet tutarı (₺)</label>
                    <input id="min_tutar" name="min_tutar" type="number" step="0.01" min="0" placeholder="Boş: sınır yok" value="<?= htmlspecialchars($form['min_tutar']) ?>">
                </div>
                <div class="iki">
                    <div class="alan">
                        <label for="kullanim_limiti">Kullanım sınırı</label>
                        <input id="kullanim_limiti" name="kullanim_limiti" type="number" min="1" step="1" placeholder="Sınırsız" value="<?= htmlspecialchars($form['kullanim_limiti']) ?>">
                    </div>
                    <div class="alan">
                        <label for="bitis_tarihi">Son gün</label>
                        <input id="bitis_tarihi" name="bitis_tarihi" type="date" min="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($form['bitis_tarihi']) ?>">
                    </div>
                </div>
                <button class="kaydet" type="submit"><i class="fas fa-plus" style="margin-right:6px"></i> Kupon oluştur</button>
            </form>

            <div class="kart">
                <h2>Kuponlar</h2>
                <?php if (!$kuponlar): ?>
                    <div class="bos"><i class="fas fa-ticket-alt"></i>Henüz kupon yok. Soldaki formdan ilk kuponunuzu oluşturun.</div>
                <?php else: ?>
                    <div class="tablo-sar">
                    <table>
                        <thead><tr><th>Kod</th><th>İndirim</th><th>Kullanım</th><th>Son gün</th><th>Durum</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($kuponlar as $k): [$d_sinif, $d_metin] = kupon_durumu($k); $o = $ozet[$k['kod']] ?? null; ?>
                            <tr>
                                <td><span class="kod"><?= htmlspecialchars($k['kod']) ?></span></td>
                                <td><?= htmlspecialchars(kupon_aciklama($k)) ?></td>
                                <td>
                                    <?= (int)$k['kullanim_sayisi'] ?><?= $k['kullanim_limiti'] !== null ? ' / ' . (int)$k['kullanim_limiti'] : '' ?>
                                    <?php if ($o): ?><span class="alt">Toplam indirim: <?= $tl($o['toplam']) ?></span><?php endif; ?>
                                </td>
                                <td><?= $k['bitis_tarihi'] ? date('d.m.Y', strtotime($k['bitis_tarihi'])) : '—' ?></td>
                                <td><span class="rozet <?= $d_sinif ?>"><?= $d_metin ?></span></td>
                                <td>
                                    <div class="eylemler">
                                        <form method="POST">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="islem" value="durum">
                                            <input type="hidden" name="id" value="<?= (int)$k['kupon_id'] ?>">
                                            <button class="eylem" type="submit"><?= $k['aktif'] ? 'Durdur' : 'Etkinleştir' ?></button>
                                        </form>
                                        <form method="POST" onsubmit="return confirm('<?= htmlspecialchars($k['kod'], ENT_QUOTES) ?> kuponu silinsin mi?')">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="islem" value="sil">
                                            <input type="hidden" name="id" value="<?= (int)$k['kupon_id'] ?>">
                                            <button class="eylem sil" type="submit" aria-label="Sil"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
