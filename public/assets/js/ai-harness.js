(function () {
    'use strict';

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '') : '';

    const STATUS_LABELS = {
        awaiting_confirmation: { text: 'Chờ bạn xác nhận', tone: 'info' },
        awaiting_payment: { text: 'Chờ thanh toán cọc VietQR', tone: 'info' },
        awaiting_admin_approval: { text: 'Chờ nhà hàng xác nhận', tone: 'warn' },
        executed: { text: 'Đã xác nhận đặt bàn', tone: 'ok' },
        rejected: { text: 'Không thể nhận bàn', tone: 'bad' },
        failed: { text: 'Chưa hoàn tất', tone: 'bad' },
        expired: { text: 'Đã hết hạn giữ chỗ', tone: 'muted' },
    };

    function nowHHMM() {
        const d = new Date();
        return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    }

    function fmtDate(iso) {
        const s = String(iso || '').slice(0, 10);
        const m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        return m ? (m[3] + '/' + m[2] + '/' + m[1]) : s;
    }

    function money(v) {
        return Number(v || 0).toLocaleString('vi-VN') + ' ₫';
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    async function apiPost(url, payload) {
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (csrfToken) headers['X-CSRF-Token'] = csrfToken;
        const resp = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: headers,
            body: JSON.stringify(payload || {}),
        });
        const raw = await resp.text();
        let data;
        try {
            data = JSON.parse(raw);
        } catch (e) {
            data = { success: false, error: 'Phản hồi không hợp lệ (HTTP ' + resp.status + ')' };
        }
        if (!resp.ok && data.success === undefined) {
            data.success = false;
            data.error = data.error || ('HTTP ' + resp.status);
        }
        return data;
    }

    async function apiGet(url) {
        const resp = await fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
        return resp.json();
    }

    /** Safe Markdown-lite text renderer (headings, bullets, **bold**, `code`) using DOM nodes only. */
    function appendCodeOrText(parent, text) {
        const chunks = String(text || '').split(/(`[^`]+`)/g);
        chunks.forEach(function (chunk) {
            if (chunk.startsWith('`') && chunk.endsWith('`') && chunk.length > 2) {
                parent.appendChild(el('span', 'ai-inline-code', chunk.slice(1, -1)));
            } else if (chunk) {
                parent.appendChild(document.createTextNode(chunk));
            }
        });
    }

    function appendInlineFormatted(parent, text) {
        const parts = String(text || '').split(/(\*\*[^*]+\*\*)/g);
        parts.forEach(function (part) {
            if (part.startsWith('**') && part.endsWith('**') && part.length > 4) {
                const strong = el('strong', '');
                appendCodeOrText(strong, part.slice(2, -2));
                parent.appendChild(strong);
            } else if (part) {
                appendCodeOrText(parent, part);
            }
        });
    }

    function renderFormattedText(container, text) {
        const lines = String(text || '').split('\n');
        lines.forEach(function (rawLine, idx) {
            const headingMatch = rawLine.match(/^\s*#{1,4}\s+(.+)$/);
            if (headingMatch) {
                const heading = el('strong', 'ai-heading');
                appendInlineFormatted(heading, headingMatch[1].trim());
                container.appendChild(heading);
            } else {
                const p = document.createElement('span');
                p.className = 'ai-line';
                const bulletMatch = rawLine.match(/^(\s*)[\*\-]\s+(.+)$/);
                if (bulletMatch) {
                    p.appendChild(document.createTextNode(bulletMatch[1] + '• '));
                    appendInlineFormatted(p, bulletMatch[2]);
                } else {
                    appendInlineFormatted(p, rawLine);
                }
                container.appendChild(p);
            }
            if (idx < lines.length - 1) container.appendChild(document.createElement('br'));
        });
    }

    function renderDishCards(wrapper, dishes, combos) {
        const items = [];
        if (Array.isArray(combos)) {
            combos.slice(0, 3).forEach(function (c) {
                items.push({
                    name: (c.code ? c.code + ' · ' : '') + c.name,
                    price: money(c.price),
                    sub: (c.min_people && c.max_people) ? (c.min_people + '–' + c.max_people + ' khách') : 'Combo tiệc',
                    image: c.image_path ? ('/' + String(c.image_path).replace(/^\/+/, '')) : '/assets/images/menu/_default.webp',
                    url: c.url || '/combos',
                });
            });
        }
        if (Array.isArray(dishes) && items.length < 3) {
            dishes.slice(0, 3 - items.length).forEach(function (d) {
                items.push({
                    name: d.name,
                    price: money(d.price),
                    sub: d.category || '',
                    image: d.image_path ? ('/' + String(d.image_path).replace(/^\/+/, '')) : '/assets/images/menu/_default.webp',
                    url: d.url || ('/menu/' + d.id),
                });
            });
        }
        if (!items.length) return;
        const grid = el('div', 'ai-dishes');
        items.forEach(function (item) {
            const a = el('a', 'ai-dish');
            a.href = item.url;
            const img = document.createElement('img');
            img.src = item.image;
            img.alt = '';
            img.loading = 'lazy';
            img.onerror = function () { this.onerror = null; this.src = '/assets/images/menu/_default.webp'; };
            const body = el('span');
            body.appendChild(el('strong', '', item.name));
            body.appendChild(el('span', '', item.price + (item.sub ? ' · ' + item.sub : '')));
            a.appendChild(img);
            a.appendChild(body);
            grid.appendChild(a);
        });
        wrapper.appendChild(grid);
    }

    function renderAvailabilityCard(wrapper, avail) {
        if (!avail || !avail.date) return;
        const card = el('div', 'ai-card ai-card--avail');
        const head = el('div', 'ai-card__head');
        head.appendChild(el('strong', '', '📅 Lịch bàn ' + avail.date + ' · ' + avail.start_time + '–' + avail.end_time));
        head.appendChild(el('span', 'ai-badge ai-badge--' + (avail.available ? 'ok' : 'bad'), avail.available ? 'Còn bàn' : 'Hết bàn'));
        card.appendChild(head);
        if (Array.isArray(avail.suggested_tables) && avail.suggested_tables.length) {
            const pills = el('div', 'ai-card__pills');
            avail.suggested_tables.forEach(function (t) {
                pills.appendChild(el('span', 'ai-table-pill', 'Bàn ' + t.table_no + ' (' + t.capacity + ' ghế · ' + t.zone_name + ')'));
            });
            card.appendChild(pills);
        }
        wrapper.appendChild(card);
    }

    function renderBookingPreviewCard(wrapper, preview, ctx, onConfirmPrompt) {
        if (!preview || !preview.reservation_date) return;
        const card = el('div', 'ai-card ai-card--preview');
        const head = el('div', 'ai-card__head');
        head.appendChild(el('strong', '', '📝 Tóm tắt đặt bàn dự kiến'));
        const badgeText = !ctx.loggedIn ? 'Báo giá dự kiến' : (preview.has_valid_contact ? 'Chờ bạn xác nhận' : 'Cần bổ sung SĐT');
        const badgeTone = !ctx.loggedIn ? 'info' : (preview.has_valid_contact ? 'info' : 'warn');
        head.appendChild(el('span', 'ai-badge ai-badge--' + badgeTone, badgeText));
        card.appendChild(head);

        const info = el('div', 'ai-card__meta');
        if (ctx.loggedIn) {
            const contactLine = preview.contact_phone
                ? ((preview.contact_name || 'Khách hàng') + ' · SĐT: ' + preview.contact_phone)
                : ((preview.contact_name || 'Khách hàng') + ' · Chưa có SĐT hợp lệ');
            info.appendChild(el('div', '', 'Người đặt: ' + contactLine));
        }
        info.appendChild(el('div', '', 'Thời gian: ' + fmtDate(preview.reservation_date) + ' · ' + preview.start_time + '–' + preview.end_time + ' (' + preview.party_size + ' khách)'));
        if (preview.zone_name || (preview.table_nos && preview.table_nos.length)) {
            info.appendChild(el('div', '', 'Khu vực: ' + (preview.zone_name || 'Linh hoạt') + (preview.table_nos && preview.table_nos.length ? (' · Bàn ' + preview.table_nos.join(', ')) : '')));
        }
        if (preview.combo && preview.combo.name) {
            info.appendChild(el('div', '', 'Combo: ' + preview.combo.code + ' — ' + preview.combo.name + ' (' + money(preview.combo.price) + ')'));
        }
        if (preview.special_requests) {
            info.appendChild(el('div', '', 'Ghi chú: ' + preview.special_requests));
        }
        card.appendChild(info);

        if (Number(preview.deposit_amount || 0) > 0) {
            const depBox = el('div', 'ai-card__deposit');
            depBox.appendChild(el('div', 'ai-card__deposit-total', 'Tiền cọc: ' + money(preview.deposit_amount)));
            (preview.deposit_breakdown || []).forEach(function (item) {
                depBox.appendChild(el('div', 'ai-card__deposit-row', '• ' + item.label + ': ' + money(item.amount)));
            });
            card.appendChild(depBox);
        } else {
            const depBox = el('div', 'ai-card__deposit');
            depBox.appendChild(el('div', 'ai-card__deposit-total', 'Tiền cọc: Miễn phí (0 ₫)'));
            card.appendChild(depBox);
        }

        if (Array.isArray(preview.approval_notes) && preview.approval_notes.length) {
            const note = el('div', 'ai-card__hitl');
            note.appendChild(el('strong', '', 'ℹ️ Lưu ý xác nhận từ nhà hàng:'));
            preview.approval_notes.forEach(function (r) {
                note.appendChild(el('div', 'ai-card__hitl-item', '• ' + (r.label || r.code) + (r.detail ? ' — ' + r.detail : '')));
            });
            card.appendChild(note);
        }

        if (!ctx.loggedIn) {
            const loginRow = el('div', 'ai-card__actions');
            const loginLink = el('a', 'btn-ra btn-ra--sm', 'Đăng nhập để giữ bàn');
            loginLink.href = ctx.loginUrl || '/login';
            loginRow.appendChild(loginLink);
            card.appendChild(loginRow);
        } else if (!preview.has_valid_contact) {
            const warn = el('div', 'ai-card__wait-hitl');
            warn.appendChild(el('span', '', '📞 Vui lòng nhắn Họ tên & Số điện thoại liên hệ (10 số) để nhà hàng xác minh trước khi giữ bàn.'));
            card.appendChild(warn);
        } else if (typeof onConfirmPrompt === 'function') {
            const actRow = el('div', 'ai-card__actions');
            const btn = el('button', 'btn-ra btn-ra--sm', Number(preview.deposit_amount || 0) > 0 ? '✓ Xác nhận & Tạo mã VietQR' : '✓ Xác nhận giữ bàn');
            btn.type = 'button';
            btn.addEventListener('click', function () {
                btn.disabled = true;
                btn.textContent = 'Đang xử lý…';
                onConfirmPrompt('Xác nhận đặt bàn đúng theo thông tin tóm tắt trên giúp mình nhé.');
            });
            actRow.appendChild(btn);
            card.appendChild(actRow);
        }
        wrapper.appendChild(card);
    }

    function renderActionCard(wrapper, action, ctx) {
        if (!action || !action.id) return;
        const card = el('div', 'ai-card ai-card--action');
        card.dataset.actionId = String(action.id);

        function paint(state) {
            card.innerHTML = '';
            const stMeta = STATUS_LABELS[state.status] || { text: state.status, tone: 'muted' };
            const head = el('div', 'ai-card__head');
            const titleText = state.action_type === 'cancel_booking'
                ? ('↩️ Yêu cầu hủy bàn ' + ((state.cancel_summary || state.payload || {}).reservation_code || ''))
                : '🧾 Thông tin giữ bàn';
            head.appendChild(el('strong', '', titleText));
            head.appendChild(el('span', 'ai-badge ai-badge--' + stMeta.tone, stMeta.text));
            card.appendChild(head);

            const sum = state.booking_summary || state.payload || {};
            if (state.action_type !== 'cancel_booking' && sum.reservation_date) {
                const info = el('div', 'ai-card__meta');
                if (sum.contact_name || sum.contact_phone) {
                    info.appendChild(el('div', '', 'Người đặt: ' + (sum.contact_name || 'Khách hàng') + (sum.contact_phone ? (' · SĐT: ' + sum.contact_phone) : '')));
                }
                info.appendChild(el('div', '', 'Thời gian: ' + fmtDate(sum.reservation_date) + ' · ' + sum.start_time + '–' + sum.end_time + ' (' + sum.party_size + ' khách)'));
                if (sum.zone_name || (sum.table_nos && sum.table_nos.length)) {
                    info.appendChild(el('div', '', 'Khu vực: ' + (sum.zone_name || 'Linh hoạt') + ' · Bàn ' + (sum.table_nos || []).join(', ')));
                }
                if (sum.combo && sum.combo.name) {
                    info.appendChild(el('div', '', 'Combo: ' + sum.combo.code + ' — ' + sum.combo.name + ' (' + money(sum.combo.price) + ')'));
                }
                card.appendChild(info);
            }

            // Deposit breakdown
            const breakdown = state.deposit_breakdown || sum.deposit_breakdown || [];
            if (Number(state.deposit_amount || 0) > 0) {
                const depBox = el('div', 'ai-card__deposit');
                depBox.appendChild(el('div', 'ai-card__deposit-total', 'Tiền cọc: ' + money(state.deposit_amount)));
                breakdown.forEach(function (item) {
                    depBox.appendChild(el('div', 'ai-card__deposit-row', '• ' + item.label + ': ' + money(item.amount)));
                });
                card.appendChild(depBox);
            }

            // Restaurant manager review notes (customer-friendly wording)
            if (Array.isArray(state.guardrail_reasons) && state.guardrail_reasons.length) {
                const gr = el('div', 'ai-card__hitl');
                gr.appendChild(el('strong', '', 'ℹ️ Lưu ý xác nhận từ nhà hàng:'));
                state.guardrail_reasons.forEach(function (r) {
                    gr.appendChild(el('div', 'ai-card__hitl-item', '• ' + (r.label || r.code) + (r.detail ? ' — ' + r.detail : '')));
                });
                card.appendChild(gr);
            }

            // State-specific interactive footer
            if (state.status === 'executed') {
                const done = el('div', 'ai-card__done');
                const code = state.resulting_reservation_code || '';
                done.appendChild(el('strong', '', '✅ Đặt bàn thành công!' + (code ? ' Mã đặt bàn của bạn: ' + code : '')));
                const link = el('a', 'ai-card__link', 'Xem trong Đặt bàn của tôi →');
                link.href = '/bookings';
                done.appendChild(link);
                card.appendChild(done);
                return;
            }

            if (state.status === 'rejected') {
                const rej = el('div', 'ai-card__rejected');
                rej.appendChild(el('strong', '', '✕ Rất tiếc nhà hàng chưa thể nhận yêu cầu này'));
                if (state.review_note) rej.appendChild(el('div', '', 'Lý do: ' + state.review_note));
                card.appendChild(rej);
                return;
            }

            if (state.status === 'awaiting_payment' && state.qr_data && state.qr_data.qr_url) {
                const qrWrap = el('div', 'ai-qr-box');
                const img = document.createElement('img');
                img.src = state.qr_data.qr_url;
                img.alt = 'Mã VietQR chuyển khoản đặt cọc';
                img.className = 'ai-qr-box__img';
                img.width = 200;
                img.height = 200;
                const qrInfo = el('div', 'ai-qr-box__info');
                qrInfo.appendChild(el('div', '', 'Ngân hàng: ' + state.qr_data.bank + ' · STK: ' + state.qr_data.account));
                qrInfo.appendChild(el('div', '', 'Chủ TK: ' + state.qr_data.holder));
                qrInfo.appendChild(el('div', '', 'Số tiền: ' + money(state.qr_data.amount)));
                const refLine = el('div', 'ai-qr-box__ref');
                refLine.appendChild(document.createTextNode('Nội dung CK: '));
                refLine.appendChild(el('strong', '', state.qr_data.content));
                const copyBtn = el('button', 'ai-mini-btn', 'Chép mã');
                copyBtn.type = 'button';
                copyBtn.addEventListener('click', function () {
                    if (navigator.clipboard) navigator.clipboard.writeText(state.qr_data.content);
                    copyBtn.textContent = 'Đã chép!';
                    setTimeout(function () { copyBtn.textContent = 'Chép mã'; }, 1500);
                });
                refLine.appendChild(copyBtn);
                qrInfo.appendChild(refLine);
                if (state.expires_at) {
                    qrInfo.appendChild(el('div', '', 'Hiệu lực giữ chỗ đến: ' + state.expires_at));
                }
                const pollNote = state.requires_admin_approval
                    ? '⏳ Đang chờ chuyển khoản cọc · Sau khi nhận tiền, Quản lý sẽ xác nhận khóa phòng/tiệc.'
                    : '⏳ Đang tự động kiểm tra giao dịch chuyển khoản…';
                qrInfo.appendChild(el('div', 'ai-qr-box__poll', pollNote));

                qrWrap.appendChild(img);
                qrWrap.appendChild(qrInfo);
                card.appendChild(qrWrap);
            } else if (state.status === 'awaiting_confirmation') {
                const actRow = el('div', 'ai-card__actions');
                const confirmBtn = el('button', 'btn-ra btn-ra--sm', '✓ Xác nhận đặt bàn ngay');
                confirmBtn.type = 'button';
                confirmBtn.addEventListener('click', async function () {
                    confirmBtn.disabled = true;
                    confirmBtn.textContent = 'Đang xác nhận…';
                    const res = await apiPost('/api/ai/actions/' + state.id + '/confirm', {});
                    if (res.success && res.data) {
                        state = Object.assign({}, state, {
                            status: 'executed',
                            resulting_reservation_code: res.data.reservation_code || '',
                        });
                        paint(state);
                    } else {
                        confirmBtn.disabled = false;
                        confirmBtn.textContent = 'Thử lại (' + (res.error || 'Lỗi') + ')';
                    }
                });
                actRow.appendChild(confirmBtn);
                card.appendChild(actRow);
            } else if (state.status === 'awaiting_admin_approval') {
                const wait = el('div', 'ai-card__wait-hitl');
                wait.appendChild(el('span', '', '⏳ Yêu cầu đã được chuyển tới quản lý nhà hàng xác nhận sắp xếp bàn. Trạng thái sẽ tự động cập nhật tại đây…'));
                if (ctx.isAdmin) {
                    const adminLink = el('a', 'ai-card__link', 'Mở trang Quản trị duyệt yêu cầu →');
                    adminLink.href = '/admin/ai-approvals';
                    wait.appendChild(adminLink);
                }
                card.appendChild(wait);
            }
        }

        let currentState = Object.assign({}, action);
        paint(currentState);
        wrapper.appendChild(card);

        let pollTimer = null;
        async function pollOnce() {
            try {
                const res = await apiGet('/api/ai/actions/' + currentState.id + '/status');
                if (res && res.success && res.data) {
                    const next = Object.assign({}, currentState, res.data);
                    if (next.status !== currentState.status || next.paid_amount !== currentState.paid_amount) {
                        currentState = next;
                        paint(currentState);
                    }
                    if (['executed', 'rejected', 'failed', 'expired'].indexOf(currentState.status) !== -1 && pollTimer) {
                        clearInterval(pollTimer);
                        pollTimer = null;
                    }
                }
            } catch (e) { /* keep polling silently */ }
        }

        if (currentState.status === 'awaiting_payment' || currentState.status === 'awaiting_admin_approval') {
            pollTimer = setInterval(pollOnce, 3500);
        }
    }

    function renderBookingsCard(wrapper, bookings) {
        if (!Array.isArray(bookings) || !bookings.length) return;
        const card = el('div', 'ai-card ai-card--bookings');
        card.appendChild(el('strong', 'ai-card__subhead', '📋 Đơn đặt bàn gần đây của bạn'));
        bookings.slice(0, 4).forEach(function (b) {
            const row = el('div', 'ai-booking-row');
            row.appendChild(el('strong', '', b.code + ' · ' + b.date + ' ' + b.time));
            row.appendChild(el('span', '', b.party_size + ' khách · ' + b.zone + ' · ' + b.status + (b.deposit_paid > 0 ? (' · Đã cọc ' + money(b.deposit_paid)) : '')));
            card.appendChild(row);
        });
        wrapper.appendChild(card);
    }

    function renderLoginCard(wrapper, loginUrl) {
        const card = el('div', 'ai-card ai-card--login');
        card.appendChild(el('span', '', '🔐 Đăng nhập tài khoản R&A để Trợ lý AI tạo đặt bàn, xuất mã VietQR và theo dõi lịch sử của bạn.'));
        const a = el('a', 'btn-ra btn-ra--sm', 'Đăng nhập ngay');
        a.href = loginUrl || '/login';
        card.appendChild(a);
        wrapper.appendChild(card);
    }

    function attachRichContent(wrapper, data, ctx, onConfirmPrompt) {
        const cards = data.cards || {};
        const hasWorkflowCard = Boolean(cards.action || cards.booking_preview || cards.availability || cards.bookings);
        if (cards.action) renderActionCard(wrapper, cards.action, ctx);
        else if (cards.booking_preview) renderBookingPreviewCard(wrapper, cards.booking_preview, ctx, onConfirmPrompt);
        if (cards.availability && !cards.action && !cards.booking_preview) renderAvailabilityCard(wrapper, cards.availability);
        if (!hasWorkflowCard && (cards.dishes || cards.combos)) renderDishCards(wrapper, cards.dishes, cards.combos);
        if (cards.bookings) renderBookingsCard(wrapper, cards.bookings);
        if (cards.requires_login && !ctx.loggedIn) renderLoginCard(wrapper, ctx.loginUrl);
    }

    function mountHarness(root) {
        const log = root.querySelector('[data-ai-log]');
        const form = root.querySelector('[data-ai-form]');
        const input = root.querySelector('[data-ai-input]');
        const sendBtn = root.querySelector('[data-ai-send]');
        const statusEl = root.querySelector('[data-ai-status]');
        const convInput = root.querySelector('[data-ai-conv-id]');
        if (!log || !form || !input) return null;

        const ctx = {
            mode: root.dataset.mode || 'page',
            loggedIn: root.dataset.loggedIn === '1',
            isAdmin: root.dataset.isAdmin === '1',
            loginUrl: root.dataset.loginUrl || '/login',
        };
        const guestHistory = [];

        // Hydrate persisted metadata cards on SSR history reload & format markdown text cleanly
        const hydratedNodes = Array.from(log.querySelectorAll('[data-ai-hydrated]'));
        hydratedNodes.forEach(function (bubble, idx) {
            const textEl = bubble.querySelector('.chat-bubble__text');
            if (textEl) {
                const rawText = textEl.innerText || textEl.textContent || '';
                textEl.textContent = '';
                renderFormattedText(textEl, rawText);
            }
            const rawMeta = bubble.getAttribute('data-ai-meta');
            if (!rawMeta) return;
            try {
                const parsed = JSON.parse(rawMeta);
                if (parsed && parsed.cards) {
                    const metaEl = bubble.querySelector('.chat-meta');
                    const holder = el('div', 'ai-hydrated-holder');
                    const isLatest = idx === hydratedNodes.length - 1;
                    attachRichContent(holder, parsed, ctx, isLatest ? sendPrompt : null);
                    if (holder.childNodes.length && metaEl) {
                        bubble.insertBefore(holder, metaEl);
                    }
                }
            } catch (e) { /* ignore */ }
        });

        function appendBubble(role, content, data) {
            const welcome = log.querySelector('[data-ai-welcome]');
            if (welcome) welcome.remove();
            const wrapper = el('div', 'chat-bubble ' + (role === 'user' ? 'user' : 'assistant'));
            const body = el('div', 'chat-bubble__text');
            if (role === 'user') body.textContent = content;
            else renderFormattedText(body, content);
            wrapper.appendChild(body);

            if (role !== 'user' && data) {
                attachRichContent(wrapper, data, ctx, sendPrompt);
            }

            const metaText = (role === 'user' ? 'Bạn' : 'Trợ lý R&A') + ' · ' + nowHHMM();
            wrapper.appendChild(el('div', 'chat-meta', metaText));
            log.appendChild(wrapper);
            log.scrollTop = log.scrollHeight;
        }

        async function sendPrompt(text) {
            const msg = String(text || '').trim();
            if (!msg) return;
            appendBubble('user', msg, null);
            input.value = '';
            if (statusEl) statusEl.hidden = false;
            if (sendBtn) sendBtn.disabled = true;

            const payload = {
                message: msg,
                conversation_id: convInput ? Number(convInput.value || 0) : 0,
            };
            if (!ctx.loggedIn) payload.history = guestHistory.slice(-16);

            try {
                const data = await apiPost('/api/ai/chat', payload);
                const answer = data.answer || data.error || 'Xin lỗi, chưa có phản hồi.';
                appendBubble('assistant', answer, data);
                if (!ctx.loggedIn) {
                    guestHistory.push({ role: 'user', content: msg });
                    guestHistory.push({ role: 'assistant', content: answer });
                }
                if (data.conversation_id && convInput) convInput.value = String(data.conversation_id);
            } catch (e) {
                appendBubble('assistant', 'Không kết nối được dịch vụ Trợ lý AI. Bạn vui lòng thử lại sau ít giây.', { fallback: true });
            } finally {
                if (statusEl) statusEl.hidden = true;
                if (sendBtn) sendBtn.disabled = false;
                input.focus();
            }
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            sendPrompt(input.value);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                form.requestSubmit();
            }
        });
        root.querySelectorAll('[data-ai-quick-prompt]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const q = btn.getAttribute('data-ai-quick-prompt') || '';
                if (q) sendPrompt(q);
            });
        });

        const newBtn = root.querySelector('[data-ai-new-chat]');
        if (newBtn) {
            newBtn.addEventListener('click', function () {
                if (convInput) convInput.value = '0';
                guestHistory.length = 0;
                log.innerHTML = '';
                appendBubble('assistant', 'Bắt đầu cuộc trò chuyện mới! Bạn muốn hỏi thực đơn, chính sách hay đặt bàn ngay?', {});
            });
        }

        log.scrollTop = log.scrollHeight;
        return { sendPrompt: sendPrompt, input: input };
    }

    // Mount all Harness roots (full page /ai OR global floating widget)
    let drawerApi = null;
    document.querySelectorAll('[data-ai-harness-root]').forEach(function (root) {
        const api = mountHarness(root);
        if (root.dataset.mode === 'drawer') drawerApi = api;
    });

    // Global Floating Drawer Controls
    const fab = document.getElementById('aiFabBtn');
    const drawer = document.getElementById('aiDrawer');
    const backdrop = document.getElementById('aiDrawerBackdrop');
    const teaser = document.getElementById('aiFabTeaser');

    function openDrawer(prefillAndSend) {
        if (!drawer) {
            if (prefillAndSend) {
                window.location.href = '/ai?q=' + encodeURIComponent(prefillAndSend);
            } else {
                window.location.href = '/ai';
            }
            return;
        }
        drawer.hidden = false;
        if (backdrop) backdrop.hidden = false;
        if (fab) fab.setAttribute('aria-expanded', 'true');
        if (teaser) teaser.hidden = true;
        lockPageScroll(true);
        if (drawerApi && prefillAndSend) {
            drawerApi.sendPrompt(prefillAndSend);
        } else if (drawerApi && drawerApi.input) {
            setTimeout(function () { drawerApi.input.focus(); }, 80);
        }
    }

    // Khóa cuộn trang chính khi khung chat mở; bù độ rộng thanh cuộn để trang không bị giật ngang.
    function lockPageScroll(lock) {
        var root = document.documentElement;
        if (lock) {
            if (root.classList.contains('ai-drawer-open')) return;
            var gap = window.innerWidth - root.clientWidth;
            root.classList.add('ai-drawer-open');
            document.body.classList.add('ai-drawer-open');
            if (gap > 0) document.body.style.paddingRight = gap + 'px';
        } else {
            if (!root.classList.contains('ai-drawer-open')) return;
            root.classList.remove('ai-drawer-open');
            document.body.classList.remove('ai-drawer-open');
            document.body.style.paddingRight = '';
        }
        // Báo cho script trang (vd. cuộn theo phần ở trang chủ) tạm dừng/bật lại.
        try {
            document.dispatchEvent(new CustomEvent('ra:ai-drawer', { detail: { open: !!lock } }));
        } catch (err) { /* trình duyệt quá cũ: bỏ qua */ }
    }

    function closeDrawer() {
        if (!drawer) return;
        drawer.hidden = true;
        if (backdrop) backdrop.hidden = true;
        if (fab) fab.setAttribute('aria-expanded', 'false');
        lockPageScroll(false);
    }

    if (fab) fab.addEventListener('click', function () { openDrawer(); });
    if (backdrop) backdrop.addEventListener('click', closeDrawer);
    document.querySelectorAll('[data-ai-drawer-close]').forEach(function (b) { b.addEventListener('click', closeDrawer); });
    document.querySelectorAll('[data-ai-open-drawer]').forEach(function (b) {
        b.addEventListener('click', function () { openDrawer(); });
    });
    document.querySelectorAll('[data-ai-teaser-close]').forEach(function (b) {
        b.addEventListener('click', function () { if (teaser) teaser.hidden = true; });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && drawer && !drawer.hidden) closeDrawer();
    });

    // Hero Chat-First Quick-Ask Bar
    const heroForm = document.querySelector('[data-hero-ai-form]');
    if (heroForm) {
        heroForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const inp = heroForm.querySelector('input');
            const text = inp ? inp.value.trim() : '';
            if (text) {
                inp.value = '';
                openDrawer(text);
            } else {
                openDrawer();
            }
        });
    }
})();
