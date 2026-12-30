<?php
/**
 * Splendora — e-bülten
 *  POST (alt bilgideki form, JSON): csrf_token, email, riza=1, web (bal tuzağı, boş olmalı)
 *  GET ?cikis=ANAHTAR: abonelikten çıkma sayfası (onay düğmeli; bağlantı önizleyicileri yanlışlıkla çıkarmasın)
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'bulten_ayar.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['cikis'])) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $cevap = function (bool $ok, string $mesaj, int $kod = 200) {
        http_response_code($kod);
        exit(json_encode(['ok' => $ok, 'mesaj' => $mesaj], JSON_UNESCAPED_UNICODE));
    };
    csrf_dogrula();
    if (trim((string)($_POST['web'] ?? '')) !== '') $cevap(true, 'Teşekkürler! Bültenimize katıldınız.');   // bot: sessizce geç
    $_SESSION['bulten_kayit'] = array_filter($_SESSION['bulten_kayit'] ?? [], fn($t) => $t > time() - 3600);
    if (count($_SESSION['bulten_kayit']) >= BULTEN_SINIR) $cevap(false, 'Çok fazla deneme yaptınız. Lütfen daha sonra tekrar deneyin.', 429);
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $cevap(false, 'Geçerli bir e-posta adresi girin.', 400);
    if (($_POST['riza'] ?? '') !== '1') $cevap(false, 'Bültene katılmak için ileti iznini onaylayın.', 400);
    $_SESSION['bulten_kayit'][] = time();
    $sonuc = bulten_abone_ekle($db, $email);
    // "zaten abone" ayrıca söylenmez: başkasının e-postasının listede olup olmadığı öğrenilemesin
    $cevap(true, $sonuc === 'geri' ? 'Tekrar hoş geldiniz! Bülten aboneliğiniz yeniden başladı.' : 'Teşekkürler! Bültenimize katıldınız.');
}

// ── Abonelikten çıkma ──
$anahtar = preg_match('/^[a-f0-9]{32}$/', (string)($_REQUEST['cikis'] ?? '')) ? $_REQUEST['cikis'] : '';
$abone = null;
if ($anahtar !== '') {
    $q = $db->prepare("SELECT * FROM bulten_aboneleri WHERE cikis_anahtari = ?");
    $q->execute([$anahtar]);
    $abone = $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$abone) http_response_code(404);
$tamam = false;
if ($abone && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if ($abone['durum'] === 'Aktif') {
        $db->prepare("UPDATE bulten_aboneleri SET durum = 'Ayrıldı', ayrilma = ? WHERE abone_id = ?")->execute([date('Y-m-d H:i:s'), $abone['abone_id']]);
    }
    $tamam = true;
}
// e-postanın yalnızca bir kısmı gösterilir
$gizli = $abone ? preg_replace('/^(.).*?(.)?@/u', '$1•••$2@', $abone['email']) : '';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>E-bülten | Splendora</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        .bulten-sayfa { max-width: 520px; margin: 0 auto; padding: 80px 5% 100px; text-align: center; }
        .bulten-sayfa > i { font-size: 34px; color: var(--logo-color); margin-bottom: 16px; }
        .bulten-sayfa h1 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 28px; color: #2e2222; margin: 0 0 12px; }
        .bulten-sayfa p { font-size: 14px; line-height: 1.8; color: #6b5a5c; margin: 0 0 24px; }
        .bulten-sayfa button, .bulten-sayfa a.dugme { display: inline-block; padding: 13px 30px; border-radius: 30px; border: none; background: var(--button-bg); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; cursor: pointer; text-decoration: none; }
        .bulten-sayfa button:hover, .bulten-sayfa a.dugme:hover { background: var(--logo-color); color: #fff; }
    </style>
</head>
<body>
<?php $aktif_sayfa = ''; include 'header.php'; ?>
<main class="bulten-sayfa">
    <?php if (!$abone): ?>
        <i class="fas fa-envelope-open"></i>
        <h1>Bağlantı geçersiz</h1>
        <p>Bu abonelikten çıkma bağlantısı geçersiz veya eksik kopyalanmış. Yardım için <a href="iletisim.php">bize yazabilirsiniz</a>.</p>
    <?php elseif ($tamam || $abone['durum'] === 'Ayrıldı'): ?>
        <i class="fas fa-check-circle"></i>
        <h1>Abonelikten çıktınız</h1>
        <p><strong><?= htmlspecialchars($gizli) ?></strong> adresine artık bülten göndermeyeceğiz. Fikrinizi değiştirirseniz sayfanın altındaki formdan yeniden katılabilirsiniz.</p>
        <a class="dugme" href="anasayfa.php">Alışverişe dön</a>
    <?php else: ?>
        <i class="fas fa-envelope-open-text"></i>
        <h1>Bültenden ayrılmak mı istiyorsunuz?</h1>
        <p><strong><?= htmlspecialchars($gizli) ?></strong> adresine yeni koleksiyon ve kampanya e-postaları göndermeyi bırakacağız.</p>
        <form method="POST">
            <?= csrf_input() ?>
            <input type="hidden" name="cikis" value="<?= htmlspecialchars($anahtar) ?>">
            <button type="submit">Abonelikten çık</button>
        </form>
    <?php endif; ?>
</main>
<?php include 'footer.php'; ?>
</body>
</html>
