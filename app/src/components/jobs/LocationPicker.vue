<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { loadGoogleMaps, loadGooglePlaces } from '../../services/googleMaps';

const KEFFI_CENTER = { lat: 8.8471, lng: 7.8731 };

const props = defineProps({
  modelValue: {
    type: Object,
    default: null,
  },
  confirmed: {
    type: Boolean,
    default: false,
  },
  center: {
    type: Object,
    default: null,
  },
  address: {
    type: String,
    default: '',
  },
  addressSearch: {
    type: Boolean,
    default: false,
  },
  readonly: {
    type: Boolean,
    default: false,
  },
  compact: {
    type: Boolean,
    default: false,
  },
  compactActions: {
    type: Boolean,
    default: false,
  },
  simple: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['update:modelValue', 'update:confirmed', 'update:address']);
const mapElement = ref(null);
const addressSearchElement = ref(null);
const isPlacesReady = ref(false);
const isLocating = ref(false);
const locationError = ref('');
const mapError = ref('');
const searchError = ref('');
const latitude = ref('');
const longitude = ref('');
const coordinateError = ref('');

let map = null;
let marker = null;
let autocomplete = null;

const selectedPoint = computed(() => normalizeCoordinates(props.modelValue));

function normalizeCoordinates(value) {
  if (!value || value.lat === null || value.lat === undefined || value.lng === null || value.lng === undefined) {
    return null;
  }

  const lat = Number(value.lat);
  const lng = Number(value.lng);
  if (!Number.isFinite(lat) || lat < -90 || lat > 90 || !Number.isFinite(lng) || lng < -180 || lng > 180) {
    return null;
  }

  return { lat, lng };
}

function syncCoordinateInputs(value) {
  const point = normalizeCoordinates(value);
  latitude.value = point ? point.lat.toFixed(7) : '';
  longitude.value = point ? point.lng.toFixed(7) : '';
}

function syncMarker(value) {
  const point = normalizeCoordinates(value);
  if (!map) return;

  if (!point) {
    marker?.setMap(null);
    marker = null;
    return;
  }

  if (!marker) {
    marker = new window.google.maps.Marker({
      map,
      position: point,
      draggable: !props.readonly,
      title: 'Selected delivery point',
    });

    if (!props.readonly) {
      marker.addListener('dragend', (event) => {
        selectPoint({ lat: event.latLng.lat(), lng: event.latLng.lng() }, false);
      });
    }
    return;
  }

  marker.setPosition(point);
}

function selectPoint(value, recenter = true) {
  if (props.readonly) return;

  const normalizedPoint = normalizeCoordinates(value);
  if (!normalizedPoint) return;
  const point = {
    lat: Number(normalizedPoint.lat.toFixed(7)),
    lng: Number(normalizedPoint.lng.toFixed(7)),
  };

  syncCoordinateInputs(point);
  syncMarker(point);
  if (recenter && map) {
    map.setCenter(point);
    map.setZoom(Math.max(map.getZoom() || 0, 16));
  }

  emit('update:modelValue', point);
  emit('update:confirmed', false);
  locationError.value = '';
}

function updateManualAddress(event) {
  emit('update:address', event.target.value);
  emit('update:confirmed', false);
}

function handlePlacesError() {
  searchError.value = 'Google address search is unavailable. Check that Places API (New) is enabled for this key.';
  if (autocomplete?.value) {
    emit('update:address', autocomplete.value);
  }
  emit('update:confirmed', false);
  isPlacesReady.value = false;
  autocomplete?.remove();
  autocomplete = null;
}

function handleMapsAuthFailure() {
  mapError.value = 'Google Maps rejected the API key. Check billing, enabled APIs, and allowed website origins.';
  searchError.value = 'Google address search is unavailable until the Maps API key is corrected.';
}

async function selectAddress(event) {
  const prediction = event.placePrediction;
  if (!prediction) return;

  searchError.value = '';
  try {
    const place = prediction.toPlace();
    await place.fetchFields({ fields: ['formattedAddress', 'location'] });
    if (!place.location) {
      throw new Error('That result has no map location. Try another address.');
    }

    emit('update:address', place.formattedAddress || prediction.text.toString());
    selectPoint({ lat: place.location.lat(), lng: place.location.lng() });
    map?.setZoom(17);
  } catch (error) {
    searchError.value = error.message || 'Could not use that address. Please try another result.';
  }
}

function initializeAddressSearch(PlaceAutocompleteElement, center) {
  if (!addressSearchElement.value) return;

  autocomplete = new PlaceAutocompleteElement({
    includedRegionCodes: ['ng'],
    locationBias: {
      center,
      radius: 30000,
    },
  });
  autocomplete.placeholder = 'Search for a street, area, or landmark';
  autocomplete.description = 'Search for an address in Nigeria and select a result to place the map pin.';
  autocomplete.value = props.address;
  autocomplete.style.width = '100%';
  autocomplete.style.minHeight = '48px';
  autocomplete.addEventListener('gmp-select', selectAddress);
  autocomplete.addEventListener('gmp-error', handlePlacesError);
  autocomplete.addEventListener('input', () => {
    emit('update:address', autocomplete?.value || '');
    emit('update:confirmed', false);
  });
  addressSearchElement.value.replaceChildren(autocomplete);
  isPlacesReady.value = true;
}

function locateCurrentPosition() {
  if (!navigator.geolocation) {
    locationError.value = 'Location is unavailable on this device. Search for an address or enter the map pin another way.';
    return;
  }

  isLocating.value = true;
  locationError.value = '';

  navigator.geolocation.getCurrentPosition(
    ({ coords }) => {
      isLocating.value = false;
      selectPoint({ lat: coords.latitude, lng: coords.longitude });
    },
    (error) => {
      isLocating.value = false;
      locationError.value = error.code === 1
        ? 'Location permission was not granted. You can still search for an address.'
        : 'Could not get your location. Search for an address instead.';
    },
    { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
  );
}

function confirmPoint() {
  if (selectedPoint.value) {
    emit('update:confirmed', true);
  }
}

function zoomToCoordinates() {
  const latitudeInput = latitude.value.trim();
  const longitudeInput = longitude.value.trim();

  if (!latitudeInput || !longitudeInput) {
    coordinateError.value = 'Enter both latitude and longitude.';
    return;
  }

  const point = normalizeCoordinates({ lat: latitudeInput, lng: longitudeInput });
  if (!point) {
    coordinateError.value = 'Enter a valid latitude (-90 to 90) and longitude (-180 to 180).';
    return;
  }

  coordinateError.value = '';
  selectPoint(point);
}

function resetMapView() {
  syncCoordinateInputs(selectedPoint.value);
  coordinateError.value = '';

  const point = selectedPoint.value || normalizeCoordinates(props.center) || KEFFI_CENTER;
  if (map) {
    map.setCenter(point);
    map.setZoom(selectedPoint.value ? 16 : 13);
  }
}

watch(
  () => props.modelValue,
  (value) => {
    syncCoordinateInputs(value);
    syncMarker(value);
  },
  { deep: true },
);

watch(
  () => props.center,
  (value) => {
    const point = normalizeCoordinates(value);
    if (map && point && (props.readonly || !selectedPoint.value)) {
      map.setCenter(point);
      map.setZoom(props.readonly ? 15 : 14);
    }
  },
  { deep: true },
);

watch(
  () => props.address,
  (value) => {
    if (autocomplete && autocomplete.value !== value) {
      autocomplete.value = value || '';
    }
  },
);

onMounted(async () => {
  window.addEventListener('pikit-google-maps-auth-failure', handleMapsAuthFailure);
  syncCoordinateInputs(selectedPoint.value);
  const initialPoint = selectedPoint.value || normalizeCoordinates(props.center) || KEFFI_CENTER;

  try {
    const { Map } = await loadGoogleMaps();
    if (!mapElement.value) return;

    map = new Map(mapElement.value, {
      center: initialPoint,
      zoom: selectedPoint.value ? 16 : 13,
      mapTypeControl: true,
      mapTypeControlOptions: {
        style: window.google.maps.MapTypeControlStyle.DROPDOWN_MENU,
        mapTypeIds: ['roadmap', 'satellite', 'hybrid', 'terrain'],
      },
      streetViewControl: false,
      fullscreenControl: false,
      clickableIcons: false,
      gestureHandling: 'greedy',
    });

    if (!props.readonly) {
      map.addListener('click', (event) => {
        if (event.latLng) {
          selectPoint({ lat: event.latLng.lat(), lng: event.latLng.lng() });
        }
      });
    }

    if (selectedPoint.value) {
      syncMarker(selectedPoint.value);
    }

    await nextTick();

    if (props.addressSearch) {
      try {
        const { PlaceAutocompleteElement } = await loadGooglePlaces();
        initializeAddressSearch(PlaceAutocompleteElement, initialPoint);
      } catch (error) {
        searchError.value = error.message || 'Address search is unavailable. You can enter the address manually.';
      }
    }
  } catch (error) {
    mapError.value = error.message || 'Google Maps could not load. Check the map configuration and connection.';
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('pikit-google-maps-auth-failure', handleMapsAuthFailure);
  autocomplete?.removeEventListener('gmp-select', selectAddress);
  autocomplete?.removeEventListener('gmp-error', handlePlacesError);
  autocomplete?.remove();
  marker?.setMap(null);
  map = null;
  marker = null;
  autocomplete = null;
});
</script>

<template>
  <div class="space-y-3">
    <label v-if="addressSearch" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
      Search address
      <div
        ref="addressSearchElement"
        v-show="isPlacesReady"
        class="google-address-search mt-1.5 min-h-12 overflow-hidden rounded-xl border border-slate-300 bg-white px-2 dark:border-slate-700 dark:bg-slate-900"
      />
      <input
        v-if="!isPlacesReady"
        :value="address"
        type="text"
        autocomplete="street-address"
        placeholder="Street, area, or nearby landmark"
        class="mt-1.5 min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
        @input="updateManualAddress"
      >
    </label>

    <p v-if="searchError" class="text-xs font-medium text-amber-800 dark:text-amber-200" role="status">
      {{ searchError }}
    </p>

    <div
      ref="mapElement"
      class="w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800"
      :class="compact ? 'h-40' : 'h-64'"
      :aria-label="readonly ? 'Registered pickup location map' : 'Choose delivery location on Google Maps'"
      role="application"
    />
    <p v-if="mapError" class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" role="alert">
      {{ mapError }}
    </p>

    <div v-if="!readonly && !simple" class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-end">
      <label class="grid min-w-0 gap-1 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
        Latitude
        <input
          v-model="latitude"
          aria-label="Latitude"
          type="text"
          inputmode="decimal"
          autocomplete="off"
          placeholder="8.8471"
          class="min-h-11 min-w-0 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
        >
      </label>
      <label class="grid min-w-0 gap-1 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
        Longitude
        <input
          v-model="longitude"
          aria-label="Longitude"
          type="text"
          inputmode="decimal"
          autocomplete="off"
          placeholder="7.8731"
          class="min-h-11 min-w-0 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
        >
      </label>
      <div class="col-span-2 flex flex-wrap items-end gap-2 sm:col-span-1">
        <button
          type="button"
          class="min-h-11 flex-1 rounded-xl border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 sm:flex-none"
          @click="zoomToCoordinates"
        >
          Zoom to location
        </button>
        <button
          type="button"
          class="min-h-11 flex-1 rounded-xl border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 sm:flex-none"
          @click="resetMapView"
        >
          Reset view
        </button>
      </div>
    </div>
    <p v-if="!simple && coordinateError" class="text-xs font-medium text-rose-700 dark:text-rose-300" role="alert">
      {{ coordinateError }}
    </p>

    <div v-if="!readonly" class="flex flex-wrap items-center justify-between gap-2">
      <p class="text-xs text-slate-500 dark:text-slate-400">
        {{ addressSearch ? 'Move the pin to the exact entrance if needed.' : 'Tap the map or drag the marker to the exact delivery point.' }}
      </p>
      <button
        type="button"
        class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:cursor-wait disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
        :disabled="isLocating"
        @click="locateCurrentPosition"
      >
        <svg class="h-4 w-4 text-emerald-700 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 2v2m0 16v2m10-10h-2M4 12H2m16.364 6.364-1.414-1.414M7.05 7.05 5.636 5.636m12.728 0L16.95 7.05M7.05 16.95l-1.414 1.414M12 8a4 4 0 100 8 4 4 0 000-8z" />
        </svg>
        {{ isLocating ? 'Finding location...' : 'Use my location' }}
      </button>
    </div>

    <p v-if="selectedPoint && simple" class="text-xs text-slate-600 dark:text-slate-300" aria-live="polite">
      {{ confirmed ? 'Address pin confirmed.' : 'Pin placed. Confirm it to save this address.' }}
    </p>
    <p v-else-if="selectedPoint" class="text-xs text-slate-600 dark:text-slate-300" aria-live="polite">
      Map pin: {{ selectedPoint.lat.toFixed(6) }}, {{ selectedPoint.lng.toFixed(6) }}
    </p>

    <button
      v-if="!readonly"
      type="button"
      class="inline-flex min-h-12 items-center justify-center rounded-xl border px-4 py-2.5 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2 dark:focus:ring-offset-slate-900"
      :class="[
        compactActions ? 'w-auto' : 'w-full',
        simple
          ? confirmed
            ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
            : 'border-emerald-700 bg-white text-emerald-800 hover:bg-emerald-50 dark:border-emerald-500 dark:bg-slate-900 dark:text-emerald-300 dark:hover:bg-slate-800'
          : confirmed
            ? 'border-emerald-100 bg-emerald-100 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
            : 'border-emerald-700 bg-emerald-700 text-white hover:bg-emerald-800',
      ]"
      :disabled="!selectedPoint || confirmed"
      @click="confirmPoint"
    >
      {{ simple ? (confirmed ? 'Address pin confirmed' : 'Confirm address pin') : (confirmed ? 'Delivery pin confirmed' : 'Confirm delivery pin') }}
    </button>

    <p v-if="locationError" class="text-xs font-medium text-rose-700 dark:text-rose-300" role="alert">
      {{ locationError }}
    </p>
  </div>
</template>

<style>
.google-address-search gmp-place-autocomplete {
  width: 100%;
  min-height: 44px;
}

.google-address-search gmp-place-autocomplete::part(input) {
  min-height: 44px;
}
</style>
