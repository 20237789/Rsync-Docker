// RSYNC messages: the conversation about one application, between the tenant and the room's landlord.
// Used by the landlord's My rooms (Applicants window) and Applicants page, and the tenant dashboard.
// Markup: resources/views/partials/chat-dialog.blade.php; buttons: partials/chat-button.blade.php ([data-chat]).
//
// - Every message goes into the page as a text node / textContent (never parsed as HTML): it stays plain text.
// - While the window is open and the tab is visible, new messages are fetched every 10 seconds;
//   the fetching stops when the window closes or the tab is hidden, and slows down after errors.
// - Native <dialog>: focus stays inside, Esc closes, focus goes back to the button that opened it.

const POLL_MS = 10000;
const MAX_BACKOFF_MS = 120000;
const COUNT_FROM = 800;   // show "850 of 1000 characters" from here on

export function initChat({ onRead } = {}) {
    const dlg = document.getElementById('chatDialog');
    if (!dlg) return null;

    const $ = id => document.getElementById(id);
    const base = dlg.dataset.url;
    const side = dlg.dataset.side;
    const list = $('chat_list');
    const log = $('chat_log');
    const empty = $('chat_empty');
    const live = $('chat_live');
    const status = $('chat_status');
    const closedLine = $('chat_closed');
    const form = $('chat_form');
    const body = $('chat_body');
    const send = $('chat_send');
    const err = $('chat_err');
    const count = $('chat_count');
    const coarse = matchMedia('(pointer: coarse)');

    let t = null;        // the open thread: { id, name, lastId, seenId, canRead, canWrite, ids:Set }
    let gen = 0;         // changes on every open/close, so a late answer for an old thread is ignored
    let timer = null;
    let failures = 0;
    let busy = false;
    let opener = null;
    const drafts = new Map();   // text typed but not sent, per conversation

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const firstName = name => String(name || '').trim().split(/\s+/)[0] || 'They';
    const show = (el, on) => { el.hidden = !on; };
    const setErr = (el, message) => { el.textContent = message || ''; show(el, Boolean(message)); };

    async function request(url, options = {}) {
        try {
            const r = await fetch(url, {
                credentials: 'same-origin',
                ...options,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), ...(options.headers || {}) },
            });
            let data = null;
            try { data = await r.json(); } catch (e) { data = null; }
            if (r.ok && data && data.status !== 'error') return { ok: true, data };
            let message = data?.message;
            if (r.status === 429 && !message) message = 'You are sending messages very quickly. Please wait a minute, then try again.';
            if (r.status === 419) message = 'This page has expired. Please reload the page and try again.';
            if (r.status === 403 && !data?.status) message = 'Please verify your email address before sending messages.';
            if (r.status === 404) message = 'This conversation is not available.';
            return { ok: false, status: r.status, message: message || 'Something went wrong. Please try again.' };
        } catch (e) {
            return { ok: false, status: 0, message: 'No connection. Please check your internet and try again.' };
        }
    }

    // ── Drawing ──

    function bubble(m) {
        const li = document.createElement('li');
        li.className = 'chat-msg ' + (m.mine ? 'is-mine' : 'is-theirs');
        li.dataset.id = String(m.id);

        const who = document.createElement('span');
        who.className = 'chat-sr';
        who.dir = 'ltr';   // skipped by the paragraph's dir=auto, so the message itself decides the direction
        who.textContent = m.mine ? 'You: ' : `${firstName(t.name)}: `;

        const text = document.createElement('p');
        text.className = 'chat-text';
        text.dir = 'auto';   // a message in Arabic, Hebrew… reads right to left
        text.append(who, document.createTextNode(m.body));   // plain text, never parsed as HTML

        const meta = document.createElement('div');
        meta.className = 'chat-meta';
        const time = document.createElement('time');
        if (m.at) time.dateTime = m.at;
        time.textContent = m.time || '';
        meta.append(time);

        if (m.mine) {
            const seen = document.createElement('span');
            seen.className = 'chat-seen';
            seen.textContent = 'Seen';
            seen.hidden = true;
            meta.append(seen);
        } else {
            meta.append(reportControl(m));
        }

        li.append(text, meta);
        return li;
    }

    function reportControl(m) {
        if (m.reported) {
            const done = document.createElement('span');
            done.className = 'chat-reported';
            done.textContent = 'Reported';
            return done;
        }
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'chat-report';
        btn.dataset.report = String(m.id);
        btn.textContent = 'Report';
        const sr = document.createElement('span');
        sr.className = 'chat-sr';
        sr.textContent = ' this message';
        btn.append(sr);
        return btn;
    }

    function markSeen() {
        list.querySelectorAll('.chat-seen').forEach(s => { s.hidden = true; });
        const mine = list.querySelectorAll('.chat-msg.is-mine');
        const last = mine[mine.length - 1];
        if (last && t.seenId && Number(last.dataset.id) <= t.seenId) last.querySelector('.chat-seen').hidden = false;
    }

    function nearBottom() {
        return log.scrollHeight - log.scrollTop - log.clientHeight < 80;
    }

    function scrollDown() {
        log.scrollTop = log.scrollHeight;
    }

    function emptyText() {
        if (!t.canRead) return '';
        return side === 'landlord'
            ? 'No messages yet. Say hello, or ask when they can visit.'
            : 'No messages yet. Say hello, or ask when you can see the room.';
    }

    /** Adds messages that are not on screen yet. announce: read new ones from the other person aloud. */
    function addMessages(messages, announce) {
        const stick = nearBottom();
        let incoming = null;
        let mineAdded = false;
        messages.forEach(m => {
            if (t.ids.has(m.id)) return;
            t.ids.add(m.id);
            t.lastId = Math.max(t.lastId, m.id);
            list.append(bubble(m));
            if (m.mine) mineAdded = true;
            else incoming = m;
        });
        show(empty, list.children.length === 0 && Boolean(emptyText()));
        empty.textContent = emptyText();
        if (announce && incoming) {
            const text = incoming.body.length > 140 ? incoming.body.slice(0, 140) + '…' : incoming.body;
            live.textContent = `New message from ${firstName(t.name)}: ${text}`;
        }
        if (stick || mineAdded) scrollDown();
    }

    /** Header, closed line and form from the server's view of the thread. */
    function applyThread(info) {
        t.name = info.other_name || t.name;
        t.canRead = Boolean(info.can_read);
        t.canWrite = Boolean(info.can_write);
        $('chat-title').textContent = t.name;
        $('chat-sub').textContent = side === 'landlord' ? `Applicant for ${info.room_name}` : `Landlord of ${info.room_name}`;
        closedLine.querySelector('span').textContent = info.closed_reason || '';
        show(closedLine, !t.canWrite);
        show(form, t.canWrite);
        if (!t.canRead) {   // a landlord after Rejected / Cancelled: nothing of the conversation stays on screen
            list.replaceChildren();
            t.ids.clear();
            show(empty, false);
        }
    }

    // ── Fetching (first load + polling) ──

    async function poll(first = false) {
        if (!t || busy) return;
        busy = true;
        clearTimeout(timer);
        const mine = gen;
        const res = await request(`${base}/${encodeURIComponent(t.id)}?after=${first ? 0 : t.lastId}`);
        busy = false;
        if (mine !== gen || !t) return;   // closed or switched meanwhile

        if (!res.ok) {
            failures += 1;
            if (res.status === 404) { stopWith(res.message); return; }
            if (first) { empty.textContent = 'Could not load the messages. Trying again…'; show(empty, true); }
            if (failures >= 2) { status.textContent = 'Could not reach RSYNC. Trying again soon.'; show(status, true); }
            schedule(Math.min(POLL_MS * 2 ** failures, MAX_BACKOFF_MS));
            return;
        }
        failures = 0;
        show(status, false);
        applyThread(res.data.thread);
        addMessages(res.data.messages || [], !first);
        t.seenId = res.data.seen_id || null;
        markSeen();
        if (first) {
            scrollDown();
            onRead?.(t.id);
        }
        schedule(POLL_MS);
    }

    function schedule(ms) {
        clearTimeout(timer);
        if (!t || !dlg.open || document.hidden) return;
        timer = setTimeout(() => poll(false), ms);
    }

    function stopWith(message) {
        clearTimeout(timer);
        list.replaceChildren();
        empty.textContent = message;
        show(empty, true);
        show(form, false);
    }

    document.addEventListener('visibilitychange', () => {
        if (!t || !dlg.open) return;
        if (document.hidden) clearTimeout(timer);
        else poll(false);   // back on the tab: catch up at once
    });

    // ── Opening and closing ──

    function open(id, { name = '', room = '', from = null } = {}) {
        if (t && drafts) drafts.set(t.id, body.value);
        gen += 1;
        failures = 0;
        busy = false;
        t = { id: String(id), name, lastId: 0, seenId: null, canRead: true, canWrite: false, ids: new Set() };
        opener = from || document.activeElement;
        $('chat-title').textContent = name || 'Messages';
        $('chat-sub').textContent = room ? (side === 'landlord' ? `Applicant for ${room}` : `Landlord of ${room}`) : '';
        list.replaceChildren();
        live.textContent = '';
        empty.textContent = 'Loading messages…';
        show(empty, true);
        show(status, false);
        show(closedLine, false);
        show(form, false);
        setErr(err, '');
        body.value = drafts.get(t.id) || '';
        resize();
        updateCount();
        if (!dlg.open) dlg.showModal();
        // Phones: focus the visible Back / Close button (no keyboard popping up). Laptops: the list, then the text box.
        const closeBtn = [...dlg.querySelectorAll('[data-chat-close]')].find(b => b.offsetParent !== null);
        (coarse.matches ? closeBtn : log)?.focus({ preventScroll: true });
        poll(true).then(() => {
            if (t && t.canWrite && !coarse.matches && dlg.open && document.activeElement === log) body.focus();
        });
        // The badges for this conversation are gone now (the messages count as seen).
        document.querySelectorAll(`[data-chat="${CSS.escape(String(id))}"] [data-chat-badge]`).forEach(b => b.remove());
    }

    dlg.addEventListener('close', () => {
        if (t) drafts.set(t.id, body.value);
        gen += 1;
        clearTimeout(timer);
        t = null;
        if (opener && document.contains(opener)) opener.focus();
        opener = null;
    });
    dlg.querySelectorAll('[data-chat-close]').forEach(b => b.addEventListener('click', () => dlg.close()));

    document.addEventListener('click', e => {
        const btn = e.target.closest('[data-chat]');
        if (!btn) return;
        e.preventDefault();
        open(btn.dataset.chat, { name: btn.dataset.chatName, room: btn.dataset.chatRoom, from: btn });
    });

    // ── Writing ──

    function resize() {
        const stick = nearBottom();   // a taller text box must not hide the newest message
        body.style.height = 'auto';
        body.style.height = Math.min(body.scrollHeight, 160) + 'px';
        if (stick) scrollDown();
    }

    function updateCount() {
        const max = Number(body.maxLength) || 1000;
        const n = body.value.length;
        show(count, n >= COUNT_FROM);
        count.textContent = `${n} of ${max} characters`;
        count.classList.toggle('is-full', n >= max);
    }

    body.addEventListener('input', () => { resize(); updateCount(); if (!err.hidden) setErr(err, ''); });
    body.addEventListener('keydown', e => {
        // Laptops: Enter sends, Shift+Enter is a new line. Phones: Enter is a new line; the Send button sends.
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && !coarse.matches) {
            e.preventDefault();
            form.requestSubmit();
        }
    });

    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (!t || send.disabled) return;
        const text = body.value.trim();
        const max = Number(body.maxLength) || 1000;
        if (!text) { setErr(err, 'Please write a message first.'); body.focus(); return; }
        if (text.length > max) { setErr(err, `Please keep your message to ${max} characters or fewer.`); body.focus(); return; }

        const mine = gen;
        send.disabled = true;
        send.textContent = 'Sending…';
        const res = await request(`${base}/${encodeURIComponent(t.id)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ body: text }),
        });
        send.disabled = false;
        send.textContent = 'Send';
        if (mine !== gen || !t) return;
        if (!res.ok) {
            setErr(err, res.message);
            if (res.status === 409) poll(false);   // closed meanwhile: show why
            return;
        }
        setErr(err, '');
        body.value = '';
        drafts.delete(t.id);
        resize();
        updateCount();
        addMessages([res.data.message], false);
        markSeen();
        body.focus();
    });

    // ── Report a message ──

    const rep = document.getElementById('chatReportDialog');
    const repForm = document.getElementById('chat_rep_form');
    const repReason = document.getElementById('chat_rep_reason');
    const repErr = document.getElementById('chat_rep_err');
    const repGo = document.getElementById('chat_rep_go');
    let repId = null;

    list.addEventListener('click', e => {
        const btn = e.target.closest('[data-report]');
        if (!btn || !rep) return;
        repId = btn.dataset.report;
        const msg = btn.closest('.chat-msg');
        const words = msg?.querySelector('.chat-text')?.lastChild?.textContent || '';
        document.getElementById('chat_rep_quote').textContent = words.length > 280 ? words.slice(0, 280) + '…' : words;
        repReason.value = '';
        setErr(repErr, '');
        repGo.disabled = false;
        repGo.textContent = 'Report message';
        rep.showModal();
        rep.querySelector('[data-rep-cancel]').focus();
    });

    rep?.querySelector('[data-rep-cancel]').addEventListener('click', () => rep.close());
    rep?.addEventListener('close', () => { (list.querySelector(`[data-report="${CSS.escape(String(repId))}"]`) || log).focus(); });

    repForm?.addEventListener('submit', async e => {
        e.preventDefault();
        if (!repId) return;
        repGo.disabled = true;
        repGo.textContent = 'Sending…';
        const res = await request(`${base}/report/${encodeURIComponent(repId)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ reason: repReason.value.trim() }),
        });
        if (!res.ok && res.status !== 409) {
            repGo.disabled = false;
            repGo.textContent = 'Report message';
            setErr(repErr, res.message);
            return;
        }
        const btn = list.querySelector(`[data-report="${CSS.escape(String(repId))}"]`);
        if (btn) btn.replaceWith(reportControl({ reported: true }));
        rep.close();
        status.textContent = res.ok ? 'Thank you. The admin will look at this message.' : res.message;
        show(status, true);
    });

    // A notice link like ?chat=12 opens that conversation once the page is ready.
    const wanted = new URLSearchParams(location.search).get('chat');
    if (wanted && /^\d+$/.test(wanted)) {
        const buttons = [...document.querySelectorAll(`[data-chat="${wanted}"]`)];
        const btn = buttons.find(b => b.offsetParent !== null) || buttons[0];
        const url = new URL(location.href);
        url.searchParams.delete('chat');
        history.replaceState(null, '', url.pathname + url.search + url.hash);
        // After the page has finished loading, so nothing that happens during loading takes the focus away again.
        const go = () => requestAnimationFrame(() => open(wanted, { name: btn.dataset.chatName, room: btn.dataset.chatRoom, from: btn }));
        if (btn) {
            if (document.readyState === 'complete') go();
            else window.addEventListener('load', go, { once: true });
        }
    }

    return { open };
}
