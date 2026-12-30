<?php
/**
 * Splendora — Admin: Hesabım (şifre değiştirme)
 * Giriş yapmış yönetici, mevcut şifresini doğrulayarak yeni şifre belirler.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';

const SIFRE_MIN = 8;
const MAKS_HATALI_DENEME = 5;      // 10 dakikada
const DENEME_SURESI      = 600;

$sorgu = $db->prepare("SELECT * FROM yoneticiler WHERE email = ?");
$sorgu->execute([$_SESSION['admin_email'] ?? '']);
$yonetici = $sorgu->fetch(PDO::FETCH_ASSOC);
if (!$yonetici) {           // hesap silinmiş olabilir: oturumu kapat
    header('Location: logout.php');
    exit;
}

require_once 'iki_adim.php';
$hatalar = [];
$basarili = ($_GET['durum'] ?? '') === 'degisti';
$iki_durum = $_GET['iki'] ?? '';
$eposta_calisiyor = eposta_acik(eposta_ayarlari($db));

// İki adımlı doğrulama aç/kapat, hatırlanan cihazları unut
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['islem'] ?? '', ['iki_ac', 'iki_kapat', 'cihaz_unut'], true)) {
    csrf_dogrula();
    $islem = $_POST['islem'];
    if ($islem === 'iki_ac' && !$eposta_calisiyor) {
        $git = 'eposta_yok';
    } elseif ($islem === 'cihaz_unut') {
        iki_adim_cihazlari_unut($db, (int)$yonetici['yonetici_id']);
        $git = 'unutuldu';
    } else {
        iki_adim_ayarla($db, $islem === 'iki_ac');
        $git = $islem === 'iki_ac' ? 'acildi' : 'kapandi';
    }
    header('Location: hesabim.php?iki=' . $git . '#iki-adim');
    exit;
}

// Son 10 dakikadaki hatalı "mevcut şifre" denemeleri
$_SESSION['sifre_denemeleri'] = array_filter($_SESSION['sifre_denemeleri'] ?? [], fn($t) => $t > time() - DENEME_SURESI);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $mevcut = $_POST['mevcut_sifre'] ?? '';
    $yeni   = $_POST['yeni_sifre'] ?? '';
    $tekrar = $_POST['yeni_sifre_tekrar'] ?? '';

    if (count($_SESSION['sifre_denemeleri']) >= MAKS_HATALI_DENEME) {
        $hatalar[] = 'Çok fazla hatalı deneme yapıldı. Lütfen 10 dakika sonra tekrar deneyin.';
    } elseif (!password_verify($mevcut, $yonetici['sifre'])) {
        $_SESSION['sifre_denemeleri'][] = time();
        $hatalar[] = 'Mevcut şifre yanlış.';
    } else {
        if (mb_strlen($yeni) < SIFRE_MIN)             $hatalar[] = 'Yeni şifre en az ' . SIFRE_MIN . ' karakter olmalı.';
        if (mb_strlen($yeni) > 72)                    $hatalar[] = 'Yeni şifre en fazla 72 karakter olabilir.';
        if (!preg_match('/\p{L}/u', $yeni) || !preg_match('/\d/', $yeni))
                                                      $hatalar[] = 'Yeni şifre en az bir harf ve bir rakam içermeli.';
        if ($yeni !== $tekrar)                        $hatalar[] = 'Yeni şifreler birbiriyle eşleşmiyor.';
        if ($yeni === $mevcut)                        $hatalar[] = 'Yeni şifre mevcut şifreden farklı olmalı.';
        if (stripos($yeni, strtok($yonetici['email'], '@')) !== false)
                                                      $hatalar[] = 'Şifre e-posta adınızı içermemeli.';

        if (!$hatalar) {
            $db->prepare("UPDATE yoneticiler SET sifre = ? WHERE yonetici_id = ?")
               ->execute([password_hash($yeni, PASSWORD_DEFAULT), $yonetici['yonetici_id']]);
            iki_adim_cihazlari_unut($db, (int)$yonetici['yonetici_id']);   // hatırlanan cihazlar yeniden kod istesin
            session_regenerate_id(true);
            $_SESSION['sifre_denemeleri'] = [];
            header('Location: hesabim.php?durum=degisti');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Hesabım</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .kutular { display: grid; grid-template-columns: 300px 1fr; gap: 20px; align-items: start; max-width: 900px; }
        .kutu { background: var(--white); border: 1px solid var(--border); border-radius: 20px; padding: 26px 28px; }
        .kutu h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 19px; margin-bottom: 18px; }

        .profil { text-align: center; }
        .avatar {
            width: 72px; height: 72px; border-radius: 50%; margin: 0 auto 14px;
            background: var(--pink); color: var(--rose-dark); display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif; font-size: 26px;
        }
        .profil strong { display: block; font-size: 15px; font-weight: 600; }
        .profil span { display: block; font-size: 12px; color: var(--muted); margin-top: 4px; word-break: break-all; }

        .alan { margin-bottom: 16px; }
        .alan label { display: block; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 7px; }
        .sifre-kutu { position: relative; }
        .alan input {
            width: 100%; padding: 12px 44px 12px 14px; border: 1px solid var(--border); border-radius: 12px;
            font-family: inherit; font-size: 14px; background: #fff; outline: none;
        }
        .alan input:focus { border-color: var(--rose-dark); box-shadow: 0 0 0 3px var(--pink); }
        .goster {
            position: absolute; right: 8px; top: 50%; transform: translateY(-50%);
            background: none; border: none; color: var(--muted); cursor: pointer; padding: 6px;
        }

        .guc { height: 5px; border-radius: 3px; background: var(--border); margin-top: 8px; overflow: hidden; }
        .guc span { display: block; height: 100%; width: 0; transition: width .3s, background .3s; }
        .kurallar { list-style: none; margin-top: 10px; font-size: 12px; color: var(--muted); }
        .kurallar li { margin: 4px 0; }
        .kurallar li.tamam { color: #4f9a74; }
        .kurallar li i { width: 16px; }

        .btn {
            display: inline-flex; align-items: center; gap: 8px; padding: 13px 24px; border: none; border-radius: 12px;
            background: var(--rose); color: #555; font-family: inherit; font-size: 12px; font-weight: 600;
            letter-spacing: 1.5px; text-transform: uppercase; cursor: pointer;
        }
        .btn:hover { background: var(--rose-dark); color: #fff; }

        .uyari { border-radius: 12px; padding: 13px 16px; font-size: 13px; margin-bottom: 18px; }
        .uyari.hata { background: #fef2f2; color: #b23b3b; border: 1px solid #f5d0d0; }
        .uyari.ok { background: #effaf4; color: #2f7a55; border: 1px solid #cdebdc; }
        .uyari ul { margin-left: 18px; }

        @media (max-width: 800px) { .kutular { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<?php $aktif_admin = 'hesap'; include 'admin_menu.php'; ?>

<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">Hesabım</h1>
    </div>

    <div class="content">
        <div class="kutular">
            <div class="kutu profil">
                <div class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($yonetici['ad'] ?: $yonetici['email'], 0, 1))) ?></div>
                <strong><?= htmlspecialchars(trim($yonetici['ad'] . ' ' . $yonetici['soyad'])) ?></strong>
                <span><?= htmlspecialchars($yonetici['email']) ?></span>
                <?php if (!empty($yonetici['telefon'])): ?><span><?= htmlspecialchars($yonetici['telefon']) ?></span><?php endif; ?>
            </div>

            <div class="kutu">
                <h2>Şifre Değiştir</h2>

                <?php if ($basarili): ?>
                    <div class="uyari ok"><i class="fas fa-check-circle"></i> Şifreniz değiştirildi. Bir sonraki girişte yeni şifrenizi kullanın.</div>
                <?php endif; ?>
                <?php if ($hatalar): ?>
                    <div class="uyari hata"><ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <form method="POST" autocomplete="off" id="sifreFormu">
                    <?= csrf_input() ?>
                    <input type="text" name="kullanici" value="<?= htmlspecialchars($yonetici['email']) ?>" autocomplete="username" hidden>
                    <div class="alan">
                        <label for="mevcut">Mevcut şifre</label>
                        <div class="sifre-kutu">
                            <input type="password" id="mevcut" name="mevcut_sifre" required autocomplete="current-password">
                            <button type="button" class="goster" aria-label="Şifreyi göster"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>
                    <div class="alan">
                        <label for="yeni">Yeni şifre</label>
                        <div class="sifre-kutu">
                            <input type="password" id="yeni" name="yeni_sifre" required minlength="<?= SIFRE_MIN ?>" maxlength="72" autocomplete="new-password">
                            <button type="button" class="goster" aria-label="Şifreyi göster"><i class="fas fa-eye"></i></button>
                        </div>
                        <div class="guc"><span id="gucCubuk"></span></div>
                        <ul class="kurallar" id="kurallar">
                            <li data-kural="uzunluk"><i class="fas fa-circle" style="font-size:6px"></i> En az <?= SIFRE_MIN ?> karakter</li>
                            <li data-kural="harf-rakam"><i class="fas fa-circle" style="font-size:6px"></i> Harf ve rakam</li>
                        </ul>
                    </div>
                    <div class="alan">
                        <label for="tekrar">Yeni şifre (tekrar)</label>
                        <div class="sifre-kutu">
                            <input type="password" id="tekrar" name="yeni_sifre_tekrar" required autocomplete="new-password">
                            <button type="button" class="goster" aria-label="Şifreyi göster"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>
                    <button type="submit" class="btn"><i class="fas fa-key"></i> Şifreyi Değiştir</button>
                </form>
            </div>

            <?php $iki_acik = iki_adim_acik($db);
            $cihaz_sayisi = (int)$db->query("SELECT COUNT(*) FROM yonetici_cihazlar WHERE yonetici_id = " . (int)$yonetici['yonetici_id'] . " AND son_gecerlilik > '" . date('Y-m-d H:i:s') . "'")->fetchColumn(); ?>
            <div class="kutu" id="iki-adim" style="grid-column: 2">
                <h2>Giriş Kodu (İki Adımlı Doğrulama)</h2>
                <?php $iki_mesaj = ['acildi' => ['ok', 'Açıldı. Bundan sonra girişte e-postanıza gelen kod da istenecek.'], 'kapandi' => ['ok', 'Kapatıldı. Giriş yalnızca şifreyle yapılacak.'],
                    'unutuldu' => ['ok', 'Hatırlanan cihazlar unutuldu; hepsinde bir sonraki girişte kod istenecek.'], 'eposta_yok' => ['hata', 'Önce Ödeme ve E-posta Ayarları sayfasından e-posta gönderimini açın ve deneme e-postası gönderin.']][$iki_durum] ?? null; ?>
                <?php if ($iki_mesaj): ?><div class="uyari <?= $iki_mesaj[0] ?>"><?= htmlspecialchars($iki_mesaj[1]) ?></div><?php endif; ?>
                <p style="font-size:13px;line-height:1.7;color:#666;margin-bottom:14px">Açıkken panele girişte şifrenizden sonra <strong><?= htmlspecialchars($yonetici['email']) ?></strong> adresine gelen 6 haneli kod da istenir.
                    Şifreniz başkasının eline geçse bile e-postanıza erişemeyen kimse giremez.</p>
                <p style="font-size:13px;margin-bottom:16px">Durum: <?= $iki_acik ? ($eposta_calisiyor ? '<strong style="color:#2f7a55"><i class="fas fa-shield-alt"></i> Açık</strong>' : '<strong style="color:#b23b3b">Açık ama e-posta gönderimi kapalı olduğu için şu an kod istenmiyor</strong>') : '<strong style="color:#999">Kapalı</strong>' ?>
                    <?php if ($iki_acik && $cihaz_sayisi): ?> · <?= $cihaz_sayisi ?> hatırlanan cihaz<?php endif; ?></p>
                <div style="display:flex;gap:10px;flex-wrap:wrap">
                    <form method="POST"><?= csrf_input() ?><input type="hidden" name="islem" value="<?= $iki_acik ? 'iki_kapat' : 'iki_ac' ?>">
                        <button type="submit" class="btn" <?= !$iki_acik && !$eposta_calisiyor ? 'disabled title="Önce e-posta gönderimini açın" style="opacity:.5;cursor:not-allowed"' : '' ?>><i class="fas <?= $iki_acik ? 'fa-unlock' : 'fa-shield-alt' ?>"></i> <?= $iki_acik ? 'Kapat' : 'Aç' ?></button></form>
                    <?php if ($cihaz_sayisi): ?><form method="POST"><?= csrf_input() ?><input type="hidden" name="islem" value="cihaz_unut"><button type="submit" class="btn" style="background:#fff;border:1px solid var(--border)"><i class="fas fa-laptop"></i> Hatırlanan cihazları unut</button></form><?php endif; ?>
                </div>
                <?php if (!$eposta_calisiyor): ?><p style="font-size:12px;color:#999;margin-top:12px">Bu özellik e-posta gönderimi çalışırken kullanılabilir: <a href="odeme_ayarlari.php" style="color:var(--rose-dark)">Ödeme ve E-posta Ayarları</a>.</p><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.goster').forEach(b => b.addEventListener('click', () => {
    const input = b.previousElementSibling;
    const goster = input.type === 'password';
    input.type = goster ? 'text' : 'password';
    b.innerHTML = '<i class="fas ' + (goster ? 'fa-eye-slash' : 'fa-eye') + '"></i>';
}));

const yeni = document.getElementById('yeni');
const cubuk = document.getElementById('gucCubuk');
yeni.addEventListener('input', () => {
    const s = yeni.value;
    const uzunluk = s.length >= <?= SIFRE_MIN ?>;
    const harfRakam = /\p{L}/u.test(s) && /\d/.test(s);
    document.querySelector('[data-kural=uzunluk]').classList.toggle('tamam', uzunluk);
    document.querySelector('[data-kural=harf-rakam]').classList.toggle('tamam', harfRakam);
    let puan = 0;
    if (s.length >= 8) puan++;
    if (s.length >= 12) puan++;
    if (/[a-zçğıöşü]/.test(s) && /[A-ZÇĞİÖŞÜ]/.test(s)) puan++;
    if (/\d/.test(s)) puan++;
    if (/[^\p{L}\d]/u.test(s)) puan++;
    const renk = ['#e07070', '#e07070', '#d4a840', '#d4a840', '#7abf9a', '#4f9a74'][puan];
    cubuk.style.width = (s ? Math.max(15, puan * 20) : 0) + '%';
    cubuk.style.background = renk;
});
</script>
</body>
</html>
