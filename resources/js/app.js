//

// Giu vi tri cuon trang khi nhan vao link lich su mo phong (co sim_id)
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link) return;
    const url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || !url.searchParams.has('sim_id')) return;
    sessionStorage.setItem('scrollRestore', String(window.scrollY));
});

window.addEventListener('DOMContentLoaded', () => {
    const saved = sessionStorage.getItem('scrollRestore');
    if (saved !== null) {
        window.scrollTo(0, Number(saved));
        sessionStorage.removeItem('scrollRestore');
    }
});
