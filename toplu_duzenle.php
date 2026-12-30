<?php
/**
 * Splendora — Admin: toplu fiyat / indirim / stok düzenleme
 * Tablo üzerinde hücreleri doğrudan değiştirin ya da seçili ürünlere toplu işlem uygulayın (önizleme),
 * sonra "Kaydet". Yalnızca değişen hücreler gönderilir; tek bir hata varsa hiçbir şey kaydedilmez.
 * Stok, sayfa açıkken gelen bir siparişle değiştiyse o hücre üzerine yazılmaz (çakışma olarak bildirilir).
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'secenek.php';

const TOPLU_EN_COK_FIYAT = 1000000;
const TOPLU_EN_COK_STOK  = 100000;

/** "1.500", "1.500,50", "1500.5", "1500,5" → float; geçersizse null */
function toplu_tutar(string $ham): ?float
{
    $ham = trim(str_replace([' ', '₺'], '', $ham));
    if ($ham === '') return null;
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $ham)) $ham = str_replace(['.', ','], ['', '.'], $ham);
    else $ham = str_replace(',', '.', $ham);
    return preg_match('/^\d+(\.\d{1,2})?$/', $ham) ? round((float)$ham, 2) : null;
}
function toplu_stok(string $ham): ?int
{
    $v = filter_var(trim($ham), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => TOPLU_EN_COK_STOK]]);
    return $v === false ? null : $v;
}

