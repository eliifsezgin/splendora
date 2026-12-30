<?php
/**
 * Splendora — sipariş durumu ortak işlemleri (admin sipariş sayfası ve ödeme zaman aşımı kullanır).
 */
require_once __DIR__ . '/secenek.php';

/**
 * Sipariş durumunu değiştirir; iptal edilen siparişin ürünlerini stoğa geri koyar,
 * iptal geri alınırsa stoktan yeniden düşer (stok yetmiyorsa değişiklik yapılmaz).
 * Dönüş: '' (normal), 'stok_iade', 'stok_dusuldu' veya 'stok_yetersiz'
 */
function siparis_durumu_degistir(PDO $db, int $id, string $yeni, bool $eposta = true): string
{
    $db->beginTransaction();
    try {
        $s = $db->prepare("SELECT durum FROM siparisler WHERE siparis_id = ?");
        $s->execute([$id]);
        $eski = $s->fetchColumn();
        if ($eski === false || $eski === $yeni) {
            $db->rollBack();
            return '';
        }

        $sonuc = '';
        $iptale  = $yeni === 'İptal' && $eski !== 'İptal';
        $iptalden = $eski === 'İptal' && $yeni !== 'İptal';

        if ($iptale || $iptalden) {
            $k = $db->prepare("SELECT urun_id, secenek_id, adet FROM siparis_detaylari WHERE siparis_id = ?");
            $k->execute([$id]);
            foreach ($k->fetchAll(PDO::FETCH_ASSOC) as $kalem) {
                $sid = (int)($kalem['secenek_id'] ?? 0);
                if ($iptale) {
                    if ($sid) {   // seçilen ölçünün stoğuna geri ekle (ölçü silinmişse atlanır)
                        $db->prepare("UPDATE urun_secenekleri SET stok = stok + ? WHERE secenek_id = ? AND urun_id = ?")
                           ->execute([$kalem['adet'], $sid, $kalem['urun_id']]);
                    }
                    $db->prepare("UPDATE urunler SET stok = stok + ? WHERE urun_id = ?")->execute([$kalem['adet'], $kalem['urun_id']]);
                } else {
                    if ($sid) {
                        $u = $db->prepare("UPDATE urun_secenekleri SET stok = stok - ? WHERE secenek_id = ? AND urun_id = ? AND stok >= ?");
                        $u->execute([$kalem['adet'], $sid, $kalem['urun_id'], $kalem['adet']]);
                        if ($u->rowCount() === 0) {
                            $db->rollBack();
                            return 'stok_yetersiz';
                        }
                    }
                    $u = $db->prepare("UPDATE urunler SET stok = stok - ? WHERE urun_id = ? AND stok >= ?");
                    $u->execute([$kalem['adet'], $kalem['urun_id'], $kalem['adet']]);
                    if ($u->rowCount() === 0) {
                        $db->rollBack();
                        return 'stok_yetersiz';
                    }
                }
                // Seçenekli üründe toplam stok = ölçülerin toplamı kalsın
                urun_stogunu_esitle($db, (int)$kalem['urun_id']);
            }
            // Hediye çekiyle ödenen tutar: iptalde çeke geri yüklenir, iptal geri alınınca yeniden düşülür
            require_once __DIR__ . '/hediye_ceki_ayar.php';
            if (!hcek_siparis_iptal($db, $id, $iptale)) {
                $db->rollBack();
                return 'cek_yetersiz';
            }
            $sonuc = $iptale ? 'stok_iade' : 'stok_dusuldu';
        }

        $db->prepare("UPDATE siparisler SET durum = ? WHERE siparis_id = ?")->execute([$yeni, $id]);
        if ($yeni === 'Teslim Edildi') {   // iade süresi teslimden başlar
            $db->prepare("UPDATE siparisler SET teslim_tarihi = ? WHERE siparis_id = ? AND teslim_tarihi IS NULL")->execute([date('Y-m-d H:i:s'), $id]);
        }
        $db->commit();
        // Müşteriye bilgi e-postası (e-posta ayarları kapalıysa hiçbir şey yapılmaz; hata siparişi etkilemez)
        if ($eposta && in_array($yeni, ['Kargoda', 'İptal'], true)) {
            require_once __DIR__ . '/eposta_sablon.php';
            siparis_durum_eposta($db, $id, $yeni);
        }
        // İptalle stoğa dönen ürünü bekleyenler varsa haber ver
        if ($iptale) {
            try {
                require_once __DIR__ . '/stok_bildirim.php';
                stok_talepleri_gonder($db);
            } catch (Throwable $x) { error_log('Stok bildirimi: ' . $x->getMessage()); }
        }
        // Kartla ödenmiş sipariş iptal edildiyse para iadesi iyzico panelinden yapılmalı
        if ($iptale) {
            $o = $db->prepare("SELECT odeme_durumu FROM siparisler WHERE siparis_id = ?");
            $o->execute([$id]);
            if ($o->fetchColumn() === 'Ödendi') $sonuc = 'kart_iade';
        }
        return $sonuc;
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Sipariş durumu değiştirilemedi: ' . $e->getMessage());
        return 'hata';
    }
}
