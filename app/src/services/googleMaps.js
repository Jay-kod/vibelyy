import { request } from './api.js';

let mapsScriptPromise;

function mapsApiReady() {
  return typeof window.google?.maps?.importLibrary === 'function'
    || typeof window.google?.maps?.Map === 'function';
}

function waitForMapsApi() {
  return new Promise((resolve, reject) => {
    const deadline = Date.now() + 10000;
    const check = () => {
      if (mapsApiReady()) {
        resolve();
      } else if (Date.now() >= deadline) {
        reject(new Error('Google Maps did not initialize correctly.'));
      } else {
        window.setTimeout(check, 25);
      }
    };

    check();
  });
}

async function browserApiKey() {
  const fallbackKey = import.meta.env.VITE_GOOGLE_MAPS_API_KEY;
  let config;

  try {
    config = await request('/maps-config');
  } catch (error) {
    if (fallbackKey) return fallbackKey;
    throw error;
  }

  if (typeof config.api_key === 'string' && config.api_key.trim()) {
    return config.api_key.trim();
  }
  if (fallbackKey) return fallbackKey;

  throw new Error('Google Maps is not configured. Add a restricted browser key in Admin → API integrations.');
}

async function loadMapsScript() {
  if (mapsApiReady()) return;

  if (!mapsScriptPromise) {
    const existingScript = document.querySelector('script[src*="maps.googleapis.com/maps/api/js"]');
    const pendingLoad = existingScript
      ? waitForMapsApi()
      : browserApiKey().then(apiKey => new Promise((resolve, reject) => {
        if (!window.gm_authFailure) {
          window.gm_authFailure = () => window.dispatchEvent(new Event('pikit-google-maps-auth-failure'));
        }

        const script = document.createElement('script');
        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&v=weekly&loading=async`;
        script.async = true;
        script.defer = true;
        script.dataset.pikitGoogleMaps = 'true';
        script.onload = () => waitForMapsApi().then(resolve, reject);
        script.onerror = () => {
          mapsScriptPromise = null;
          reject(new Error('Google Maps could not load. Check your API key, enabled APIs, and internet connection.'));
        };
        document.head.appendChild(script);
      }));

    mapsScriptPromise = pendingLoad.catch(error => {
      mapsScriptPromise = null;
      throw error;
    });
  }

  return mapsScriptPromise;
}

export async function loadGoogleMaps() {
  await loadMapsScript();
  const maps = window.google?.maps;
  if (typeof maps?.importLibrary === 'function') {
    const { Map } = await maps.importLibrary('maps');
    return { Map };
  }
  if (typeof maps?.Map === 'function') {
    return { Map: maps.Map };
  }

  throw new Error('Google Maps loaded without a usable Map constructor.');
}

export async function loadGooglePlaces() {
  await loadMapsScript();
  const maps = window.google?.maps;
  if (typeof maps?.importLibrary === 'function') {
    const { PlaceAutocompleteElement } = await maps.importLibrary('places');
    return { PlaceAutocompleteElement };
  }
  if (typeof maps?.places?.PlaceAutocompleteElement === 'function') {
    return { PlaceAutocompleteElement: maps.places.PlaceAutocompleteElement };
  }

  throw new Error('Google Places is unavailable. You can enter the address manually.');
}
