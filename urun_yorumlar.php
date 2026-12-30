<?php
/**
 * Ürün sayfasının yorum bölümü (urun.php içinden include edilir).
 * Gerekli değişkenler: $urun, $yorumlar, $puan_ozet, $yorum_form, $yorum_hatalar
 */
$yorum_fotolar = yorum_fotolari($db, array_column($yorumlar, 'yorum_id'));
$tum_fotolar = array_merge([], ...array_values($yorum_fotolar));
$yorum_alindi = ($_GET['yorum'] ?? '') === 'alindi';
$form_acik    = $yorum_hatalar || !$yorumlar;
?>
<section class="yorumlar" id="yorumlar">
    <h2>Müşteri Yorumları</h2>

    <div class="yorum-izgara">
        <aside class="puan-kutu">
            <?php if ($puan_ozet['sayi']): ?>
                <div class="puan-buyuk"><?= number_format($puan_ozet['ortalama'], 1, ',', '') ?></div>
                <?= yildiz_html($puan_ozet['ortalama']) ?>
                <small><?= $puan_ozet['sayi'] ?> değerlendirme</small>
                <div class="dagilim">
                    <?php foreach ($puan_ozet['dagilim'] as $yildiz => $adet): ?>
                        <div>
                            <span><?= $yildiz ?> <i class="fas fa-star" style="color:#d4a840;font-size:10px"></i></span>
                            <span class="cubuk"><span style="width: <?= round($adet * 100 / $puan_ozet['sayi']) ?>%"></span></span>
                            <span><?= $adet ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="puan-buyuk">–</div>
                <?= yildiz_html(0) ?>
                <small>Henüz değerlendirme yok</small>
            <?php endif; ?>
            <button type="button" class="yorum-yaz-btn" id="yorumYazBtn" aria-controls="yorumFormu" aria-expanded="<?= $form_acik ? 'true' : 'false' ?>">
                <i class="fas fa-pen" style="margin-right:6px"></i> Yorum yaz
            </button>
        </aside>

        <div>
            <?php if ($yorum_alindi): ?>
                <div class="yorum-uyari ok"><i class="fas fa-check-circle"></i> Teşekkürler! Yorumunuz onaylandıktan sonra burada yayınlanacak.</div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" action="urun.php?id=<?= (int)$urun['urun_id'] ?>#yorumlar" class="yorum-form" id="yorumFormu" <?= $form_acik ? '' : 'hidden' ?>>
                <h3>Bu ürünü değerlendirin</h3>
                <?php if ($yorum_hatalar): ?>
                    <div class="yorum-uyari hata"><ul><?php foreach ($yorum_hatalar as $h): ?><li><?= htmlspecialchars($h) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>
                <?= csrf_input() ?>
                <input type="hidden" name="yorum_gonder" value="1">
                <div class="tuzak" aria-hidden="true">
                    <label for="web_sitesi">Web siteniz</label>
                    <input type="text" id="web_sitesi" name="web_sitesi" tabindex="-1" autocomplete="off">
                </div>

                <label id="puanEtiket">Puanınız</label>
                <div class="puan-sec" role="radiogroup" aria-labelledby="puanEtiket">
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <input type="radio" id="puan<?= $i ?>" name="puan" value="<?= $i ?>" <?= $yorum_form['puan'] === $i ? 'checked' : '' ?> required>
                        <label for="puan<?= $i ?>" title="<?= $i ?> yıldız"><i class="fas fa-star"></i><span class="tuzak"><?= $i ?> yıldız</span></label>
                    <?php endfor; ?>
                </div>

                <label for="yorumAd">Adınız</label>
                <input type="text" id="yorumAd" name="ad" maxlength="60" required value="<?= htmlspecialchars($yorum_form['ad']) ?>" placeholder="Sitede bu adla görünür">

                <label for="yorumMetin">Yorumunuz</label>
                <textarea id="yorumMetin" name="yorum" minlength="10" maxlength="1000" required placeholder="Ürün hakkındaki düşünceleriniz..."><?= htmlspecialchars($yorum_form['yorum']) ?></textarea>

                <label for="yorumFoto">Fotoğraf <small>— isteğe bağlı, en fazla <?= YORUM_FOTO_SINIR ?> (JPG, PNG, WEBP · 8 MB)</small></label>
                <div class="yorum-foto-sec">
                    <label class="yorum-foto-dugme" for="yorumFoto"><i class="fas fa-camera"></i> Takınızın fotoğrafını ekleyin</label>
                    <input type="file" id="yorumFoto" name="fotolar[]" accept="image/jpeg,image/png,image/webp" multiple>
                    <div class="yorum-foto-onizleme" id="yorumFotoOnizleme"></div>
                </div>
                <div class="yorum-foto-uyari" id="yorumFotoUyari" role="alert" hidden></div>
                <small class="yorum-foto-not">Fotoğraflar yorumunuzla birlikte onaydan sonra yayınlanır; konum gibi gizli bilgiler silinir.</small>

                <button type="submit" class="yorum-gonder">Gönder</button>
            </form>

            <?php if ($tum_fotolar): ?>
                <div class="musteri-fotolari">
                    <h3><i class="fas fa-camera"></i> Müşteri fotoğrafları <span>(<?= count($tum_fotolar) ?>)</span></h3>
                    <div class="musteri-foto-serit">
                        <?php foreach (array_slice($tum_fotolar, 0, 8) as $i => $ft): ?>
                            <button type="button" class="yorum-foto" data-foto="<?= $i ?>" aria-label="Müşteri fotoğrafını büyüt"><img src="uploads/<?= htmlspecialchars($ft) ?>" alt="Müşteri fotoğrafı" loading="lazy"></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($yorumlar): ?>
                <?php $foto_sira = 0; foreach ($yorumlar as $yr): ?>
                    <article class="yorum">
                        <div class="yorum-ust">
                            <strong><?= htmlspecialchars($yr['ad']) ?></strong>
                            <time datetime="<?= htmlspecialchars(date('Y-m-d', strtotime($yr['tarih']))) ?>"><?= date('d.m.Y', strtotime($yr['tarih'])) ?></time>
                        </div>
                        <?= yildiz_html((float)$yr['puan']) ?>
                        <p><?= htmlspecialchars($yr['yorum']) ?></p>
                        <?php if (!empty($yorum_fotolar[$yr['yorum_id']])): ?>
                            <div class="yorum-fotolar">
                                <?php foreach ($yorum_fotolar[$yr['yorum_id']] as $ft): $sira = array_search($ft, $tum_fotolar, true); ?>
                                    <button type="button" class="yorum-foto" data-foto="<?= (int)$sira ?>" aria-label="Fotoğrafı büyüt"><img src="uploads/<?= htmlspecialchars($ft) ?>" alt="<?= htmlspecialchars($yr['ad']) ?> fotoğrafı" loading="lazy"></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php elseif (!$form_acik): ?>
                <div class="yorum-yok">Bu ürün için henüz yorum yok.</div>
            <?php endif; ?>
        </div>
    </div>
