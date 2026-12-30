<?php
/**
 * Splendora — Sipariş (ödeme) sayfası
 *
 * Sepet tarayıcıda (localStorage) tutulur; form gönderilirken ürün id'leri ve adetleri
 * gizli bir alanla gelir. Fiyat ve stok her zaman veritabanından yeniden okunur:
 * tarayıcıdan gelen fiyata asla güvenilmez.
 */
require 'guvenlik.php';   // oturum + güvenlik anahtarı
include 'baglan.php';
require_once 'yardimci.php';   // satış fiyatı (indirim dahil)
require_once 'kupon.php';      // indirim kuponları
require_once 'secenek.php';    // ürün seçenekleri (yüzük ölçüsü vb.)
require_once 'uye.php';        // müşteri hesabı
require_once 'set_ayar.php';   // set indirimi (aynı seriden birden fazla parça)
require_once 'hediye_ayar.php'; // hediye paketi ve notu
require_once 'kargo.php';       // kargo ücreti / ücretsiz kargo sınırı
require_once 'kisisel.php';     // kişiye özel yazı
require_once 'hediye_ceki_ayar.php'; // hediye çeki ile ödeme
require_once 'odeme_ayar.php';  // kartla ödeme (iyzico)
require_once 'adres_fatura.php'; // il/ilçe ve fatura bilgisi

const ODEME_YONTEMLERI = ['Kapıda Ödeme', 'Havale / EFT'];
const MAKS_ADET        = 20;

// Kartla ödeme yalnızca panelden açılıp anahtarlar girildiyse sunulur
$odeme_ayar = odeme_ayarlari($db);
$odeme_yontemleri = ODEME_YONTEMLERI;
if (kart_odeme_acik($odeme_ayar)) $odeme_yontemleri[] = ODEME_KART;

