<?php
/**
 * Splendora — Ürün Ekleme / Düzenleme Sayfası (urun_ekle.php)
 *   urun_ekle.php        → yeni ürün ekler
 *   urun_ekle.php?id=5   → 5 numaralı ürünü düzenler (görsel seçilmezse eskisi kalır)
 */

// Oturum kontrolü — giriş yapılmamışsa login'e yönlendir
require 'guvenlik.php';
admin_kontrol();

include 'baglan.php';
require_once 'secenek.php';
require_once 'seri.php';
require_once 'kisisel.php';

// Kategorileri veritabanından çek
$kategoriler = $db->query("SELECT * FROM kategoriler ORDER BY kategori_id")->fetchAll(PDO::FETCH_ASSOC);

// ----------------------------------------------------------------
// DÜZENLEME MODU: ?id= ile gelindiyse ürünü yükle
// ----------------------------------------------------------------
$duzenle_id = filter_var($_GET['id'] ?? $_POST['urun_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$urun = null;
if ($duzenle_id) {
    $sorgu = $db->prepare("SELECT * FROM urunler WHERE urun_id = ?");
    $sorgu->execute([$duzenle_id]);
    $urun = $sorgu->fetch(PDO::FETCH_ASSOC);
    if (!$urun) {
        header("Location: urun_listele.php");
        exit;
    }
}
$duzenleme = $urun !== null;

const EK_GORSEL_SINIRI = 5;   // ana görsele ek olarak en fazla fotoğraf

// Mevcut ek fotoğraflar
$ek_gorseller = [];
if ($duzenleme) {
    $ek = $db->prepare("SELECT gorsel_id, gorsel FROM urun_gorselleri WHERE urun_id = ? ORDER BY sira, gorsel_id");
    $ek->execute([$duzenle_id]);
    $ek_gorseller = $ek->fetchAll(PDO::FETCH_ASSOC);
}

// Mevcut seçenekler (yüzük ölçüsü vb.)
$mevcut_secenekler = $duzenleme ? urun_secenekleri($db, $duzenle_id) : [];

/**
 * Formdan gelen seçenek satırlarını okur ve doğrular.
 * Dönüş: [satırlar, hata]. Adı boş satırlar atlanır.
 */
function secenekleri_oku(array $post): array
{
    $satirlar = [];
    $gorulen  = [];
    $idler  = (array)($post['secenek_id'] ?? []);
    $stoklar = (array)($post['secenek_stok'] ?? []);
    foreach ((array)($post['secenek_ad'] ?? []) as $i => $ad) {
        $ad = trim(preg_replace('/\s+/u', ' ', (string)$ad));
        if ($ad === '') continue;
        $stok = filter_var($stoklar[$i] ?? null, FILTER_VALIDATE_INT);
        if (mb_strlen($ad) > 30) return [[], "Seçenek adı en fazla 30 karakter olabilir: $ad"];
        if ($stok === false || $stok < 0 || $stok > 100000) return [[], "“{$ad}” seçeneğinin stoğu 0 veya pozitif bir tam sayı olmalıdır."];
        $anahtar = mb_strtolower($ad, 'UTF-8');
        if (isset($gorulen[$anahtar])) return [[], "“{$ad}” seçeneği iki kez yazılmış."];
        $gorulen[$anahtar] = true;
        $satirlar[] = ['secenek_id' => (int)($idler[$i] ?? 0), 'ad' => $ad, 'stok' => $stok];
    }
    if (!$satirlar) return [[], 'Seçenek türü seçtiyseniz en az bir seçenek ekleyin (ya da türü “Seçenek yok” yapın).'];
    if (count($satirlar) > SECENEK_SINIRI) return [[], 'Bir üründe en fazla ' . SECENEK_SINIRI . ' seçenek olabilir.'];
    return [$satirlar, ''];
}

/** Çoklu dosya alanını ($_FILES['ek_gorseller']) dosya dizilerine çevirir; boş seçimleri atlar. */
function coklu_dosyalar(?array $alan): array
{
    $sonuc = [];
    if (!$alan || !is_array($alan['name'] ?? null)) return $sonuc;
    foreach ($alan['name'] as $i => $ad) {
        if (($alan['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $sonuc[] = [
            'name' => $ad, 'type' => $alan['type'][$i], 'tmp_name' => $alan['tmp_name'][$i],
            'error' => $alan['error'][$i], 'size' => $alan['size'][$i],
        ];
    }
    return $sonuc;
}

// Formda gösterilecek değerler: önce gönderilen, yoksa kayıttaki değer
$deger = [
    'urun_adi'    => $_POST['urun_adi']    ?? $urun['urun_adi']    ?? '',
    'fiyat'       => $_POST['fiyat']       ?? $urun['fiyat']       ?? '',
    'indirimli_fiyat' => $_POST['indirimli_fiyat'] ?? $urun['indirimli_fiyat'] ?? '',
    'kategori_id' => $_POST['kategori_id'] ?? $urun['kategori_id'] ?? '',
    'seri'        => $_POST['seri']        ?? $urun['seri']        ?? '',
    'aciklama'    => $_POST['aciklama']    ?? $urun['aciklama']    ?? '',
    'stok'        => $_POST['stok']        ?? $urun['stok']        ?? 1,
    'secenek_turu' => $_POST['secenek_turu'] ?? $urun['secenek_turu'] ?? '',
    'kisisel_aktif' => $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['kisisel_aktif']) : !empty($urun['kisisel_aktif']),
    'kisisel_ucret' => $_POST['kisisel_ucret'] ?? (isset($urun['kisisel_ucret']) ? str_replace('.', ',', (string)(float)$urun['kisisel_ucret']) : '0'),
    'kisisel_sinir' => $_POST['kisisel_sinir'] ?? $urun['kisisel_sinir'] ?? KISISEL_VARSAYILAN_SINIR,
];
// Formda gösterilecek seçenek satırları (gönderilmişse gönderilen)
$form_secenekleri = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_map(fn($ad, $i) => ['secenek_id' => (int)($_POST['secenek_id'][$i] ?? 0), 'ad' => (string)$ad, 'stok' => (string)($_POST['secenek_stok'][$i] ?? '0')],
                (array)($_POST['secenek_ad'] ?? []), array_keys((array)($_POST['secenek_ad'] ?? [])))
    : $mevcut_secenekler;

// ----------------------------------------------------------------
// FORM GÖNDERİLDİYSE
// ----------------------------------------------------------------
$mesaj      = '';
$mesaj_tip  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_dogrula();

    // $_POST ile verileri yakala
    $urun_adi    = trim($_POST['urun_adi']    ?? '');
    $fiyat       = trim($_POST['fiyat']       ?? '');
    $kategori_id = (int)($_POST['kategori_id'] ?? 0);
    $aciklama    = trim($_POST['aciklama']    ?? '');
    $seri        = seri_temizle($_POST['seri'] ?? '');
    $stok        = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
    $indirimli   = trim(str_replace(',', '.', $_POST['indirimli_fiyat'] ?? ''));
    // Kişiye özel yazı
    $kisisel_aktif = !empty($_POST['kisisel_aktif']) ? 1 : 0;
    $kisisel_ucret_ham = trim(str_replace(',', '.', (string)($_POST['kisisel_ucret'] ?? '0')));
    if ($kisisel_ucret_ham === '') $kisisel_ucret_ham = '0';
    $kisisel_sinir_g = filter_var($_POST['kisisel_sinir'] ?? KISISEL_VARSAYILAN_SINIR, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => KISISEL_EN_COK_SINIR]]);

    // Seçenekler: tür seçildiyse toplam stok seçeneklerin toplamıdır
    $secenek_turu = trim((string)($_POST['secenek_turu'] ?? ''));
    $secenek_satirlari = [];
    $secenek_hata = '';
    if ($secenek_turu !== '') {
        if (!in_array($secenek_turu, SECENEK_TURLERI, true)) {
            $secenek_hata = 'Geçerli bir seçenek türü seçin.';
        } else {
            [$secenek_satirlari, $secenek_hata] = secenekleri_oku($_POST);
            if ($secenek_hata === '') $stok = array_sum(array_column($secenek_satirlari, 'stok'));
        }
    }

    // --- Temel alan doğrulaması ---
    if ($urun_adi === '' || $fiyat === '' || $kategori_id === 0) {
        $mesaj     = 'Ürün adı, kategori ve fiyat alanları zorunludur.';
        $mesaj_tip = 'hata';
    } elseif (!is_numeric($fiyat) || floatval($fiyat) <= 0) {
        $mesaj     = 'Fiyat geçerli ve pozitif bir sayı olmalıdır.';
        $mesaj_tip = 'hata';
    } elseif ($indirimli !== '' && (!is_numeric($indirimli) || floatval($indirimli) <= 0 || floatval($indirimli) >= floatval($fiyat))) {
        $mesaj     = 'İndirimli fiyat, normal fiyattan düşük ve pozitif olmalıdır (indirim yoksa boş bırakın).';
        $mesaj_tip = 'hata';
    } elseif ($secenek_hata !== '') {
        $mesaj     = $secenek_hata;
        $mesaj_tip = 'hata';
    } elseif (!is_numeric($kisisel_ucret_ham) || (float)$kisisel_ucret_ham < 0 || (float)$kisisel_ucret_ham > KISISEL_EN_COK_UCRET) {
        $mesaj     = 'Kişiye özel yazı ücreti 0 ile ' . KISISEL_EN_COK_UCRET . ' TL arasında olmalı (ücretsiz için 0).';
        $mesaj_tip = 'hata';
    } elseif ($kisisel_sinir_g === false) {
        $mesaj     = 'Kişiye özel yazı karakter sınırı 1 ile ' . KISISEL_EN_COK_SINIR . ' arasında olmalı.';
        $mesaj_tip = 'hata';
    } elseif ($stok === false || $stok < 0 || $stok > 100000) {
        $mesaj     = 'Stok adedi 0 veya pozitif bir tam sayı olmalıdır.';
        $mesaj_tip = 'hata';
    } else {
        $fiyat_float = floatval($fiyat);
        $indirimli_float = $indirimli === '' ? null : round(floatval($indirimli), 2);
        $gorsel_adi  = $urun['gorsel'] ?? '';   // düzenlemede varsayılan: eski görsel
        $yeni_gorsel = '';

        // Medya yönetimi: yeni ürün için görsel zorunlu, düzenlemede isteğe bağlı
        if (!empty($_FILES['gorsel']['name'])) {
            $yukleme = gorsel_yukle($_FILES['gorsel']);
            if ($yukleme['hata'] !== '') {
                $mesaj     = $yukleme['hata'];
                $mesaj_tip = 'gorsel_hata';
            } else {
                $yeni_gorsel = $yukleme['ad'];
                $gorsel_adi  = $yeni_gorsel;
            }
        } elseif (!$duzenleme) {
            $mesaj     = 'Lütfen ürün için bir görsel seçin.';
            $mesaj_tip = 'hata';
        }

        // Ek fotoğraflar: silinecekler + yeni yüklenenler (toplam sınırı aşmamalı)
        $mevcut_ek_idler = array_map('intval', array_column($ek_gorseller, 'gorsel_id'));
        $sil_idler  = array_values(array_intersect($mevcut_ek_idler, array_map('intval', (array)($_POST['ek_sil'] ?? []))));
        $yeni_ekler = coklu_dosyalar($_FILES['ek_gorseller'] ?? null);
        $yuklenen_ekler = [];
        if ($mesaj_tip === '' && $yeni_ekler) {
            if (count($ek_gorseller) - count($sil_idler) + count($yeni_ekler) > EK_GORSEL_SINIRI) {
                $mesaj     = 'Ana görselin yanında en fazla ' . EK_GORSEL_SINIRI . ' ek fotoğraf olabilir.';
                $mesaj_tip = 'gorsel_hata';
            } else {
                foreach ($yeni_ekler as $dosya) {
                    $yukleme = gorsel_yukle($dosya);
                    if ($yukleme['hata'] !== '') {
                        $mesaj     = 'Ek fotoğraf (' . $dosya['name'] . '): ' . $yukleme['hata'];
                        $mesaj_tip = 'gorsel_hata';
                        break;
                    }
                    $yuklenen_ekler[] = $yukleme['ad'];
                }
            }
            if ($mesaj_tip !== '') {     // hata varsa bu istekte yüklenen her şeyi geri al
                foreach ($yuklenen_ekler as $g) gorsel_sil($g);
                gorsel_sil($yeni_gorsel);
                $yuklenen_ekler = [];
            }
        }

        // PDO ile kaydet (hata yoksa)
        if ($mesaj_tip === '') {
            try {
                $db->beginTransaction();
                $tur_db = $secenek_turu !== '' ? $secenek_turu : null;
                if ($duzenleme) {
                    $stmt = $db->prepare(
                        "UPDATE urunler SET urun_adi = ?, fiyat = ?, indirimli_fiyat = ?, stok = ?, secenek_turu = ?, kategori_id = ?, seri = ?, aciklama = ?, gorsel = ?,
                             kisisel_aktif = ?, kisisel_ucret = ?, kisisel_sinir = ?
                         WHERE urun_id = ?"
                    );
                    $stmt->execute([$urun_adi, $fiyat_float, $indirimli_float, $stok, $tur_db, $kategori_id, $seri, $aciklama, $gorsel_adi,
                                    $kisisel_aktif, round((float)$kisisel_ucret_ham, 2), $kisisel_sinir_g, $duzenle_id]);

                    // Görsel değiştiyse eskisini sil
                    if ($yeni_gorsel !== '' && !empty($urun['gorsel']) && $urun['gorsel'] !== $yeni_gorsel) {
                        gorsel_sil($urun['gorsel']);
                    }
                    $hedef_id = $duzenle_id;
                    $yonlendir = "urun_ekle.php?id=$duzenle_id&mesaj=guncellendi";
                } else {
                    $stmt = $db->prepare(
                        "INSERT INTO urunler (urun_adi, fiyat, indirimli_fiyat, stok, secenek_turu, kategori_id, seri, aciklama, gorsel, kisisel_aktif, kisisel_ucret, kisisel_sinir)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $stmt->execute([$urun_adi, $fiyat_float, $indirimli_float, $stok, $tur_db, $kategori_id, $seri, $aciklama, $gorsel_adi,
                                    $kisisel_aktif, round((float)$kisisel_ucret_ham, 2), $kisisel_sinir_g]);
                    $hedef_id = (int)$db->lastInsertId();
                    $yonlendir = "urun_ekle.php?mesaj=ok";
                }

                // Seçenekleri kaydet: listeden çıkarılanları sil, kalanları güncelle, yenileri ekle
                $mevcut_idler = array_map('intval', array_column($mevcut_secenekler, 'secenek_id'));
                $kalan_idler  = array_values(array_intersect(array_column($secenek_satirlari, 'secenek_id'), $mevcut_idler));
                foreach (array_diff($mevcut_idler, $kalan_idler) as $sil_id) {
                    $db->prepare("DELETE FROM urun_secenekleri WHERE secenek_id = ? AND urun_id = ?")->execute([$sil_id, $hedef_id]);
                }
                // Adlar yer değiştirebilir (52 ↔ 54): önce geçici ad ver, benzersizlik kuralı takılmasın
                foreach ($kalan_idler as $kid) {
                    $db->prepare("UPDATE urun_secenekleri SET ad = ? WHERE secenek_id = ? AND urun_id = ?")->execute(['#' . $kid, $kid, $hedef_id]);
                }
                $guncelle = $db->prepare("UPDATE urun_secenekleri SET ad = ?, stok = ?, sira = ? WHERE secenek_id = ? AND urun_id = ?");
                $yeni_sec = $db->prepare("INSERT INTO urun_secenekleri (urun_id, ad, stok, sira) VALUES (?, ?, ?, ?)");
                foreach ($secenek_satirlari as $sira => $ss) {
                    if (in_array($ss['secenek_id'], $kalan_idler, true)) {
                        $guncelle->execute([$ss['ad'], $ss['stok'], $sira, $ss['secenek_id'], $hedef_id]);
                    } else {
                        $yeni_sec->execute([$hedef_id, $ss['ad'], $ss['stok'], $sira]);
                    }
                }
                urun_stogunu_esitle($db, $hedef_id);

                // Ek fotoğrafları kaydet / sil
                $sira = (int)$db->query("SELECT COALESCE(MAX(sira), 0) FROM urun_gorselleri WHERE urun_id = " . (int)$hedef_id)->fetchColumn();
                $ekle = $db->prepare("INSERT INTO urun_gorselleri (urun_id, gorsel, sira) VALUES (?, ?, ?)");
                foreach ($yuklenen_ekler as $g) $ekle->execute([$hedef_id, $g, ++$sira]);
                foreach ($ek_gorseller as $eg) {
                    if (in_array((int)$eg['gorsel_id'], $sil_idler, true)) {
                        $db->prepare("DELETE FROM urun_gorselleri WHERE gorsel_id = ? AND urun_id = ?")->execute([$eg['gorsel_id'], $hedef_id]);
                        gorsel_sil($eg['gorsel']);
                    }
                }
                $db->commit();
                try {   // stoğa giren ürünü bekleyenlere e-posta; bir sorun kaydı etkilemesin
                    require_once 'stok_bildirim.php';
                    stok_talepleri_gonder($db);
                } catch (Throwable $x) { error_log('Stok bildirimi: ' . $x->getMessage()); }
                header("Location: $yonlendir");
                exit;

            } catch (PDOException $e) {
                if ($db->inTransaction()) $db->rollBack();
                gorsel_sil($yeni_gorsel);   // kaydedilemeyen ürünün görseli boşta kalmasın
                foreach ($yuklenen_ekler as $g) gorsel_sil($g);
                error_log('Ürün kaydedilemedi: ' . $e->getMessage());
                $mesaj     = 'Ürün kaydedilemedi. Lütfen tekrar deneyin.';
                $mesaj_tip = 'hata';
            }
        }
    }
}

