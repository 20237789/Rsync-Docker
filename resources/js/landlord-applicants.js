// RSYNC landlord Applicants page: Verify / Reject / Assign to room for every room at once.
// Uses the same addresses (data-url-* on <body>) and the same answers as the Applicants window on the dashboard.
import './public-nav.js';   // the top bar: account menu and phone Menu
const page = document.body.dataset;

function post(url, body) {
    return fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: new URLSearchParams(body),
    }).then(r => r.json().then(data => (r.ok ? data : { status: 'error', message: data.message || 'Request failed.' })))
        .catch(() => ({ status: 'error', message: 'No connection. Please try again.' }));
}

const done = res => {
    if (res.status === 'error') alert(res.message || 'Something went wrong.');
    else location.reload();
};

document.querySelectorAll('[data-verify]').forEach(btn => btn.addEventListener('click', () => {
    if (!confirm('Verify this applicant?')) return;
    btn.disabled = true;
    post(page.urlVerify, { application_id: btn.dataset.app, user_id: btn.dataset.user, room_id: btn.dataset.room })
        .then(res => { btn.disabled = false; done(res); });
}));

document.querySelectorAll('[data-reject]').forEach(btn => btn.addEventListener('click', () => {
    if (!confirm('Reject this applicant?')) return;
    btn.disabled = true;
    post(page.urlReject, { application_id: btn.dataset.app, room_id: btn.dataset.room })
        .then(res => { btn.disabled = false; done(res); });
}));

// Assign to room: a small window for the contract dates (today to one month later, like the dashboard).
const modal = document.getElementById('assignModal');
let current = null;
let opener = null;

function closeModal() {
    modal.classList.remove('show');
    opener?.focus();
}

document.querySelectorAll('[data-assign]').forEach(btn => btn.addEventListener('click', () => {
    current = btn.dataset;
    opener = btn;
    const today = new Date();
    const end = new Date(today);
    end.setMonth(end.getMonth() + 1);
    document.getElementById('as_start').value = today.toISOString().split('T')[0];
    document.getElementById('as_end').value = end.toISOString().split('T')[0];
    document.getElementById('assign-who').textContent = `${current.who || 'This applicant'} → ${current.roomName || 'this room'}`;
    modal.classList.add('show');
    document.getElementById('as_start').focus();
}));

modal?.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeModal));
modal?.addEventListener('click', e => { if (e.target === modal) closeModal(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal?.classList.contains('show')) closeModal(); });

document.getElementById('as_go')?.addEventListener('click', e => {
    e.target.disabled = true;
    post(page.urlAssign, {
        room_id: current.room,
        user_id: current.user,
        start_date: document.getElementById('as_start').value,
        end_date: document.getElementById('as_end').value,
    }).then(res => { e.target.disabled = false; done(res); });
});