// Satışta olan ürünler (stokta olanlar) — id => ürün
$katalog = [];
$sorgu = $db->query("
    SELECT u.urun_id, u.urun_adi, " . SATIS_FIYATI_SQL . " AS fiyat, u.gorsel, u.stok, u.secenek_turu, u.seri, u.kisisel_aktif, u.kisisel_ucret, u.kisisel_sinir, k.kategori_adi
    FROM urunler u
    LEFT JOIN kategoriler k ON u.kategori_id = k.kategori_id
    WHERE u.stok > 0
");
foreach ($sorgu->fetchAll(PDO::FETCH_ASSOC) as $u) {
    $katalog[(int)$u['urun_id']] = $u;
}
// Seçenekli ürünlerin seçenekleri: urun_id => [secenek_id => satır]
$secenek_katalog = secenekler_toplu($db, array_keys(array_filter($katalog, 'secenekli_mi')));

$alanlar = ['ad', 'soyad', 'email', 'telefon', 'il', 'ilce', 'adres', 'odeme_yontemi', 'siparis_notu'];
$form    = array_fill_keys($alanlar, '');
$form['odeme_yontemi'] = ODEME_YONTEMLERI[0];
$hatalar = [];
$sozlesme_onay = false;   // Ön bilgilendirme + mesafeli satış sözleşmesi onayı (zorunlu)
$kupon_kodu = '';
$hcek_kodu = '';
$fatura = ['tur' => 'Bireysel', 'tckn' => '', 'unvan' => '', 'vergi_dairesi' => '', 'vergi_no' => '', 'ayni' => true, 'adres' => ''];

// Giriş yapmış üye: form kayıtlı bilgilerle dolu gelir, sipariş hesabına bağlanır
$uye = aktif_uye($db);
if ($uye) {
    $form = array_merge($form, ['ad' => $uye['ad'], 'soyad' => $uye['soyad'], 'email' => $uye['email'], 'telefon' => $uye['telefon'], 'il' => (string)($uye['il'] ?? ''), 'ilce' => (string)($uye['ilce'] ?? ''), 'adres' => (string)$uye['adres']]);
}
$adresi_kaydet = true;
$hediye_ayar = hediye_ayarlari($db);
$hediye = ['paket' => false, 'notu' => '', 'fiyatsiz' => false];

// ─────────────────────────────────────────────────────────────
// SİPARİŞ GÖNDERİLDİ
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    odeme_suresi_dolanlari_iptal($db);   // ödenmeyen eski kartlı siparişlerin stoğu geri dönsün

    foreach ($alanlar as $alan) {
        $form[$alan] = trim((string)($_POST[$alan] ?? ''));
    }
    $telefon_rakam = preg_replace('/\D/', '', $form['telefon']);
    $kupon_kodu = kupon_kodu_temizle((string)($_POST['kupon_kodu'] ?? ''));
    $hcek_kodu = hcek_kod_temizle((string)($_POST['hediye_ceki'] ?? ''));

    if ($form['ad'] === '' || mb_strlen($form['ad']) > 100)       $hatalar[] = 'Adınızı girin.';
    if ($form['soyad'] === '' || mb_strlen($form['soyad']) > 100) $hatalar[] = 'Soyadınızı girin.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 150) {
        $hatalar[] = 'Geçerli bir e-posta adresi girin.';
    }
    if (strlen($telefon_rakam) < 10 || strlen($telefon_rakam) > 13) {
        $hatalar[] = 'Geçerli bir telefon numarası girin (örn. 05xx xxx xx xx).';
    }
    if (!in_array($form['il'], ILLER, true)) $hatalar[] = 'Teslimat için il seçin.';
    $form['ilce'] = ilce_temizle($form['ilce']) ?: $form['ilce'];
    if (ilce_temizle($form['ilce']) === '') $hatalar[] = 'İlçeyi yazın.';
    if (mb_strlen($form['adres']) < 10 || mb_strlen($form['adres']) > 500) $hatalar[] = 'Açık adresinizi (mahalle, sokak, bina/daire no) eksiksiz girin.';
    [$fatura, $fatura_hata] = fatura_oku($_POST);
    $hatalar = array_merge($hatalar, $fatura_hata);
    if (!in_array($form['odeme_yontemi'], $odeme_yontemleri, true)) $hatalar[] = 'Bir ödeme yöntemi seçin.';
    if (mb_strlen($form['siparis_notu']) > 500) $hatalar[] = 'Sipariş notu en fazla 500 karakter olabilir.';
    $sozlesme_onay = ($_POST['sozlesme_onay'] ?? '') === '1';
    $adresi_kaydet = ($_POST['adresi_kaydet'] ?? '') === '1';
    if (hediye_acik($hediye_ayar) && ($_POST['hediye_paketi'] ?? '') === '1') {
        $hediye = ['paket' => true, 'notu' => trim(str_replace("\r\n", "\n", (string)($_POST['hediye_notu'] ?? ''))), 'fiyatsiz' => ($_POST['fiyatsiz'] ?? '') === '1'];
        if (mb_strlen($hediye['notu']) > HEDIYE_NOT_SINIR) $hatalar[] = 'Hediye notu en fazla ' . HEDIYE_NOT_SINIR . ' karakter olabilir.';
    }
    if (!$sozlesme_onay) $hatalar[] = 'Siparişi tamamlamak için Ön Bilgilendirme Formu ve Mesafeli Satış Sözleşmesi\'ni onaylayın.';

    // Sepeti oku: yalnızca ürün id, seçenek id ve adet kullanılır. Aynı ürünün farklı ölçüleri ayrı satırdır.
    $satirlar = [];   // "urun:secenek:yazı" => [id, sid, adet, yazi_ham]
    $sepet = json_decode($_POST['sepet'] ?? '[]', true);
    if (is_array($sepet)) {
        foreach ($sepet as $satir) {
            if (!is_array($satir)) continue;
            $id   = filter_var($satir['id']  ?? null, FILTER_VALIDATE_INT);
            $adet = filter_var($satir['qty'] ?? null, FILTER_VALIDATE_INT);
            $sid  = filter_var($satir['secenek'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) ?: 0;
            $yazi_ham = $satir['yazi'] ?? '';
            $yazi_ham = is_string($yazi_ham) ? mb_substr(trim($yazi_ham), 0, 100) : '';
            if ($id && $adet && $adet > 0) {
                $anahtar = "$id:$sid:$yazi_ham";
                $onceki  = $satirlar[$anahtar]['adet'] ?? 0;
                $satirlar[$anahtar] = ['id' => $id, 'sid' => $sid, 'adet' => min(MAKS_ADET, $onceki + $adet), 'yazi_ham' => $yazi_ham, 'yazi' => '', 'ek' => 0.0];
            }
        }
    }

    if (empty($satirlar)) {
        $hatalar[] = 'Sepetiniz boş.';
    } elseif (array_diff_key(array_flip(array_column($satirlar, 'id')), $katalog)) {
        $hatalar[] = 'Sepetinizdeki bazı ürünler artık satışta değil. Sepetiniz güncellendi, lütfen kontrol edip tekrar deneyin.';
    } else {
        $urun_toplam = [];   // ürün başına toplam adet (tüm ölçüler)
        foreach ($satirlar as $anahtar => $s) {
            $u = $katalog[$s['id']];
            $secenekler = $secenek_katalog[$s['id']] ?? [];
            if (secenekli_mi($u) && $secenekler) {
                $sec = $secenekler[$s['sid']] ?? null;
                if (!$sec) {
                    $hatalar[] = $u['urun_adi'] . ' için ' . mb_strtolower($u['secenek_turu']) . ' seçilmemiş ya da seçtiğiniz ölçü artık yok. Lütfen ürün sayfasından yeniden seçin.';
                    continue;
                }
                if ($s['adet'] > $sec['stok']) {
                    $hatalar[] = $u['urun_adi'] . ' (' . $sec['ad'] . ') için stokta yalnızca ' . (int)$sec['stok'] . ' adet var. Sepetiniz güncellendi.';
                }
                $satirlar[$anahtar]['secenek_adi'] = secenek_etiketi($u['secenek_turu'], $sec['ad']);
            } elseif ($s['sid']) {
                $hatalar[] = $u['urun_adi'] . ' ürününün seçenekleri değişti. Sepetiniz güncellendi, lütfen kontrol edip tekrar deneyin.';
                continue;
            }
            // Kişiye özel yazı: ürün açıksa denetlenir, ücreti sunucudan alınır
            if ($s['yazi_ham'] !== '') {
                if (!kisisel_acik($u)) {
                    $hatalar[] = $u['urun_adi'] . ' için kişiye özel yazı seçeneği artık sunulmuyor. Lütfen ürünü sepetten çıkarıp yeniden ekleyin.';
                    continue;
                }
                [$yazi, $yhata] = kisisel_yazi_temizle($s['yazi_ham'], kisisel_sinir($u));
                if ($yhata !== '') { $hatalar[] = $u['urun_adi'] . ': ' . $yhata; continue; }
                $satirlar[$anahtar]['yazi'] = $yazi;
                $satirlar[$anahtar]['ek'] = kisisel_ucret($u);
            }
            $urun_toplam[$s['id']] = ($urun_toplam[$s['id']] ?? 0) + $s['adet'];
        }
        foreach ($urun_toplam as $id => $adet) {
            if (!$hatalar && $adet > $katalog[$id]['stok']) {
                $hatalar[] = $katalog[$id]['urun_adi'] . ' ürününden stokta yalnızca ' . (int)$katalog[$id]['stok'] . ' adet var. Sepetiniz güncellendi.';
            }
        }
    }

    // Ara toplam ve indirim kuponu (sunucuda yeniden hesaplanır)
    $ara_toplam = 0.0;
    $indirim = 0.0;
    $set_indirim = 0.0;
    $kupon = null;
    if (empty($hatalar)) {
        foreach ($satirlar as $s) {
            $ara_toplam += ($katalog[$s['id']]['fiyat'] + $s['ek']) * $s['adet'];
        }
        // Set indirimi önce düşülür; indirim kodu kalan tutara uygulanır
        $set_indirim = set_indirimi_hesapla(array_map(fn($s) => ['urun_id' => $s['id'], 'seri' => $katalog[$s['id']]['seri'] ?? null,
            'fiyat' => $katalog[$s['id']]['fiyat'], 'adet' => $s['adet']], array_values($satirlar)), set_ayarlari($db))['indirim'];
        if ($kupon_kodu !== '') {
            $kupon = kupon_bul($db, $kupon_kodu);
            $k_sonuc = kupon_hesapla($kupon, $ara_toplam - $set_indirim);
            if ($k_sonuc['hata'] !== '') {
                $hatalar[] = 'İndirim kodu: ' . $k_sonuc['hata'] . ' Kodu kaldırıp tekrar deneyebilirsiniz.';
            } else {
                $indirim = $k_sonuc['indirim'];
            }
        }
    }

    if (empty($hatalar)) {
        $hediye_ucret = $hediye['paket'] ? hediye_ucreti($hediye_ayar) : 0.0;
        $kargo_ucret = kargo_ucreti_hesapla(kargo_ayarlari($db), $ara_toplam);
        $toplam = round($ara_toplam - $set_indirim - $indirim + $hediye_ucret + $kargo_ucret, 2);
        // Hediye çeki: bakiye kadar (en fazla toplam kadar) düşülür; asıl düşüm aşağıda işlem içinde
        $hcek = null;
        $hcek_tutar = 0.0;
        if ($hcek_kodu !== '') {
            $hcek = hcek_bul($db, $hcek_kodu);
            $hcek_hata = hcek_kullanim_hatasi($hcek);
            if ($hcek_hata !== '') {
                $hatalar[] = 'Hediye çeki: ' . $hcek_hata . ' Kodu kaldırıp tekrar deneyebilirsiniz.';
            } else {
                $hcek_tutar = round(min((float)$hcek['bakiye'], $toplam), 2);
                $toplam = round($toplam - $hcek_tutar, 2);
            }
        }
    }

    if (empty($hatalar)) {
        // Kartla ödeme: tutarın tamamı hediye çekiyle karşılandıysa kart sayfasına gerek yok
        $kart_odemesi = $form['odeme_yontemi'] === ODEME_KART && $toplam > 0;

        try {
            $db->beginTransaction();

            $db->prepare("INSERT INTO musteriler (ad, soyad, email, telefon, adres, il, ilce) VALUES (?, ?, ?, ?, ?, ?, ?)")
               ->execute([$form['ad'], $form['soyad'], $form['email'], $telefon_rakam, adres_birlestir($form['adres'], $form['ilce'], $form['il']), $form['il'], $form['ilce']]);
            $musteri_id = (int)$db->lastInsertId();

            // Kupon kullanımını say; aynı anda son hakkı iki kişi kullanamasın
            if ($kupon) {
                $k = $db->prepare("UPDATE kuponlar SET kullanim_sayisi = kullanim_sayisi + 1
                                   WHERE kupon_id = ? AND aktif = 1 AND (kullanim_limiti IS NULL OR kullanim_sayisi < kullanim_limiti)");
                $k->execute([$kupon['kupon_id']]);
                if ($k->rowCount() === 0) {
                    throw new RuntimeException('İndirim kodunun kullanım hakkı az önce doldu. Kodu kaldırıp tekrar deneyin.');
                }
            }

            $db->prepare("INSERT INTO siparisler (musteri_id, uye_id, toplam_tutar, durum, odeme_yontemi, siparis_notu, kupon_kodu, indirim_tutari, set_indirimi, hediye_paketi, hediye_ucreti, hediye_notu, fiyatsiz, kargo_ucreti, hediye_ceki_kodu, hediye_ceki_tutari, odeme_durumu, fatura_turu, fatura_tckn, fatura_unvan, fatura_vergi_dairesi, fatura_vergi_no, fatura_adres)
                          VALUES (?, ?, ?, 'Yeni', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
               ->execute([$musteri_id, $uye ? (int)$uye['uye_id'] : null, $toplam, $form['odeme_yontemi'], $form['siparis_notu'] !== '' ? $form['siparis_notu'] : null,
                          $kupon ? $kupon['kod'] : null, $indirim, $set_indirim,
                          (int)$hediye['paket'], $hediye_ucret, $hediye['paket'] && $hediye['notu'] !== '' ? $hediye['notu'] : null, (int)($hediye['paket'] && $hediye['fiyatsiz']), $kargo_ucret, $hcek_tutar > 0 ? $hcek['kod'] : null, $hcek_tutar, $kart_odemesi ? 'Bekliyor' : 'Yok',
                          $fatura['tur'], $fatura['tckn'] ?: null, $fatura['unvan'] ?: null, $fatura['vergi_dairesi'] ?: null, $fatura['vergi_no'] ?: null, $fatura['adres'] ?: null]);
            $siparis_id = (int)$db->lastInsertId();

            if ($hcek_tutar > 0) {
                // "bakiye >= tutar" koşulu: aynı çek aynı anda iki siparişte harcanamaz
                $hc = $db->prepare("UPDATE hediye_cekleri SET bakiye = bakiye - ? WHERE cek_id = ? AND durum = 'Aktif' AND bakiye >= ?");
                $hc->execute([$hcek_tutar, $hcek['cek_id'], $hcek_tutar]);
                if ($hc->rowCount() === 0) throw new RuntimeException('Hediye çekinizin bakiyesi az önce değişti. Lütfen kodu yeniden uygulayın.');
                hcek_hareket($db, (int)$hcek['cek_id'], -$hcek_tutar, $siparis_id, "Sipariş #$siparis_id");
            }

            $detay = $db->prepare("INSERT INTO siparis_detaylari (siparis_id, urun_id, secenek_id, secenek_adi, kisisel_yazi, kisisel_ucret, adet, birim_fiyat) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            // Stoktan düş: "stok >= adet" koşulu, aynı anda verilen iki siparişin son ürünü birlikte almasını önler
            $stok_dus    = $db->prepare("UPDATE urunler SET stok = stok - ? WHERE urun_id = ? AND stok >= ?");
            $secenek_dus = $db->prepare("UPDATE urun_secenekleri SET stok = stok - ? WHERE secenek_id = ? AND urun_id = ? AND stok >= ?");
            foreach ($satirlar as $s) {
                [$id, $sid, $adet] = [$s['id'], $s['sid'], $s['adet']];
                if ($sid) {
                    $secenek_dus->execute([$adet, $sid, $id, $adet]);
                    if ($secenek_dus->rowCount() === 0) {
                        throw new RuntimeException($katalog[$id]['urun_adi'] . ' (' . $s['secenek_adi'] . ') az önce tükendi. Sepetiniz güncellendi, lütfen kontrol edin.');
                    }
                }
                $stok_dus->execute([$adet, $id, $adet]);
                if ($stok_dus->rowCount() === 0) {
                    throw new RuntimeException($katalog[$id]['urun_adi'] . ' ürünü az önce tükendi. Sepetiniz güncellendi, lütfen kontrol edin.');
                }
                $detay->execute([$siparis_id, $id, $sid ?: null, $s['secenek_adi'] ?? null, $s['yazi'] !== '' ? $s['yazi'] : null, $s['ek'], $adet, $katalog[$id]['fiyat'] + $s['ek']]);
            }

            // Üye isterse telefon ve adres hesabına kaydedilir (bir sonraki siparişte hazır gelsin)
            if ($uye && $adresi_kaydet) {
                $db->prepare("UPDATE uyeler SET telefon = ?, adres = ?, il = ?, ilce = ? WHERE uye_id = ?")->execute([$telefon_rakam, $form['adres'], $form['il'], $form['ilce'], $uye['uye_id']]);
            }

            $db->commit();

            // Onay sayfasını yalnızca siparişi veren kişi görebilsin
            $_SESSION['son_siparis'] = $siparis_id;
            try {   // stoğu azalan ürünler için mağazaya uyarı (e-posta kapalıysa bir şey yapmaz; hata siparişi etkilemez)
                require_once 'stok_bildirim.php';
                stok_azaldi_bildir($db, $satirlar);
            } catch (Throwable $x) { error_log('Stok uyarısı: ' . $x->getMessage()); }
            if ($kart_odemesi) {   // kart bilgisi iyzico'nun sayfasında girilir; e-postalar ödeme onaylanınca gider
                header("Location: odeme.php?s=$siparis_id");
                exit;
            }
            require_once 'eposta_sablon.php';
            siparis_eposta_musteri($db, $siparis_id);
            siparis_eposta_yonetici($db, $siparis_id);
            header("Location: siparis.php?tamam=$siparis_id");
            exit;
        } catch (RuntimeException $e) {
            if ($db->inTransaction()) $db->rollBack();
            $hatalar[] = $e->getMessage();
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Sipariş kaydedilemedi: ' . $e->getMessage());
            $hatalar[] = 'Siparişiniz kaydedilemedi. Lütfen biraz sonra tekrar deneyin.';
        }
    }
}

// ─────────────────────────────────────────────────────────────
// ONAY SAYFASI
// ─────────────────────────────────────────────────────────────
$onay = null;
if (isset($_GET['tamam'])) {
    $tamam_id = (int)$_GET['tamam'];
    if (($_SESSION['son_siparis'] ?? null) !== $tamam_id) {
        header("Location: anasayfa.php");
        exit;
    }
    $s = $db->prepare("SELECT s.*, m.ad, m.email FROM siparisler s JOIN musteriler m ON s.musteri_id = m.musteri_id WHERE s.siparis_id = ?");
    $s->execute([$tamam_id]);
    $onay = $s->fetch(PDO::FETCH_ASSOC);
    if ($onay && ($onay['odeme_durumu'] ?? '') === 'Bekliyor' && $onay['durum'] !== 'İptal') {
        header("Location: odeme.php?s=$tamam_id");   // ödeme henüz tamamlanmadı
        exit;
    }

    $d = $db->prepare("SELECT d.adet, d.birim_fiyat, d.secenek_adi, d.kisisel_yazi, u.urun_adi FROM siparis_detaylari d JOIN urunler u ON d.urun_id = u.urun_id WHERE d.siparis_id = ?");
    $d->execute([$tamam_id]);
    $onay_kalemler = $d->fetchAll(PDO::FETCH_ASSOC);
}

function tl($tutar): string
{
    return number_format((float)$tutar, 2, ',', '.') . ' ₺';
}

// Tarayıcıdaki sepeti güncel fiyat/stokla eşitlemek için
$katalog_js = [];
foreach ($katalog as $id => $u) {
    $katalog_js[$id] = [
        'adi'    => $u['urun_adi'],
        'fiyat'  => (float)$u['fiyat'],
        'gorsel' => $u['gorsel'],
        'kat'    => $u['kategori_adi'] ?? '',
        'stok'   => (int)$u['stok'],
        'seri'   => (string)($u['seri'] ?? ''),
        'kisisel' => kisisel_js($u),
    ];
    if (!empty($secenek_katalog[$id])) {
        $katalog_js[$id]['secenek_turu'] = $u['secenek_turu'];
        $katalog_js[$id]['secenekler'] = (object)array_map(fn($s) => ['ad' => $s['ad'], 'stok' => (int)$s['stok']], $secenek_katalog[$id]);
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora | <?= $onay ? 'Siparişiniz Alındı' : 'Siparişi Tamamla' ?></title>
    <meta name="robots" content="noindex, nofollow">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500&family=Poppins:wght@300;400;500;600&family=Cormorant+Garamond:ital,wght@0,400;1,400&display=swap');

        :root {
            --pink:      #fdf1f3;
            --rose:      #e8c4c7;
            --rose-dark: #c9a2a8;
            --border:    #ecdede;
            --text:      #4a4a4a;
            --muted:     #999;
            --bg:        #faf8f8;
            --danger:    #e07070;
            --success:   #7abf9a;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body { font-family: 'Poppins', sans-serif; background: var(--bg); color: var(--text); min-height: 100vh; }

        header {
            height: 75px; display: flex; align-items: center; justify-content: space-between;
            padding: 0 4%; background: #fff; border-bottom: 1px solid var(--border);
        }
        .logo {
            font-family: 'Playfair Display', serif; font-size: 24px; letter-spacing: 5px;
            color: var(--rose-dark); text-decoration: none; text-transform: uppercase;
            display: inline-flex; align-items: center; gap: 10px;
        }
        .geri-link { font-size: 12px; color: var(--muted); text-decoration: none; letter-spacing: 1px; }
        .geri-link:hover { color: var(--rose-dark); }

        .sayfa { max-width: 1040px; margin: 40px auto; padding: 0 20px; }
        h1 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 28px; margin-bottom: 24px; color: #2e2222; }

        .izgara { display: grid; grid-template-columns: 1fr 360px; gap: 24px; align-items: start; }

        .kart { background: #fff; border: 1px solid var(--border); border-radius: 20px; padding: 28px; }
        .kart h2 {
            font-size: 11px; letter-spacing: 3px; text-transform: uppercase; color: var(--rose-dark);
            font-weight: 600; margin-bottom: 18px;
        }

        .satir { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .alan { margin-bottom: 14px; }
        .alan label { display: block; font-size: 10px; letter-spacing: 2px; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
        .alan input, .alan textarea {
            width: 100%; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px;
            font-family: inherit; font-size: 14px; background: var(--bg); color: var(--text);
        }
        .alan input:focus, .alan textarea:focus { outline: none; border-color: var(--rose-dark); background: #fff; }
        .alan textarea { resize: vertical; min-height: 80px; }
        .alan select { width: 100%; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; font-family: inherit; font-size: 14px; background: var(--bg); color: var(--text); }
        .alan select:focus { outline: none; border-color: var(--rose-dark); background: #fff; }
        .alan .ipucu { display: block; font-size: 11px; color: #9a8486; margin-top: 5px; }
        .fatura { margin-bottom: 6px; }
        .fatura-tur { display: flex; gap: 10px; margin-bottom: 14px; }
        .fatura-tur label { flex: 1; display: flex; align-items: center; gap: 8px; padding: 11px 14px; border: 1px solid var(--border); border-radius: 12px; font-size: 13px; cursor: pointer; background: var(--bg); }
        .fatura-tur label:has(input:checked) { border-color: var(--rose-dark); background: #fff; box-shadow: 0 0 0 3px rgba(201,162,168,.15); }
        .fatura-tur input { accent-color: var(--logo-color); }
        [hidden] { display: none !important; }

        .odeme { display: grid; gap: 10px; margin-bottom: 14px; }
        .kalem-yazi { font-family: 'Cormorant Garamond', serif; font-style: italic; font-size: 13px; color: #6b5052; }
        .kargo-cubuk { margin: 4px 0 8px; font-size: 11px; color: #8a6b6d; }
        .kargo-cubuk strong { color: #2e2222; }
        .kargo-cubuk div { height: 5px; border-radius: 4px; background: #f3e7e4; margin-top: 6px; overflow: hidden; }
        .kargo-cubuk div i { display: block; height: 100%; background: var(--logo-color); border-radius: 4px; transition: width .4s; }
        .kargo-cubuk.tamam { color: #2f7a55; } .kargo-cubuk.tamam div i { background: #7abf9a; }
        .hediye { border: 1px solid #f0dcd8; border-radius: 16px; margin-bottom: 16px; background: #fffaf8; overflow: hidden; }
        .hediye-sec { display: flex; align-items: center; gap: 12px; padding: 14px 16px; cursor: pointer; }
        .hediye-sec input { width: 17px; height: 17px; accent-color: var(--logo-color); flex-shrink: 0; }
        .hediye-ikon { width: 36px; height: 36px; border-radius: 50%; background: #f7e4e2; color: var(--logo-color); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .hediye-sec strong { display: block; font-size: 13px; font-weight: 600; color: #2e2222; }
        .hediye-sec small { display: block; font-size: 11px; color: #8a6b6d; margin-top: 2px; }
        .hediye-sec em { margin-left: auto; font-style: normal; font-size: 11px; font-weight: 600; color: #2f7a55; white-space: nowrap; }
        .hediye-detay { display: none; padding: 0 16px 16px; }
        .hediye:has(#hediyePaketi:checked) { border-color: var(--logo-color); }
        .hediye:has(#hediyePaketi:checked) .hediye-detay { display: block; }
        .hediye-detay > label:not(.hediye-fiyatsiz) { display: block; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: #999; margin-bottom: 6px; }
        .hediye-detay textarea { width: 100%; min-height: 72px; padding: 11px 13px; border: 1px solid #ecd9d5; border-radius: 12px; font-family: 'Cormorant Garamond', serif; font-size: 17px; resize: vertical; background: #fff; box-sizing: border-box; }
        .hediye-sayac { text-align: right; font-size: 10px; color: #aaa; margin-top: 3px; }
        .hediye-fiyatsiz { display: flex; align-items: center; gap: 8px; font-size: 12px; color: #6b5052; margin-top: 8px; cursor: pointer; }
        .hediye-fiyatsiz input { accent-color: var(--logo-color); }
        .hediye-ipucu { font-size: 11px; color: #a07b10; background: #fff6e0; border-radius: 10px; padding: 8px 11px; margin: 10px 0 0; line-height: 1.5; }
        .hediye-ipucu[hidden] { display: none; }
        .hediye-onay { margin-top: 14px; padding: 12px 14px; border-radius: 12px; background: #fbf3f1; font-size: 13px; color: #6b5052; }
        .hediye-onay i { color: var(--logo-color); margin-right: 4px; }
        .hediye-onay blockquote { margin: 8px 0 0; font-family: 'Cormorant Garamond', serif; font-size: 18px; font-style: italic; color: #4a2f2c; }
        .odeme label {
            display: flex; align-items: center; gap: 10px; padding: 12px 14px; border: 1px solid var(--border);
            border-radius: 12px; cursor: pointer; font-size: 14px;
        }
        .odeme label:has(input:checked) { border-color: var(--rose-dark); background: var(--pink); }
        .odeme small { color: var(--muted); font-size: 11px; margin-left: auto; }

        .btn {
            width: 100%; padding: 15px; background: var(--rose); border: none; border-radius: 14px;
            font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 3px; text-transform: uppercase;
            color: #555; cursor: pointer; transition: all .3s; text-decoration: none; display: inline-block; text-align: center;
        }
        .btn:hover { background: #ddb0b4; box-shadow: 0 6px 18px rgba(201,162,168,.35); }
        .btn:disabled { opacity: .6; cursor: wait; }

        .hata-kutu {
            background: #fef2f2; border: 1px solid #f5c6c6; color: #b54848; border-radius: 14px;
            padding: 14px 18px; margin-bottom: 20px; font-size: 13px;
        }
        .hata-kutu li { margin-left: 18px; }
        .bilgi-kutu {
            background: var(--pink); border: 1px solid var(--border); border-radius: 14px;
            padding: 12px 16px; margin-bottom: 16px; font-size: 12px; display: none;
        }

        .kalem { display: flex; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border); }
        .kalem-gorsel {
            width: 52px; height: 52px; border-radius: 10px; background: var(--pink); flex-shrink: 0;
            display: flex; align-items: center; justify-content: center; color: var(--rose-dark); overflow: hidden;
        }
        .kalem-gorsel img { width: 100%; height: 100%; object-fit: cover; }
        .kalem-bilgi { flex: 1; min-width: 0; }
        .kalem-ad { font-size: 13px; font-weight: 500; color: #2e2222; }
        .kalem-alt { font-size: 11px; color: var(--muted); }
        .kalem-fiyat { font-size: 13px; font-weight: 500; white-space: nowrap; }

        .toplam { display: flex; justify-content: space-between; margin-top: 16px; font-size: 15px; font-weight: 600; color: #2e2222; }
        .not { font-size: 11px; color: var(--muted); margin-top: 10px; }
        .not a, .onay-kutu a { color: var(--rose-dark); }
        .onay-kutu {
            display: flex; gap: 10px; align-items: flex-start; margin-top: 16px; padding: 12px 14px;
            border: 1px solid var(--border); border-radius: 12px; font-size: 12px; line-height: 1.6; cursor: pointer;
        }
        .onay-kutu:has(input:checked) { border-color: var(--rose-dark); background: var(--pink); }
        .onay-kutu input { margin-top: 3px; accent-color: var(--rose-dark); flex-shrink: 0; width: 16px; height: 16px; }
        .kvkk-not { line-height: 1.6; }

        .kupon { margin-top: 16px; }
        .kupon [hidden], .ara-satir[hidden] { display: none !important; }
        .kupon-giris { display: flex; gap: 8px; }
        .kupon-giris input {
            flex: 1; min-width: 0; padding: 11px 14px; border: 1px solid var(--border); border-radius: 12px;
            font-family: inherit; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; outline: none;
        }
        .kupon-giris input::placeholder { text-transform: none; letter-spacing: 0; }
        .kupon-giris input:focus { border-color: var(--rose-dark); }
        .kupon-giris button {
            padding: 0 18px; border-radius: 12px; border: 1px solid #2e2222; background: #2e2222; color: #fff; cursor: pointer;
            font-family: inherit; font-size: 11px; font-weight: 500; letter-spacing: 1.5px; text-transform: uppercase;
        }
        .kupon-giris button:disabled { opacity: .5; cursor: wait; }
        .kupon-etiket {
            display: flex; align-items: center; gap: 8px; flex-wrap: wrap; background: #effaf4; border: 1px dashed #8cc9a8;
            color: #2f7a55; border-radius: 12px; padding: 10px 14px; font-size: 12px;
        }
        .kupon-etiket strong { letter-spacing: 1px; }
        .kupon-etiket button { margin-left: auto; background: none; border: none; color: #2f7a55; text-decoration: underline; cursor: pointer; font-family: inherit; font-size: 11px; }
        .kupon-mesaj { font-size: 12px; margin-top: 6px; min-height: 1em; }
        .kupon.hcek { margin-top: 4px; }
        .hcek-ac { background: none; border: none; padding: 0; cursor: pointer; font-family: inherit; font-size: 12px; color: #8a6b6d; text-decoration: underline; text-underline-offset: 3px; }
        .hcek-ac i { color: var(--logo-color); margin-right: 4px; }
        .hcek-ac[hidden] { display: none; }
        .kupon-mesaj.hata { color: #b54848; }
        .ara-satir { display: flex; justify-content: space-between; margin-top: 10px; font-size: 13px; color: var(--muted); }
        .ara-satir.indirim { color: #2f7a55; font-weight: 500; }
        .bos { text-align: center; padding: 40px 20px; }
        .bos i { font-size: 36px; color: var(--rose); margin-bottom: 14px; }
        .bos p { margin-bottom: 20px; color: var(--muted); }

        .onay { max-width: 560px; margin: 0 auto; text-align: center; }
        .onay-ikon {
            width: 72px; height: 72px; border-radius: 50%; background: #e8f5ee; color: var(--success);
            display: flex; align-items: center; justify-content: center; font-size: 28px; margin: 0 auto 18px;
        }
        .onay .kart { text-align: left; margin: 24px 0; }
        .onay p { line-height: 1.7; }

        @media (max-width: 820px) {
            .izgara { grid-template-columns: 1fr; }
            .ozet-kart { order: -1; }
        }
        @media (max-width: 480px) { .satir { grid-template-columns: 1fr; } }
        .uye-not { font-size: 12px; color: #8a6b6d; background: #faf3f2; border-radius: 12px; padding: 11px 14px; margin: -4px 0 18px; line-height: 1.6; }
        .uye-not a { color: var(--logo-color); font-weight: 600; }
        .uye-kaydet { display: flex; align-items: center; gap: 8px; font-size: 12px; color: #777; margin: -4px 0 14px; cursor: pointer; }
        .uye-kaydet input { accent-color: var(--logo-color); }
    </style>
</head>
<body>
<?php if (http_response_code() === 200) { try { require_once 'ziyaret_kaydi.php'; ziyaret_kaydet($db, isset($_GET['tamam']) ? 'siparis_tamam' : 'siparis'); } catch (Throwable $e) { error_log('Ziyaret kaydı: ' . $e->getMessage()); } } ?>

<header>
    <a href="anasayfa.php" class="logo"><img src="img/yeni/logo-hilal.png?v=5" alt="" width="34" height="34">Splendora</a>
    <a href="anasayfa.php" class="geri-link"><i class="fas fa-arrow-left"></i> Alışverişe dön</a>
</header>

<main class="sayfa">

<?php if ($onay): ?>
    <!-- ── SİPARİŞ ALINDI ─────────────────────────────── -->
    <div class="onay">
        <div class="onay-ikon"><i class="fas fa-check"></i></div>
        <h1>Teşekkürler, <?= htmlspecialchars($onay['ad']) ?>!</h1>
        <p>
            <strong>#<?= (int)$onay['siparis_id'] ?></strong> numaralı siparişiniz alındı.
            Siparişinizle ilgili bilgilendirme için <strong><?= htmlspecialchars($onay['email']) ?></strong>
            adresinden sizinle iletişime geçeceğiz.
        </p>

        <div class="kart">
            <h2>Sipariş Özeti</h2>
            <?php foreach ($onay_kalemler as $k): ?>
                <div class="kalem">
                    <div class="kalem-bilgi">
                        <div class="kalem-ad"><?= htmlspecialchars($k['urun_adi']) ?></div>
                        <?php if (!empty($k['secenek_adi'])): ?><div class="kalem-alt"><?= htmlspecialchars($k['secenek_adi']) ?></div><?php endif; ?>
                        <?php if (!empty($k['kisisel_yazi'])): ?><div class="kalem-alt kalem-yazi">Yazı: “<?= htmlspecialchars($k['kisisel_yazi']) ?>”</div><?php endif; ?>
                        <div class="kalem-alt"><?= (int)$k['adet'] ?> × <?= tl($k['birim_fiyat']) ?></div>
                    </div>
                    <div class="kalem-fiyat"><?= tl($k['adet'] * $k['birim_fiyat']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php $o_set = (float)($onay['set_indirimi'] ?? 0); $o_kod = (float)($onay['indirim_tutari'] ?? 0); $o_hed = (float)($onay['hediye_ucreti'] ?? 0); $o_kar = (float)($onay['kargo_ucreti'] ?? 0); $o_hc = (float)($onay['hediye_ceki_tutari'] ?? 0); ?>
            <?php if ($o_set > 0 || $o_kod > 0 || $o_hed > 0 || $o_kar > 0 || $o_hc > 0): ?>
                <div class="ara-satir"><span>Ara toplam</span><span><?= tl($onay['toplam_tutar'] + $o_kod + $o_set - $o_hed - $o_kar + $o_hc) ?></span></div>
                <?php if ($o_set > 0): ?><div class="ara-satir indirim"><span>Set indirimi</span><span>−<?= tl($o_set) ?></span></div><?php endif; ?>
                <?php if ($o_kod > 0): ?><div class="ara-satir indirim"><span>İndirim (<?= htmlspecialchars($onay['kupon_kodu']) ?>)</span><span>−<?= tl($o_kod) ?></span></div><?php endif; ?>
                <?php if ($o_hed > 0): ?><div class="ara-satir"><span>Hediye paketi</span><span>+<?= tl($o_hed) ?></span></div><?php endif; ?>
            <?php endif; ?>
            <div class="ara-satir"><span>Kargo</span><span><?= $o_kar > 0 ? '+' . tl($o_kar) : 'Ücretsiz' ?></span></div>
            <?php if ($o_hc > 0): ?><div class="ara-satir indirim"><span>Hediye çeki (<?= htmlspecialchars(hcek_kod_yaz((string)$onay['hediye_ceki_kodu'])) ?>)</span><span>−<?= tl($o_hc) ?></span></div><?php endif; ?>
            <?php if (!empty($onay['hediye_paketi'])): ?>
                <div class="hediye-onay"><i class="fas fa-gift"></i> Siparişiniz hediye paketiyle hazırlanacak<?= !empty($onay['fiyatsiz']) ? ', pakette fiyat bilgisi olmayacak' : '' ?>.
                    <?php if (!empty($onay['hediye_notu'])): ?><blockquote><?= nl2br(htmlspecialchars($onay['hediye_notu'])) ?></blockquote><?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="toplam"><span>Toplam</span><span><?= tl($onay['toplam_tutar']) ?></span></div>
            <p class="not">Ödeme yöntemi: <?= htmlspecialchars($onay['odeme_yontemi']) ?><?= ($onay['odeme_durumu'] ?? '') === 'Ödendi' ? ' · <strong style="color:#2f7a55"><i class="fas fa-check-circle"></i> Ödemeniz alındı</strong>' : '' ?></p>
        </div>

        <p style="font-size:13px;margin-bottom:18px">
            Siparişinizin durumunu dilediğiniz zaman
            <a href="siparis_takip.php?no=<?= (int)$onay['siparis_id'] ?>" style="color:var(--rose-dark)">Sipariş Takibi</a>
            sayfasından, sipariş numaranız ve e-posta adresinizle görebilirsiniz.
        </p>
        <a href="anasayfa.php" class="btn" style="max-width:280px">Alışverişe Devam Et</a>
    </div>

    <script>localStorage.removeItem('splendora_cart');</script>

<?php else: ?>
    <!-- ── SİPARİŞ FORMU ──────────────────────────────── -->
    <h1>Siparişi Tamamla</h1>

    <?php if ($hatalar): ?>
        <div class="hata-kutu">
            <ul><?php foreach ($hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="kart bos" id="bosSepet" style="display:none">
        <i class="fas fa-shopping-bag"></i>
        <p>Sepetiniz boş.</p>
        <a href="anasayfa.php#koleksiyonlar" class="btn" style="max-width:280px">Ürünlere Göz At</a>
    </div>

    <form method="POST" action="siparis.php" class="izgara" id="siparisFormu">
        <?= csrf_input() ?>
        <input type="hidden" name="sepet" id="sepetAlani">
        <input type="hidden" name="kupon_kodu" id="kuponAlani" value="<?= htmlspecialchars($kupon_kodu) ?>">
        <input type="hidden" name="hediye_ceki" id="hcekAlani" value="<?= htmlspecialchars($hcek_kodu) ?>">

        <div class="kart">
            <h2>Teslimat Bilgileri</h2>
            <?php if ($uye): ?>
                <p class="uye-not"><i class="fas fa-user-check"></i> <strong><?= htmlspecialchars($uye['ad']) ?></strong> olarak giriş yaptınız; sipariş hesabınıza kaydedilecek.</p>
            <?php else: ?>
                <p class="uye-not"><i class="far fa-user"></i> Üye misiniz? <a href="uye_giris.php?git=siparis.php">Giriş yapın</a>, bilgileriniz otomatik dolsun. Üye olmadan da sipariş verebilirsiniz.</p>
            <?php endif; ?>
            <div class="satir">
                <div class="alan">
                    <label for="ad">Ad</label>
                    <input id="ad" name="ad" required maxlength="100" autocomplete="given-name" value="<?= htmlspecialchars($form['ad']) ?>">
                </div>
                <div class="alan">
                    <label for="soyad">Soyad</label>
                    <input id="soyad" name="soyad" required maxlength="100" autocomplete="family-name" value="<?= htmlspecialchars($form['soyad']) ?>">
                </div>
            </div>
            <div class="satir">
                <div class="alan">
                    <label for="email">E-posta</label>
                    <input id="email" name="email" type="email" required maxlength="150" autocomplete="email" value="<?= htmlspecialchars($form['email']) ?>">
                </div>
                <div class="alan">
                    <label for="telefon">Telefon</label>
                    <input id="telefon" name="telefon" type="tel" required maxlength="20" autocomplete="tel" placeholder="05xx xxx xx xx" value="<?= htmlspecialchars($form['telefon']) ?>">
                </div>
            </div>
            <div class="satir">
                <div class="alan">
                    <label for="il">İl</label>
                    <select id="il" name="il" required autocomplete="address-level1"><?= il_secenekleri($form['il']) ?></select>
                </div>
                <div class="alan">
                    <label for="ilce">İlçe</label>
                    <input id="ilce" name="ilce" required maxlength="40" autocomplete="address-level2" placeholder="Ör. Serdivan" value="<?= htmlspecialchars($form['ilce']) ?>">
                </div>
            </div>
            <div class="alan">
                <label for="adres">Açık Adres</label>
                <textarea id="adres" name="adres" required minlength="10" maxlength="500" autocomplete="street-address" placeholder="Mahalle, cadde/sokak, bina no, daire no"><?= htmlspecialchars($form['adres']) ?></textarea>
            </div>
            <?php if ($uye): ?>
                <label class="uye-kaydet"><input type="checkbox" name="adresi_kaydet" value="1" <?= $adresi_kaydet ? 'checked' : '' ?>> Telefon ve adresi hesabıma kaydet</label>
            <?php endif; ?>

            <h2 style="margin-top:10px">Fatura Bilgileri</h2>
            <div class="fatura">
                <div class="fatura-tur" role="radiogroup" aria-label="Fatura türü">
                    <?php foreach (FATURA_TURLERI as $ft): ?>
                        <label><input type="radio" name="fatura_turu" value="<?= $ft ?>" <?= $fatura['tur'] === $ft ? 'checked' : '' ?>> <?= $ft ?></label>
                    <?php endforeach; ?>
                </div>
                <div class="fatura-bireysel" <?= $fatura['tur'] === 'Kurumsal' ? 'hidden' : '' ?>>
                    <div class="alan">
                        <label for="fatura_tckn">T.C. Kimlik No (isteğe bağlı)</label>
                        <input id="fatura_tckn" name="fatura_tckn" inputmode="numeric" maxlength="11" autocomplete="off" value="<?= htmlspecialchars($fatura['tckn']) ?>">
                        <small class="ipucu">Faturanızda görünmesini isterseniz yazın; boş bırakabilirsiniz.</small>
                    </div>
                </div>
                <div class="fatura-kurumsal" <?= $fatura['tur'] === 'Kurumsal' ? '' : 'hidden' ?>>
                    <div class="alan">
                        <label for="fatura_unvan">Firma Unvanı</label>
                        <input id="fatura_unvan" name="fatura_unvan" maxlength="150" autocomplete="organization" value="<?= htmlspecialchars($fatura['unvan']) ?>">
                    </div>
                    <div class="satir">
                        <div class="alan">
                            <label for="fatura_vergi_dairesi">Vergi Dairesi</label>
                            <input id="fatura_vergi_dairesi" name="fatura_vergi_dairesi" maxlength="80" value="<?= htmlspecialchars($fatura['vergi_dairesi']) ?>">
                        </div>
                        <div class="alan">
                            <label for="fatura_vergi_no">Vergi No</label>
                            <input id="fatura_vergi_no" name="fatura_vergi_no" inputmode="numeric" maxlength="10" value="<?= htmlspecialchars($fatura['vergi_no']) ?>">
                        </div>
                    </div>
                </div>
                <label class="uye-kaydet"><input type="checkbox" name="fatura_farkli" value="1" id="faturaFarkli" <?= $fatura['ayni'] ? '' : 'checked' ?>> Faturayı farklı bir adrese kesin</label>
                <div class="alan" id="faturaAdresKutu" <?= $fatura['ayni'] ? 'hidden' : '' ?>>
                    <label for="fatura_adres">Fatura Adresi</label>
                    <textarea id="fatura_adres" name="fatura_adres" maxlength="500" placeholder="Açık adres, ilçe / il"><?= htmlspecialchars($fatura['adres']) ?></textarea>
                </div>
            </div>

            <h2 style="margin-top:10px">Ödeme Yöntemi</h2>
            <div class="odeme">
                <?php foreach ($odeme_yontemleri as $y): ?>
                    <label>
                        <input type="radio" name="odeme_yontemi" value="<?= htmlspecialchars($y) ?>" <?= $form['odeme_yontemi'] === $y ? 'checked' : '' ?>>
                        <?= htmlspecialchars($y) ?>
                        <small><?= $y === 'Kapıda Ödeme' ? 'Teslimatta nakit veya kart' : ($y === ODEME_KART ? 'iyzico güvenli ödeme sayfasında · kart bilginiz bize ulaşmaz' : 'Hesap bilgileri e-postayla iletilir') ?></small>
                    </label>
                <?php endforeach; ?>
            </div>

            <?php if (hediye_acik($hediye_ayar)): ?>
            <div class="hediye" id="hediyeKutu">
                <label class="hediye-sec">
                    <input type="checkbox" name="hediye_paketi" value="1" id="hediyePaketi" <?= $hediye['paket'] ? 'checked' : '' ?>>
                    <span class="hediye-ikon"><i class="fas fa-gift"></i></span>
                    <span><strong>Hediye paketi istiyorum</strong><small>Özel kutu ve kurdeleyle, notunuzla birlikte hazırlarız.</small></span>
                    <em><?= hediye_ucret_yaz($hediye_ayar) ?></em>
                </label>
                <div class="hediye-detay">
                    <label for="hediye_notu">Hediye notu (isteğe bağlı)</label>
                    <textarea id="hediye_notu" name="hediye_notu" maxlength="<?= HEDIYE_NOT_SINIR ?>" placeholder="Ör. Doğum günün kutlu olsun! Sevgiyle, Elif"><?= htmlspecialchars($hediye['notu']) ?></textarea>
                    <div class="hediye-sayac"><span id="hediyeSayac"><?= mb_strlen($hediye['notu']) ?></span>/<?= HEDIYE_NOT_SINIR ?></div>
                    <label class="hediye-fiyatsiz"><input type="checkbox" name="fiyatsiz" value="1" <?= $hediye['fiyatsiz'] ? 'checked' : '' ?>> Paketin içine fiyat bilgisi koymayın</label>
                    <p class="hediye-ipucu" id="hediyeKapidaNot"><i class="fas fa-info-circle"></i> Kapıda ödemede tutar teslim alan kişiden tahsil edilir; sürpriz hediyelerde Havale / EFT öneririz.</p>
                </div>
            </div>
            <?php endif; ?>

            <div class="alan">
                <label for="siparis_notu">Sipariş Notu (isteğe bağlı)</label>
                <textarea id="siparis_notu" name="siparis_notu" maxlength="500" placeholder="Teslimat saati, adres tarifi vb."><?= htmlspecialchars($form['siparis_notu']) ?></textarea>
            </div>
        </div>

        <div class="kart ozet-kart">
            <h2>Sepetiniz</h2>
            <div class="bilgi-kutu" id="guncellemeNotu"></div>
            <div id="ozetKalemler"></div>
            <div class="kupon">
                <div class="kupon-giris" id="kuponGiris">
                    <input type="text" id="kuponKutu" maxlength="30" placeholder="İndirim kodu" aria-label="İndirim kodu" autocomplete="off" autocapitalize="characters" spellcheck="false">
                    <button type="button" id="kuponUygula">Uygula</button>
                </div>
                <div class="kupon-etiket" id="kuponEtiket" hidden>
                    <i class="fas fa-ticket-alt"></i> <strong id="kuponAd"></strong> <span id="kuponAciklama"></span>
                    <button type="button" id="kuponKaldir" aria-label="İndirim kodunu kaldır">Kaldır</button>
                </div>
                <div class="kupon-mesaj" id="kuponMesaj" role="status" aria-live="polite"></div>
            </div>
            <div class="kupon hcek">
                <button type="button" class="hcek-ac" id="hcekAc"><i class="fas fa-gift"></i> Hediye çekim var</button>
                <div class="kupon-giris" id="hcekGiris" hidden>
                    <input type="text" id="hcekKutu" maxlength="20" placeholder="SPL-XXXX-XXXX" aria-label="Hediye çeki kodu" autocomplete="off" autocapitalize="characters" spellcheck="false">
                    <button type="button" id="hcekUygula">Uygula</button>
                </div>
                <div class="kupon-etiket" id="hcekEtiket" hidden>
                    <i class="fas fa-gift"></i> <strong id="hcekAd"></strong> <span id="hcekAciklama"></span>
                    <button type="button" id="hcekKaldir" aria-label="Hediye çekini kaldır">Kaldır</button>
                </div>
                <div class="kupon-mesaj" id="hcekMesaj" role="status" aria-live="polite"></div>
            </div>
            <div class="ara-satir" id="araSatir" hidden><span>Ara toplam</span><span id="ozetAra"></span></div>
            <div class="ara-satir indirim" id="setSatir" hidden><span id="setEtiket">Set indirimi</span><span id="ozetSet"></span></div>
            <div class="ara-satir indirim" id="indirimSatir" hidden><span>İndirim</span><span id="ozetIndirim"></span></div>
            <div class="ara-satir" id="hediyeSatir" hidden><span>Hediye paketi</span><span id="ozetHediye"></span></div>
            <div class="ara-satir" id="kargoSatir"><span>Kargo</span><span id="ozetKargo">Ücretsiz</span></div>
            <div class="ara-satir indirim" id="hcekSatir" hidden><span id="hcekSatirAd">Hediye çeki</span><span id="ozetHcek"></span></div>
            <div class="kargo-cubuk" id="kargoCubuk" hidden><span id="kargoCubukYazi"></span><div><i id="kargoCubukDolu"></i></div></div>
            <div class="toplam"><span>Toplam</span><span id="ozetToplam">0,00 ₺</span></div>
            <p class="not">Fiyatlar KDV dahildir.</p>
            <label class="onay-kutu">
                <input type="checkbox" name="sozlesme_onay" value="1" required <?= $sozlesme_onay ? 'checked' : '' ?>>
                <span><a href="yasal.php?belge=on-bilgilendirme" target="_blank" rel="noopener">Ön Bilgilendirme Formu</a>’nu ve
                <a href="yasal.php?belge=mesafeli-satis" target="_blank" rel="noopener">Mesafeli Satış Sözleşmesi</a>’ni okudum, onaylıyorum.</span>
            </label>
            <p class="not kvkk-not">Kişisel verileriniz <a href="yasal.php?belge=kvkk" target="_blank" rel="noopener">KVKK Aydınlatma Metni</a> kapsamında
                yalnızca siparişinizin işlenmesi için kullanılır. <a href="yasal.php?belge=iade" target="_blank" rel="noopener">İade koşulları</a></p>
            <button type="submit" class="btn" id="gonderBtn" style="margin-top:18px">
                <i class="fas fa-lock" style="margin-right:8px;font-size:10px"></i> Siparişi Onayla
            </button>
        </div>
    </form>

    <script>
    const KATALOG  = <?= json_encode($katalog_js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    const MAKS_ADET = <?= MAKS_ADET ?>;
    const KARGO = <?= json_encode(kargo_ayarlari($db)) ?>;
    const HEDIYE_UCRET = <?= json_encode(hediye_acik($hediye_ayar) ? hediye_ucreti($hediye_ayar) : 0) ?>;
    const SET_AYAR = <?= json_encode(array_map('floatval', array_intersect_key(set_ayarlari($db), ['aktif' => 1, 'iki_yuzde' => 1, 'uc_yuzde' => 1]))) ?>;
    const tl = n => n.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';

    // Sepeti güncel fiyat ve stokla eşitle: satıştan kalkanları çıkar, fiyatları yenile
    let sepet = [];
    try { sepet = JSON.parse(localStorage.getItem('splendora_cart') || '[]'); } catch (e) {}
    if (!Array.isArray(sepet)) sepet = [];

    const cikarilanlar = [];
    const azaltilanlar = [];
    let fiyatDegisti = false;
    sepet = sepet.filter(item => {
        const u = KATALOG[item.id];
        const etiket = (item.adi || 'Bir ürün') + (item.secenek_adi ? ' (' + item.secenek_adi + ')' : '');
        if (!u) { cikarilanlar.push(etiket); return false; }
        const { secenekler, secenek_turu, kisisel, ...temel } = u;
        // Kişiye özel yazılı satır: seçenek kapandıysa satır çıkarılır, ücret güncellenir
        if (item.yazi) {
            if (!kisisel) { cikarilanlar.push(etiket + ' – “' + item.yazi + '” yazısı'); return false; }
            if (Number(item.ek || 0) !== kisisel.ucret) fiyatDegisti = true;
            item.ek = kisisel.ucret;
        } else {
            item.ek = 0;
        }
        let stok = u.stok;
        if (secenekler) {
            // Seçenekli ürün: seçilen ölçü hâlâ var ve stokta olmalı
            const s = item.secenek ? secenekler[item.secenek] : null;
            if (!s || s.stok <= 0) { cikarilanlar.push(etiket); return false; }
            stok = s.stok;
            item.secenek_adi = secenek_turu + ': ' + s.ad;
        } else if (item.secenek) {
            cikarilanlar.push(etiket); return false;
        }
        if (u.fiyat !== item.fiyat) fiyatDegisti = true;
        const istenen = Math.max(1, parseInt(item.qty, 10) || 1);
        const qty = Math.min(MAKS_ADET, stok, istenen);
        if (qty < istenen) azaltilanlar.push(u.adi + (item.secenek_adi ? ' – ' + item.secenek_adi : '') + ' (' + qty + ' adet)');
        Object.assign(item, temel, { qty, stok });
        return true;
    });
    localStorage.setItem('splendora_cart', JSON.stringify(sepet));

    const notlar = [];
    if (cikarilanlar.length) notlar.push('Artık satışta olmayan ürünler sepetinizden çıkarıldı: ' + cikarilanlar.join(', ') + '.');
    if (azaltilanlar.length) notlar.push('Stok yetersiz olduğu için adet düşürüldü: ' + azaltilanlar.join(', ') + '.');
    if (fiyatDegisti)        notlar.push('Bazı ürünlerin fiyatı güncellendi.');
    if (notlar.length) {
        const kutu = document.getElementById('guncellemeNotu');
        kutu.textContent = notlar.join(' ');
        kutu.style.display = 'block';
    }

    if (sepet.length === 0) {
        document.getElementById('siparisFormu').style.display = 'none';
        document.getElementById('bosSepet').style.display = '';
    }

    // Özet listesi (metinler textContent ile eklenir)
    const liste = document.getElementById('ozetKalemler');
    let toplam = 0;
    sepet.forEach(item => {
        const birim = item.fiyat + (item.yazi ? Number(item.ek || 0) : 0);
        toplam += birim * item.qty;

        const satir = document.createElement('div');
        satir.className = 'kalem';

        const gorsel = document.createElement('div');
        gorsel.className = 'kalem-gorsel';
        if (item.gorsel) {
            const img = document.createElement('img');
            img.src = 'uploads/' + encodeURIComponent(item.gorsel);
            img.alt = item.adi;
            gorsel.appendChild(img);
        } else {
            gorsel.innerHTML = '<i class="fas fa-gem"></i>';
        }

        const bilgi = document.createElement('div');
        bilgi.className = 'kalem-bilgi';
        const ad = document.createElement('div');
        ad.className = 'kalem-ad';
        ad.textContent = item.adi;
        const alt = document.createElement('div');
        alt.className = 'kalem-alt';
        alt.textContent = item.qty + ' × ' + tl(birim);
        bilgi.append(ad);
        if (item.secenek_adi) {
            const sec = document.createElement('div');
            sec.className = 'kalem-alt';
            sec.textContent = item.secenek_adi;
            bilgi.append(sec);
        }
        if (item.yazi) {
            const yz = document.createElement('div');
            yz.className = 'kalem-alt kalem-yazi';
            yz.textContent = 'Yazı: “' + item.yazi + '”' + (item.ek > 0 ? ' (+' + tl(item.ek) + ')' : '');
            bilgi.append(yz);
        }
        bilgi.append(alt);

        const fiyat = document.createElement('div');
        fiyat.className = 'kalem-fiyat';
        fiyat.textContent = tl(birim * item.qty);

        satir.append(gorsel, bilgi, fiyat);
        liste.appendChild(satir);
    });
    document.getElementById('ozetToplam').textContent = tl(toplam);

    // ── Set indirimi (sunucudaki set_indirimi_hesapla ile aynı kural) ──
    const ARA_TOPLAM = toplam;
    const SET = (() => {
        if (!SET_AYAR.aktif) return { indirim: 0, etiket: '' };
        const gruplar = {};
        sepet.forEach(i => {
            const seri = (KATALOG[i.id] && KATALOG[i.id].seri || '').trim();
            if (!seri) return;
            const g = gruplar[seri] = gruplar[seri] || { urunler: new Set(), tutar: 0 };
            g.urunler.add(i.id); g.tutar += i.fiyat * i.qty;
        });
        let indirim = 0; const etiket = [];
        for (const [seri, g] of Object.entries(gruplar)) {
            const n = g.urunler.size; if (n < 2) continue;
            const y = n >= 3 ? SET_AYAR.uc_yuzde : SET_AYAR.iki_yuzde; if (y <= 0) continue;
            indirim += Math.round(g.tutar * y) / 100;
            etiket.push(seri + ' · ' + n + ' parça %' + String(y).replace('.', ','));
        }
        return { indirim: Math.round(indirim * 100) / 100, etiket: etiket.join(', ') };
    })();
    // ── İndirim kodu ──
    const kuponAlani = document.getElementById('kuponAlani');
    const kuponKutu  = document.getElementById('kuponKutu');
    const kuponBtn   = document.getElementById('kuponUygula');
    const kuponMesaj = document.getElementById('kuponMesaj');

    let sonIndirim = 0;
    let HCEK = null;   // uygulanan hediye çeki {kod, kod_yazi, bakiye}
    const hediyeKutu = document.getElementById('hediyePaketi');
    function toplamlariGoster(indirim) {
        sonIndirim = indirim;
        const hediye = hediyeKutu && hediyeKutu.checked ? HEDIYE_UCRET : 0;
        document.getElementById('hediyeSatir').hidden = !(hediye > 0);
        document.getElementById('ozetHediye').textContent = '+' + tl(hediye);
        // Kargo: ürün ara toplamına (indirimlerden önce) göre — sunucudaki kargo_ucreti_hesapla ile aynı kural
        const kargo = KARGO.ucret <= 0 || (KARGO.esik > 0 && ARA_TOPLAM >= KARGO.esik) ? 0 : KARGO.ucret;
        document.getElementById('ozetKargo').textContent = kargo > 0 ? '+' + tl(kargo) : 'Ücretsiz';
        const cubuk = document.getElementById('kargoCubuk');
        cubuk.hidden = !(KARGO.ucret > 0 && KARGO.esik > 0);
        if (!cubuk.hidden) {
            const kalan = KARGO.esik - ARA_TOPLAM;
            document.getElementById('kargoCubukYazi').innerHTML = kalan > 0 ? 'Ücretsiz kargoya <strong>' + tl(kalan) + '</strong> kaldı' : '<i class="fas fa-check"></i> Kargonuz ücretsiz';
            document.getElementById('kargoCubukDolu').style.width = Math.min(100, ARA_TOPLAM / KARGO.esik * 100) + '%';
            cubuk.classList.toggle('tamam', kalan <= 0);
        }
        // Hediye çeki: kalan tutarın en fazla bakiyesi kadarı
        const onceki = Math.max(0, ARA_TOPLAM - SET.indirim - indirim) + hediye + kargo;
        const hcek = HCEK ? Math.min(HCEK.bakiye, Math.round(onceki * 100) / 100) : 0;
        document.getElementById('hcekSatir').hidden = !(hcek > 0);
        document.getElementById('ozetHcek').textContent = '−' + tl(hcek);
        if (HCEK) document.getElementById('hcekSatirAd').textContent = 'Hediye çeki (' + HCEK.kod_yazi + ')';
        document.getElementById('araSatir').hidden = !(indirim > 0 || SET.indirim > 0 || hediye > 0 || kargo > 0 || hcek > 0);
        document.getElementById('indirimSatir').hidden = !(indirim > 0);
        document.getElementById('setSatir').hidden = !(SET.indirim > 0);
        document.getElementById('setEtiket').textContent = 'Set indirimi (' + SET.etiket + ')';
        document.getElementById('ozetSet').textContent = '−' + tl(SET.indirim);
        document.getElementById('ozetAra').textContent = tl(ARA_TOPLAM);
        document.getElementById('ozetIndirim').textContent = '−' + tl(indirim);
        document.getElementById('ozetToplam').textContent = tl(Math.max(0, onceki - hcek));
    }
    toplamlariGoster(0);
    hediyeKutu?.addEventListener('change', () => toplamlariGoster(sonIndirim));
    const hediyeNotu = document.getElementById('hediye_notu');
    hediyeNotu?.addEventListener('input', () => { document.getElementById('hediyeSayac').textContent = hediyeNotu.value.length; });
    // Kapıda ödeme uyarısı yalnızca kapıda ödeme seçiliyken
    const kapidaNot = () => { const n = document.getElementById('hediyeKapidaNot'); if (n) n.hidden = (document.querySelector('input[name=odeme_yontemi]:checked') || {}).value !== 'Kapıda Ödeme'; };
    document.querySelectorAll('input[name=odeme_yontemi]').forEach(r => r.addEventListener('change', kapidaNot)); kapidaNot();
    // Fatura: bireysel/kurumsal alanları ve ayrı fatura adresi
    const faturaGoster = () => {
        const kurumsal = (document.querySelector('input[name=fatura_turu]:checked') || {}).value === 'Kurumsal';
        document.querySelector('.fatura-kurumsal').hidden = !kurumsal;
        document.querySelector('.fatura-bireysel').hidden = kurumsal;
        ['fatura_unvan', 'fatura_vergi_dairesi', 'fatura_vergi_no'].forEach(id => document.getElementById(id).required = kurumsal);
        const ayni = !document.getElementById('faturaFarkli').checked;
        document.getElementById('faturaAdresKutu').hidden = ayni;
        document.getElementById('fatura_adres').required = !ayni;
    };
    document.querySelectorAll('input[name=fatura_turu], #faturaFarkli').forEach(el => el.addEventListener('change', faturaGoster)); faturaGoster();
    function kuponMesajYaz(metin, hata) {
        kuponMesaj.textContent = metin;
        kuponMesaj.className = 'kupon-mesaj' + (hata ? ' hata' : '');
    }
    function kuponuKaldir() {
        kuponAlani.value = '';
        document.getElementById('kuponGiris').hidden = false;
        document.getElementById('kuponEtiket').hidden = true;
        kuponMesajYaz('', false);
        toplamlariGoster(0);
    }
    async function kuponUygula(kod) {
        kod = (kod || '').trim();
        if (!kod) { kuponMesajYaz('Bir indirim kodu yazın.', true); return; }
        kuponBtn.disabled = true;
        try {
            const veri = new FormData();
            veri.append('csrf_token', document.querySelector('#siparisFormu input[name=csrf_token]').value);
            veri.append('kod', kod);
            veri.append('sepet', JSON.stringify(sepet.map(i => ({ id: i.id, qty: i.qty, yazi: i.yazi || '' }))));
            const yanit = await fetch('kupon_kontrol.php', { method: 'POST', body: veri, credentials: 'same-origin' });
            const c = await yanit.json();
            if (!c.ok) { kuponuKaldir(); kuponKutu.value = kod; kuponMesajYaz(c.mesaj, true); return; }
            kuponAlani.value = c.kod;
            document.getElementById('kuponAd').textContent = c.kod;
            document.getElementById('kuponAciklama').textContent = '— ' + c.aciklama;
            document.getElementById('kuponGiris').hidden = true;
            document.getElementById('kuponEtiket').hidden = false;
            kuponMesajYaz('', false);
            toplamlariGoster(Number(c.indirim) || 0);
        } catch (e) {
            kuponMesajYaz('Kod kontrol edilemedi. Bağlantınızı kontrol edip tekrar deneyin.', true);
        } finally {
            kuponBtn.disabled = false;
        }
    }
    kuponBtn.addEventListener('click', () => kuponUygula(kuponKutu.value));
    // ── Hediye çeki ──
    const hcekAlani = document.getElementById('hcekAlani'), hcekKutu = document.getElementById('hcekKutu');
    const hcekBtn = document.getElementById('hcekUygula'), hcekMesaj = document.getElementById('hcekMesaj');
    const hcekMesajYaz = (m, h) => { hcekMesaj.textContent = m; hcekMesaj.className = 'kupon-mesaj' + (h ? ' hata' : ''); };
    document.getElementById('hcekAc').addEventListener('click', e => { e.currentTarget.hidden = true; document.getElementById('hcekGiris').hidden = false; hcekKutu.focus(); });
    function hcekKaldir() {
        HCEK = null; hcekAlani.value = '';
        document.getElementById('hcekGiris').hidden = false; document.getElementById('hcekEtiket').hidden = true;
        hcekMesajYaz('', false); toplamlariGoster(sonIndirim);
    }
    async function hcekUygula(kod) {
        kod = (kod || '').trim();
        if (!kod) { hcekMesajYaz('Hediye çeki kodunu yazın.', true); return; }
        hcekBtn.disabled = true;
        try {
            const veri = new FormData();
            veri.append('csrf_token', document.querySelector('#siparisFormu input[name=csrf_token]').value);
            veri.append('kod', kod);
            const c = await (await fetch('hediye_ceki_kontrol.php', { method: 'POST', body: veri, credentials: 'same-origin' })).json();
            if (!c.ok) { hcekKaldir(); hcekKutu.value = kod; hcekMesajYaz(c.mesaj, true); return; }
            HCEK = { kod: c.kod, kod_yazi: c.kod_yazi, bakiye: Number(c.bakiye) || 0 };
            hcekAlani.value = c.kod;
            document.getElementById('hcekAc').hidden = true;
            document.getElementById('hcekAd').textContent = c.kod_yazi;
            document.getElementById('hcekAciklama').textContent = '— bakiye ' + tl(HCEK.bakiye) + ' · son kullanma ' + c.son_kullanma;
            document.getElementById('hcekGiris').hidden = true; document.getElementById('hcekEtiket').hidden = false;
            hcekMesajYaz('', false); toplamlariGoster(sonIndirim);
        } catch (e) {
            hcekMesajYaz('Kod kontrol edilemedi. Bağlantınızı kontrol edip tekrar deneyin.', true);
        } finally { hcekBtn.disabled = false; }
    }
    hcekBtn.addEventListener('click', () => hcekUygula(hcekKutu.value));
    hcekKutu.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); hcekUygula(hcekKutu.value); } });
    document.getElementById('hcekKaldir').addEventListener('click', hcekKaldir);
    if (hcekAlani.value && sepet.length) { document.getElementById('hcekAc').hidden = true; hcekUygula(hcekAlani.value); }
    kuponKutu.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); kuponUygula(kuponKutu.value); } });
    document.getElementById('kuponKaldir').addEventListener('click', kuponuKaldir);
    // Form hatayla geri döndüyse önceki kodu yeniden uygula
    if (kuponAlani.value && sepet.length) kuponUygula(kuponAlani.value);
    // Gönderirken yalnızca id ve adet yollanır; fiyatı sunucu hesaplar
    document.getElementById('siparisFormu').addEventListener('submit', () => {
        document.getElementById('sepetAlani').value =
            JSON.stringify(sepet.map(i => ({ id: i.id, qty: i.qty, secenek: i.secenek || 0, yazi: i.yazi || '' })));
        document.getElementById('gonderBtn').disabled = true;
    });
    </script>
<?php endif; ?>

</main>
</body>
</html>
