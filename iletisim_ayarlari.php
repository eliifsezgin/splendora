<?php
/**
 * Splendora — Admin: WhatsApp, telefon, e-posta ve sosyal medya adresleri.
 * Boş bırakılan bilgi vitrinde gösterilmez.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'iletisim_ayar.php';

$ayar = iletisim_ayarlari($db);
$form = $ayar;
if ($form['whatsapp'] !== '') $form['whatsapp'] = whatsapp_goster($form['whatsapp']);
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    foreach (array_keys(ILETISIM_ALANLAR) as $k) $form[$k] = trim(preg_replace('/\s+/u', ' ', (string)($_POST[$k] ?? '')));
    $kayit = $form;

    if ($form['whatsapp'] !== '') {
        $n = whatsapp_numara($form['whatsapp']);
        if ($n === null) $hatalar[] = 'WhatsApp numarası geçersiz. Örnek: 0532 123 45 67';
        else $kayit['whatsapp'] = $n;
    }
    if (mb_strlen($form['whatsapp_mesaj']) > 200) $hatalar[] = 'Hazır mesaj en fazla 200 karakter olabilir.';
    if (mb_strlen($form['telefon']) > 30 || ($form['telefon'] !== '' && !preg_match('/^[0-9+() \-]{7,30}$/', $form['telefon']))) {
        $hatalar[] = 'Telefon numarası geçersiz.';
    }
    if ($form['email'] !== '' && (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 150)) {
        $hatalar[] = 'E-posta adresi geçersiz.';
    }
    foreach (SOSYAL_ALAN_ADI as $ag => $alan) {
        $l = sosyal_link($ag, $form[$ag]);
        if ($l === null) $hatalar[] = ILETISIM_ALANLAR[$ag][1] . " adresi geçersiz: $alan adresi ya da kullanıcı adı girin.";
        else $kayit[$ag] = $l;
    }

    if (!$hatalar) {
        try {
            iletisim_kaydet($db, $kayit);
            header('Location: iletisim_ayarlari.php?kaydedildi=1');
            exit;
        } catch (PDOException $e) {
            error_log('İletişim ayarları kaydedilemedi: ' . $e->getMessage());
            $hatalar[] = 'Kaydedilemedi, lütfen tekrar deneyin.';
        }
    }
}
$wa_onizleme = $ayar['whatsapp'] !== '' ? whatsapp_link($ayar) : '';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | İletişim ve Sosyal Medya</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .izgara { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 22px; align-items: start; max-width: 1000px; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 22px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 18px; margin: 0 0 4px; }
        .kart > p { font-size: 12px; color: var(--muted); margin: 0 0 16px; line-height: 1.6; }
        .alan { margin-bottom: 14px; }
        .alan label { display: flex; align-items: center; gap: 8px; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
        .alan label i { font-size: 14px; color: var(--rose-dark); width: 16px; text-align: center; }
        .alan input, .alan textarea { width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; background: #fff; }
        .alan textarea { resize: vertical; min-height: 60px; }
        .alan input:focus, .alan textarea:focus { outline: none; border-color: var(--rose-dark); }
        .ipucu { font-size: 11px; color: var(--muted); margin-top: 4px; line-height: 1.5; }
        .ipucu a { color: var(--rose-dark); }
        .kaydet { padding: 12px 34px; border: none; border-radius: 12px; background: var(--rose); color: #555; cursor: pointer; font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; margin-top: 18px; }
        .kaydet:hover { background: var(--rose-dark); color: #fff; }
        .uyari { border-radius: 12px; padding: 12px 14px; font-size: 13px; margin-bottom: 16px; max-width: 1000px; }
        .uyari.hata { background: #fef2f2; color: #b23b3b; border: 1px solid #f5d0d0; }
        .uyari.ok { background: #effaf4; color: #2f7a55; border: 1px solid #cdebdc; }
        .uyari ul { margin: 0; padding-left: 18px; }
        .durum { font-size: 10px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; padding: 5px 12px; border-radius: 20px; }
        .durum.ok { background: #effaf4; color: #2f7a55; } .durum.kapali { background: #f3f0f0; color: #888; }
    </style>
</head>
<body>
<?php $aktif_admin = 'iletisim'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">İletişim ve Sosyal Medya</h1>
        <span class="durum <?= $ayar['whatsapp'] !== '' ? 'ok' : 'kapali' ?>">WhatsApp düğmesi <?= $ayar['whatsapp'] !== '' ? 'açık' : 'kapalı' ?></span>
    </div>
    <div class="content">
        <?php if (isset($_GET['kaydedildi'])): ?><div class="uyari ok"><i class="fas fa-check-circle"></i> Kaydedildi. Sitedeki bilgiler güncellendi.</div><?php endif; ?>
        <?php if ($hatalar): ?><div class="uyari hata"><ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

        <form method="POST">
            <?= csrf_input() ?>
            <div class="izgara">
                <section class="kart">
                    <h2>WhatsApp ve iletişim</h2>
                    <p>Numara girildiğinde sitenin sağ alt köşesinde WhatsApp düğmesi çıkar; ürün sayfasında mesaja ürünün adı ve bağlantısı eklenir. Boş bırakırsanız düğme gizlenir.</p>
                    <div class="alan">
                        <label for="whatsapp"><i class="fab fa-whatsapp"></i> WhatsApp numarası</label>
                        <input type="tel" id="whatsapp" name="whatsapp" maxlength="25" placeholder="0532 123 45 67" value="<?= htmlspecialchars($form['whatsapp']) ?>">
                        <?php if ($wa_onizleme): ?><div class="ipucu"><a href="<?= htmlspecialchars($wa_onizleme) ?>" target="_blank" rel="noopener">Bağlantıyı dene <i class="fas fa-external-link-alt"></i></a></div><?php endif; ?>
                    </div>
                    <div class="alan">
                        <label for="whatsapp_mesaj"><i class="far fa-comment-dots"></i> Hazır mesaj</label>
                        <textarea id="whatsapp_mesaj" name="whatsapp_mesaj" maxlength="200" placeholder="<?= htmlspecialchars(ILETISIM_VARSAYILAN_MESAJ) ?>"><?= htmlspecialchars($form['whatsapp_mesaj']) ?></textarea>
                        <div class="ipucu">Müşterinin mesaj kutusuna önceden yazılır; boşsa: “<?= htmlspecialchars(ILETISIM_VARSAYILAN_MESAJ) ?>”</div>
                    </div>
                    <div class="alan">
                        <label for="telefon"><i class="fas fa-phone"></i> Telefon</label>
                        <input type="tel" id="telefon" name="telefon" maxlength="30" placeholder="0264 123 45 67" value="<?= htmlspecialchars($form['telefon']) ?>">
                    </div>
                    <div class="alan">
                        <label for="email"><i class="far fa-envelope"></i> E-posta</label>
                        <input type="email" id="email" name="email" maxlength="150" placeholder="merhaba@splendora.com" value="<?= htmlspecialchars($form['email']) ?>">
                        <div class="ipucu">Telefon ve e-posta İletişim sayfasında gösterilir.</div>
                    </div>
                </section>
                <section class="kart">
                    <h2>Sosyal medya</h2>
                    <p>Hesap adresini ya da yalnızca kullanıcı adını (ör. @splendora) yazın. Girilen simgeler alt bilgide ve menüde tıklanabilir olur.</p>
                    <?php foreach (['instagram' => 'fa-instagram', 'pinterest' => 'fa-pinterest', 'tiktok' => 'fa-tiktok'] as $ag => $ikon): ?>
                        <div class="alan">
                            <label for="<?= $ag ?>"><i class="fab <?= $ikon ?>"></i> <?= ILETISIM_ALANLAR[$ag][1] ?></label>
                            <input type="text" id="<?= $ag ?>" name="<?= $ag ?>" maxlength="200" placeholder="https://www.<?= SOSYAL_ALAN_ADI[$ag] ?>/…" value="<?= htmlspecialchars($form[$ag]) ?>">
                        </div>
                    <?php endforeach; ?>
                </section>
            </div>
            <button type="submit" class="kaydet"><i class="fas fa-save" style="margin-right:6px"></i> Kaydet</button>
        </form>
    </div>
</div>
</body>
</html>
