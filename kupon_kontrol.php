<?php
/**
 * Splendora — ödeme sayfasındaki "Uygula" düğmesi: kodu ve indirimi önceden gösterir.
 * POST: csrf_token, kod, sepet (JSON [{id, qty}]) → JSON {ok, kod, indirim, aciklama, mesaj}
 * Asıl denetim sipariş kaydedilirken siparis.php'de yeniden yapılır.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'yardimci.php';
require_once 'kupon.php';
require_once 'set_ayar.php';
require_once 'kisisel.php';

const KUPON_DENEME_SINIRI = 10;   // 10 dakikada en fazla hatalı deneme

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'mesaj' => 'Geçersiz istek.']));
}
csrf_dogrula();

$cevap = function (bool $ok, string $mesaj, array $ek = []) {
    exit(json_encode(['ok' => $ok, 'mesaj' => $mesaj] + $ek, JSON_UNESCAPED_UNICODE));
};

// Kod tahminine karşı: hatalı denemeleri say
$_SESSION['kupon_hatalari'] = array_filter($_SESSION['kupon_hatalari'] ?? [], fn($t) => $t > time() - 600);
if (count($_SESSION['kupon_hatalari']) >= KUPON_DENEME_SINIRI) {
    $cevap(false, 'Çok fazla deneme yaptınız. Lütfen birkaç dakika sonra tekrar deneyin.');
}

// Sepet ara toplamı: fiyatlar veritabanından
$ara_toplam = 0.0;
$sepet = json_decode($_POST['sepet'] ?? '[]', true);
if (is_array($sepet) && $sepet) {
    $adetler = [];
    $yazili = [];   // kişiye özel yazılı adet (yazı ücreti için)
    foreach ($sepet as $s) {
        $id = filter_var($s['id'] ?? null, FILTER_VALIDATE_INT);
        $qty = filter_var($s['qty'] ?? null, FILTER_VALIDATE_INT);
        if ($id && $qty > 0 && is_string($s['yazi'] ?? '') && trim($s['yazi'] ?? '') !== '') $yazili[$id] = ($yazili[$id] ?? 0) + min(20, $qty);
        if ($id && $qty > 0) $adetler[$id] = ($adetler[$id] ?? 0) + min(20, $qty);   // satır başına 20 (aynı ürünün farklı ölçüleri ayrı satır)
    }
    if ($adetler) {
        $q = $db->prepare("SELECT u.urun_id, u.seri, u.kisisel_aktif, u.kisisel_ucret, " . SATIS_FIYATI_SQL . " AS fiyat FROM urunler u
                           WHERE u.stok > 0 AND u.urun_id IN (" . implode(',', array_fill(0, count($adetler), '?')) . ")");
        $q->execute(array_keys($adetler));
        $set_kalem = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $ara_toplam += $u['fiyat'] * $adetler[(int)$u['urun_id']];
            if (kisisel_acik($u)) $ara_toplam += kisisel_ucret($u) * ($yazili[(int)$u['urun_id']] ?? 0);
            $set_kalem[] = ['urun_id' => $u['urun_id'], 'seri' => $u['seri'], 'fiyat' => $u['fiyat'], 'adet' => $adetler[(int)$u['urun_id']]];
        }
        $ara_toplam -= set_indirimi_hesapla($set_kalem, set_ayarlari($db))['indirim'];   // kod, set indirimi düşülmüş tutara uygulanır
    }
}
if ($ara_toplam <= 0) $cevap(false, 'Sepetiniz boş.');

$kupon = kupon_bul($db, (string)($_POST['kod'] ?? ''));
$sonuc = kupon_hesapla($kupon, $ara_toplam);
if ($sonuc['hata'] !== '') {
    if (!$kupon) $_SESSION['kupon_hatalari'][] = time();   // yalnızca var olmayan kodlar sayılır
    $cevap(false, $sonuc['hata']);
}
$cevap(true, 'İndirim kodu uygulandı.', [
    'kod'      => $kupon['kod'],
    'indirim'  => $sonuc['indirim'],
    'aciklama' => kupon_aciklama($kupon),
]);
