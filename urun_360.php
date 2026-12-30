<?php
/**
 * Splendora — Admin: ürünün 360° görüntüsü.
 * Video sunucuya gönderilmez: tarayıcı videodan eşit aralıklı kareler çıkarır, yalnızca kareler yüklenir (urun_360_kaydet.php).
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'donen360.php';

$id = (int)($_GET['id'] ?? 0);
$s = $db->prepare("SELECT urun_id, urun_adi, gorsel FROM urunler WHERE urun_id = ?");
$s->execute([$id]);
$urun = $s->fetch(PDO::FETCH_ASSOC);
if (!$urun) { header('Location: urun_listele.php'); exit; }
$mevcut = donen_bilgi($db, $id);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | 360° Görünüm</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <link rel="stylesheet" href="assets/donen.css?v=1">
    <style>
        .izgara { display: grid; grid-template-columns: minmax(320px, 1fr) minmax(320px, 1fr); gap: 22px; align-items: start; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 22px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 18px; margin: 0 0 6px; }
        .kart .alt { font-size: 12px; color: var(--muted); margin: 0 0 16px; line-height: 1.6; }
        .adimlar { counter-reset: adim; list-style: none; padding: 0; margin: 0 0 16px; font-size: 12px; color: #6b5052; line-height: 1.6; }
        .adimlar li { counter-increment: adim; padding-left: 26px; position: relative; margin-bottom: 6px; }
        .adimlar li::before { content: counter(adim); position: absolute; left: 0; top: 1px; width: 18px; height: 18px; border-radius: 50%; background: var(--pink); color: var(--rose-dark); font-size: 10px; font-weight: 600; display: flex; align-items: center; justify-content: center; }
        .video-sec { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; border: 2px dashed var(--border); border-radius: 16px; padding: 28px; cursor: pointer; color: var(--muted); font-size: 13px; text-align: center; transition: border-color .3s, background .3s; }
        .video-sec:hover, .video-sec.surukle { border-color: var(--rose-dark); background: var(--pink); }
        .video-sec i { font-size: 28px; color: var(--rose-dark); }
        video { width: 100%; max-height: 340px; border-radius: 14px; background: #1e1213; display: block; margin-top: 14px; }
        .alan { margin-top: 14px; }
        .alan > label { display: flex; justify-content: space-between; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
        .alan input[type=range] { width: 100%; accent-color: var(--rose-dark); }
        .alan select { width: 100%; padding: 9px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; background: #fff; }
        .iki { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .onay { display: flex; align-items: center; gap: 8px; font-size: 12px; color: #6b5052; margin-top: 12px; cursor: pointer; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 12px; border: none; border-radius: 12px; background: var(--rose); color: #555; cursor: pointer; font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; margin-top: 16px; }
        .btn:hover:not(:disabled) { background: var(--rose-dark); color: #fff; }
        .btn:disabled { opacity: .5; cursor: not-allowed; }
        .btn.koyu { background: #4a2f2c; color: #fff; }
        .btn.koyu:hover:not(:disabled) { background: #6b4440; }
        .btn.sil { background: none; border: 1px solid var(--border); color: var(--danger); }
        .btn.sil:hover { border-color: var(--danger); background: #fef2f2; color: var(--danger); }
        .ilerleme { height: 6px; border-radius: 6px; background: var(--pink); overflow: hidden; margin-top: 14px; }
        .ilerleme span { display: block; height: 100%; width: 0; background: linear-gradient(90deg, var(--rose-dark), #cfae78); transition: width .2s; }
        .durum { font-size: 12px; color: var(--muted); margin-top: 8px; min-height: 18px; }
        .durum.hata { color: var(--danger); }
        .durum.ok { color: #2f7a55; }
        .seridi { display: grid; grid-template-columns: repeat(auto-fill, minmax(44px, 1fr)); gap: 4px; margin-top: 12px; max-height: 120px; overflow: auto; }
        .seridi img { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 6px; }
        .onizleme { aspect-ratio: 1; border-radius: 16px; background: radial-gradient(circle at 50% 40%, #fff 0%, #f6e8e6 100%); }
        .bos-onizleme { aspect-ratio: 1; border-radius: 16px; background: var(--pink); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; color: var(--muted); font-size: 13px; text-align: center; padding: 20px; }
        .bos-onizleme i { font-size: 34px; color: var(--rose-dark); }
        .geri { font-size: 12px; color: var(--rose-dark); text-decoration: none; }
        @media (max-width: 1000px) { .izgara { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'liste'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">360° Görünüm · <?= htmlspecialchars($urun['urun_adi']) ?></h1>
        <a class="geri" href="urun_ekle.php?id=<?= $id ?>"><i class="fas fa-arrow-left"></i> Ürüne dön</a>
    </div>
    <div class="content">
        <div class="izgara">
            <div class="kart">
                <h2>Videodan 360° oluştur</h2>
                <p class="alt">Video sunucuya yüklenmez; kareler bu bilgisayarda çıkarılır, yalnızca kareler kaydedilir.</p>
                <ol class="adimlar">
                    <li>Ürünü sade bir zeminde, kendi etrafında <strong>bir tam tur</strong> döndürerek çekin (döner tabla ya da elle yavaşça çevirme). Telefon sabit dursun.</li>
                    <li>Videoyu seçin; başlangıç ve bitişi tam bir tura denk gelecek şekilde ayarlayın.</li>
                    <li>"Kareleri çıkar" deyip sağdaki önizlemede sürükleyerek kontrol edin, sonra kaydedin.</li>
                </ol>

                <label class="video-sec" id="videoSec">
                    <i class="fas fa-video"></i>
                    <span id="videoAd">Videoyu seçin ya da buraya sürükleyin<br><small>MP4 / WEBM · iPhone videoları için "En Uyumlu" kayıt biçimi</small></span>
                    <input type="file" id="videoDosya" accept="video/*" hidden>
                </label>
                <video id="video" muted playsinline controls hidden></video>

                <div id="ayarlar" hidden>
                    <div class="alan">
                        <label for="bas">Başlangıç <span id="basYazi">0,0 sn</span></label>
                        <input type="range" id="bas" min="0" max="1" step="0.01" value="0">
                    </div>
                    <div class="alan">
                        <label for="son">Bitiş (tam bir tur sonrası) <span id="sonYazi">0,0 sn</span></label>
                        <input type="range" id="son" min="0" max="1" step="0.01" value="1">
                    </div>
                    <div class="iki">
                        <div class="alan">
                            <label for="kareSayisi">Kare sayısı</label>
                            <select id="kareSayisi">
                                <option value="36">36 · hızlı yüklenir</option>
                                <option value="48" selected>48 · önerilen</option>
                                <option value="72">72 · en akıcı</option>
                            </select>
                        </div>
                        <div class="alan">
                            <label for="boyut">Görüntü boyutu</label>
                            <select id="boyut">
                                <option value="720">720 px</option>
                                <option value="900" selected>900 px · önerilen</option>
                                <option value="1200">1200 px</option>
                            </select>
                        </div>
                    </div>
                    <label class="onay"><input type="checkbox" id="kirp" checked> Ortadan kare (1:1) kırp</label>
                    <label class="onay"><input type="checkbox" id="ters"> Dönüş yönünü ters çevir</label>
                    <button type="button" class="btn" id="cikarBtn"><i class="fas fa-film"></i> Kareleri çıkar</button>
                    <div class="ilerleme"><span id="ilerleme"></span></div>
                    <div class="durum" id="durum"></div>
                    <div class="seridi" id="seridi"></div>
                    <button type="button" class="btn koyu" id="kaydetBtn" disabled><i class="fas fa-cloud-upload-alt"></i> Kaydet ve yayınla</button>
                </div>
            </div>

            <div class="kart">
                <h2 id="onizBaslik"><?= $mevcut ? 'Yayındaki 360° görünüm' : 'Önizleme' ?></h2>
                <p class="alt" id="onizAlt"><?= $mevcut ? (int)$mevcut['kare_sayisi'] . ' kare · ' . (int)$mevcut['en'] . '×' . (int)$mevcut['boy'] . ' px · sürükleyerek çevirin' : 'Kareleri çıkardığınızda burada sürükleyerek deneyebilirsiniz.' ?></p>
                <?php if ($mevcut): ?>
                    <div class="onizleme donen-kap" id="onizleme"><span class="donen-ipucu"><i class="fas fa-arrows-alt-h"></i> Sürükleyin</span></div>
                <?php else: ?>
                    <div class="onizleme donen-kap" id="onizleme" hidden><span class="donen-ipucu"><i class="fas fa-arrows-alt-h"></i> Sürükleyin</span></div>
                    <div class="bos-onizleme" id="bosOniz"><i class="fas fa-sync-alt"></i>Bu ürünün henüz 360° görünümü yok.</div>
                <?php endif; ?>
                <?php if ($mevcut): ?>
                    <button type="button" class="btn sil" id="silBtn"><i class="fas fa-trash-alt"></i> 360° görünümü kaldır</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="assets/donen.js?v=1"></script>
<script>
(() => {
    const ID = <?= $id ?>, TOKEN = <?= json_encode(csrf_token()) ?>;
    const MEVCUT = <?= $mevcut ? json_encode(donen_ayar($mevcut), JSON_UNESCAPED_SLASHES) : 'null' ?>;
    const $ = id => document.getElementById(id);
    const video = $('video'), durum = $('durum');
    let kareler = [], onizGoruntu = null, videoAdres = null;

    const yaz = (metin, tur = '') => { durum.textContent = metin; durum.className = 'durum ' + tur; };
    const ilerle = oran => { $('ilerleme').style.width = (oran * 100).toFixed(1) + '%'; };
    const sn = v => v.toFixed(1).replace('.', ',') + ' sn';
    const onizle = ayar => {
        const kap = $('onizleme');
        kap.hidden = false; $('bosOniz')?.remove();
        kap.querySelector('.donen-tuval')?.remove();
        kap.classList.remove('donen-hazir', 'donen-tamam', 'donen-dokunuldu');
        onizGoruntu = new Donen360(kap, ayar, { sigdir: 'contain' });
    };
    if (MEVCUT) onizle(MEVCUT);

    // ── video seçimi ──
    const sec = $('videoSec');
    const dosyaAl = dosya => {
        if (!dosya || !dosya.type.startsWith('video/')) { yaz('Lütfen bir video dosyası seçin.', 'hata'); return; }
        if (videoAdres) URL.revokeObjectURL(videoAdres);
        videoAdres = URL.createObjectURL(dosya);
        $('videoAd').textContent = dosya.name + ' · ' + (dosya.size / 1048576).toFixed(1) + ' MB';
        video.hidden = false; video.src = videoAdres; yaz('Video açılıyor…');
        kareler = []; $('seridi').innerHTML = ''; $('kaydetBtn').disabled = true; ilerle(0);
    };
    $('videoDosya').addEventListener('change', e => dosyaAl(e.target.files[0]));
    sec.addEventListener('dragover', e => { e.preventDefault(); sec.classList.add('surukle'); });
    sec.addEventListener('dragleave', () => sec.classList.remove('surukle'));
    sec.addEventListener('drop', e => { e.preventDefault(); sec.classList.remove('surukle'); dosyaAl(e.dataTransfer.files[0]); });
    video.addEventListener('loadedmetadata', () => {
        const d = video.duration;
        if (!isFinite(d) || !video.videoWidth) { yaz('Bu video tarayıcıda açılamadı. MP4 (H.264) olarak kaydedip tekrar deneyin.', 'hata'); return; }
        for (const k of ['bas', 'son']) { $(k).max = d.toFixed(2); }
        $('bas').value = 0; $('son').value = d.toFixed(2);
        $('basYazi').textContent = sn(0); $('sonYazi').textContent = sn(d);
        $('ayarlar').hidden = false;
        yaz(`${video.videoWidth}×${video.videoHeight} · ${sn(d)}`);
    });
    video.addEventListener('error', () => yaz('Bu video tarayıcıda açılamadı. MP4 (H.264) olarak kaydedip tekrar deneyin.', 'hata'));
    for (const k of ['bas', 'son']) $(k).addEventListener('input', () => {
        let b = +$('bas').value, s = +$('son').value;
        if (s - b < 0.5) { if (k === 'bas') b = s - 0.5; else s = b + 0.5; $('bas').value = Math.max(0, b); $('son').value = s; }
        $('basYazi').textContent = sn(+$('bas').value); $('sonYazi').textContent = sn(+$('son').value);
        video.currentTime = +$(k).value;
    });

    // ── kareleri çıkar ──
    const ara = t => new Promise((ok, hata) => {
        const zaman = setTimeout(() => hata(new Error('zaman aşımı')), 8000);
        video.onseeked = () => { clearTimeout(zaman); ok(); };
        video.currentTime = t;
    });
    $('cikarBtn').addEventListener('click', async () => {
        const n = +$('kareSayisi').value, kenar = +$('boyut').value, kirp = $('kirp').checked, ters = $('ters').checked;
        const b = +$('bas').value, s = +$('son').value;
        const vw = video.videoWidth, vh = video.videoHeight;
        const kaynak = kirp ? { x: (vw - Math.min(vw, vh)) / 2, y: (vh - Math.min(vw, vh)) / 2, w: Math.min(vw, vh), h: Math.min(vw, vh) } : { x: 0, y: 0, w: vw, h: vh };
        const oran = Math.min(1, kenar / Math.max(kaynak.w, kaynak.h));
        const tuval = document.createElement('canvas');
        tuval.width = Math.round(kaynak.w * oran); tuval.height = Math.round(kaynak.h * oran);
        const c = tuval.getContext('2d');
        $('cikarBtn').disabled = true; $('kaydetBtn').disabled = true; video.pause();
        kareler.forEach(k => URL.revokeObjectURL(k.adres)); kareler = []; $('seridi').innerHTML = '';
        try {
            for (let i = 0; i < n; i++) {
                const k = ters ? n - 1 - i : i;
                await ara(b + (s - b) * k / n);   // son kare başa dönmeden hemen önce
                c.drawImage(video, kaynak.x, kaynak.y, kaynak.w, kaynak.h, 0, 0, tuval.width, tuval.height);
                const blob = await new Promise(r => tuval.toBlob(r, 'image/webp', 0.86));
                const adres = URL.createObjectURL(blob);
                kareler.push({ blob, adres });
                const img = document.createElement('img'); img.src = adres; img.alt = ''; $('seridi').appendChild(img);
                ilerle((i + 1) / n); yaz(`Kare çıkarılıyor… ${i + 1} / ${n}`);
            }
            const toplam = kareler.reduce((t, k) => t + k.blob.size, 0);
            yaz(`${n} kare hazır (${(toplam / 1048576).toFixed(1)} MB). Önizlemede sürükleyerek kontrol edin.`, 'ok');
            $('onizBaslik').textContent = 'Önizleme (henüz kaydedilmedi)';
            $('onizAlt').textContent = `${n} kare · ${tuval.width}×${tuval.height} px`;
            onizle({ sayi: n, adresler: kareler.map(k => k.adres) });
            $('kaydetBtn').disabled = false;
        } catch (e) {
            yaz('Kareler çıkarılamadı: ' + e.message, 'hata');
        }
        $('cikarBtn').disabled = false;
    });

    // ── kaydet ──
    const gonder = async alanlar => {
        const fd = new FormData(); fd.append('csrf_token', TOKEN); fd.append('id', ID);
        for (const [k, v] of alanlar) Array.isArray(v) ? fd.append(k, v[0], v[1]) : fd.append(k, v);
        const r = await fetch('urun_360_kaydet.php', { method: 'POST', body: fd });
        let j = null; try { j = await r.json(); } catch {}
        if (!r.ok || !j?.ok) throw new Error(j?.hata || 'Sunucu hatası (' + r.status + ')');
        return j;
    };
    $('kaydetBtn').addEventListener('click', async () => {
        if (!kareler.length) return;
        $('kaydetBtn').disabled = $('cikarBtn').disabled = true; ilerle(0);
        try {
            await gonder([['islem', 'basla']]);
            for (let i = 0; i < kareler.length; i += 10) {
                const parti = [['islem', 'kare']];
                kareler.slice(i, i + 10).forEach((k, j) => { parti.push(['kare[]', [k.blob, `${i + j}.webp`]]); parti.push(['sira[]', String(i + j)]); });
                await gonder(parti);
                ilerle(Math.min(kareler.length, i + 10) / kareler.length); yaz(`Yükleniyor… ${Math.min(kareler.length, i + 10)} / ${kareler.length}`);
            }
            await gonder([['islem', 'bitir'], ['kare_sayisi', String(kareler.length)]]);
            yaz('Kaydedildi. 360° görünüm ürün sayfasında ve ana sayfada yayında.', 'ok');
            setTimeout(() => location.reload(), 900);
        } catch (e) {
            yaz('Kaydedilemedi: ' + e.message, 'hata');
            $('kaydetBtn').disabled = $('cikarBtn').disabled = false;
        }
    });

    $('silBtn')?.addEventListener('click', async () => {
        if (!confirm('Bu ürünün 360° görünümü kaldırılsın mı?')) return;
        try { await gonder([['islem', 'sil']]); location.reload(); } catch (e) { alert(e.message); }
    });
})();
</script>
</body>
</html>
