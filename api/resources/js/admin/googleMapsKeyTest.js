import { loadGoogleMapsLibraries } from './googleMapsLoader';

function withTimeout(operation, authFailure, message) {
    let timeoutId;
    const timeout = new Promise((_, reject) => {
        timeoutId = window.setTimeout(() => reject(new Error(message)), 20000);
    });

    return Promise.race([operation, authFailure, timeout]).finally(() => {
        window.clearTimeout(timeoutId);
    });
}

export async function testGoogleMapsBrowserKey(apiKey) {
    if (typeof apiKey !== 'string' || apiKey.trim() === '') {
        throw new Error('Save a Google Maps browser key before testing the connection.');
    }

    const key = apiKey.trim();
    let rejectAuthentication;
    const authenticationFailure = new Promise((_, reject) => {
        rejectAuthentication = reject;
    });
    const handleAuthenticationFailure = () => {
        rejectAuthentication(new Error('Google rejected this key. Check billing, enabled APIs, and website referrer restrictions.'));
    };

    let mapContainer;
    window.addEventListener('pikit-google-maps-auth-failure', handleAuthenticationFailure, { once: true });

    try {
        const { maps, places } = await withTimeout(
            loadGoogleMapsLibraries(['maps', 'places'], key),
            authenticationFailure,
            'Google Maps or Places did not respond within 20 seconds.',
        );

        mapContainer = document.createElement('div');
        mapContainer.style.cssText = 'position:fixed;left:-10000px;top:0;width:320px;height:180px;';
        document.body.appendChild(mapContainer);
        new maps.Map(mapContainer, {
            center: { lat: 8.8471, lng: 7.8731 },
            zoom: 10,
            disableDefaultUI: true,
        });

        const suggestionsResult = await withTimeout(
            places.AutocompleteSuggestion.fetchAutocompleteSuggestions({
                input: 'Keffi, Nigeria',
                region: 'ng',
                sessionToken: new places.AutocompleteSessionToken(),
            }),
            authenticationFailure,
            'Google Places did not respond within 20 seconds.',
        );
        const suggestionCount = suggestionsResult.suggestions?.length ?? 0;

        return {
            success: true,
            message: `Maps and Places responded successfully (${suggestionCount} Places suggestions).`,
            tested_at: new Date().toISOString(),
        };
    } finally {
        mapContainer?.remove();
        window.removeEventListener('pikit-google-maps-auth-failure', handleAuthenticationFailure);
    }
}
