<?php
/**
 * Splendora — Hediye çeki yardımcıları
 * Satın alma: hediye_ceki.php (Havale / EFT) → "Ödeme bekliyor"; panelde ödeme onaylanınca "Aktif" olur ve kod gösterilir.
 * Kullanım: ödeme sayfasında kod girilir; bakiye kadar düşülür (kalan bakiye sonraki siparişte kullanılabilir).
 * Sipariş iptal edilirse kullanılan tutar çeke geri yüklenir.
 */
const HCEK_TUTARLAR     = [250, 500, 1000, 2000];   // hazır seçenekler (TL)
const HCEK_EN_AZ        = 100;
const HCEK_EN_COK       = 10000;
const HCEK_GECERLILIK_AY = 12;                      // aktifleştiği günden itibaren
const HCEK_DENEME_SINIRI = 10;                      // 10 dakikada en fazla hatalı kod denemesi
const HCEK_DURUMLAR     = ['Ödeme bekliyor', 'Aktif', 'İptal'];
const HCEK_ALFABE       = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // karışan karakterler (0/O, 1/I) yok

function hcek_acik(PDO $db): bool
{
    try {
        $d = $db->query("SELECT deger FROM site_ayarlari WHERE anahtar = 'hcek_aktif'")->fetchColumn();
    } catch (PDOException $e) { return false; }
    return $d === false ? true : $d === '1';
}

/** Yeni, benzersiz kod: SPL + 8 karakter (gösterim: SPL-XXXX-XXXX) */
function hcek_kod_uret(PDO $db): string
{
    $q = $db->prepare("SELECT COUNT(*) FROM hediye_cekleri WHERE kod = ?");
    do {
        $kod = 'SPL';
        for ($i = 0; $i < 8; $i++) $kod .= HCEK_ALFABE[random_int(0, strlen(HCEK_ALFABE) - 1)];
        $q->execute([$kod]);
    } while ($q->fetchColumn() > 0);
    return $kod;
}

/** Kullanıcının yazdığı kodu karşılaştırılabilir hâle getirir ("spl-ab12 cd34" → "SPLAB12CD34") */
function hcek_kod_temizle(string $ham): string
{
    return substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($ham)), 0, 20);
}

function hcek_kod_yaz(string $kod): string
{
    return strlen($kod) === 11 ? substr($kod, 0, 3) . '-' . substr($kod, 3, 4) . '-' . substr($kod, 7, 4) : $kod;
}

function hcek_bul(PDO $db, string $kod): ?array
{
    $kod = hcek_kod_temizle($kod);
    if ($kod === '') return null;
    $q = $db->prepare("SELECT * FROM hediye_cekleri WHERE kod = ?");
    $q->execute([$kod]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Çek kullanılabilir mi? '' = evet, değilse müşteriye gösterilecek açıklama */
function hcek_kullanim_hatasi(?array $cek): string
{
    if (!$cek) return 'Bu hediye çeki kodu bulunamadı.';
    if ($cek['durum'] === 'Ödeme bekliyor') return 'Bu hediye çekinin ödemesi henüz onaylanmadı.';
    if ($cek['durum'] !== 'Aktif') return 'Bu hediye çeki geçerli değil.';
    if (!empty($cek['son_kullanma']) && $cek['son_kullanma'] < date('Y-m-d')) return 'Bu hediye çekinin süresi ' . date('d.m.Y', strtotime($cek['son_kullanma'])) . ' tarihinde doldu.';
    if ((float)$cek['bakiye'] <= 0) return 'Bu hediye çekinin bakiyesi kalmadı.';
    return '';
}

/** Ödeme onaylanınca: Aktif yap, geçerlilik tarihini başlat */
function hcek_aktiflestir(PDO $db, int $cek_id): bool
{
    $q = $db->prepare("UPDATE hediye_cekleri SET durum = 'Aktif', aktiflesme = ?, son_kullanma = ? WHERE cek_id = ? AND durum = 'Ödeme bekliyor'");
    $q->execute([date('Y-m-d H:i:s'), date('Y-m-d', strtotime('+' . HCEK_GECERLILIK_AY . ' months')), $cek_id]);
    return $q->rowCount() > 0;
}

/** Bakiye hareketi (− kullanım, + iade) */
function hcek_hareket(PDO $db, int $cek_id, float $tutar, ?int $siparis_id, string $aciklama): void
{
    $db->prepare("INSERT INTO hediye_ceki_hareketleri (cek_id, siparis_id, tutar, aciklama, tarih) VALUES (?, ?, ?, ?, ?)")
       ->execute([$cek_id, $siparis_id, round($tutar, 2), mb_substr($aciklama, 0, 100), date('Y-m-d H:i:s')]);
}

/**
 * Sipariş iptal edilince kullanılan tutarı çeke geri yükler; iptal geri alınınca yeniden düşer.
 * Açık bir işlem (transaction) içinde çağrılmalı. Dönüş: true = tamam, false = bakiye yetmedi (iptal geri alınamaz)
 */
function hcek_siparis_iptal(PDO $db, int $siparis_id, bool $iptale): bool
{
    $s = $db->prepare("SELECT hediye_ceki_kodu, hediye_ceki_tutari FROM siparisler WHERE siparis_id = ?");
    $s->execute([$siparis_id]);
    $sip = $s->fetch(PDO::FETCH_ASSOC);
    $tutar = (float)($sip['hediye_ceki_tutari'] ?? 0);
    if (!$sip || $tutar <= 0 || empty($sip['hediye_ceki_kodu'])) return true;
    $cek = hcek_bul($db, $sip['hediye_ceki_kodu']);
    if (!$cek) return true;
    if ($iptale) {
        $db->prepare("UPDATE hediye_cekleri SET bakiye = bakiye + ? WHERE cek_id = ?")->execute([$tutar, $cek['cek_id']]);
        hcek_hareket($db, (int)$cek['cek_id'], $tutar, $siparis_id, "Sipariş #$siparis_id iptal edildi, tutar iade");
        return true;
    }
    $u = $db->prepare("UPDATE hediye_cekleri SET bakiye = bakiye - ? WHERE cek_id = ? AND bakiye >= ?");
    $u->execute([$tutar, $cek['cek_id'], $tutar]);
    if ($u->rowCount() === 0) return false;
    hcek_hareket($db, (int)$cek['cek_id'], -$tutar, $siparis_id, "Sipariş #$siparis_id iptali geri alındı");
    return true;
}
