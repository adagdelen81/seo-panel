// Toast notification
function showToast(message, type = 'success') {
    const existing = document.querySelector('.toast');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.textContent = message;
    document.body.appendChild(toast);
    
    requestAnimationFrame(() => toast.classList.add('show'));
    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

// Modal management
function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.remove('hidden');
    requestAnimationFrame(() => {
        modal.classList.remove('modal-enter');
        modal.classList.add('modal-active');
    });
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.remove('modal-active');
    modal.classList.add('modal-enter');
    setTimeout(() => modal.classList.add('hidden'), 200);
}

// Generic AJAX helper
async function apiRequest(url, method = 'POST', data = null) {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
    const options = {
        method,
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
    };
    if (data) options.body = JSON.stringify(data);

    const res = await fetch(url, options);
    const text = await res.text();

    if (!text || text.trim() === '') {
        throw new Error('Sunucu boş yanıt döndürdü (HTTP ' + res.status + ')');
    }

    let json;
    try {
        json = JSON.parse(text);
    } catch (e) {
        // HTML hata sayfası veya bozuk yanıt geldi
        const preview = text.replace(/<[^>]+>/g, '').trim().slice(0, 200);
        throw new Error('Sunucu hatası: ' + preview);
    }

    if (!res.ok) throw new Error(json.error || 'Bir hata oluştu');
    return json;
}

// Delete confirmation
function confirmDelete(message, callback) {
    if (confirm(message)) callback();
}
