/* ═══════════════════════════════════════════════════════════════
   Splendora — 360° ürün görüntüleyici (kütüphane yok)
   new Donen360(kap, {kok, sayi, en, boy, surum}, {surukle, otomatik, sigdir})
   - Kareleri kademeli yükler (önce her 8.'si, sonra aradakiler): ilk dönüş hemen başlar
   - Sürükleyince ataletle döner; ← → tuşlarıyla da çevrilir
   - dışarıdan .kare(n) ile sürülebilir (ana sayfada kaydırma)
═══════════════════════════════════════════════════════════════ */
class Donen360 {
    constructor(kap, ayar, secenek = {}) {
        this.kap = kap; this.ayar = ayar; this.n = ayar.sayi;
        this.secenek = Object.assign({ surukle: true, otomatik: true, sigdir: 'contain' }, secenek);
        this.tuval = document.createElement('canvas'); this.tuval.className = 'donen-tuval';
        this.c = this.tuval.getContext('2d');
        kap.appendChild(this.tuval);
        this.kareler = new Array(this.n); this.yuklu = 0;
        this.f = 0; this.hedef = 0; this.hiz = 0; this.cizilen = -1; this.surukluyor = false;
        this.oto = this.secenek.otomatik && !matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.gorunur = true;
        this.boyutla(); new ResizeObserver(() => this.boyutla()).observe(kap);
        new IntersectionObserver(([g]) => { this.gorunur = g.isIntersecting; if (this.gorunur) this.dongu(); }).observe(kap);
        this.yukle();
        if (this.secenek.surukle) this.surukleKur();
        this.dongu();
    }
    adres(i) { return this.ayar.adresler ? this.ayar.adresler[i] : `${this.ayar.kok}${String(i).padStart(3, '0')}.webp?v=${this.ayar.surum}`; }
    yukle() {
        const sira = [], eklendi = new Set();
        for (const adim of [8, 4, 2, 1]) for (let i = 0; i < this.n; i += adim) if (!eklendi.has(i)) { eklendi.add(i); sira.push(i); }
        let es = 0;
        const sonraki = () => {
            if (!sira.length) return;
            const i = sira.shift(), img = new Image();
            img.decoding = 'async';
            img.onload = () => { this.kareler[i] = img; this.yuklu++; this.cizilen = -1; this.ilerleme(); sonraki(); };
            img.onerror = () => { this.yuklu++; this.ilerleme(); sonraki(); };
            img.src = this.adres(i);
        };
        for (; es < 6; es++) sonraki();   // aynı anda 6 indirme
    }
    ilerleme() {
        this.kap.style.setProperty('--donen-yuk', (this.yuklu / this.n).toFixed(3));
        if (this.yuklu >= 1) this.kap.classList.add('donen-hazir');
        if (this.yuklu >= this.n) this.kap.classList.add('donen-tamam');
    }
    boyutla() {
        const r = this.kap.getBoundingClientRect(), dpr = Math.min(devicePixelRatio || 1, 2);
        this.W = r.width; this.H = r.height;
        this.tuval.width = Math.max(1, Math.round(r.width * dpr)); this.tuval.height = Math.max(1, Math.round(r.height * dpr));
        this.c.setTransform(dpr, 0, 0, dpr, 0, 0);
        this.cizilen = -1;
    }
    /** dışarıdan kare seç (kesirli olabilir; sınırsız döner) */
    kare(n) { this.hedef = n; this.oto = false; }
    yakinKare(i) {
        if (this.kareler[i]) return this.kareler[i];
        for (let d = 1; d < this.n; d++) {
            const a = this.kareler[(i + d) % this.n], b = this.kareler[(i - d + this.n) % this.n];
            if (a || b) return a || b;
        }
        return null;
    }
    ciz() {
        const i = ((Math.round(this.f) % this.n) + this.n) % this.n;
        if (i === this.cizilen) return;
        const img = this.yakinKare(i); if (!img) return;
        const { W, H } = this, oran = this.secenek.sigdir === 'cover' ? Math.max(W / img.naturalWidth, H / img.naturalHeight) : Math.min(W / img.naturalWidth, H / img.naturalHeight);
        const w = img.naturalWidth * oran, h = img.naturalHeight * oran;
        this.c.clearRect(0, 0, W, H);
        this.c.drawImage(img, (W - w) / 2, (H - h) / 2, w, h);
        this.cizilen = this.kareler[i] ? i : -1;
    }
    dongu() {
        if (this.calisiyor) return; this.calisiyor = true;
        const adim = () => {
            if (!this.gorunur) { this.calisiyor = false; return; }
            if (this.oto && !this.surukluyor) this.hedef += 0.14;
            if (!this.surukluyor && Math.abs(this.hiz) > 0.01) { this.hedef += this.hiz; this.hiz *= 0.94; }
            this.f += (this.hedef - this.f) * 0.25;
            this.ciz();
            requestAnimationFrame(adim);
        };
        requestAnimationFrame(adim);
    }
    surukleKur() {
        const k = this.kap; let sonX = 0, sonT = 0;
        k.tabIndex = 0; k.setAttribute('role', 'slider'); k.setAttribute('aria-label', '360° görünüm: sürükleyerek ya da ok tuşlarıyla çevirin');
        k.setAttribute('aria-valuemin', 0); k.setAttribute('aria-valuemax', 359);
        const derece = () => k.setAttribute('aria-valuenow', Math.round(((this.hedef % this.n) + this.n) % this.n / this.n * 360));
        k.addEventListener('pointerdown', e => {
            this.surukluyor = true; this.oto = false; this.hiz = 0; sonX = e.clientX; sonT = performance.now();
            k.setPointerCapture(e.pointerId); k.classList.add('donen-surukleniyor', 'donen-dokunuldu');
        });
        k.addEventListener('pointermove', e => {
            if (!this.surukluyor) return;
            const dx = e.clientX - sonX, simdi = performance.now();
            const fark = -dx * this.n / Math.max(260, this.W * 1.4);
            this.hedef += fark; this.hiz = fark / Math.max(1, (simdi - sonT) / 16);
            sonX = e.clientX; sonT = simdi; derece();
        });
        const birak = () => { this.surukluyor = false; k.classList.remove('donen-surukleniyor'); };
        k.addEventListener('pointerup', birak); k.addEventListener('pointercancel', birak);
        k.addEventListener('keydown', e => {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            e.preventDefault(); e.stopPropagation(); this.oto = false; k.classList.add('donen-dokunuldu');
            this.hedef += (e.key === 'ArrowRight' ? 1 : -1) * Math.max(1, Math.round(this.n / 24)); derece();
        });
    }
}
window.Donen360 = Donen360;
