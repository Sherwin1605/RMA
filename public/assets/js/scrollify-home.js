// Trang chủ: cuộn theo từng phần kiểu toàn màn hình (máy tính, không bật giảm chuyển động) + chỉ mục số bên phải.
(function () {
    var sections = Array.prototype.slice.call(document.querySelectorAll('[data-section]'));
    var pager = document.querySelector('.home-pager');
    if (!sections.length) return;

    var big = window.matchMedia('(min-width: 992px) and (min-height: 640px)').matches;
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (window.jQuery && jQuery.scrollify && big) { // như Lacàph: bật trên máy tính kể cả khi giảm chuyển động
        jQuery.scrollify({
            section: '[data-section]',
            interstitialSection: '.ra-footer',
            updateHash: false,
            scrollSpeed: calm ? 500 : 800,
            setHeights: false,
            // Lăn chuột trong khung Trợ lý R&A: để trình duyệt tự cuộn tin nhắn, không chuyển phần trang.
            standardScrollElements: '.ai-drawer, .ai-drawer-backdrop',
            offset: -(document.querySelector('.ra-header') ? document.querySelector('.ra-header').offsetHeight : 0)
        });
        // Vị trí các phần đổi sau khi ảnh/phông tải xong: đo lại để bấm 01–05 tới đúng chỗ.
        var refresh = function () { jQuery.scrollify.update(); };
        // Khung chat mở thì tắt cuộn theo phần (kể cả phím mũi tên/PageDown), đóng thì bật lại.
        document.addEventListener('ra:ai-drawer', function (e) {
            if (e.detail && e.detail.open) jQuery.scrollify.disable();
            else jQuery.scrollify.enable();
        });
        window.addEventListener('load', refresh);
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(refresh);
    }
    // Bấm số 01–05: tới đúng phần đó. Scrollify chỉ nhận chỉ số phần (các section không có data-section-name).
    if (pager) {
        pager.addEventListener('click', function (e) {
            var a = e.target.closest('a[data-pager]');
            if (!a) return;
            var id = a.getAttribute('data-pager');
            var idx = sections.findIndex(function (s) { return s.id === id; });
            if (idx < 0) return;
            e.preventDefault();
            if (window.jQuery && jQuery.scrollify && !jQuery.scrollify.isDisabled()) {
                jQuery.scrollify.update();
                jQuery.scrollify.move(idx);
            } else {
                var header = document.querySelector('.ra-header');
                var top = sections[idx].getBoundingClientRect().top + window.scrollY - (header ? header.offsetHeight : 0);
                window.scrollTo({ top: idx === 0 ? 0 : top, behavior: calm ? 'auto' : 'smooth' });
            }
            if (history.replaceState) history.replaceState(null, '', '#' + id);
        });
    }

    if (!pager || !('IntersectionObserver' in window)) return;
    var links = pager.querySelectorAll('a[data-pager]');
    var dark = { home: true, combos: true };
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
            if (!en.isIntersecting) return;
            var id = en.target.id;
            Array.prototype.forEach.call(links, function (l) {
                if (l.getAttribute('data-pager') === id) l.setAttribute('aria-current', 'true'); else l.removeAttribute('aria-current');
            });
            pager.classList.toggle('is-dark', !!dark[id]);
        });
    }, { threshold: 0.55 });
    sections.forEach(function (s) { io.observe(s); });
})();
