<?php
/**
 * Splendora — Yönetici girişinde iki adımlı doğrulama (e-postaya 6 haneli kod).
 * Hesabım sayfasından açılır. E-posta gönderimi kapalıysa devreye girmez (yöneticinin kilitli kalmaması için).
 * "Bu cihazı 30 gün hatırla" seçilirse tarayıcıya bir anahtar yazılır; veritabanında yalnızca özeti (sha256) tutulur.
 * Şifre değişince hatırlanan cihazların hepsi unutulur.
 */
require_once __DIR__ . '/eposta.php';

const IKI_ADIM_KOD_SURE   = 600;     // kod 10 dakika geçerli
const IKI_ADIM_DENEME     = 5;       // bir koda en fazla 5 deneme
const IKI_ADIM_YENIDEN    = 60;      // yeni kod en erken 60 sn sonra
const IKI_ADIM_CIHAZ_GUN  = 30;
const IKI_ADIM_CEREZ      = 'splendora_cihaz';

function iki_adim_acik(PDO $db): bool
{
    $s = $db->prepare("SELECT deger FROM site_ayarlari WHERE anahtar = 'admin_iki_adim'");
    $s->execute();
    return $s->fetchColumn() === '1';
}

function iki_adim_ayarla(PDO $db, bool $acik): void
{
    $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = 'admin_iki_adim'")->execute();
    $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES ('admin_iki_adim', ?, 'Yönetici girişinde e-posta kodu', 'guvenlik')")->execute([$acik ? '1' : '0']);
}

/** Giriş için kod gerekiyor mu? (ayar açık, e-posta çalışıyor ve bu cihaz hatırlanmıyor) */
function iki_adim_gerekli(PDO $db, array $yonetici): bool
{
    if (!iki_adim_acik($db) || !eposta_acik(eposta_ayarlari($db))) return false;
    return !iki_adim_cihaz_taniniyor($db, (int)$yonetici['yonetici_id']);
}

function iki_adim_cihaz_taniniyor(PDO $db, int $yonetici_id): bool
{
    $anahtar = (string)($_COOKIE[IKI_ADIM_CEREZ] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $anahtar)) return false;
    $s = $db->prepare("SELECT cihaz_id FROM yonetici_cihazlar WHERE yonetici_id = ? AND anahtar_ozet = ? AND son_gecerlilik > ?");
    $s->execute([$yonetici_id, hash('sha256', $anahtar), date('Y-m-d H:i:s')]);
    $id = $s->fetchColumn();
    if ($id) $db->prepare("UPDATE yonetici_cihazlar SET son_kullanim = ? WHERE cihaz_id = ?")->execute([date('Y-m-d H:i:s'), $id]);
    return (bool)$id;
}

function iki_adim_cihaz_hatirla(PDO $db, int $yonetici_id): void
{
    $anahtar = bin2hex(random_bytes(32));
    $simdi = date('Y-m-d H:i:s');
    $db->prepare("DELETE FROM yonetici_cihazlar WHERE son_gecerlilik < ?")->execute([$simdi]);
    $db->prepare("INSERT INTO yonetici_cihazlar (yonetici_id, anahtar_ozet, tarayici, olusturma, son_kullanim, son_gecerlilik) VALUES (?, ?, ?, ?, ?, ?)")
       ->execute([$yonetici_id, hash('sha256', $anahtar), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200), $simdi, $simdi, date('Y-m-d H:i:s', time() + IKI_ADIM_CIHAZ_GUN * 86400)]);
    setcookie(IKI_ADIM_CEREZ, $anahtar, ['expires' => time() + IKI_ADIM_CIHAZ_GUN * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
}

function iki_adim_cihazlari_unut(PDO $db, int $yonetici_id): void
{
    $db->prepare("DELETE FROM yonetici_cihazlar WHERE yonetici_id = ?")->execute([$yonetici_id]);
}

/** Yeni kod üretir, oturuma (özet olarak) yazar ve e-postayla gönderir. */
function iki_adim_kod_gonder(PDO $db, array $yonetici): bool
{
    $kod = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $tuz = bin2hex(random_bytes(16));
    $_SESSION['iki_adim'] = ['id' => (int)$yonetici['yonetici_id'], 'email' => $yonetici['email'], 'tuz' => $tuz,
        'ozet' => hash_hmac('sha256', $kod, $tuz), 'bitis' => time() + IKI_ADIM_KOD_SURE, 'deneme' => 0, 'gonderim' => time()];
    require_once __DIR__ . '/eposta_sablon.php';
    $icerik = e_paragraf('Yönetim paneline giriş için doğrulama kodunuz:')
        . '<p style="font-family:Georgia,serif;font-size:34px;letter-spacing:10px;text-align:center;color:#4a2f2c;margin:18px 0 22px"><strong>' . $kod . '</strong></p>'
        . e_paragraf('Kod 10 dakika geçerlidir ve yalnızca bir kez kullanılabilir.')
        . e_kutu('Bu girişi siz yapmadıysanız şifreniz başkasının elinde olabilir: panele girip <strong>Hesabım</strong> sayfasından şifrenizi hemen değiştirin.');
    return eposta_gonder($db, $yonetici['email'], "Giriş kodunuz: $kod — Splendora", eposta_sablonu('Giriş doğrulama kodu', $icerik));
}

/** Girilen kodu doğrular. Dönüş: 'tamam' | 'hatali' | 'sure' | 'deneme' | 'yok' */
function iki_adim_dogrula(string $girilen): string
{
    $b = $_SESSION['iki_adim'] ?? null;
    if (!$b) return 'yok';
    if (time() > $b['bitis']) return 'sure';
    if ($b['deneme'] >= IKI_ADIM_DENEME) return 'deneme';
    $girilen = preg_replace('/\D/', '', $girilen);
    if (strlen($girilen) === 6 && hash_equals($b['ozet'], hash_hmac('sha256', $girilen, $b['tuz']))) return 'tamam';
    $_SESSION['iki_adim']['deneme']++;
    return $_SESSION['iki_adim']['deneme'] >= IKI_ADIM_DENEME ? 'deneme' : 'hatali';
}

/** E-posta adresini gizleyerek gösterir: el***@gmail.com */
function iki_adim_eposta_gizle(string $e): string
{
    [$ad, $alan] = array_pad(explode('@', $e, 2), 2, '');
    return mb_substr($ad, 0, 2) . str_repeat('•', max(2, min(6, mb_strlen($ad) - 2))) . '@' . $alan;
}
