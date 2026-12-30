<?php
/**
 * Splendora — Çerezsiz ziyaretçi istatistiği.
 * Hiçbir çerez yazılmaz, IP adresi saklanmaz. Tekil ziyaretçi, "günlük gizli anahtar + IP + tarayıcı" bilgisinin
 * tek yönlü özetiyle (sha256) sayılır; anahtar her gün değiştiği için aynı kişi günler arasında eşleştirilemez,
 * özetler de ertesi gün silinir. Geriye yalnızca günlük toplam sayılar kalır.
 * Arama motoru botları ve yönetici oturumu sayılmaz.
 */

const ZIYARET_BOT_DESENI = '/bot|crawl|spider|slurp|facebookexternalhit|preview|curl|wget|python|java\/|headless|lighthouse|monitor|scan|http-client|go-http|okhttp|feed/i';

/** Bir sayacı 1 artırır (yoksa oluşturur). Satır yeni oluşturulduysa true döner. */
function ziyaret_arttir(PDO $db, string $gun, string $tur, string $anahtar = ''): bool
{
    $anahtar = mb_substr($anahtar, 0, 120);
    $g = $db->prepare("UPDATE ziyaret_istatistik SET adet = adet + 1 WHERE gun = ? AND tur = ? AND anahtar = ?");
    $g->execute([$gun, $tur, $anahtar]);
    if ($g->rowCount() > 0) return false;
    try {
        $db->prepare("INSERT INTO ziyaret_istatistik (gun, tur, anahtar, adet) VALUES (?, ?, ?, 1)")->execute([$gun, $tur, $anahtar]);
        return true;
    } catch (PDOException $e) {   // aynı anda başka bir istek oluşturduysa
        $g->execute([$gun, $tur, $anahtar]);
        return false;
    }
}

function ziyaret_gizli_anahtar(PDO $db): string
{
    $s = $db->query("SELECT deger FROM site_ayarlari WHERE anahtar = 'istatistik_anahtar'")->fetchColumn();
    if (is_string($s) && strlen($s) === 64) return $s;
    $yeni = bin2hex(random_bytes(32));
    $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = 'istatistik_anahtar'")->execute();
    $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES ('istatistik_anahtar', ?, 'İstatistik gizli anahtarı', 'sistem')")->execute([$yeni]);
    return $yeni;
}

/** Arama terimini sayılabilir hale getirir (küçük harf, tek boşluk, en fazla 60 karakter). */
function ziyaret_arama_temizle(string $q): string
{
    return mb_substr(trim(preg_replace('/\s+/u', ' ', mb_strtolower($q, 'UTF-8'))), 0, 60);
}

/**
 * Vitrin sayfası görüntülenmesini kaydeder.
 * $ek: ['urun' => urun_id]  ya da  ['arama' => terim, 'sonuc' => bulunan ürün sayısı]
 */
function ziyaret_kaydet(PDO $db, string $sayfa, array $ek = []): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !empty($_SESSION['admin_giris'])) return;
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match(ZIYARET_BOT_DESENI, $ua)) return;
    if (($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? '') !== '') return;   // tarayıcının önden yüklemesi

    $gun = date('Y-m-d');
    $sayfa = preg_replace('/[^a-z0-9_]/', '', strtolower($sayfa)) ?: 'diger';
    ziyaret_arttir($db, $gun, 'goruntuleme');
    ziyaret_arttir($db, $gun, 'sayfa', $sayfa);

    // Tekil ziyaretçi: günlük değişen özet
    $iz = hash('sha256', ziyaret_gizli_anahtar($db) . '|' . $gun . '|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $ua);
    $yeni_ziyaretci = false;
    try {
        $db->prepare("INSERT INTO ziyaretci_izleri (gun, iz) VALUES (?, ?)")->execute([$gun, $iz]);
        $yeni_ziyaretci = true;
    } catch (PDOException $e) { /* bugün zaten sayıldı */ }
    if ($yeni_ziyaretci) {
        if (ziyaret_arttir($db, $gun, 'ziyaretci')) {   // günün ilk ziyaretçisi: dünkü özetleri sil
            $db->prepare("DELETE FROM ziyaretci_izleri WHERE gun < ?")->execute([$gun]);
        }
        ziyaret_arttir($db, $gun, 'cihaz', preg_match('/Mobile|Android|iPhone|iPad/i', $ua) ? 'mobil' : 'masaustu');
        // Nereden geldi? (yalnızca alan adı; başka sitelerden gelenler)
        $kaynak = strtolower((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
        $kendi = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $kaynak = preg_replace('/^(www|m|l|lm)\./', '', $kaynak);
        ziyaret_arttir($db, $gun, 'kaynak', ($kaynak === '' || $kaynak === preg_replace('/^www\./', '', $kendi)) ? '' : $kaynak);
    }

    if (!empty($ek['urun'])) ziyaret_arttir($db, $gun, 'urun', (string)(int)$ek['urun']);
    if (isset($ek['arama']) && ($t = ziyaret_arama_temizle((string)$ek['arama'])) !== '') {
        ziyaret_arttir($db, $gun, 'arama', $t);
        if ((int)($ek['sonuc'] ?? 0) === 0) ziyaret_arttir($db, $gun, 'arama_bos', $t);
    }
}
