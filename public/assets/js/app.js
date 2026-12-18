(function () {
    'use strict';

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    async function postJson(url, payload) {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken,
            },
            body: JSON.stringify(payload || {}),
        });
        const text = await response.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch (error) {
            data = { success: false, error: 'Invalid JSON response', status: response.status };
        }
        if (!response.ok && data.success === undefined) {
            data.success = false;
            data.error = data.error || ('HTTP ' + response.status);
        }
        return data;
    }

    // Bảng tra món (tên → ảnh, giá, link) để gắn thẻ món dưới câu trả lời AI.
    let menuLookup = [];
    const lookupEl = document.getElementById('aiMenuLookup');
    if (lookupEl) {
        try { menuLookup = JSON.parse(lookupEl.textContent || '[]'); } catch (e) { menuLookup = []; }
        menuLookup.sort(function (a, b) { return b.name.length - a.name.length; });
    }

    function dishesIn(text) {
        const found = [];
        const lower = (text || '').toLowerCase();
        let rest = lower;
        menuLookup.forEach(function (item) {
            const key = item.name.toLowerCase();
            if (rest.indexOf(key) !== -1 && found.length < 6) {
                found.push(item);
                rest = rest.split(key).join(' ');
            }
        });
        return found;
    }

    function renderDishCards(wrapper, text) {
        const items = dishesIn(text);
        if (!items.length) return;
        const list = document.createElement('div');
        list.className = 'ai-dishes';
        items.forEach(function (item) {
            const a = document.createElement('a');
            a.className = 'ai-dish';
            a.href = item.url;
            const img = document.createElement('img');
            img.src = item.image; img.alt = ''; img.loading = 'lazy';
            const body = document.createElement('span');
            const name = document.createElement('strong'); name.textContent = item.name;
            const price = document.createElement('span'); price.textContent = item.price;
            body.appendChild(name); body.appendChild(price);
            a.appendChild(img); a.appendChild(body);
            list.appendChild(a);
        });
        wrapper.appendChild(list);
    }

    function appendMessage(container, role, content, meta) {
        if (!container) return;
        const welcome = container.querySelector('.ai-welcome');
        if (welcome) welcome.remove();
        const wrapper = document.createElement('div');
        wrapper.className = 'chat-bubble ' + (role === 'user' ? 'user' : 'assistant');
        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble__text';
        bubble.textContent = content;
        wrapper.appendChild(bubble);
        if (role !== 'user') renderDishCards(wrapper, content);
        if (meta) {
            const metaEl = document.createElement('div');
            metaEl.className = 'chat-meta';
            metaEl.textContent = meta;
            wrapper.appendChild(metaEl);
        }
        container.appendChild(wrapper);
        container.scrollTop = container.scrollHeight;
    }

    document.querySelectorAll('[data-ai-answer]').forEach(function (el) {
        const text = el.querySelector('.chat-bubble__text');
        const meta = el.querySelector('.chat-meta');
        const holder = document.createElement('div');
        renderDishCards(holder, text ? text.textContent : '');
        if (holder.firstChild) el.insertBefore(holder.firstChild, meta);
    });
    const log = document.getElementById('chatMessages');
    if (log) log.scrollTop = log.scrollHeight;

    document.querySelectorAll('[data-prompt]').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = document.getElementById('aiMessage');
            if (!input) return;
            input.value = button.getAttribute('data-prompt') || '';
            input.focus();
        });
    });
    const aiInput = document.getElementById('aiMessage');
    if (aiInput) {
        aiInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey && aiInput.form) { e.preventDefault(); aiInput.form.requestSubmit(); }
        });
    }

    // Tư vấn AI legacy: chỉ chạy khi không dùng Harness mới (ai-harness.js).
    const aiForm = document.getElementById('aiChatForm');
    if (aiForm && !aiForm.closest('[data-ai-harness-root]')) {
        const messages = document.getElementById('chatMessages');
        const input = document.getElementById('aiMessage');
        const conversationId = document.getElementById('conversationId');
        const status = document.getElementById('aiStatus');
        const sendBtn = aiForm.querySelector('[type="submit"]');

        aiForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (!input) return;
            const message = input.value.trim();
            if (!message) return;
            // Chỉ gửi văn bản: số khách, ngân sách, khẩu vị do máy chủ đọc từ câu hỏi.
            const payload = {
                message: message,
                conversation_id: conversationId ? Number(conversationId.value || 0) : 0,
            };
            appendMessage(messages, 'user', message);
            input.value = '';
            if (status) status.hidden = false;
            if (sendBtn) sendBtn.disabled = true;
            try {
                const data = await postJson('/api/ai/recommend', payload);
                const answer = data.answer || data.error || 'Xin lỗi, chưa có phản hồi.';
                appendMessage(messages, 'assistant', answer, 'Trợ lý R&A' + (data.fallback ? ' · chế độ dự phòng' : ''));
                if (data.fallback && window.console) console.warn('AI fallback:', data.model, data.fallback_reason || '(PHP không gọi được dịch vụ AI)');
                if (data.conversation_id && conversationId) conversationId.value = data.conversation_id;
            } catch (error) {
                appendMessage(messages, 'assistant', 'Không kết nối được dịch vụ AI. Vui lòng thử lại.');
            } finally {
                if (status) status.hidden = true;
                if (sendBtn) sendBtn.disabled = false;
            }
        });
    }

    // Booking: filter tables by party size when the form is rendered.
    const partySizeInput = document.getElementById('party_size');
    if (partySizeInput) {
        const applyCapacity = function () {
            const party = Number(partySizeInput.value || 1);
            document.querySelectorAll('[data-capacity]').forEach(function (label) {
                const capacity = Number(label.dataset.capacity || 0);
                const checkbox = label.querySelector('input[type="checkbox"]');
                if (checkbox) {
                    checkbox.disabled = capacity < party;
                    label.classList.toggle('text-muted', capacity < party);
                }
            });
        };
        partySizeInput.addEventListener('change', applyCapacity);
        applyCapacity();
    }

    // Admin dashboard charts (data injected by the controller as window.appCharts).
    if (window.appCharts && typeof window.Chart === 'function') {
        const revenue = document.getElementById('revenueChart');
        if (revenue && Array.isArray(window.appCharts.revenueByMonth)) {
            const labels = window.appCharts.revenueByMonth.map(function (row) { return row.month; });
            const values = window.appCharts.revenueByMonth.map(function (row) { return Number(row.revenue) || 0; });
            new Chart(revenue, {
                type: 'line',
                data: { labels: labels, datasets: [{ label: 'Doanh thu (VND)', data: values, borderColor: '#1a1a1a', backgroundColor: 'rgba(26,26,26,0.06)', pointBackgroundColor: '#8a6a4f', fill: true, tension: 0.3 }] },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } },
            });
        }
        const status = document.getElementById('bookingStatusChart');
        if (status && Array.isArray(window.appCharts.bookingsByStatus)) {
            new Chart(status, {
                type: 'doughnut',
                data: {
                    labels: window.appCharts.bookingsByStatus.map(function (row) { return ({pending:'Chờ xác nhận',confirmed:'Đã xác nhận',seated:'Đã nhận bàn',completed:'Hoàn thành',cancelled:'Đã hủy',no_show:'Không đến'})[row.status] || row.status; }),
                    datasets: [{ data: window.appCharts.bookingsByStatus.map(function (row) { return Number(row.total); }), backgroundColor: ['#1a1a1a', '#8a6a4f', '#c9b79c', '#6b6b6b', '#d9d4cc', '#3d3d3d'] }],
                },
                options: { responsive: true, maintainAspectRatio: false },
            });
        }
    }
})();