</section>
<dialog class="foto-kutu" id="fotoKutu" aria-label="Müşteri fotoğrafı">
    <button type="button" class="foto-kapat" aria-label="Kapat"><i class="fas fa-times"></i></button>
    <button type="button" class="foto-ok sol" aria-label="Önceki"><i class="fas fa-chevron-left"></i></button>
    <img src="" alt="Müşteri fotoğrafı">
    <button type="button" class="foto-ok sag" aria-label="Sonraki"><i class="fas fa-chevron-right"></i></button>
</dialog>
<script>
// Müşteri fotoğrafları: büyük görünüm
(() => {
    const FOTOLAR = <?= json_encode(array_map(fn($f) => 'uploads/' . $f, $tum_fotolar), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
    const kutu = document.getElementById('fotoKutu');
    if (!FOTOLAR.length || !kutu.showModal) return;
    const img = kutu.querySelector('img');
    let sira = 0;
    const goster = i => { sira = (i + FOTOLAR.length) % FOTOLAR.length; img.src = FOTOLAR[sira]; kutu.classList.toggle('tek', FOTOLAR.length < 2); };
    document.querySelectorAll('.yorum-foto').forEach(b => b.addEventListener('click', () => { goster(Number(b.dataset.foto) || 0); kutu.showModal(); }));
    kutu.querySelector('.foto-kapat').addEventListener('click', () => kutu.close());
    kutu.querySelector('.sol').addEventListener('click', () => goster(sira - 1));
    kutu.querySelector('.sag').addEventListener('click', () => goster(sira + 1));
    kutu.addEventListener('click', e => { if (e.target === kutu) kutu.close(); });
    kutu.addEventListener('keydown', e => { if (e.key === 'ArrowLeft') goster(sira - 1); if (e.key === 'ArrowRight') goster(sira + 1); });
})();
// Yorum formu: fotoğraf seçimi ön izleme ve sınır
(() => {
    const giris = document.getElementById('yorumFoto');
    const alan = document.getElementById('yorumFotoOnizleme');
    const uyari = document.getElementById('yorumFotoUyari');
    giris.addEventListener('change', () => {
        alan.innerHTML = '';
        const dosyalar = [...giris.files];
        let hata = '';
        if (dosyalar.length > <?= YORUM_FOTO_SINIR ?>) hata = 'En fazla <?= YORUM_FOTO_SINIR ?> fotoğraf seçebilirsiniz.';
        else if (dosyalar.some(d => d.size > <?= YORUM_FOTO_BOYUT ?>)) hata = 'Her fotoğraf en fazla 8 MB olabilir.';
        uyari.textContent = hata; uyari.hidden = !hata;
        if (hata) { giris.value = ''; return; }
        dosyalar.forEach(d => { const i = document.createElement('img'); i.src = URL.createObjectURL(d); i.alt = ''; alan.appendChild(i); });
    });
})();
document.getElementById('yorumYazBtn').addEventListener('click', function () {
    const form = document.getElementById('yorumFormu');
    form.hidden = false;
    this.setAttribute('aria-expanded', 'true');
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    setTimeout(() => form.querySelector('input[name=puan]').focus(), 400);
});
</script>
