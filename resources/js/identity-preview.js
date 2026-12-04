export function initializeIdentityPreview(dialog) {
    const image = dialog.querySelector('img');
    const status = dialog.querySelector('[role="status"]');
    const clear = () => {
        image.hidden = true;
        image.removeAttribute('src');
        status.textContent = '';
    };

    image.addEventListener('load', () => {
        if (!dialog.open || !image.hasAttribute('src')) return;
        image.hidden = false;
        status.textContent = '';
    });
    image.addEventListener('error', () => {
        if (!dialog.open || !image.hasAttribute('src')) return;
        clear();
        status.textContent = dialog.dataset.errorMessage;
    });
    dialog.addEventListener('close', () => {
        if (!dialog.open) clear();
    });

    return {
        open(url) {
            if (!url || dialog.open) return;
            clear();
            status.textContent = 'Memuat dokumen identitas…';
            dialog.showModal();
            image.src = url;
        },
        close() {
            if (dialog.open) dialog.close();
            clear();
        },
    };
}