// URL'den mesaj parametresi
if (($_GET['mesaj'] ?? '') === 'ok') {
    $mesaj     = 'Ürün başarıyla eklendi!';
    $mesaj_tip = 'ok';
} elseif (($_GET['mesaj'] ?? '') === 'guncellendi') {
    $mesaj     = 'Değişiklikler kaydedildi.';
    $mesaj_tip = 'ok';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | <?= $duzenleme ? 'Ürünü Düzenle' : 'Ürün Ekle' ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,600;1,400&family=Poppins:wght@300;400;500;600&display=swap');

        :root {
            --pink:      #fdf1f3;
            --rose:      #e8c4c7;
            --rose-dark: #c9a2a8;
            --border:    #ecdede;
            --text:      #2e2222;
            --muted:     #999;
            --bg:        #faf8f8;
            --white:     #ffffff;
            --danger:    #e07070;
            --success:   #7abf9a;
            --warn:      #d4a840;
            --sidebar-w: 220px;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--bg);
            color: var(--text);
            display: flex;
            min-height: 100vh;
        }

        /* ── SIDEBAR ─────────────────────────────── */
        .sidebar {
            width: var(--sidebar-w);
            background: var(--white);
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0; left: 0; bottom: 0;
            z-index: 100;
        }

        .sidebar-logo {
            padding: 28px 24px 22px;
            border-bottom: 1px solid var(--border);
        }

        .sidebar-logo span {
            font-family: 'Playfair Display', serif;
            font-size: 20px;
            letter-spacing: 5px;
            color: var(--rose-dark);
            text-transform: uppercase;
        }

        .sidebar-logo small {
            display: block;
            font-size: 10px;
            letter-spacing: 2px;
            color: var(--muted);
            margin-top: 3px;
            text-transform: uppercase;
        }

        .sidebar-nav { flex: 1; padding: 20px 0; }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 24px;
            font-size: 12px;
            font-weight: 500;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: var(--muted);
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            border-left: 3px solid transparent;
        }

        .nav-item i { font-size: 15px; width: 18px; }

        .nav-item.active {
            color: var(--rose-dark);
            background: var(--pink);
            border-left-color: var(--rose-dark);
            font-weight: 600;
        }

        .nav-item:hover:not(.active) {
            color: var(--rose-dark);
            background: var(--pink);
        }

        .sidebar-footer {
            padding: 18px 24px;
            border-top: 1px solid var(--border);
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 11px;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: var(--muted);
            text-decoration: none;
            transition: color 0.2s;
        }
        .logout-btn:hover { color: var(--danger); }

        /* ── MAIN ────────────────────────────────── */
        .main {
            margin-left: var(--sidebar-w);
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .topbar {
            background: var(--white);
            border-bottom: 1px solid var(--border);
            padding: 16px 36px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 50;
        }

        .topbar-title {
            font-family: 'Playfair Display', serif;
            font-size: 20px;
            font-weight: 400;
        }

        .topbar-right { display: flex; gap: 10px; align-items: center; }

        .stat-pill {
            background: var(--pink);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 5px 14px;
            font-size: 11px;
            letter-spacing: 1px;
            color: var(--rose-dark);
            font-weight: 500;
            text-decoration: none;
            transition: all 0.2s;
        }
        .stat-pill:hover { background: var(--rose); color: var(--text); }

        /* ── CONTENT ─────────────────────────────── */
        .content {
            padding: 36px;
            display: flex;
            justify-content: center;
        }

        .form-card {
            background: var(--white);
            border-radius: 24px;
            border: 1px solid var(--border);
            overflow: hidden;
            width: 100%;
            max-width: 680px;
            box-shadow: 0 4px 20px rgba(201,162,168,0.08);
        }

        .card-header {
            padding: 22px 32px 18px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 12px;
            background: var(--pink);
        }

        .card-header i { font-size: 16px; color: var(--rose-dark); }

        .card-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 18px;
            font-weight: 500;
            letter-spacing: 2px;
            text-transform: uppercase;
        }

        .card-body { padding: 32px; }

        /* ── ALERTS ──────────────────────────────── */
        .alert {
            padding: 13px 18px;
            border-radius: 12px;
            font-size: 12px;
            letter-spacing: 0.5px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert i { font-size: 14px; flex-shrink: 0; }
        .alert-ok          { background: #e8f5ee; color: #5a9e7a; border: 1px solid #c3dece; }
        .alert-hata        { background: #fef2f2; color: var(--danger); border: 1px solid #f5c5c5; }
        .alert-gorsel_hata { background: #fff8e1; color: var(--warn);   border: 1px solid #ffe082; }

        /* ── GÖRSEL YÜKLEME ALANI ────────────────── */
        .upload-zone {
            width: 100%;
            aspect-ratio: 16/7;
            background: var(--pink);
            border: 2px dashed var(--rose);
            border-radius: 18px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
            margin-bottom: 28px;
        }

        .upload-zone:hover {
            border-color: var(--rose-dark);
            background: #fce8ec;
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(201,162,168,0.15);
        }

        .upload-zone.has-image { border-style: solid; border-color: var(--rose-dark); }
        .upload-zone i         { font-size: 36px; color: var(--rose); pointer-events: none; }

        .upload-zone .upload-label {
            font-size: 11px;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: var(--muted);
            pointer-events: none;
        }

        .upload-zone .upload-hint {
            font-size: 10px;
            color: #bbb;
            letter-spacing: 1px;
            pointer-events: none;
        }

        .upload-preview {
            position: absolute;
            inset: 0;
            width: 100%; height: 100%;
            object-fit: cover;
            display: none;
        }

        .upload-zone.has-image .upload-preview { display: block; }
        .upload-zone.has-image i,
        .upload-zone.has-image .upload-label,
        .upload-zone.has-image .upload-hint  { display: none; }

        .upload-overlay {
            position: absolute;
            bottom: 0; left: 0; right: 0;
            background: linear-gradient(transparent, rgba(46,34,34,0.55));
            padding: 14px 18px 12px;
            display: none;
            align-items: center;
            justify-content: space-between;
        }

        .upload-zone.has-image .upload-overlay { display: flex; }

        .upload-filename {
            font-size: 10px;
            color: rgba(255,255,255,0.9);
            letter-spacing: 1px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 220px;
        }

        .upload-change-btn {
            background: rgba(255,255,255,0.92);
            border: none;
            border-radius: 8px;
            padding: 5px 12px;
            font-size: 10px;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: var(--rose-dark);
            cursor: pointer;
            font-family: 'Poppins', sans-serif;
            font-weight: 600;
            transition: all 0.2s;
        }
        .upload-change-btn:hover { background: #fff; }

        /* ── FORM ELEMENTLERİ ────────────────────── */
        .form-section-title {
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            color: var(--rose-dark);
            margin: 24px 0 16px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border);
        }
        .form-section-title:first-of-type { margin-top: 0; }

        /* Ek fotoğraflar */
        .ek-galeri { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
        .ek-kutu {
            position: relative; width: 92px; height: 92px; border-radius: 12px; overflow: hidden; cursor: pointer;
            border: 1px solid var(--border); background: var(--pink);
        }
        .ek-kutu img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ek-kutu input[type=checkbox] { position: absolute; opacity: 0; pointer-events: none; }
        .ek-sil {
            position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; gap: 5px;
            background: rgba(192, 57, 43, .78); color: #fff; font-size: 11px; font-weight: 600; opacity: 0; transition: opacity .2s;
        }
        .ek-kutu:hover .ek-sil { opacity: .55; }
        .ek-kutu input:checked ~ .ek-sil { opacity: 1; }
        .ek-kutu input:focus-visible ~ .ek-sil { opacity: .55; outline: 2px solid var(--rose-dark); }
        .ek-ekle {
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px;
            border: 1.5px dashed var(--rose); background: var(--white); color: var(--rose-dark); font-size: 10px; text-align: center;
        }
        .ek-ekle i { font-size: 18px; }
        .ek-ekle:hover { background: var(--pink); }
        .ek-yeni { border: 2px solid var(--rose-dark); }
        .ek-yeni::after {
            content: 'Yeni'; position: absolute; left: 6px; bottom: 6px; background: var(--rose-dark); color: #fff;
            font-size: 9px; font-weight: 600; letter-spacing: .5px; padding: 2px 6px; border-radius: 5px;
        }

        .form-group { margin-bottom: 16px; }

        /* Seçenekler */
        .secenek-alani { margin: -4px 0 18px; padding: 14px; border: 1px solid var(--border); border-radius: 14px; background: var(--bg); }
        .secenek-alani[hidden] { display: none; }
        .secenek-baslik, .secenek-satir { display: grid; grid-template-columns: 1fr 110px 36px; gap: 8px; align-items: center; }
        .secenek-baslik { font-size: 10px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; padding: 0 4px; }
        .secenek-satir { margin-bottom: 8px; }
        .secenek-satir input {
            width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--white);
            font-family: 'Poppins', sans-serif; font-size: 13px; color: var(--text); outline: none;
        }
        .secenek-satir input:focus { border-color: var(--rose-dark); box-shadow: 0 0 0 3px rgba(201,162,168,0.14); }
        .secenek-sil {
            width: 36px; height: 38px; border: 1px solid var(--border); border-radius: 10px; background: var(--white);
            color: var(--muted); cursor: pointer; transition: all .2s;
        }
        .secenek-sil:hover { color: var(--danger); border-color: #f5c5c5; background: #fef2f2; }
        .secenek-araclar { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 4px; }
        .secenek-btn {
            border: 1.5px dashed var(--rose); background: var(--white); color: var(--rose-dark); border-radius: 10px;
            padding: 8px 14px; font-family: 'Poppins', sans-serif; font-size: 11px; font-weight: 600; cursor: pointer;
        }
        .secenek-btn.ikincil { border-style: solid; border-color: var(--border); color: var(--muted); font-weight: 500; }
        .secenek-btn:hover { background: var(--pink); }
        input[readonly] { background: var(--pink) !important; color: var(--muted) !important; }

        .form-group label {
            display: block;
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 7px;
        }

        .form-group .required-star { color: var(--danger); margin-left: 2px; }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid var(--border);
            border-radius: 12px;
            font-family: 'Poppins', sans-serif;
            font-size: 13px;
            background: var(--bg);
            color: var(--text);
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
            appearance: none;
        }

        .form-group select {
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%23c9a2a8' stroke-width='1.5' fill='none'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
            padding-right: 40px;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--rose-dark);
            box-shadow: 0 0 0 3px rgba(201,162,168,0.14);
        }

        .form-group textarea { resize: vertical; min-height: 100px; line-height: 1.7; }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        /* Fiyat alanı prefix */
        .input-prefix-wrap { position: relative; }
        .input-prefix {
            position: absolute;
            left: 14px; top: 50%;
            transform: translateY(-50%);
            font-size: 12px;
            color: var(--muted);
            font-weight: 500;
            pointer-events: none;
        }
        .input-prefix-wrap input { padding-left: 36px; }

        /* ── STOK TOGGLE ─────────────────────────── */
        .stock-toggle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 13px 16px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: var(--bg);
            cursor: pointer;
            transition: all 0.2s;
            user-select: none;
        }
        .stock-toggle:hover { border-color: var(--rose); }

        .stock-toggle-left { display: flex; align-items: center; gap: 10px; }
        .stock-toggle-icon { font-size: 14px; color: var(--rose-dark); }
        .stock-toggle-text { font-size: 13px; }

        .toggle-sw {
            width: 42px; height: 24px;
            background: var(--border);
            border-radius: 12px;
            position: relative;
            transition: background 0.25s;
            flex-shrink: 0;
        }
        .toggle-sw::after {
            content: '';
            position: absolute;
            width: 18px; height: 18px;
            border-radius: 50%;
            background: #fff;
            top: 3px; left: 3px;
            transition: transform 0.25s;
            box-shadow: 0 1px 4px rgba(0,0,0,0.18);
        }
        .toggle-sw.on { background: var(--success); }
        .toggle-sw.on::after { transform: translateX(18px); }

        /* ── BUTONLAR ────────────────────────────── */
        .btn-row {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 12px;
            margin-top: 28px;
        }

        .btn-save {
            padding: 15px;
            background: var(--rose);
            border: none;
            border-radius: 14px;
            font-family: 'Poppins', sans-serif;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            color: var(--text);
            cursor: pointer;
            transition: all 0.25s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn-save:hover {
            background: #ddb0b4;
            box-shadow: 0 8px 22px rgba(201,162,168,0.38);
            transform: translateY(-2px);
        }
        .btn-save:active { transform: translateY(0); }

        .btn-cancel {
            padding: 15px 20px;
            background: transparent;
            border: 1px solid var(--border);
            border-radius: 14px;
            font-family: 'Poppins', sans-serif;
            font-size: 11px;
            font-weight: 500;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--muted);
            cursor: pointer;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
            white-space: nowrap;
        }
        .btn-cancel:hover { border-color: var(--rose-dark); color: var(--rose-dark); }

        /* ── RESPONSIVE ──────────────────────────── */
        @media (max-width: 900px) {
            .sidebar { display: none; }
            .main    { margin-left: 0; }
        }
        @media (max-width: 600px) {
            .content   { padding: 20px; }
            .card-body { padding: 22px; }
            .form-row  { grid-template-columns: 1fr; }
            .btn-row   { grid-template-columns: 1fr; }
        }
        .donen-baglanti { display: flex; align-items: center; gap: 14px; padding: 14px 16px; margin: 0 0 22px; border: 1px solid var(--border); border-radius: 14px; text-decoration: none; color: #4a2f2c; background: linear-gradient(120deg, #fff 0%, #fbf1ef 100%); transition: border-color .3s, transform .3s; }
        .donen-baglanti:hover { border-color: var(--rose-dark); transform: translateY(-1px); }
        .donen-baglanti > i:first-child { width: 38px; height: 38px; border-radius: 50%; background: #4a2f2c; color: #f4e6cf; display: flex; align-items: center; justify-content: center; }
        .donen-baglanti span { flex: 1; display: flex; flex-direction: column; gap: 2px; font-size: 13px; }
        .donen-baglanti small { font-size: 11px; color: var(--muted); }
        .donen-baglanti > i:last-child { color: var(--muted); font-size: 12px; }
        .kisisel-kutu { display: flex; align-items: center; gap: 10px; cursor: pointer; text-transform: none !important; letter-spacing: 0 !important; font-size: 13px !important; }
        .kisisel-kutu input { width: auto !important; accent-color: var(--rose-dark, #b07d84); }
        .kisisel-kutu i { color: var(--rose-dark, #b07d84); margin-right: 4px; }
        .kisisel-detay { display: flex; gap: 14px; margin-top: 10px; flex-wrap: wrap; }
        .kisisel-detay[hidden] { display: none; }
        .kisisel-detay > div { flex: 1; min-width: 140px; }
        .kisisel-detay label { font-size: 11px; }
        .kisisel-not { display: block; margin-top: 8px; color: var(--muted, #9a8a8b); font-size: 11.5px; }
    </style>
</head>
<body>

<!-- ══ SIDEBAR ══════════════════════════════════════════════ -->
<?php $aktif_admin = $duzenleme ? 'liste' : 'ekle'; include 'admin_menu.php'; ?>

<!-- ══ MAIN ═════════════════════════════════════════════════ -->
<div class="main">

    <!-- Topbar -->
    <div class="topbar">
        <h1 class="topbar-title"><?= $duzenleme ? 'Ürünü Düzenle' : 'Yeni Ürün Ekle' ?></h1>
        <div class="topbar-right">
            <a href="urun_listele.php" class="stat-pill">
                <i class="fas fa-list" style="margin-right:6px;font-size:9px"></i>Ürün Listesi
            </a>
            <a href="anasayfa.php" class="stat-pill">
                <i class="fas fa-arrow-left" style="margin-right:6px;font-size:9px"></i>Siteye Dön
            </a>
        </div>
    </div>

    <!-- İçerik -->
    <div class="content">
        <div class="form-card">

            <div class="card-header">
                <i class="fas fa-gem"></i>
                <h2>Ürün Bilgileri</h2>
            </div>

            <div class="card-body">

                <!-- Mesajlar -->
                <?php if ($mesaj !== ''): ?>
                    <?php if ($mesaj_tip === 'ok'): ?>
                        <div class="alert alert-ok">
                            <i class="fas fa-check-circle"></i>
                            <?= htmlspecialchars($mesaj) ?>
                        </div>
                    <?php elseif ($mesaj_tip === 'gorsel_hata'): ?>
                        <div class="alert alert-gorsel_hata">
                            <i class="fas fa-exclamation-triangle"></i>
                            <?= htmlspecialchars($mesaj) ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-hata">
                            <i class="fas fa-exclamation-circle"></i>
                            <?= htmlspecialchars($mesaj) ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <!--
                    GÖREV 1 — Veri Giriş Formu
                    enctype="multipart/form-data" → dosya yüklemek için ZORUNLU
                    method="POST" → verileri güvenli gönderir
                -->
                <form action="urun_ekle.php<?= $duzenleme ? '?id=' . $duzenle_id : '' ?>" method="POST" enctype="multipart/form-data" id="urunFormu">
                    <?= csrf_input() ?>
                    <?php if ($duzenleme): ?>
                        <input type="hidden" name="urun_id" value="<?= $duzenle_id ?>">
                    <?php endif; ?>

                    <!-- ── GÖRSEL ──────────────────────────── -->
                    <p class="form-section-title">Ürün Görseli <?= $duzenleme ? '<small style="text-transform:none;letter-spacing:0;color:var(--muted)">(değiştirmek istemiyorsanız boş bırakın)</small>' : '<span class="required-star">*</span>' ?></p>

                    <!--
                        GÖREV 1 — Kritik Kural: file input ile görsel yükleme
                        GÖREV 3 — Bu alan $_FILES['gorsel'] ile sunucuya gönderilir
                    -->
                    <input type="file"
                           id="fileInput"
                           name="gorsel"
                           accept=".jpg,.jpeg,.png,.webp"
                           style="display:none">

                    <?php $mevcut_gorsel = $duzenleme && !empty($urun['gorsel']) ? 'uploads/' . $urun['gorsel'] : ''; ?>
                    <div class="upload-zone <?= $mevcut_gorsel ? 'has-image' : '' ?>" id="uploadZone">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <span class="upload-label">Görsel yüklemek için tıklayın</span>
                        <span class="upload-hint">Yalnızca JPG, PNG, WEBP — Maks. 5 MB</span>
                        <img class="upload-preview" id="previewImg" src="<?= htmlspecialchars($mevcut_gorsel) ?>" alt="Önizleme">
                        <div class="upload-overlay">
                            <span class="upload-filename" id="uploadFilename"><?= $mevcut_gorsel ? 'Mevcut görsel' : '' ?></span>
                            <button type="button" class="upload-change-btn">Değiştir</button>
                        </div>
                    </div>

                    <!-- ── EK FOTOĞRAFLAR ──────────────────── -->
                    <p class="form-section-title">Ek Fotoğraflar
                        <small style="text-transform:none;letter-spacing:0;color:var(--muted)">— isteğe bağlı, en fazla <?= EK_GORSEL_SINIRI ?> adet; ürün sayfasında galeri olarak görünür</small>
                    </p>
                    <div class="ek-galeri" id="ekGaleri">
                        <?php foreach ($ek_gorseller as $eg): ?>
                            <label class="ek-kutu" title="Silmek için işaretleyin">
                                <img src="uploads/<?= htmlspecialchars($eg['gorsel']) ?>" alt="">
                                <input type="checkbox" name="ek_sil[]" value="<?= (int)$eg['gorsel_id'] ?>">
                                <span class="ek-sil"><i class="fas fa-trash"></i> Sil</span>
                            </label>
                        <?php endforeach; ?>
                        <label class="ek-kutu ek-ekle" id="ekEkleBtn" <?= count($ek_gorseller) >= EK_GORSEL_SINIRI ? 'hidden' : '' ?>>
                            <i class="fas fa-plus"></i><span>Fotoğraf ekle</span>
                            <input type="file" name="ek_gorseller[]" id="ekGorselInput" accept=".jpg,.jpeg,.png,.webp" multiple hidden>
                        </label>
                    </div>
                    <small id="ekBilgi" style="display:block;margin:-4px 0 18px;font-size:11px;color:var(--muted)">
                        <?= $ek_gorseller ? 'Silmek istediğiniz fotoğrafların üzerine tıklayıp işaretleyin; kaydedince silinir.' : 'Birden fazla fotoğrafı aynı anda seçebilirsiniz.' ?>
                    </small>
                    <?php if ($duzenleme): require_once 'donen360.php'; $d360 = donen_bilgi($db, $duzenle_id); ?>
                        <a href="urun_360.php?id=<?= (int)$duzenle_id ?>" class="donen-baglanti">
                            <i class="fas fa-sync-alt"></i>
                            <span><strong>360° görünüm</strong><small><?= $d360 ? (int)$d360['kare_sayisi'] . ' kare · yayında — değiştirmek için tıklayın' : 'Ürünü döndürerek çektiğiniz videodan oluşturun' ?></small></span>
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>

                    <!-- ── TEMEL BİLGİLER ──────────────────── -->
                    <p class="form-section-title">Temel Bilgiler</p>

                    <div class="form-group">
                        <label>Ürün Adı <span class="required-star">*</span></label>
                        <input type="text"
                               name="urun_adi"
                               placeholder="Örn: Ay Taşı Damla Kolye"
                               value="<?= htmlspecialchars($deger['urun_adi']) ?>"
                               maxlength="100"
                               required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Kategori <span class="required-star">*</span></label>
                            <select name="kategori_id" required>
                                <option value="">— Seçiniz —</option>
                                <?php foreach ($kategoriler as $k): ?>
                                    <option value="<?= $k['kategori_id'] ?>"
                                        <?= (string)$deger['kategori_id'] === (string)$k['kategori_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($k['kategori_adi']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Fiyat (TL) <span class="required-star">*</span></label>
                            <div class="input-prefix-wrap">
                                <span class="input-prefix">₺</span>
                                <input type="number"
                                       name="fiyat"
                                       placeholder="0,00"
                                       step="0.01"
                                       min="0.01"
                                       value="<?= htmlspecialchars((string)$deger['fiyat']) ?>"
                                       required>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>İndirimli Fiyat (TL) <span style="font-weight:400;text-transform:none;letter-spacing:0">— isteğe bağlı</span></label>
                        <div class="input-prefix-wrap">
                            <span class="input-prefix">₺</span>
                            <input type="number" name="indirimli_fiyat" id="indirimliFiyat" placeholder="İndirim yoksa boş bırakın" step="0.01" min="0.01"
                                   value="<?= htmlspecialchars((string)$deger['indirimli_fiyat']) ?>">
                        </div>
                        <small id="indirimBilgi" style="display:block;margin-top:6px;font-size:11px;color:var(--muted)">
                            Doluysa ürün bu fiyattan satılır; sitede eski fiyat üstü çizili görünür.
                        </small>
                    </div>

                    <!-- ── SERİ ────────────────────────────── -->
                    <div class="form-group">
                        <label>Seri <small style="text-transform:none;letter-spacing:0;color:var(--muted)">— isteğe bağlı; aynı serideki ürünler ürün sayfasında "Setini Tamamla" olarak önerilir</small></label>
                        <input type="text" name="seri" maxlength="50" list="seriListesi" placeholder="Örn: Sakura" value="<?= htmlspecialchars((string)$deger['seri']) ?>">
                        <datalist id="seriListesi"><?php foreach (seri_listesi($db) as $sr): ?><option value="<?= htmlspecialchars($sr) ?>"><?php endforeach; ?></datalist>
                    </div>

                    <!-- ── KİŞİYE ÖZEL YAZI ────────────────── -->
                    <div class="form-group kisisel-ayar">
                        <label class="kisisel-kutu"><input type="checkbox" name="kisisel_aktif" value="1" id="kisiselAktif" <?= $deger['kisisel_aktif'] ? 'checked' : '' ?>>
                            <span><i class="fas fa-pen-nib"></i> Kişiye özel yazı (isim, harf, tarih) sunulsun</span></label>
                        <div class="kisisel-detay" id="kisiselDetay" <?= $deger['kisisel_aktif'] ? '' : 'hidden' ?>>
                            <div><label for="kisiselUcret">Ek ücret (TL)</label>
                                <input type="text" inputmode="decimal" name="kisisel_ucret" id="kisiselUcret" value="<?= htmlspecialchars((string)$deger['kisisel_ucret']) ?>"></div>
                            <div><label for="kisiselSinir">En fazla karakter</label>
                                <input type="number" name="kisisel_sinir" id="kisiselSinir" min="1" max="<?= KISISEL_EN_COK_SINIR ?>" value="<?= (int)$deger['kisisel_sinir'] ?>"></div>
                        </div>
                        <small class="kisisel-not">Müşteri ürün sayfasında yazıyı girer; yazı siparişte ve yazdırılan fişte görünür. Ücretsiz için 0.</small>
                    </div>

                    <!-- ── AÇIKLAMA ────────────────────────── -->
                    <p class="form-section-title">Açıklama</p>

                    <div class="form-group">
                        <label>Ürün Açıklaması</label>
                        <textarea name="aciklama"
                                  placeholder="Örn: 925 Ayar Gümüş, el yapımı, ay taşı kolye. Her bir taş eşsizdir..."><?= htmlspecialchars($deger['aciklama']) ?></textarea>
                    </div>

                    <!-- ── STOK ADEDİ ──────────────────────── -->
                    <p class="form-section-title">Stok</p>

                    <div class="form-group">
                        <label>Seçenek Türü <span style="font-weight:400;text-transform:none;letter-spacing:0">— isteğe bağlı</span></label>
                        <select name="secenek_turu" id="secenekTuru">
                            <option value="">Seçenek yok (tek stok)</option>
                            <?php foreach (SECENEK_TURLERI as $tur): ?>
                                <option value="<?= htmlspecialchars($tur) ?>" <?= $deger['secenek_turu'] === $tur ? 'selected' : '' ?>><?= htmlspecialchars($tur) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small style="display:block;margin-top:6px;font-size:11px;color:var(--muted)">
                            Yüzük ölçüsü, zincir uzunluğu gibi seçenekler eklerseniz her birinin stoğu ayrı tutulur; müşteri sepete eklemeden önce seçer.
                        </small>
                    </div>

                    <div id="secenekAlani" class="secenek-alani" hidden>
                        <div class="secenek-baslik"><span>Seçenek</span><span>Stok</span><span></span></div>
                        <div id="secenekListe">
                            <?php foreach ($form_secenekleri as $fs): ?>
                                <div class="secenek-satir">
                                    <input type="hidden" name="secenek_id[]" value="<?= (int)$fs['secenek_id'] ?>">
                                    <input type="text" name="secenek_ad[]" maxlength="30" placeholder="Örn. 52" value="<?= htmlspecialchars((string)$fs['ad']) ?>" aria-label="Seçenek adı">
                                    <input type="number" name="secenek_stok[]" min="0" max="100000" step="1" value="<?= htmlspecialchars((string)$fs['stok']) ?>" aria-label="Seçenek stoğu">
                                    <button type="button" class="secenek-sil" title="Seçeneği kaldır" aria-label="Seçeneği kaldır"><i class="fas fa-times"></i></button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="secenek-araclar">
                            <button type="button" id="secenekEkle" class="secenek-btn"><i class="fas fa-plus"></i> Seçenek ekle</button>
                            <button type="button" id="hazirOlculer" class="secenek-btn ikincil" hidden></button>
                        </div>
                        <small style="display:block;margin-top:8px;font-size:11px;color:var(--muted)">
                            Ad boş bırakılan satırlar kaydedilmez. Stoğu 0 olan seçenek sitede “tükendi” görünür.
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Stok Adedi <span class="required-star">*</span> <span id="stokToplamNot" style="font-weight:400;text-transform:none;letter-spacing:0" hidden>— seçeneklerin toplamı</span></label>
                        <input type="number" name="stok" id="stokKutu" min="0" max="100000" step="1" required
                               value="<?= htmlspecialchars((string)$deger['stok']) ?>">
                        <small style="display:block;margin-top:6px;font-size:11px;color:var(--muted)">
                            0 girilirse ürün sitede görünmez. Her siparişte adet otomatik düşer.
                        </small>
                    </div>

                    <!-- ── BUTONLAR ────────────────────────── -->
                    <div class="btn-row">
                        <button type="submit" class="btn-save">
                            <i class="fas fa-check"></i> <?= $duzenleme ? 'Değişiklikleri Kaydet' : 'Ürünü Kaydet' ?>
                        </button>
                        <a href="index.php" class="btn-cancel">
                            <i class="fas fa-times"></i> İptal
                        </a>
                    </div>

                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // ── Görsel önizleme & yükleme ────────────────────────────
    const uploadZone    = document.getElementById('uploadZone');
    const fileInput     = document.getElementById('fileInput');
    const previewImg    = document.getElementById('previewImg');
    const uploadFilename = document.getElementById('uploadFilename');

    // Tıklama ile dosya seç
    uploadZone.addEventListener('click', function(e) {
        if (!e.target.classList.contains('upload-change-btn')) {
            fileInput.click();
        }
    });

    // "Değiştir" butonu
    document.querySelector('.upload-change-btn')?.addEventListener('click', function(e) {
        e.stopPropagation();
        fileInput.click();
    });

    // Dosya seçildiğinde önizleme göster
    fileInput.addEventListener('change', function() {
        if (!this.files[0]) return;

        const file   = this.files[0];
        
        // Sadece izin verilen türleri kabul et
        const izinliTipler = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        if (!izinliTipler.includes(file.type)) {
            alert('Lütfen yalnızca JPG, PNG veya WEBP formatında bir resim dosyası seçin.');
            this.value = ''; // Yanlış dosya seçimini temizle
            
            // Eğer daha önceden bir resim yüklendiyse onu gizle
            uploadZone.classList.remove('has-image');
            previewImg.src = '';
            uploadFilename.textContent = '';
            
            return;
        }

        const reader = new FileReader();

        reader.onload = function(e) {
            previewImg.src    = e.target.result;
            uploadFilename.textContent = file.name;
            uploadZone.classList.add('has-image');
        };
        reader.readAsDataURL(file);
    });

    // Sürükle-bırak desteği
    uploadZone.addEventListener('dragover', function(e) {
        e.preventDefault();
        this.style.borderColor = 'var(--rose-dark)';
        this.style.background  = '#fce8ec';
    });

    uploadZone.addEventListener('dragleave', function() {
        this.style.borderColor = '';
        this.style.background  = '';
    });

    uploadZone.addEventListener('drop', function(e) {
        e.preventDefault();
        this.style.borderColor = '';
        this.style.background  = '';

        const droppedFile = e.dataTransfer.files[0];
        if (!droppedFile) return;

        // Sadece izin verilen türleri kabul et
        const izinliTipler = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        if (!izinliTipler.includes(droppedFile.type)) {
            alert('Yalnızca JPG, PNG ve WEBP dosyaları yüklenebilir.');
            return;
        }

        // DataTransfer ile fileInput'a ata
        const dt = new DataTransfer();
        dt.items.add(droppedFile);
        fileInput.files = dt.files;

        const reader = new FileReader();
        reader.onload = function(e) {
            previewImg.src = e.target.result;
            uploadFilename.textContent = droppedFile.name;
            uploadZone.classList.add('has-image');
        };
        reader.readAsDataURL(droppedFile);
    });

    // ── Form gönderim kontrolü (yeni üründe görsel zorunlu) ──
    const DUZENLEME = <?= $duzenleme ? 'true' : 'false' ?>;
    document.getElementById('urunFormu').addEventListener('submit', function(e) {
        if (!DUZENLEME && fileInput.files.length === 0) {
            e.preventDefault(); // Formun gönderilmesini durdur
            alert('Lütfen ürün için bir görsel yükleyin. Ürün resmi eklemek zorunludur.');
            window.scrollTo({ top: 0, behavior: 'smooth' }); // Yukarı kaydır
        }
    });

    // ── İndirim yüzdesini canlı göster ──
    (function () {
        const fiyat = document.querySelector('[name=fiyat]');
        const ind   = document.getElementById('indirimliFiyat');
        const bilgi = document.getElementById('indirimBilgi');
        if (!ind) return;
        const varsayilan = bilgi.textContent;
        const guncelle = () => {
            const f = parseFloat(fiyat.value), i = parseFloat(ind.value);
            if (!ind.value) { bilgi.textContent = varsayilan; bilgi.style.color = ''; return; }
            if (!(i > 0) || !(f > 0) || i >= f) {
                bilgi.textContent = 'İndirimli fiyat normal fiyattan düşük olmalı.';
                bilgi.style.color = '#c0392b';
                return;
            }
            bilgi.textContent = '%' + Math.round(100 - i * 100 / f) + ' indirim — sitede bu oran gösterilecek.';
            bilgi.style.color = '#b5546a';
        };
        fiyat.addEventListener('input', guncelle);
        ind.addEventListener('input', guncelle);
        guncelle();
    })();

    // Ek fotoğraflar: seçilenleri önizle, sınırı denetle
    (function () {
        const SINIR = <?= EK_GORSEL_SINIRI ?>;
        const galeri = document.getElementById('ekGaleri');
        const input  = document.getElementById('ekGorselInput');
        const ekleBtn = document.getElementById('ekEkleBtn');
        const bilgi  = document.getElementById('ekBilgi');
        if (!input) return;

        const kalanYer = () => SINIR - galeri.querySelectorAll('.ek-kutu input[type=checkbox]:not(:checked)').length;

        function onizle() {
            galeri.querySelectorAll('.ek-yeni').forEach(k => k.remove());
            const dosyalar = Array.from(input.files);
            if (dosyalar.length > kalanYer()) {
                alert('En fazla ' + SINIR + ' ek fotoğraf olabilir. Şu an ' + Math.max(0, kalanYer()) + ' fotoğraf daha ekleyebilirsiniz.');
                input.value = '';
                return guncelle();
            }
            dosyalar.forEach(d => {
                const kutu = document.createElement('div');
                kutu.className = 'ek-kutu ek-yeni';
                kutu.title = d.name;
                const img = document.createElement('img');
                img.src = URL.createObjectURL(d);
                img.alt = '';
                kutu.appendChild(img);
                galeri.insertBefore(kutu, ekleBtn);
            });
            guncelle();
        }
        function guncelle() {
            const yeni = input.files.length;
            const silinecek = galeri.querySelectorAll('.ek-kutu input[type=checkbox]:checked').length;
            const parcalar = [];
            if (yeni) parcalar.push(yeni + ' yeni fotoğraf kaydedilince eklenecek');
            if (silinecek) parcalar.push(silinecek + ' fotoğraf kaydedilince silinecek');
            if (parcalar.length) { bilgi.textContent = parcalar.join(' · ') + '.'; bilgi.style.color = '#b5546a'; }
            // Yeni seçim varken buton "Değiştir" olur (seçim bir bütün olarak değişir)
            ekleBtn.hidden = !yeni && kalanYer() <= 0;
            ekleBtn.querySelector('span').textContent = yeni ? 'Seçimi değiştir' : 'Fotoğraf ekle';
        }
        input.addEventListener('change', onizle);
        galeri.addEventListener('change', e => { if (e.target.type === 'checkbox') guncelle(); });
    })();

    // ── Seçenekler (yüzük ölçüsü vb.) ─────────────────────────
    (function () {
        const tur     = document.getElementById('secenekTuru');
        const alan    = document.getElementById('secenekAlani');
        const liste   = document.getElementById('secenekListe');
        const stok    = document.getElementById('stokKutu');
        const stokNot = document.getElementById('stokToplamNot');
        const hazirBtn = document.getElementById('hazirOlculer');
        const HAZIR = {
            'Yüzük ölçüsü':      ['48', '50', '52', '54', '56', '58', '60'],
            'Zincir uzunluğu':   ['40 cm', '45 cm', '50 cm'],
            'Bileklik uzunluğu': ['16 cm', '17 cm', '18 cm', '19 cm'],
        };

        function satirEkle(ad = '', adet = 0) {
            const s = document.createElement('div');
            s.className = 'secenek-satir';
            s.innerHTML = '<input type="hidden" name="secenek_id[]" value="0">'
                + '<input type="text" name="secenek_ad[]" maxlength="30" placeholder="Örn. 52" aria-label="Seçenek adı">'
                + '<input type="number" name="secenek_stok[]" min="0" max="100000" step="1" aria-label="Seçenek stoğu">'
                + '<button type="button" class="secenek-sil" title="Seçeneği kaldır" aria-label="Seçeneği kaldır"><i class="fas fa-times"></i></button>';
            s.children[1].value = ad;
            s.children[2].value = adet;
            liste.appendChild(s);
            return s;
        }
        function toplamiYaz() {
            if (!tur.value) return;
            let t = 0;
            liste.querySelectorAll('.secenek-satir').forEach(s => {
                if (s.children[1].value.trim() !== '') t += Math.max(0, parseInt(s.children[2].value, 10) || 0);
            });
            stok.value = t;
        }
        function guncelle() {
            const acik = tur.value !== '';
            alan.hidden = !acik;
            stok.readOnly = acik;
            stokNot.hidden = !acik;
            if (acik && !liste.children.length) satirEkle().children[1].focus();
            const hazir = HAZIR[tur.value];
            hazirBtn.hidden = !hazir;
            if (hazir) hazirBtn.textContent = 'Hazır ekle: ' + hazir.join(', ');
            toplamiYaz();
        }

        tur.addEventListener('change', guncelle);
        document.getElementById('secenekEkle').addEventListener('click', () => satirEkle().children[1].focus());
        hazirBtn.addEventListener('click', () => {
            const varolan = new Set([...liste.querySelectorAll('input[name="secenek_ad[]"]')].map(i => i.value.trim().toLocaleLowerCase('tr')));
            // Boş satırları kaldırıp eksik hazır değerleri ekle
            liste.querySelectorAll('.secenek-satir').forEach(s => { if (!s.children[1].value.trim()) s.remove(); });
            (HAZIR[tur.value] || []).forEach(d => { if (!varolan.has(d.toLocaleLowerCase('tr'))) satirEkle(d, 0); });
            toplamiYaz();
        });
        liste.addEventListener('click', e => {
            const b = e.target.closest('.secenek-sil');
            if (!b) return;
            b.closest('.secenek-satir').remove();
            toplamiYaz();
        });
        liste.addEventListener('input', toplamiYaz);
        guncelle();
    })();
</script>

<script>
document.getElementById('kisiselAktif')?.addEventListener('change', e => { document.getElementById('kisiselDetay').hidden = !e.target.checked; });
</script>
</body>
</html>