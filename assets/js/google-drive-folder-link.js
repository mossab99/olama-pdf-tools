(() => {
    'use strict';

    const api = window.olamaPdfTools?.apiUrl || '';
    const nonce = window.olamaPdfTools?.nonce || '';
    let folderUrl = '';

    function showLinks() {
        if (!folderUrl) return;

        const settingsLink = document.getElementById('drive-open-folder');
        if (settingsLink) {
            settingsLink.href = folderUrl;
            settingsLink.hidden = false;
        }

        const syncPanel = document.getElementById('book-drive-sync');
        if (syncPanel && !syncPanel.querySelector('.drive-open-folder')) {
            const link = document.createElement('a');
            link.className = 'button drive-open-folder';
            link.href = folderUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = 'Open Olama Books';
            syncPanel.appendChild(link);
        }
    }

    async function loadFolder() {
        try {
            const response = await fetch(`${api}/drive/connection`, {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': nonce }
            });
            const result = await response.json();
            const folderId = String(result?.connection?.root_folder_id || '');
            if (!response.ok || !result.success || !/^[A-Za-z0-9_-]+$/.test(folderId)) return;
            folderUrl = `https://drive.google.com/drive/folders/${folderId}`;
            showLinks();
            new MutationObserver(showLinks).observe(document.body, { childList: true, subtree: true });
        } catch (error) {
            // The existing connection status remains the authoritative error display.
        }
    }

    document.addEventListener('DOMContentLoaded', loadFolder);
})();
