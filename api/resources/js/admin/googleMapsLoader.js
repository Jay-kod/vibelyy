let scriptPromise = null;
let loadedKey = null;

async function getBrowserApiKey() {
    const response = await fetch('/api/v1/maps-config', {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
        credentials: 'same-origin',
    });
    const payload = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new Error(payload?.message || 'Could not load the Google Maps browser key.');
    }

    if (typeof payload?.api_key !== 'string' || !payload.api_key.trim()) {
        throw new Error('Google Maps is not configured. Add a restricted browser key in Admin → API integrations.');
    }

    return payload.api_key.trim();
}

function installAuthenticationFailureHandler() {
    if (typeof window.gm_authFailure !== 'function') {
        window.gm_authFailure = () => window.dispatchEvent(new Event('pikit-google-maps-auth-failure'));
    }
}

export async function loadGoogleMapsLibraries(libraries, configuredKey = null) {
    const apiKey = typeof configuredKey === 'string' && configuredKey.trim()
        ? configuredKey.trim()
        : await getBrowserApiKey();

    if (loadedKey && loadedKey !== apiKey) {
        throw new Error('Google Maps is already loaded with a different key. Reload the admin page before changing keys.');
    }

    if (!window.google?.maps?.importLibrary && !scriptPromise) {
        loadedKey = apiKey;
        installAuthenticationFailureHandler();
        scriptPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&v=weekly&loading=async`;
            script.async = true;
            script.defer = true;
            script.dataset.pikitGoogleMapsAdmin = 'true';
            script.onload = () => {
                const deadline = Date.now() + 10000;
                const waitForMapsLibrary = () => {
                    if (window.google?.maps?.importLibrary) {
                        resolve();
                        return;
                    }
                    if (Date.now() >= deadline) {
                        reject(new Error('Google Maps did not initialize correctly.'));
                        return;
                    }
                    window.setTimeout(waitForMapsLibrary, 25);
                };
                waitForMapsLibrary();
            };
            script.onerror = () => reject(new Error('Google Maps could not load. Check the browser key and network connection.'));
            document.head.appendChild(script);
        }).catch(error => {
            if (!window.google?.maps?.importLibrary) {
                scriptPromise = null;
                loadedKey = null;
            }
            throw error;
        });
    }

    if (scriptPromise) {
        await scriptPromise;
    }

    if (!window.google?.maps?.importLibrary) {
        throw new Error('Google Maps did not initialize correctly.');
    }

    installAuthenticationFailureHandler();
    const uniqueLibraries = [...new Set(libraries)];
    const modules = await Promise.all(uniqueLibraries.map(name => window.google.maps.importLibrary(name)));

    return Object.fromEntries(uniqueLibraries.map((name, index) => [name, modules[index]]));
}
