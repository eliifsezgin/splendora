<?php
/**
 * Splendora — Ölçü rehberi: yüzük ölçüsü, kolye zincir uzunluğu, bileklik uzunluğu.
 * Yüzük ölçüleri iç çevre (mm) esaslıdır (Avrupa / ISO 8653 sistemi: ölçü numarası = iç çevre mm).
 */
require_once 'guvenlik.php';   // oturum (üst menüdeki hesap simgesi için)
include 'baglan.php';
include 'seo.php';

$aktif_sayfa = 'olcu';

// Yüzük ölçüsü (iç çevre, mm) => iç çap (mm) — çap = çevre / π
$yuzuk_olculeri = [];
foreach (range(46, 62, 2) as $olcu) {
    $yuzuk_olculeri[$olcu] = number_format($olcu / M_PI, 1, ',', '');
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Ölçü Rehberi | Splendora</title>
    <?= seo_etiketleri(['baslik' => 'Ölçü Rehberi | Splendora', 'aciklama' => 'Yüzük ölçünüzü evde nasıl bulursunuz? Yüzük ölçü tablosu, kolye zincir uzunlukları ve bileklik ölçüsü rehberi.']) ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        body { background: #faf8f8; }
        .rehber { max-width: 900px; margin: 0 auto; padding: 50px 4% 80px; }
        .rehber > h1 {
            font-family: 'Playfair Display', serif; font-weight: 400; font-size: 32px; text-align: center; color: #2e2222; margin: 0 0 8px;
        }
        .rehber .alt-baslik { text-align: center; color: #8f7f81; font-size: 14px; margin: 0 0 26px; }

        .rehber-sekmeler { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; margin-bottom: 30px; }
        .rehber-sekmeler a {
            padding: 10px 18px; border-radius: 30px; border: 1px solid var(--border-color); background: #fff;
            color: #6b5a5c; font-size: 13px; text-decoration: none; transition: all .2s;
        }
        .rehber-sekmeler a:hover { border-color: var(--logo-color); color: #2e2222; }
        .rehber-sekmeler i { color: var(--logo-color); margin-right: 6px; }

        .bolum { background: #fff; border: 1px solid var(--border-color); border-radius: 22px; padding: 34px 38px; margin-bottom: 24px; scroll-margin-top: calc(var(--header-height) + 20px); }
        .bolum:target { border-color: var(--logo-color); box-shadow: 0 0 0 4px rgba(201,162,168,.15); }
        .bolum h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 24px; color: #2e2222; margin: 0 0 6px; }
        .bolum h2 i { color: var(--logo-color); font-size: 18px; margin-right: 10px; }
        .bolum h3 { font-size: 13px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; color: #a0646c; margin: 26px 0 12px; }
        .bolum p, .bolum li { font-size: 14px; line-height: 1.8; color: #4a3c3e; }
        .bolum p { margin: 0 0 10px; }
        .bolum ol, .bolum ul { margin: 0 0 10px; padding-left: 22px; }

        .tablo-sar { overflow-x: auto; }
        .rehber table { width: 100%; border-collapse: collapse; font-size: 13.5px; min-width: 360px; }
        .rehber th, .rehber td { padding: 11px 14px; text-align: center; border-bottom: 1px solid var(--border-color); }
        .rehber th { background: var(--accent-pink); color: #3f2c2d; font-weight: 500; font-size: 12px; letter-spacing: .5px; }
        .rehber td:first-child { font-weight: 500; color: #2e2222; }
        .rehber tr:hover td { background: #fdf8f8; }

        .ipucu { display: flex; gap: 12px; background: var(--main-pink); border-radius: 14px; padding: 14px 18px; margin-top: 16px; }
        .ipucu i { color: var(--logo-color); margin-top: 4px; }
        .ipucu p { margin: 0; font-size: 13px; }

        .zincir { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
        .zincir div { border: 1px solid var(--border-color); border-radius: 16px; padding: 16px; text-align: center; }
        .zincir strong { display: block; font-family: 'Playfair Display', serif; font-weight: 400; font-size: 22px; color: #2e2222; }
        .zincir span { font-size: 12.5px; color: #7d6d6f; line-height: 1.6; display: block; margin-top: 4px; }

        .yardim { text-align: center; font-size: 14px; color: #6b5a5c; margin-top: 30px; }
        .yardim a { color: #a0646c; }

        @media (max-width: 600px) {
            .rehber > h1 { font-size: 26px; }
            .bolum { padding: 24px 20px; border-radius: 18px; }
        }
    </style>
</head>
<body>

<?php include 'header.php'; ?>

<main class="rehber">
    <h1>Ölçü Rehberi</h1>
    <p class="alt-baslik">Doğru ölçüyü evde birkaç dakikada bulabilirsiniz.</p>

    <nav class="rehber-sekmeler" aria-label="Rehber bölümleri" style="flex:initial">
        <a href="#yuzuk"><i class="fas fa-ring"></i>Yüzük</a>
        <a href="#kolye"><i class="fas fa-link"></i>Kolye</a>
        <a href="#bileklik"><i class="far fa-circle"></i>Bileklik</a>
    </nav>

    <section class="bolum" id="yuzuk">
        <h2><i class="fas fa-ring"></i>Yüzük Ölçüsü</h2>
        <p>Yüzük ölçülerimiz, yüzüğün <strong>iç çevresinin milimetre cinsinden</strong> uzunluğudur.
            Örneğin 52 numara yüzüğün iç çevresi 52 mm’dir.</p>

        <h3>Yöntem 1 — İp veya kâğıt şeritle</h3>
        <ol>
            <li>İnce bir ip ya da 5 mm eninde bir kâğıt şeridi, yüzüğü takacağınız parmağın en kalın yerine (boğum) sarın.</li>
            <li>Uçların birleştiği yeri kalemle işaretleyin. Sıkmadan, rahatça dönecek kadar sarın.</li>
            <li>Şeridi açıp işarete kadar olan uzunluğu cetvelle milimetre olarak ölçün.</li>
            <li>Çıkan sayı ölçünüzdür. İki ölçü arasında kalırsanız büyük olanı seçin.</li>
        </ol>

        <h3>Yöntem 2 — Elinizdeki bir yüzükle</h3>
        <p>Size iyi gelen bir yüzüğü düz bir zemine koyun ve <strong>iç çapını</strong> (içten içe, en geniş yerinden) cetvelle ölçün.
            Tablodan karşılığını bulun.</p>

        <div class="tablo-sar">
            <table>
                <thead><tr><th>Ölçü (iç çevre)</th><th>İç çevre</th><th>İç çap</th></tr></thead>
                <tbody>
                <?php foreach ($yuzuk_olculeri as $olcu => $cap): ?>
                    <tr><td><?= $olcu ?></td><td><?= $olcu ?> mm</td><td><?= $cap ?> mm</td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="ipucu"><i class="fas fa-lightbulb"></i>
            <p>Parmaklar akşamları ve sıcak havada biraz şişer; ölçüyü gün içinde, normal oda sıcaklığında alın.
                Geniş bantlı yüzüklerde bir ölçü büyüğünü tercih edebilirsiniz.</p>
        </div>
    </section>

    <section class="bolum" id="kolye">
        <h2><i class="fas fa-link"></i>Kolye Zincir Uzunluğu</h2>
        <p>Zincir uzunluğu, kolyenin kilit dahil uç uca uzunluğudur. Kolyenin boynunuzda nereye düşeceği boyun kalınlığına göre biraz değişebilir.</p>
        <div class="zincir">
            <div><strong>40 cm</strong><span>Boyun dibine yakın, köprücük kemiğinin üstünde. Açık yakalarla şık durur.</span></div>
            <div><strong>45 cm</strong><span>Köprücük kemiğinin hemen altında. En çok tercih edilen, her yakaya uyan uzunluk.</span></div>
            <div><strong>50 cm</strong><span>Göğüs üst hizasında. Kapalı yakalı kıyafetlerde ve katmanlı kullanımda güzel durur.</span></div>
        </div>
        <div class="ipucu"><i class="fas fa-lightbulb"></i>
            <p>Emin değilseniz bir ipi boynunuza dolayıp kolyenin düşmesini istediğiniz yere kadar ölçün; ipin uzunluğu size uygun zincir uzunluğudur.</p>
        </div>
    </section>

    <section class="bolum" id="bileklik">
        <h2><i class="far fa-circle"></i>Bileklik Uzunluğu</h2>
        <ol>
            <li>Bir mezura ya da ip ile bileğinizi, bilek kemiğinin hemen üstünden ölçün.</li>
            <li>Rahat bir kullanım için bulduğunuz ölçüye <strong>1–2 cm</strong> ekleyin.</li>
        </ol>
        <div class="tablo-sar">
            <table>
                <thead><tr><th>Bilek çevreniz</th><th>Önerilen bileklik</th></tr></thead>
                <tbody>
                    <tr><td>14–15 cm</td><td>16 cm</td></tr>
                    <tr><td>15–16 cm</td><td>17 cm</td></tr>
                    <tr><td>16–17 cm</td><td>18 cm</td></tr>
                    <tr><td>17–18 cm</td><td>19 cm</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <p class="yardim">Ölçünüzden emin olamadınız mı? <a href="iletisim.php">Bize yazın</a>, birlikte bulalım.
        Yanlış ölçü için <a href="yasal.php?belge=iade">değişim koşullarımıza</a> göz atabilirsiniz.</p>
</main>

<?php include 'footer.php'; ?>
</body>
</html>
