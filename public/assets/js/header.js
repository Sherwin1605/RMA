// Header R&A: menu thả xuống, ô tìm kiếm, menu di động, đổi nền khi cuộn, thông báo nổi.
(function () {
    'use strict';
    var header = document.getElementById('raHeader');
    if (!header) return;

    var searchToggle = header.querySelector('[data-ra-search-toggle]');
    var searchPanel = document.getElementById('raSearchPanel');
    var menuToggle = header.querySelector('[data-ra-menu-toggle]');
    var mobile = document.getElementById('raMobileMenu');
    var dropdowns = Array.prototype.slice.call(header.querySelectorAll('[data-ra-dropdown]'));

    function setOpenState() {
        var open = (searchPanel && !searchPanel.hidden) || (mobile && !mobile.hidden);
        header.classList.toggle('is-open', !!open);
    }
    function closeDropdowns(except) {
        dropdowns.forEach(function (d) {
            if (d === except) return;
            d.classList.remove('is-open');
            var t = d.querySelector('[aria-expanded]');
            if (t) t.setAttribute('aria-expanded', 'false');
        });
    }
    function togglePanel(btn, panel, focusSelector) {
        var willOpen = panel.hidden;
        [[searchToggle, searchPanel], [menuToggle, mobile]].forEach(function (pair) {
            if (pair[1] && pair[1] !== panel) { pair[1].hidden = true; if (pair[0]) pair[0].setAttribute('aria-expanded', 'false'); }
        });
        panel.hidden = !willOpen;
        btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        if (btn === menuToggle) btn.setAttribute('aria-label', willOpen ? 'Đóng menu' : 'Mở menu');
        setOpenState();
        if (willOpen && focusSelector) {
            var f = panel.querySelector(focusSelector);
            if (f) f.focus();
        }
    }

    dropdowns.forEach(function (d) {
        var toggle = d.querySelector('[aria-expanded]');
        if (!toggle) return;
        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = !d.classList.contains('is-open');
            closeDropdowns(d);
            d.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        if (window.matchMedia('(hover: hover)').matches && !d.classList.contains('ra-account')) {
            var closeTimer = null;
            d.addEventListener('mouseenter', function () { clearTimeout(closeTimer); closeDropdowns(d); d.classList.add('is-open'); toggle.setAttribute('aria-expanded', 'true'); });
            // Đóng trễ một chút để rê chuột từ nút xuống bảng chọn không bị mất.
            d.addEventListener('mouseleave', function () { closeTimer = setTimeout(function () { d.classList.remove('is-open'); toggle.setAttribute('aria-expanded', 'false'); }, 250); });
        }
    });

    if (searchToggle && searchPanel) searchToggle.addEventListener('click', function () { togglePanel(searchToggle, searchPanel, 'input'); });
    if (menuToggle && mobile) menuToggle.addEventListener('click', function () { togglePanel(menuToggle, mobile, 'a'); });

    document.addEventListener('click', function (e) { if (!header.contains(e.target)) closeDropdowns(null); });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var openDrop = dropdowns.filter(function (d) { return d.classList.contains('is-open'); })[0];
        if (openDrop) { closeDropdowns(null); var t = openDrop.querySelector('[aria-expanded]'); if (t) t.focus(); return; }
        if (mobile && !mobile.hidden) { togglePanel(menuToggle, mobile); menuToggle.focus(); return; }
        if (searchPanel && !searchPanel.hidden) { togglePanel(searchToggle, searchPanel); searchToggle.focus(); }
    });

    function onScroll() { header.classList.toggle('is-scrolled', window.scrollY > 24); }
    if (header.getAttribute('data-variant') === 'overlay') {
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
    }

    // Thông báo nổi: đóng bằng nút, tự ẩn sau 8 giây (trừ lỗi).
    Array.prototype.forEach.call(document.querySelectorAll('[data-flash]'), function (el) {
        var close = el.querySelector('[data-flash-close]');
        if (close) close.addEventListener('click', function () { el.remove(); });
        if (!el.classList.contains('alert-ra--error')) setTimeout(function () { if (el.parentNode) el.remove(); }, 8000);
    });

    // Hiện dần khi cuộn
    var reveals = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window && reveals.length) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); } });
        }, { rootMargin: '0px 0px -10% 0px' });
        Array.prototype.forEach.call(reveals, function (el) { io.observe(el); });
    } else {
        Array.prototype.forEach.call(reveals, function (el) { el.classList.add('is-visible'); });
    }
})();

// Tự gửi form lọc khi đổi lựa chọn (vẫn có nút Lọc khi không có JS).
document.addEventListener('change', function (e) {
    var el = e.target;
    if (el && el.matches && el.matches('select[data-autosubmit]') && el.form) el.form.submit();
});
