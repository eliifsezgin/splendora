<?php
/**
 * Splendora — Admin: e-bülten aboneleri
 * Liste, arama, CSV (e-posta programına/servisine yüklemek için; her satırda kişiye özel "abonelikten çık" bağlantısı),
 * elle abonelikten çıkarma ve kalıcı silme (KVKK silme talebi).
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'bulten_ayar.php';

$filtre = in_array($_GET['f'] ?? '', ['aktif', 'ayrilan', 'tumu'], true) ? $_GET['f'] : 'aktif';
$ara = mb_substr(trim((string)($_GET['ara'] ?? '')), 0, 100);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $id = (int)($_POST['id'] ?? 0);
    $islem = $_POST['islem'] ?? '';
    if ($islem === 'cikar') {
        $db->prepare("UPDATE bulten_aboneleri SET durum = 'Ayrıldı', ayrilma = ? WHERE abone_id = ? AND durum = 'Aktif'")->execute([date('Y-m-d H:i:s'), $id]);
        header('Location: bulten_aboneleri.php?m=cikar'); exit;
    }
    if ($islem === 'sil') {
        $db->prepare("DELETE FROM bulten_aboneleri WHERE abone_id = ?")->execute([$id]);
        header('Location: bulten_aboneleri.php?m=sil'); exit;
    }
    if ($islem === 'ekle') {
        // Mağazada imzalı form vb. ile rıza alınmış bir kişiyi elle ekleme
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150 || ($_POST['riza_var'] ?? '') !== '1') {
            header('Location: bulten_aboneleri.php?m=ekle_hata'); exit;
        }
        $s = bulten_abone_ekle($db, $email, 'yonetici');
        header('Location: bulten_aboneleri.php?m=' . ($s === 'zaten' ? 'zaten' : 'ekle')); exit;
    }
}

// CSV: aktif aboneler (Excel için UTF-8 BOM ve ; ayraç)
if (($_GET['indir'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="splendora_bulten_' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['E-posta', 'Kayıt Tarihi', 'Abonelikten Çıkma Bağlantısı'], ';');
    foreach ($db->query("SELECT email, kayit, cikis_anahtari FROM bulten_aboneleri WHERE durum = 'Aktif' ORDER BY kayit") as $r) {
        $email = preg_match('/^[=+\-@]/', $r['email']) ? "'" . $r['email'] : $r['email'];   // CSV formül enjeksiyonuna karşı
        fputcsv($o, [$email, date('d.m.Y H:i', strtotime($r['kayit'])), bulten_cikis_linki($r['cikis_anahtari'])], ';');
    }
    exit;
}

$mesajlar = [
    'cikar' => ['tamam', 'Abone bültenden çıkarıldı.'], 'sil' => ['tamam', 'Abone kaydı kalıcı olarak silindi.'],
    'ekle' => ['tamam', 'Abone eklendi.'], 'zaten' => ['tamam', 'Bu e-posta zaten aktif abone.'],
    'ekle_hata' => ['hata', 'Geçerli bir e-posta girin ve kişinin iznini aldığınızı onaylayın.'],
];
$mesaj = $mesajlar[$_GET['m'] ?? ''] ?? null;

$say = $db->query("SELECT SUM(durum = 'Aktif') AS aktif, SUM(durum = 'Ayrıldı') AS ayrilan,
                          SUM(durum = 'Aktif' AND kayit >= '" . date('Y-m-d H:i:s', strtotime('-30 days')) . "') AS son30
                   FROM bulten_aboneleri")->fetch(PDO::FETCH_ASSOC);
$kosul = ['1 = 1']; $p = [];
if ($filtre === 'aktif')   $kosul[] = "durum = 'Aktif'";
if ($filtre === 'ayrilan') $kosul[] = "durum = 'Ayrıldı'";
if ($ara !== '') { $kosul[] = 'email LIKE ?'; $p[] = '%' . addcslashes($ara, '%_\\') . '%'; }
$q = $db->prepare("SELECT * FROM bulten_aboneleri WHERE " . implode(' AND ', $kosul) . " ORDER BY kayit DESC LIMIT 300");
$q->execute($p);
$aboneler = $q->fetchAll(PDO::FETCH_ASSOC);
$aktif_emailler = $db->query("SELECT email FROM bulten_aboneleri WHERE durum = 'Aktif'")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | E-bülten</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .kartlar { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-bottom: 18px; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 18px 20px; }
        .kart strong { display: block; font-family: 'Playfair Display', serif; font-size: 28px; font-weight: 400; color: #4a2f2c; }
        .kart small { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); }
        .uyari { border-radius: 12px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; background: #f0f8f3; color: #2f7a55; }
        .uyari.hata { background: #fef2f2; color: var(--danger); }
        .bilgi { font-size: 12px; color: var(--muted); margin: 0 0 18px; line-height: 1.7; background: var(--white); border: 1px solid var(--border); border-radius: 14px; padding: 14px 18px; }
        .bilgi strong { color: #4a2f2c; }
        .arac { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
        .sekmeler { display: flex; gap: 6px; }
        .sekmeler a { padding: 9px 16px; border-radius: 20px; text-decoration: none; font-size: 11px; font-weight: 600; letter-spacing: 1px; color: var(--muted); background: var(--white); border: 1px solid var(--border); }
        .sekmeler a.aktif { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .arac form { display: flex; gap: 6px; }
        .arac input[type=search], .ekle input[type=email] { padding: 9px 14px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 12px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.ana { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .btn:hover { border-color: var(--rose-dark); }
        .sag { margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap; }
        table { width: 100%; border-collapse: collapse; background: var(--white); border-radius: 18px; overflow: hidden; font-size: 13px; }
        th, td { padding: 11px 14px; text-align: left; border-bottom: 1px solid var(--border); }
        th { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); }
        .durum { font-size: 10px; font-weight: 600; padding: 4px 9px; border-radius: 10px; background: #e8f5ee; color: #2f7a55; }
        .durum.ayrildi { background: #f4efee; color: var(--muted); }
        td form { display: inline; }
        td .ikon { border: none; background: none; color: var(--muted); cursor: pointer; padding: 4px 6px; }
        td .ikon:hover { color: var(--danger); }
        .bos { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 40px; text-align: center; color: var(--muted); font-size: 13px; }
        details.ekle { margin-bottom: 14px; font-size: 12px; }
        details.ekle summary { cursor: pointer; color: var(--rose-dark); margin-bottom: 10px; }
        details.ekle form { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        @media (max-width: 760px) { .kartlar { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'bulten'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">E-bülten Aboneleri</h1></div>
    <div class="content">
        <?php if ($mesaj): ?><div class="uyari <?= $mesaj[0] === 'hata' ? 'hata' : '' ?>"><?= htmlspecialchars($mesaj[1]) ?></div><?php endif; ?>
        <div class="kartlar">
            <div class="kart"><strong><?= (int)$say['aktif'] ?></strong><small>Aktif abone</small></div>
            <div class="kart"><strong><?= (int)$say['son30'] ?></strong><small>Son 30 günde katılan</small></div>
            <div class="kart"><strong><?= (int)$say['ayrilan'] ?></strong><small>Ayrılan</small></div>
        </div>
        <p class="bilgi"><i class="fas fa-info-circle"></i> Abonelere bülten göndermek için <strong>CSV indir</strong> ile listeyi bir e-posta servisine yükleyin;
            her satırda o kişiye özel <strong>abonelikten çıkma bağlantısı</strong> vardır, e-postalarınızın altına mutlaka ekleyin.
            Küçük listeler için “E-posta programında aç” alıcıları gizli (BCC) bir mesaj açar.
            Türkiye’de ticari e-posta göndermeden önce adreslerin <strong>İleti Yönetim Sistemi’ne (İYS)</strong> kaydedilmesi gerekir.</p>

        <div class="arac">
            <nav class="sekmeler">
                <a href="?f=aktif" class="<?= $filtre === 'aktif' ? 'aktif' : '' ?>">Aktif</a>
                <a href="?f=ayrilan" class="<?= $filtre === 'ayrilan' ? 'aktif' : '' ?>">Ayrılan</a>
                <a href="?f=tumu" class="<?= $filtre === 'tumu' ? 'aktif' : '' ?>">Tümü</a>
            </nav>
            <form method="GET">
                <input type="hidden" name="f" value="<?= $filtre ?>">
                <input type="search" name="ara" value="<?= htmlspecialchars($ara) ?>" placeholder="E-posta ara" aria-label="E-posta ara">
                <button class="btn" type="submit"><i class="fas fa-search"></i></button>
            </form>
            <div class="sag">
                <?php if ($aktif_emailler): ?>
                    <a class="btn" href="<?= htmlspecialchars('mailto:?bcc=' . rawurlencode(implode(',', $aktif_emailler)) . '&subject=' . rawurlencode('Splendora’dan haberler')) ?>"><i class="fas fa-envelope"></i> E-posta programında aç</a>
                    <a class="btn ana" href="?indir=csv"><i class="fas fa-file-download"></i> CSV indir</a>
                <?php endif; ?>
            </div>
        </div>

        <details class="ekle">
            <summary><i class="fas fa-plus"></i> Elle abone ekle</summary>
            <form method="POST">
                <?= csrf_input() ?><input type="hidden" name="islem" value="ekle">
                <input type="email" name="email" required maxlength="150" placeholder="ornek@eposta.com" aria-label="E-posta">
                <label><input type="checkbox" name="riza_var" value="1" required> Kişinin e-posta almak için iznini aldım</label>
                <button class="btn ana" type="submit">Ekle</button>
            </form>
        </details>

        <?php if (!$aboneler): ?>
            <div class="bos"><i class="fas fa-envelope-open-text" style="font-size:28px;color:var(--rose-dark);display:block;margin-bottom:10px"></i>
                <?= $ara !== '' ? 'Aramaya uyan abone yok.' : 'Henüz abone yok. Ziyaretçiler sitenin alt kısmındaki formdan katılabilir.' ?></div>
        <?php else: ?>
            <table>
                <tr><th>E-posta</th><th>Durum</th><th>Kayıt</th><th>Kaynak</th><th></th></tr>
                <?php foreach ($aboneler as $a): ?>
                    <tr>
                        <td><?= htmlspecialchars($a['email']) ?></td>
                        <td><span class="durum <?= $a['durum'] === 'Aktif' ? '' : 'ayrildi' ?>"><?= $a['durum'] === 'Aktif' ? 'Aktif' : 'Ayrıldı · ' . date('d.m.Y', strtotime($a['ayrilma'])) ?></span></td>
                        <td><?= date('d.m.Y H:i', strtotime($a['kayit'])) ?></td>
                        <td><?= $a['kaynak'] === 'yonetici' ? 'Elle eklendi' : 'Site formu' ?></td>
                        <td style="text-align:right;white-space:nowrap">
                            <?php if ($a['durum'] === 'Aktif'): ?>
                                <form method="POST" onsubmit="return confirm('Bu kişi bültenden çıkarılsın mı?')">
                                    <?= csrf_input() ?><input type="hidden" name="islem" value="cikar"><input type="hidden" name="id" value="<?= (int)$a['abone_id'] ?>">
                                    <button class="ikon" type="submit" title="Bültenden çıkar" aria-label="Bültenden çıkar"><i class="fas fa-user-minus"></i></button>
                                </form>
                            <?php endif; ?>
                            <form method="POST" onsubmit="return confirm('Kayıt kalıcı olarak silinsin mi? (KVKK silme talebi için)')">
                                <?= csrf_input() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= (int)$a['abone_id'] ?>">
                                <button class="ikon" type="submit" title="Kalıcı olarak sil" aria-label="Kalıcı olarak sil"><i class="fas fa-trash-alt"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