$urunler = $db->query("SELECT u.urun_id, u.urun_adi, u.fiyat, u.indirimli_fiyat, u.stok, u.secenek_turu, u.gorsel, u.seri, u.kategori_id, k.kategori_adi
                       FROM urunler u LEFT JOIN kategoriler k ON k.kategori_id = u.kategori_id
                       ORDER BY k.kategori_id, u.seri IS NULL, u.seri, u.urun_adi")->fetchAll(PDO::FETCH_ASSOC);
$urun_idx = array_column($urunler, null, 'urun_id');
$secenekler = [];
foreach ($db->query("SELECT secenek_id, urun_id, ad, stok FROM urun_secenekleri ORDER BY urun_id, sira, secenek_id") as $s) {
    $secenekler[(int)$s['urun_id']][(int)$s['secenek_id']] = $s;
}

$hatalar = [];
$gonderilen_u = $gonderilen_s = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $gonderilen_u = is_array($_POST['u'] ?? null) ? $_POST['u'] : [];
    $gonderilen_s = is_array($_POST['s'] ?? null) ? $_POST['s'] : [];
    $fiyat_islem = $stok_islem = $secenek_islem = [];

    foreach ($gonderilen_u as $id => $satir) {
        $id = (int)$id;
        if (!isset($urun_idx[$id]) || !is_array($satir)) continue;
        $u = $urun_idx[$id];
        $ad = $u['urun_adi'];
        $fiyat = (float)$u['fiyat'];
        $indirimli = $u['indirimli_fiyat'] !== null && (float)$u['indirimli_fiyat'] > 0 ? (float)$u['indirimli_fiyat'] : null;
        $fiyat_degisti = false;
        if (array_key_exists('fiyat', $satir)) {
            $v = toplu_tutar((string)$satir['fiyat']);
            if ($v === null || $v <= 0 || $v > TOPLU_EN_COK_FIYAT) { $hatalar[] = "$ad: fiyat geçerli ve pozitif bir tutar olmalı."; continue; }
            $fiyat_degisti = $fiyat_degisti || $v != $fiyat;
            $fiyat = $v;
        }
        if (array_key_exists('indirimli', $satir)) {
            $ham = trim((string)$satir['indirimli']);
            $v = $ham === '' ? null : toplu_tutar($ham);
            if ($ham !== '' && ($v === null || $v <= 0)) { $hatalar[] = "$ad: indirimli fiyat geçerli bir tutar olmalı (indirim yoksa boş bırakın)."; continue; }
            $fiyat_degisti = $fiyat_degisti || $v != $indirimli;
            $indirimli = $v;
        }
        if ($indirimli !== null && $indirimli >= $fiyat) { $hatalar[] = "$ad: indirimli fiyat (" . number_format($indirimli, 2, ',', '.') . " ₺), normal fiyattan düşük olmalı."; continue; }
        if ($fiyat_degisti) $fiyat_islem[$id] = [$fiyat, $indirimli];

        if (array_key_exists('stok', $satir) && empty($u['secenek_turu'])) {
            $v = toplu_stok((string)$satir['stok']);
            $eski = toplu_stok((string)($satir['stok_eski'] ?? ''));
            if ($v === null) { $hatalar[] = "$ad: stok 0 ile " . number_format(TOPLU_EN_COK_STOK, 0, ',', '.') . " arasında tam sayı olmalı."; continue; }
            if ($eski !== null && $v !== $eski) $stok_islem[$id] = [$v, $eski];
        }
    }
    foreach ($gonderilen_s as $sid => $satir) {
        $sid = (int)$sid;
        if (!is_array($satir)) continue;
        $bulunan = null;
        foreach ($secenekler as $uid => $liste) if (isset($liste[$sid])) { $bulunan = $liste[$sid]; break; }
        if (!$bulunan) continue;
        $v = toplu_stok((string)($satir['stok'] ?? ''));
        $eski = toplu_stok((string)($satir['eski'] ?? ''));
        if ($v === null) { $hatalar[] = $urun_idx[$bulunan['urun_id']]['urun_adi'] . ' (' . $bulunan['ad'] . '): stok tam sayı olmalı.'; continue; }
        if ($eski !== null && $v !== $eski) $secenek_islem[$sid] = [$v, $eski, (int)$bulunan['urun_id']];
    }

    if (!$hatalar) {
        $cakisma = [];
        $db->beginTransaction();
        try {
            $f = $db->prepare("UPDATE urunler SET fiyat = ?, indirimli_fiyat = ? WHERE urun_id = ?");
            foreach ($fiyat_islem as $id => [$fiyat, $ind]) $f->execute([$fiyat, $ind, $id]);
            $s = $db->prepare("UPDATE urunler SET stok = ? WHERE urun_id = ? AND stok = ? AND secenek_turu IS NULL");
            foreach ($stok_islem as $id => [$v, $eski]) {
                $s->execute([$v, $id, $eski]);
                if ($s->rowCount() === 0) $cakisma[] = $urun_idx[$id]['urun_adi'];
            }
            $o = $db->prepare("UPDATE urun_secenekleri SET stok = ? WHERE secenek_id = ? AND stok = ?");
            $esitle = [];
            foreach ($secenek_islem as $sid => [$v, $eski, $uid]) {
                $o->execute([$v, $sid, $eski]);
                if ($o->rowCount() === 0) $cakisma[] = $urun_idx[$uid]['urun_adi'] . ' (' . $secenekler[$uid][$sid]['ad'] . ')';
                $esitle[$uid] = true;
            }
            foreach (array_keys($esitle) as $uid) urun_stogunu_esitle($db, $uid);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        $_SESSION['toplu_sonuc'] = [
            'fiyat' => count($fiyat_islem),
            'stok'  => count($stok_islem) + count($secenek_islem) - count($cakisma),
            'cakisma' => $cakisma,
        ];
        try {
            require_once 'stok_bildirim.php';
            [$_SESSION['toplu_sonuc']['bildirim']] = stok_talepleri_gonder($db);
        } catch (Throwable $x) { error_log('Stok bildirimi: ' . $x->getMessage()); }
        header('Location: toplu_duzenle.php');
        exit;
    }
}
$sonuc = $_SESSION['toplu_sonuc'] ?? null;
unset($_SESSION['toplu_sonuc']);

$kategoriler = [];
foreach ($urunler as $u) $kategoriler[(int)$u['kategori_id']] = $u['kategori_adi'] ?? 'Kategorisiz';
// Hata sonrası formu kullanıcının girdiği değerlerle yeniden doldurmak için
$deger = function (int $id, string $alan, $varsayilan) use ($gonderilen_u) {
    return array_key_exists($alan, $gonderilen_u[$id] ?? []) ? (string)$gonderilen_u[$id][$alan] : $varsayilan;
};
$tl_input = fn($v) => $v === null || (float)$v <= 0 ? '' : (fmod((float)$v, 1) == 0 ? (string)(int)$v : number_format((float)$v, 2, ',', ''));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Toplu Düzenle</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .uyari { border-radius: 12px; padding: 12px 16px; font-size: 13px; margin-bottom: 16px; background: #f0f8f3; color: #2f7a55; line-height: 1.6; }
        .uyari.hata { background: #fef2f2; color: var(--danger); }
        .uyari.sari { background: #fdf7e8; color: #8a6a1c; }
        .uyari ul { margin: 6px 0 0 18px; }
        .panel { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 18px 20px; margin-bottom: 16px; }
        .panel h2 { font-size: 11px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); font-weight: 600; margin: 0 0 12px; }
        .satir { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .satir select, .satir input { padding: 9px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 12px; background: #fff; }
        .satir input[type=number] { width: 110px; }
        .satir .ara { flex: 1; min-width: 180px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.ana { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .btn:disabled { opacity: .45; cursor: not-allowed; }
        .ipucu { font-size: 11px; color: var(--muted); margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; background: var(--white); border-radius: 18px; overflow: hidden; font-size: 13px; }
        th, td { padding: 9px 12px; text-align: left; border-bottom: 1px solid var(--border); vertical-align: middle; }
        th { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); background: #fdf7f7; position: sticky; top: 0; z-index: 2; }
        tr.kat-satir td { background: #faf3f2; font-family: 'Playfair Display', serif; font-size: 14px; color: #4a2f2c; padding: 8px 12px; }
        tr.secili td { background: #fff8f6; }
        td img, td .yer { width: 40px; height: 40px; border-radius: 8px; object-fit: cover; background: #f5eeec; display: block; }
        .ad strong { display: block; font-weight: 500; }
        .ad small { color: var(--muted); font-size: 11px; }
        td input.h { width: 100px; padding: 7px 9px; border: 1px solid var(--border); border-radius: 8px; font-family: inherit; font-size: 13px; text-align: right; }
        td input.h.stok { width: 70px; }
        td input.h:focus { outline: none; border-color: var(--rose-dark); box-shadow: 0 0 0 3px rgba(201,162,168,.2); }
        td input.h.degisti { background: #fff6dd; border-color: #e3c46a; }
        td input.h.hatali { background: #fef2f2; border-color: var(--danger); }
        .indirim-yuzde { display: block; font-size: 10px; color: #b5546a; margin-top: 3px; text-align: right; }
        .olculer { display: flex; flex-wrap: wrap; gap: 6px; }
        .olculer label { display: flex; align-items: center; gap: 4px; font-size: 11px; color: var(--muted); }
        .olculer input.h.stok { width: 54px; padding: 5px 6px; font-size: 12px; }
        .toplam-stok { font-size: 10px; color: var(--muted); margin-top: 4px; }
        .kaydet-cubuk { position: sticky; bottom: 0; z-index: 5; display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 16px; padding: 14px 20px; background: rgba(255,255,255,.96); border: 1px solid var(--border); border-radius: 16px; box-shadow: 0 -6px 24px rgba(74,47,44,.06); }
        .kaydet-cubuk span { font-size: 13px; color: var(--muted); }
        .kaydet-cubuk span strong { color: #4a2f2c; }
        .gizli { display: none; }
    </style>
</head>
<body>
<?php $aktif_admin = 'toplu'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Toplu Fiyat ve Stok Düzenle</h1></div>
    <div class="content">
        <?php if ($sonuc): ?>
            <div class="uyari"><i class="fas fa-check-circle"></i> Kaydedildi: <?= (int)$sonuc['fiyat'] ?> üründe fiyat, <?= max(0, (int)$sonuc['stok']) ?> kalemde stok güncellendi.<?php if (!empty($sonuc['bildirim'])): ?> Stoğa giren ürünleri bekleyen <?= (int)$sonuc['bildirim'] ?> kişiye e-posta gönderildi.<?php endif; ?></div>
            <?php if ($sonuc['cakisma']): ?>
                <div class="uyari sari"><i class="fas fa-exclamation-triangle"></i> Şu kalemlerin stoğu siz düzenlerken değişti (muhtemelen yeni sipariş), bu yüzden üzerine yazılmadı — güncel değerlere bakıp tekrar deneyin:
                    <ul><?php foreach ($sonuc['cakisma'] as $c): ?><li><?= htmlspecialchars($c) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($hatalar): ?>
            <div class="uyari hata"><i class="fas fa-times-circle"></i> Hiçbir değişiklik kaydedilmedi; şunları düzeltin:
                <ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>

        <div class="panel">
            <h2>Seçili ürünlere uygula</h2>
            <div class="satir">
                <select id="islem" aria-label="Toplu işlem">
                    <option value="fiyat_yuzde">Fiyatı yüzde değiştir (%)</option>
                    <option value="fiyat_tl">Fiyatı tutar olarak değiştir (₺)</option>
                    <option value="indirim_yuzde">Yüzde indirim uygula (%)</option>
                    <option value="indirim_kaldir">İndirimi kaldır</option>
                    <option value="stok_ayarla">Stoğu şu sayıya ayarla</option>
                    <option value="stok_ekle">Stoğa ekle / çıkar</option>
                </select>
                <input type="number" id="islemDeger" step="any" placeholder="Örn. 10" aria-label="Değer">
                <select id="yuvarla" aria-label="Yuvarlama">
                    <option value="kurus">Kuruşa yuvarla</option>
                    <option value="tam" selected>Tam liraya yuvarla</option>
                    <option value="90">…,90’a yuvarla</option>
                    <option value="on">10’un katına yuvarla</option>
                </select>
                <button type="button" class="btn ana" id="uygula" disabled><i class="fas fa-magic"></i> <span id="uygulaYazi">Seçili 0 ürüne uygula</span></button>
            </div>
            <p class="ipucu">Değerler önce tabloda önizlenir (sarı hücreler); kalıcı olması için alttaki <strong>Kaydet</strong>’e basın.
                Artış için pozitif, azaltış için negatif sayı yazın (örn. −10). Ölçülü ürünlerde stok işlemleri her ölçüye ayrı uygulanır.</p>
        </div>

        <div class="panel">
            <div class="satir">
                <input type="search" class="ara" id="ara" placeholder="Ürün adı veya seri ara" aria-label="Ürün ara">
                <select id="katFiltre" aria-label="Kategori">
                    <option value="">Tüm kategoriler</option>
                    <?php foreach ($kategoriler as $kid => $kad): ?><option value="<?= $kid ?>"><?= htmlspecialchars($kad) ?></option><?php endforeach; ?>
                </select>
                <button type="button" class="btn" id="gorunenleriSec"><i class="far fa-check-square"></i> Görünenleri seç</button>
                <button type="button" class="btn" id="secimiKaldir">Seçimi kaldır</button>
            </div>
        </div>

        <form method="POST" id="topluForm">
            <?= csrf_input() ?>
            <table>
                <thead><tr><th style="width:34px"><input type="checkbox" id="hepsi" aria-label="Tümünü seç"></th><th style="width:52px"></th><th>Ürün</th><th style="text-align:right">Fiyat (₺)</th><th style="text-align:right">İndirimli (₺)</th><th>Stok</th></tr></thead>
                <tbody>
                <?php $son_kat = null; foreach ($urunler as $u): $id = (int)$u['urun_id']; $kid = (int)$u['kategori_id'];
                    if ($kid !== $son_kat): $son_kat = $kid; ?>
                    <tr class="kat-satir" data-kat="<?= $kid ?>"><td colspan="6"><?= htmlspecialchars($kategoriler[$kid]) ?></td></tr>
                <?php endif; ?>
                    <tr class="urun" data-id="<?= $id ?>" data-kat="<?= $kid ?>" data-ara="<?= htmlspecialchars(mb_strtolower($u['urun_adi'] . ' ' . ($u['seri'] ?? ''))) ?>">
                        <td><input type="checkbox" class="sec" aria-label="<?= htmlspecialchars($u['urun_adi']) ?> seç"></td>
                        <td><?php if ($u['gorsel']): ?><img src="uploads/<?= htmlspecialchars($u['gorsel']) ?>" alt="" loading="lazy"><?php else: ?><span class="yer"></span><?php endif; ?></td>
                        <td class="ad"><strong><?= htmlspecialchars($u['urun_adi']) ?></strong><small>#<?= $id ?><?= $u['seri'] ? ' · ' . htmlspecialchars($u['seri']) . ' serisi' : '' ?></small></td>
                        <td style="text-align:right">
                            <input class="h fiyat" name="u[<?= $id ?>][fiyat]" inputmode="decimal" aria-label="<?= htmlspecialchars($u['urun_adi']) ?> fiyat"
                                   value="<?= htmlspecialchars($deger($id, 'fiyat', $tl_input($u['fiyat']))) ?>" data-ilk="<?= htmlspecialchars($tl_input($u['fiyat'])) ?>">
                        </td>
                        <td style="text-align:right">
                            <input class="h indirimli" name="u[<?= $id ?>][indirimli]" inputmode="decimal" placeholder="—" aria-label="<?= htmlspecialchars($u['urun_adi']) ?> indirimli fiyat"
                                   value="<?= htmlspecialchars($deger($id, 'indirimli', $tl_input($u['indirimli_fiyat']))) ?>" data-ilk="<?= htmlspecialchars($tl_input($u['indirimli_fiyat'])) ?>">
                            <span class="indirim-yuzde"></span>
                        </td>
                        <td>
                            <?php if (!empty($u['secenek_turu']) && !empty($secenekler[$id])): ?>
                                <div class="olculer">
                                    <?php foreach ($secenekler[$id] as $sid => $s):
                                        $sg = $gonderilen_s[$sid]['stok'] ?? (string)(int)$s['stok']; ?>
                                        <label><?= htmlspecialchars($s['ad']) ?>
                                            <input class="h stok olcu" name="s[<?= $sid ?>][stok]" inputmode="numeric" value="<?= htmlspecialchars((string)$sg) ?>" data-ilk="<?= (int)$s['stok'] ?>" aria-label="<?= htmlspecialchars($u['urun_adi'] . ' ' . $s['ad']) ?> stok">
                                            <input type="hidden" class="eski" name="s[<?= $sid ?>][eski]" value="<?= (int)$s['stok'] ?>">
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <div class="toplam-stok"><?= htmlspecialchars($u['secenek_turu']) ?> bazında · toplam <span class="toplam"><?= (int)$u['stok'] ?></span></div>
                            <?php else: ?>
                                <input class="h stok" name="u[<?= $id ?>][stok]" inputmode="numeric" value="<?= htmlspecialchars($deger($id, 'stok', (string)(int)$u['stok'])) ?>" data-ilk="<?= (int)$u['stok'] ?>" aria-label="<?= htmlspecialchars($u['urun_adi']) ?> stok">
                                <input type="hidden" class="eski" name="u[<?= $id ?>][stok_eski]" value="<?= (int)$u['stok'] ?>">
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="kaydet-cubuk">
                <span id="degisimSayisi">Değişiklik yok</span>
                <div class="satir">
                    <button type="button" class="btn" id="geriAl" disabled><i class="fas fa-undo"></i> Tümünü geri al</button>
                    <button type="submit" class="btn ana" id="kaydet" disabled><i class="fas fa-save"></i> Kaydet</button>
                </div>
            </div>
        </form>
    </div>
</div>
<script>
(() => {
    const form = document.getElementById('topluForm');
    const satirlar = [...document.querySelectorAll('tr.urun')];
    const hucreler = [...form.querySelectorAll('input.h')];
    const sayi = v => {   // "1.500,50" / "1500,5" / "1500.5" → sayı; boş → null; geçersiz → NaN
        v = String(v).replace(/[\s₺]/g, '');
        if (v === '') return null;
        if (/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(v)) v = v.replace(/\./g, '').replace(',', '.');
        else v = v.replace(',', '.');
        return /^\d+(\.\d{1,2})?$/.test(v) ? Number(v) : NaN;
    };
    const yaz = n => n === null ? '' : (Math.round(n * 100) / 100).toFixed(2).replace('.', ',').replace(/,00$/, '');
    const yuvarla = n => {
        switch (document.getElementById('yuvarla').value) {
            case 'tam': return Math.round(n);
            case '90': { const a = Math.floor(n) - 0.1, b = Math.floor(n) + 0.9; return Math.round(Math.max(0.9, n - a <= b - n ? a : b) * 100) / 100; }
            case 'on':  return Math.max(10, Math.round(n / 10) * 10);
            default:    return Math.round(n * 100) / 100;
        }
    };

    function satirDenetle(tr) {
        const f = tr.querySelector('.fiyat'), i = tr.querySelector('.indirimli'), y = tr.querySelector('.indirim-yuzde');
        const fv = sayi(f.value), iv = sayi(i.value);
        f.classList.toggle('hatali', !(fv > 0));
        const iHata = Number.isNaN(iv) || (iv !== null && (iv <= 0 || (fv > 0 && iv >= fv)));
        i.classList.toggle('hatali', iHata);
        y.textContent = !iHata && iv && fv > 0 ? '%' + Math.round((1 - iv / fv) * 100) + ' indirim' : '';
        tr.querySelectorAll('.stok').forEach(s => s.classList.toggle('hatali', !/^\d{1,6}$/.test(s.value.trim()) || Number(s.value) > 100000));
        const olcu = [...tr.querySelectorAll('.stok.olcu')];
        if (olcu.length) tr.querySelector('.toplam').textContent = olcu.reduce((t, s) => t + (parseInt(s.value, 10) || 0), 0);
    }
    function durumGuncelle() {
        let n = 0;
        hucreler.forEach(h => {
            const d = h.value.trim() !== h.dataset.ilk;
            h.classList.toggle('degisti', d);
            if (d) n++;
        });
        const hata = form.querySelector('input.h.hatali');
        document.getElementById('degisimSayisi').innerHTML = n ? `<strong>${n}</strong> hücre değişti` + (hata ? ' · <span style="color:#e07070">hatalı hücreleri düzeltin</span>' : '') : 'Değişiklik yok';
        document.getElementById('kaydet').disabled = !n || !!hata;
        document.getElementById('geriAl').disabled = !n;
        const secili = satirlar.filter(tr => tr.querySelector('.sec').checked).length;
        document.getElementById('uygulaYazi').textContent = `Seçili ${secili} ürüne uygula`;
        document.getElementById('uygula').disabled = !secili;
        satirlar.forEach(tr => tr.classList.toggle('secili', tr.querySelector('.sec').checked));
    }
    form.addEventListener('input', e => { if (e.target.matches('input.h')) satirDenetle(e.target.closest('tr')); durumGuncelle(); });
    form.addEventListener('change', durumGuncelle);

    // Filtre
    function filtrele() {
        const q = document.getElementById('ara').value.trim().toLocaleLowerCase('tr'), k = document.getElementById('katFiltre').value;
        const gorunenKat = new Set();
        satirlar.forEach(tr => {
            const g = (!q || tr.dataset.ara.includes(q)) && (!k || tr.dataset.kat === k);
            tr.classList.toggle('gizli', !g);
            if (g) gorunenKat.add(tr.dataset.kat);
        });
        document.querySelectorAll('tr.kat-satir').forEach(tr => tr.classList.toggle('gizli', !gorunenKat.has(tr.dataset.kat)));
    }
    document.getElementById('ara').addEventListener('input', filtrele);
    document.getElementById('katFiltre').addEventListener('change', filtrele);
    const secimYap = deger => { satirlar.forEach(tr => { if (!tr.classList.contains('gizli') || !deger) tr.querySelector('.sec').checked = deger; }); durumGuncelle(); };
    document.getElementById('gorunenleriSec').addEventListener('click', () => secimYap(true));
    document.getElementById('secimiKaldir').addEventListener('click', () => secimYap(false));
    document.getElementById('hepsi').addEventListener('change', e => secimYap(e.target.checked));

    // Toplu işlem (önizleme)
    const islemSec = document.getElementById('islem'), degerKutu = document.getElementById('islemDeger');
    const degerGerekli = () => islemSec.value !== 'indirim_kaldir';
    islemSec.addEventListener('change', () => {
        degerKutu.hidden = !degerGerekli();
        document.getElementById('yuvarla').hidden = !['fiyat_yuzde', 'fiyat_tl', 'indirim_yuzde'].includes(islemSec.value);
    });
    document.getElementById('uygula').addEventListener('click', () => {
        const islem = islemSec.value, d = Number(String(degerKutu.value).replace(',', '.'));
        if (degerGerekli() && (degerKutu.value.trim() === '' || !Number.isFinite(d))) { degerKutu.focus(); return; }
        if (islem === 'indirim_yuzde' && !(d > 0 && d < 100)) { alert('İndirim yüzdesi 1 ile 99 arasında olmalı.'); return; }
        if (islem.startsWith('stok') && !Number.isInteger(d)) { alert('Stok için tam sayı girin.'); return; }
        let atlanan = 0;
        satirlar.filter(tr => tr.querySelector('.sec').checked).forEach(tr => {
            const f = tr.querySelector('.fiyat'), i = tr.querySelector('.indirimli'), fv = sayi(f.value);
            if (islem === 'fiyat_yuzde' || islem === 'fiyat_tl') {
                if (!(fv > 0)) { atlanan++; return; }
                const yeni = yuvarla(islem === 'fiyat_yuzde' ? fv * (1 + d / 100) : fv + d);
                if (!(yeni > 0)) { atlanan++; return; }
                // indirim oranı korunur
                const iv = sayi(i.value);
                if (iv > 0) i.value = yaz(yuvarla(yeni * iv / fv));
                f.value = yaz(yeni);
            } else if (islem === 'indirim_yuzde') {
                if (!(fv > 0)) { atlanan++; return; }
                const yeni = yuvarla(fv * (1 - d / 100));
                if (yeni > 0 && yeni < fv) i.value = yaz(yeni); else atlanan++;
            } else if (islem === 'indirim_kaldir') {
                i.value = '';
            } else {
                tr.querySelectorAll('.stok').forEach(s => {
                    const yeni = islem === 'stok_ayarla' ? d : (parseInt(s.value, 10) || 0) + d;
                    s.value = String(Math.min(100000, Math.max(0, yeni)));
                });
            }
            satirDenetle(tr);
        });
        durumGuncelle();
        if (atlanan) alert(atlanan + ' üründe işlem uygulanamadı (geçersiz veya sıfırın altına düşen fiyat).');
    });

    document.getElementById('geriAl').addEventListener('click', () => {
        hucreler.forEach(h => h.value = h.dataset.ilk);
        satirlar.forEach(satirDenetle);
        durumGuncelle();
    });

    // Yalnızca değişen hücreler gönderilir (stokta eski değer de: çakışma denetimi için)
    let gonderiliyor = false;
    form.addEventListener('submit', e => {
        const degisen = hucreler.filter(h => h.value.trim() !== h.dataset.ilk);
        if (!degisen.length) { e.preventDefault(); return; }
        hucreler.forEach(h => { if (!degisen.includes(h)) h.disabled = true; });
        form.querySelectorAll('input.eski').forEach(e2 => { e2.disabled = !degisen.includes(e2.closest('td, label').querySelector('.stok')); });
        gonderiliyor = true;
    });
    window.addEventListener('beforeunload', e => {
        if (!gonderiliyor && hucreler.some(h => h.value.trim() !== h.dataset.ilk)) { e.preventDefault(); e.returnValue = ''; }
    });

    satirlar.forEach(satirDenetle);
    durumGuncelle();
})();
</script>
</body>
</html>
