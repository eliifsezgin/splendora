/* ══════════════════════════════════════════════════════════════
   Splendora — vitrin sayfalarının ortak kodu
   - Sepet (localStorage 'splendora_cart'), sepet paneli, rozet, bildirim
   - Favoriler (localStorage 'splendora_favoriler'), favori paneli, kalp düğmeleri ([data-fav])
   - Arama: sayfa bölümleri + ürünler (footer.php, window.SPLENDORA_URUNLER'i doldurur)
   Gerekli öğeler footer.php ve header.php içindedir.
══════════════════════════════════════════════════════════════ */

const SEPET_ANAHTARI = 'splendora_cart';
const SEPET_MAKS_ADET = 20;

function esc(metin) {
    return String(metin ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}
function tl(sayi) {
    return Number(sayi).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
}

/* ── SEPET ─────────────────────────────────────────────────── */
let cart = [];
try { cart = JSON.parse(localStorage.getItem(SEPET_ANAHTARI) || '[]'); } catch (e) { cart = []; }
if (!Array.isArray(cart)) cart = [];

function maksAdet(item) {
    const stok = Number.isFinite(item.stok) ? item.stok : SEPET_MAKS_ADET;
    return Math.max(0, Math.min(SEPET_MAKS_ADET, stok));
}

function saveCart() {
    localStorage.setItem(SEPET_ANAHTARI, JSON.stringify(cart));
    renderBadge();
    renderCartPanel();
}

function renderBadge() {
    const badge = document.getElementById('cartBadge');
    if (!badge) return;
    const total = cart.reduce((s, i) => s + i.qty, 0);
    badge.textContent = total;
    badge.style.display = total > 0 ? 'flex' : 'none';
}

/** Sepet satırı anahtarı: aynı ürünün farklı seçenekleri (ölçüleri) ayrı satırdır */
function sepetAnahtari(item) {
    return Number(item.id) + ':' + (Number(item.secenek) || 0) + (item.yazi ? ':' + encodeURIComponent(item.yazi) : '');
}

/** Satırın birim fiyatı: kişiye özel yazı ücreti dahil */
function birimFiyat(item) {
    return item.fiyat + (item.yazi ? Number(item.ek || 0) : 0);
}

/** urun: {id, adi, fiyat, gorsel, kat, stok, [secenek, secenek_adi]}; adet: eklenecek miktar */
function addToCart(urun, adet = 1) {
    const anahtar = sepetAnahtari(urun);
    const existing = cart.find(i => sepetAnahtari(i) === anahtar);
    const item = existing || { ...urun, qty: 0 };
    if (!existing) cart.push(item);
    Object.assign(item, urun);                       // güncel fiyat/stok bilgisi
    const yeni = Math.min(maksAdet(item), item.qty + adet);
    const sinirda = yeni < item.qty + adet;
    item.qty = yeni;
    if (item.qty <= 0) cart = cart.filter(i => i !== item);
    saveCart();
    showToast(sinirda ? 'Stoktaki en fazla adede ulaştınız' : 'Ürün sepete eklendi');
}

function removeFromCart(anahtar) {
    cart = cart.filter(i => sepetAnahtari(i) !== String(anahtar));
    saveCart();
}

function changeQty(anahtar, delta) {
    const item = cart.find(i => sepetAnahtari(i) === String(anahtar));
    if (!item) return;
    if (delta > 0 && item.qty >= maksAdet(item)) {
        showToast('Stoktaki en fazla adede ulaştınız');
        return;
    }
    item.qty += delta;
    if (item.qty <= 0) cart = cart.filter(i => i !== item);
    saveCart();
}

function renderCartPanel() {
    const wrap   = document.getElementById('cartItemsWrap');
    const footer = document.getElementById('cartFooter');
    if (!wrap || !footer) return;

    if (cart.length === 0) {
        wrap.innerHTML = `
            <div class="cart-empty-state">
                <i class="fas fa-shopping-bag"></i>
                <p>Sepetin henüz boş</p>
            </div>`;
        footer.style.display = 'none';
        return;
    }

    footer.style.display = '';
    wrap.innerHTML = cart.map(item => { const k = sepetAnahtari(item); return `
        <div class="cart-item">
            <a class="cart-item-img" href="urun.php?id=${Number(item.id)}">
                ${item.gorsel
                    ? `<img src="uploads/${encodeURIComponent(item.gorsel)}" alt="${esc(item.adi)}">`
                    : `<i class="fas fa-gem"></i>`}
            </a>
            <div class="cart-item-info">
                <div class="cart-item-name">${esc(item.adi)}</div>
                <div class="cart-item-cat">${esc(item.kat)}</div>
                ${item.secenek_adi ? `<div class="cart-item-secenek">${esc(item.secenek_adi)}</div>` : ''}
                ${item.yazi ? `<div class="cart-item-yazi">“${esc(item.yazi)}”</div>` : ''}
            </div>
            <div class="cart-item-right">
                <div class="cart-item-price">${tl(birimFiyat(item) * item.qty)}</div>
                <div class="cart-qty-row">
                    <button class="cart-qty-btn" onclick="changeQty('${k}', -1)" aria-label="Azalt">−</button>
                    <span class="cart-qty-num">${Number(item.qty)}</span>
                    <button class="cart-qty-btn" onclick="changeQty('${k}', +1)" aria-label="Artır">+</button>
                </div>
                <button class="cart-remove-btn" onclick="removeFromCart('${k}')" aria-label="Kaldır">
                    <i class="fas fa-trash"></i>
                </button>
            </div>
        </div>
    `; }).join('');

    const total = cart.reduce((s, i) => s + birimFiyat(i) * i.qty, 0);
    document.getElementById('cartTotalPrice').textContent = tl(total);
    // Kargo bilgisi / ücretsiz kargo çubuğu (kural: ürün tutarı, indirimlerden önce)
    const K = window.SPLENDORA_KARGO || { ucret: 0, esik: 0 };
    const kutu = document.getElementById('cartKargo');
    if (kutu) {
        if (K.ucret <= 0) {
            kutu.innerHTML = '<span class="cart-kargo-yazi tamam"><i class="fas fa-truck"></i> Kargo ücretsiz</span>';
        } else if (K.esik > 0) {
            const kalan = K.esik - total;
            kutu.innerHTML = `<span class="cart-kargo-yazi ${kalan <= 0 ? 'tamam' : ''}"><i class="fas fa-truck"></i> ${kalan > 0
                ? 'Ücretsiz kargoya <strong>' + tl(kalan) + '</strong> kaldı' : 'Kargonuz ücretsiz!'}</span>
                <span class="cart-kargo-cubuk"><i style="width:${Math.min(100, total / K.esik * 100)}%"></i></span>`;
        } else {
            kutu.innerHTML = '<span class="cart-kargo-yazi"><i class="fas fa-truck"></i> Kargo: ' + tl(K.ucret) + '</span>';
        }
    }
}

function openCart() {
    renderCartPanel();
    closeFav();
    document.getElementById('cartOverlay').classList.add('active');
    document.getElementById('cartPanel').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeCart() {
    document.getElementById('cartOverlay')?.classList.remove('active');
    document.getElementById('cartPanel')?.classList.remove('active');
    document.body.style.overflow = '';
}

/* ── SON BAKTIKLARINIZ (localStorage 'splendora_son_bakilanlar': ürün id listesi, en yeni önce) ── */
const SON_BAKILAN_ANAHTARI = 'splendora_son_bakilanlar';
const SON_BAKILAN_EN_COK = 12;
function sonBakilanlar() {
    try {
        const l = JSON.parse(localStorage.getItem(SON_BAKILAN_ANAHTARI) || '[]');
        return Array.isArray(l) ? l.map(Number).filter(n => Number.isInteger(n) && n > 0).slice(0, SON_BAKILAN_EN_COK) : [];
    } catch (e) { return []; }
}
function sonBakilanEkle(id) {
    id = Number(id);
    if (!Number.isInteger(id) || id <= 0) return;
    const l = [id, ...sonBakilanlar().filter(x => x !== id)].slice(0, SON_BAKILAN_EN_COK);
    try { localStorage.setItem(SON_BAKILAN_ANAHTARI, JSON.stringify(l)); } catch (e) {}
}
async function sonBakilanlariGoster() {
    const bolum = document.getElementById('sonBakilan');
    if (!bolum) return;
    const haric = Number(bolum.dataset.haric) || 0;
    const idler = sonBakilanlar().filter(x => x !== haric);
    if (!idler.length) { bolum.hidden = true; return; }
    try {
        const yanit = await fetch('son_bakilanlar.php?ids=' + idler.join(','), { credentials: 'same-origin' });
        const html = yanit.ok ? (await yanit.text()).trim() : '';
        document.getElementById('sonBakilanSerit').innerHTML = html;
        bolum.hidden = !html;
    } catch (e) { bolum.hidden = true; }
}

/* ── FAVORİLER (localStorage 'splendora_favoriler': ürün id listesi) ── */
const FAVORI_ANAHTARI = 'splendora_favoriler';
let favoriler = [];
try { favoriler = JSON.parse(localStorage.getItem(FAVORI_ANAHTARI) || '[]'); } catch (e) { favoriler = []; }
favoriler = Array.isArray(favoriler) ? [...new Set(favoriler.map(Number).filter(n => Number.isInteger(n) && n > 0))] : [];

function favoriMi(id) { return favoriler.includes(Number(id)); }

function favoriDegistir(id) {
    id = Number(id);
    const eklendi = !favoriMi(id);
    favoriler = eklendi ? [...favoriler, id] : favoriler.filter(f => f !== id);
    favorileriKaydet();
    showToast(eklendi ? 'Favorilere eklendi' : 'Favorilerden çıkarıldı');
    if (window.SPLENDORA_UYE) favoriSunucu({ islem: eklendi ? 'ekle' : 'cikar', id });
}

/* Üye girişliyse favoriler hesapta saklanır: telefonda ve bilgisayarda aynı liste.
   İlk girişte tarayıcıdaki favoriler hesaba eklenir; sonraki sayfalarda hesaptaki liste esas alınır.
   Çıkış yapınca bu tarayıcıdaki liste temizlenir (ortak bilgisayarda başkası görmesin). */
const FAVORI_SENKRON = 'splendora_fav_senkron';
async function favoriSunucu(veri) {
    try {
        const fd = new FormData();
        Object.entries({ ...veri, csrf_token: window.SPLENDORA_UYE.csrf }).forEach(([k, v]) => fd.append(k, v));
        const c = await (await fetch('favori.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json();
        if (c && c.giris && Array.isArray(c.favoriler)) { favoriler = c.favoriler.map(Number); favorileriKaydet(); }
    } catch (e) { /* bağlantı yoksa tarayıcıdaki liste kullanılmaya devam eder */ }
}
async function favorileriEsitle() {
    const uye = window.SPLENDORA_UYE;
    const onceki = localStorage.getItem(FAVORI_SENKRON);
    if (!uye) {
        if (onceki) { localStorage.removeItem(FAVORI_SENKRON); favoriler = []; favorileriKaydet(); }
        return;
    }
    if (onceki === String(uye.id)) {
        try {
            const c = await (await fetch('favori.php', { credentials: 'same-origin' })).json();
            if (c && c.giris && Array.isArray(c.favoriler)) { favoriler = c.favoriler.map(Number); favorileriKaydet(); }
        } catch (e) {}
    } else {
        await favoriSunucu({ islem: 'birlestir', ids: JSON.stringify(favoriler) });
        localStorage.setItem(FAVORI_SENKRON, String(uye.id));
    }
}

function favorileriKaydet() {
    localStorage.setItem(FAVORI_ANAHTARI, JSON.stringify(favoriler));
    favoriGorunumunuGuncelle();
}

function favoriGorunumunuGuncelle() {
    const rozet = document.getElementById('favBadge');
    if (rozet) {
        rozet.textContent = favoriler.length;
        rozet.style.display = favoriler.length ? 'flex' : 'none';
    }
    const ust = document.querySelector('#favOpenBtn i');
    if (ust) ust.className = favoriler.length ? 'fas fa-heart' : 'far fa-heart';

    document.querySelectorAll('[data-fav]').forEach(b => {
        const secili = favoriMi(b.dataset.fav);
        b.classList.toggle('aktif', secili);
        b.setAttribute('aria-pressed', secili ? 'true' : 'false');
        b.title = secili ? 'Favorilerden çıkar' : 'Favorilere ekle';
        const i = b.querySelector('i');
        if (i) i.className = secili ? 'fas fa-heart' : 'far fa-heart';
    });
    renderFavPanel();
}

function renderFavPanel() {
    const wrap = document.getElementById('favItemsWrap');
    if (!wrap) return;
    const katalog = window.SPLENDORA_URUNLER || [];
    const urunler = favoriler.map(id => katalog.find(u => Number(u.id) === id)).filter(Boolean);
    const satistaDegil = favoriler.length - urunler.length;

    if (urunler.length === 0) {
        wrap.innerHTML = `
            <div class="cart-empty-state">
                <i class="far fa-heart"></i>
                <p>${satistaDegil ? 'Favorilerindeki ürünler şu an satışta değil' : 'Henüz favori ürünün yok'}</p>
                <a href="koleksiyon.php" class="fav-kesfet">Koleksiyonu keşfet</a>
            </div>`;
        return;
    }
    wrap.innerHTML = urunler.map(u => `
        <div class="cart-item">
            <a class="cart-item-img" href="urun.php?id=${Number(u.id)}">
                ${u.gorsel ? `<img src="uploads/${encodeURIComponent(u.gorsel)}" alt="${esc(u.adi)}">` : `<i class="fas fa-gem"></i>`}
            </a>
            <div class="cart-item-info">
                <a class="cart-item-name" href="urun.php?id=${Number(u.id)}">${esc(u.adi)}</a>
                <div class="cart-item-cat">${esc(u.kat)}</div>
                <div class="fav-fiyat">
                    ${u.liste_fiyat > u.fiyat ? `<del>${tl(u.liste_fiyat)}</del>` : ''}
                    <span class="${u.liste_fiyat > u.fiyat ? 'indirimli' : ''}">${tl(u.fiyat)}</span>
                </div>
            </div>
            <div class="cart-item-right">
                ${u.secenekli
                    ? `<a class="fav-sepet-btn" href="urun.php?id=${Number(u.id)}"><i class="fas fa-sliders-h"></i> Seçenek seç</a>`
                    : `<button class="fav-sepet-btn" onclick='addToCart(${JSON.stringify({ id: u.id, adi: u.adi, fiyat: u.fiyat, gorsel: u.gorsel, kat: u.kat, stok: u.stok }).replace(/'/g, "&#39;")})'>
                    <i class="fas fa-shopping-bag"></i> Sepete ekle
                </button>`}
                <button class="cart-remove-btn" onclick="favoriDegistir(${Number(u.id)})" aria-label="Favorilerden çıkar">
                    <i class="fas fa-trash"></i>
                </button>
            </div>
        </div>
    `).join('') + (satistaDegil ? `<p class="fav-not">${satistaDegil} favori ürün şu an satışta değil.</p>` : '');
}

function openFav() {
    renderFavPanel();
    closeCart();
    document.getElementById('favOverlay')?.classList.add('active');
    document.getElementById('favPanel')?.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeFav() {
    document.getElementById('favOverlay')?.classList.remove('active');
    document.getElementById('favPanel')?.classList.remove('active');
    document.body.style.overflow = '';
}

let toastTimer;
function showToast(mesaj = 'Ürün sepete eklendi') {
    const toast = document.getElementById('addToast');
    if (!toast) return;
    toast.querySelector('span').textContent = mesaj;
    toast.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('show'), 2200);
}

/* ── ARAMA ─────────────────────────────────────────────────── */
const searchData = [
    { label: 'Yüzük',          icon: 'fa-ring',         href: 'koleksiyon.php?kat=1' },
    { label: 'Küpe',           icon: 'fa-gem',          href: 'koleksiyon.php?kat=2' },
    { label: 'Kolye',          icon: 'fa-link',         href: 'koleksiyon.php?kat=3' },
    { label: 'Bileklik',       icon: 'fa-circle',       href: 'koleksiyon.php?kat=4' },
    { label: 'Koleksiyonlar',  icon: 'fa-layer-group',  href: 'koleksiyon.php' },
    { label: 'İndirimdekiler', icon: 'fa-tags',        href: 'koleksiyon.php?indirim=1' },
    { label: 'Hakkımızda',     icon: 'fa-info-circle',  href: 'hakkimizda.php' },
    { label: 'İletişim',       icon: 'fa-envelope',     href: 'iletisim.php' },
    { label: 'Sipariş Takibi', icon: 'fa-truck',        href: 'siparis_takip.php' },
    { label: 'Ölçü Rehberi',   icon: 'fa-ruler',        href: 'olcu_rehberi.php' },
];

function closeOverlay() { document.getElementById('searchOverlay')?.classList.remove('active'); }

function renderResults(query) {
    const resultsBox = document.getElementById('searchResults');
    const q = query.toLocaleLowerCase('tr');
    const eslesir = metin => String(metin).toLocaleLowerCase('tr').includes(q);

    const sayfalar = q === '' ? searchData : searchData.filter(i => eslesir(i.label));
    const urunler  = q === '' ? [] : (window.SPLENDORA_URUNLER || [])
        .filter(u => eslesir(u.adi) || eslesir(u.kat))
        .slice(0, 8)
        .map(u => ({ label: u.adi, alt: u.kat, icon: 'fa-gem', href: 'urun.php?id=' + Number(u.id) }));

    const hepsi = [...urunler, ...sayfalar];
    // Yazılan kelimeyle koleksiyonda tam arama
    if (q !== '') hepsi.push({ label: '“' + query.trim() + '” için tüm sonuçlar', icon: 'fa-search', href: 'koleksiyon.php?q=' + encodeURIComponent(query.trim()) });
    if (hepsi.length === 0) {
        resultsBox.innerHTML = '<p class="search-no-result">Sonuç bulunamadı...</p>';
        return;
    }
    resultsBox.innerHTML = hepsi.map(item => `
        <a class="search-result-item" href="${esc(item.href)}" onclick="closeOverlay()">
            <i class="fas ${item.icon}"></i>
            <span>${esc(item.label)}${item.alt ? ` <small style="opacity:.6">· ${esc(item.alt)}</small>` : ''}</span>
        </a>
    `).join('');
}

/* ── MOBİL MENÜ ────────────────────────────────────────────── */
function mobilMenuAc() {
    document.getElementById('mobilMenu')?.classList.add('acik');
    document.getElementById('mobilMenuPerde')?.classList.add('acik');
    document.getElementById('mobilMenu')?.setAttribute('aria-hidden', 'false');
    document.getElementById('mobilMenuBtn')?.setAttribute('aria-expanded', 'true');
    document.body.style.overflow = 'hidden';
    setTimeout(() => document.getElementById('mobilMenuKapat')?.focus(), 50);
}

function mobilMenuKapat() {
    const menu = document.getElementById('mobilMenu');
    if (!menu || !menu.classList.contains('acik')) return;
    menu.classList.remove('acik');
    menu.setAttribute('aria-hidden', 'true');
    document.getElementById('mobilMenuPerde')?.classList.remove('acik');
    document.getElementById('mobilMenuBtn')?.setAttribute('aria-expanded', 'false');
    document.body.style.overflow = '';
}

/* ── BAŞLAT ────────────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('cartOpenBtn')?.addEventListener('click', openCart);
    document.getElementById('favOpenBtn')?.addEventListener('click', openFav);

    const overlay = document.getElementById('searchOverlay');
    const input   = document.getElementById('searchInput');
    document.getElementById('searchIconBtn')?.addEventListener('click', () => {
        overlay.classList.add('active');
        input.value = '';
        renderResults('');
        setTimeout(() => input.focus(), 100);
    });
    document.getElementById('searchClose')?.addEventListener('click', closeOverlay);
    overlay?.addEventListener('click', e => { if (e.target === overlay) closeOverlay(); });
    input?.addEventListener('input', () => renderResults(input.value.trim()));
    input?.addEventListener('keydown', e => {
        if (e.key === 'Enter') {
            const ilk = document.querySelector('#searchResults .search-result-item');
            if (ilk) window.location.href = ilk.getAttribute('href');
        }
    });

    document.getElementById('mobilMenuBtn')?.addEventListener('click', mobilMenuAc);
    document.getElementById('mobilMenuKapat')?.addEventListener('click', mobilMenuKapat);
    document.getElementById('mobilMenuPerde')?.addEventListener('click', mobilMenuKapat);
    // Aynı sayfadaki bir bölüme (#koleksiyonlar) giden linkte menü kapansın
    document.querySelectorAll('#mobilMenu .mobil-menu-linkler a').forEach(a => a.addEventListener('click', mobilMenuKapat));
    // Ekran genişleyince (telefon yatay → masaüstü) açık kalmasın
    window.matchMedia('(min-width: 901px)').addEventListener('change', e => { if (e.matches) mobilMenuKapat(); });

    // Ara ve sepet ikonları klavyeyle de açılabilsin
    ['searchIconBtn', 'cartOpenBtn', 'favOpenBtn'].forEach(id => document.getElementById(id)?.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); e.currentTarget.click(); }
    }));

    document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeOverlay(); closeCart(); closeFav(); mobilMenuKapat(); } });

    renderBadge();
    favoriGorunumunuGuncelle();
    favorileriEsitle();
    sonBakilanlariGoster();

    // E-bülten kaydı (alt bilgi)
    document.getElementById('bultenForm')?.addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.currentTarget, sonuc = document.getElementById('bultenSonuc'), btn = form.querySelector('button');
        const yaz = (m, hata) => { sonuc.textContent = m; sonuc.className = 'bulten-sonuc' + (hata ? ' hata' : ' tamam'); };
        if (!form.email.value.trim() || !form.email.checkValidity()) { yaz('Geçerli bir e-posta adresi girin.', true); form.email.focus(); return; }
        if (!form.riza.checked) { yaz('Bültene katılmak için ileti iznini onaylayın.', true); return; }
        btn.disabled = true;
        try {
            const veri = new FormData(form);
            const c = await (await fetch('bulten.php', { method: 'POST', body: veri, credentials: 'same-origin' })).json();
            yaz(c.mesaj, !c.ok);
            if (c.ok) form.reset();
        } catch (err) {
            yaz('Şu an kaydedilemedi. Lütfen biraz sonra tekrar deneyin.', true);
        } finally { btn.disabled = false; }
    });
    document.getElementById('sonBakilanTemizle')?.addEventListener('click', () => {
        try { localStorage.removeItem(SON_BAKILAN_ANAHTARI); } catch (e) {}
        document.getElementById('sonBakilan').hidden = true;
    });

    // Çerez bildirimi: bir kez "Tamam" denince bir daha gösterilmez
    const cerez = document.getElementById('cerezBildirim');
    if (cerez) {
        let goruldu = false;
        try { goruldu = localStorage.getItem('splendora_cerez') === '1'; } catch (e) {}
        if (!goruldu) cerez.hidden = false;
        document.getElementById('cerezTamam')?.addEventListener('click', () => {
            cerez.hidden = true;
            try { localStorage.setItem('splendora_cerez', '1'); } catch (e) {}
        });
    }
});
