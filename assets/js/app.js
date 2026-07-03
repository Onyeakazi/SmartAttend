/**
 * SmartAttend - Frontend Orchestration & PWA Core
 * Manages service worker registration and handles install prompt bindings.
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. REGISTER SERVICE WORKER DYNAMICALLY
    if ('serviceWorker' in navigator) {
        // Resolve project base directory dynamically from window location
        const pathSegments = window.location.pathname.split('/');
        // Assuming the app is hosted in a folder (e.g., /smartAttend/index.php)
        // pathSegments[1] contains the folder name
        const hasSubfolder = pathSegments.length > 2 && pathSegments[1] !== '';
        const baseFolder = hasSubfolder ? '/' + pathSegments[1] : '';
        const swUrl = baseFolder + '/service-worker.js';

        navigator.serviceWorker.register(swUrl)
            .then(reg => {
                console.log('SmartAttend SW registered successfully on scope: ', reg.scope);
            })
            .catch(error => {
                console.warn('SmartAttend SW registration failed: ', error);
            });
    }

    // 2. DISMISS INLINE ALERTS AUTOMATICALLY AFTER 5 SECONDS
    const alertElements = document.querySelectorAll('.alert-dismissible');
    alertElements.forEach(alert => {
        setTimeout(() => {
            const closeBtn = alert.querySelector('.btn-close');
            if (closeBtn) {
                closeBtn.click();
            }
        }, 5000);
    });
});

// 3. CAPTURE INSTALL PROMPT (PWA Installable Banner)
let deferredPrompt;
window.addEventListener('beforeinstallprompt', (e) => {
    // Prevent standard Chrome banner prompt
    e.preventDefault();
    deferredPrompt = e;
    
    // Check if there is a custom install trigger element on the active page
    const installBtn = document.getElementById('pwaInstallBtn');
    if (installBtn) {
        installBtn.style.display = 'block';
        installBtn.addEventListener('click', () => {
            installBtn.style.display = 'none';
            deferredPrompt.prompt();
            deferredPrompt.userChoice.then((choiceResult) => {
                if (choiceResult.outcome === 'accepted') {
                    console.log('User installed the SmartAttend PWA app.');
                } else {
                    console.log('User dismissed the PWA install prompt.');
                }
                deferredPrompt = null;
            });
        });
    }
});
