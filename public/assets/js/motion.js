// Hiệu ứng khi cuộn (tinh thần Lacàph): chữ và ảnh trượt lên dần khi vào khung nhìn, ảnh nền trôi chậm (parallax),
// trang chủ hiện nội dung từng phần khi cuộn tới, chuyển trang mờ dần. Tắt hết khi người dùng bật giảm chuyển động.
(function () {
    var root = document.documentElement;
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!('IntersectionObserver' in window)) { root.classList.add('motion-off'); return; }
    // Máy bật "giảm chuyển động" (Windows: tắt Animation effects) vẫn có hiệu ứng, nhưng chỉ mờ dần, không trượt/parallax.
    root.classList.add('motion-on');
    if (calm) root.classList.add('motion-soft');

    // 1. Gắn hiệu ứng hiện dần cho các khối nội dung chung (không phải sửa từng view).
    var groups = [
        '.page-hero .kicker, .page-hero__title, .page-hero__lead, .page-hero .actions-ra, .page-hero__meta',
        '.section-ra .kicker, .section-ra .section-title, .section-ra .section-lead, .list-page__head',
        '.dish-card, .combo-card, .reservation-card-ra, .booking-step, .booking-summary, .panel-ra, .home-facts li',
        '.ra-footer__brand, .ra-footer__col'
    ].join(',');
    var items = Array.prototype.filter.call(document.querySelectorAll(groups), function (el) {
        return !el.closest('[data-section]') && !el.closest('.admin-shell') && !el.classList.contains('reveal');
    });
    items.forEach(function (el) { el.classList.add('reveal'); });

    // Lệch thời gian cho các phần tử anh em (thẻ món, thẻ combo...) để chúng hiện nối tiếp nhau.
    function stagger(list) {
        var byParent = new Map();
        list.forEach(function (el) {
            var p = el.parentNode;
            var i = byParent.get(p) || 0;
            el.style.setProperty('--reveal-delay', Math.min(i, 7) * 80 + 'ms');
            byParent.set(p, i + 1);
        });
    }
    stagger(Array.prototype.slice.call(document.querySelectorAll('.reveal')));

    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
            if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); }
        });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    Array.prototype.forEach.call(document.querySelectorAll('.reveal'), function (el) { io.observe(el); });

    // 2. Trang chủ: mỗi phần toàn màn hình "bật" khi cuộn tới, nội dung bên trong vào theo thứ tự.
    var sections = document.querySelectorAll('[data-section]');
    if (sections.length) {
        root.classList.add('has-sections');
        var so = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) { if (en.isIntersecting) en.target.classList.add('is-active'); });
        }, { threshold: 0.35 });
        Array.prototype.forEach.call(sections, function (s) {
            Array.prototype.forEach.call(s.querySelectorAll('.kicker, h1, h2, .section-lead, .home-hero__lead, .actions-ra, .home-facts li, .link-arrow, .home-head > .btn-ra, .dish-card, .home-combo, .home-split__media, .home-ai__demo, .home-cta__inner > *'), function (el, i) {
                el.classList.add('sec-item');
                el.style.setProperty('--sec-delay', Math.min(i, 9) * 90 + 'ms');
            });
            so.observe(s);
        });
    }

    // 3. Parallax nhẹ cho ảnh nền và ảnh minh họa.
    var para = calm ? [] : Array.prototype.slice.call(document.querySelectorAll('.page-hero__media img, .home-split__img-float, .home-split__img-main, [data-parallax]'));
    if (para.length) {
        var ticking = false;
        var update = function () {
            var vh = window.innerHeight;
            para.forEach(function (el) {
                var r = el.parentNode.getBoundingClientRect();
                if (r.bottom < 0 || r.top > vh) return;
                var speed = parseFloat(el.getAttribute('data-parallax')) || (el.classList.contains('home-split__img-float') ? -0.12 : 0.08);
                var offset = (r.top + r.height / 2 - vh / 2) * speed;
                el.style.setProperty('--parallax-y', offset.toFixed(1) + 'px');
            });
            ticking = false;
        };
        window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(update); } }, { passive: true });
        window.addEventListener('resize', update);
        update();
    }

    // 4. Chuyển trang: nội dung mờ dần trước khi rời trang (liên kết nội bộ, không mở tab mới).
    document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (a.target && a.target !== '_self') return;
        if (a.hasAttribute('download') || a.hasAttribute('data-no-transition')) return;
        var url = new URL(a.href, location.href);
        if (url.origin !== location.origin || (url.pathname === location.pathname && url.hash)) return;
        if (url.pathname.indexOf('/admin') === 0 || url.pathname === '/logout') return;
        e.preventDefault();
        root.classList.add('is-leaving');
        setTimeout(function () { location.href = url.href; }, 260);
    });
    window.addEventListener('pageshow', function () { root.classList.remove('is-leaving'); });
})();
