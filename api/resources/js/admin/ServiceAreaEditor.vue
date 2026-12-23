<script setup>
import { allCountries } from 'country-region-data';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { loadGoogleMapsLibraries } from './googleMapsLoader';

const props = defineProps({
    areas: { type: Array, default: () => [] },
    mapCenter: { type: Array, default: null },
    saving: { type: Boolean, default: false },
});

const emit = defineEmits(['save']);
const mapElement = ref(null);
const mapError = ref('');
const mapReady = ref(false);
const areas = ref([]);
const areaName = ref('');
const countries = allCountries
    .map(([countryName, countryShortCode, regions]) => ({
        countryName,
        countryShortCode,
        regions: regions.map(([name, shortCode]) => ({ name, shortCode })),
    }))
    .sort((left, right) => left.countryName.localeCompare(right.countryName));
const selectedCountryCode = ref(countries.find(country => country.countryShortCode === 'NG')?.countryShortCode || '');
const selectedRegionName = ref('');
const points = ref([]);
const isDrawing = ref(false);
const formError = ref('');
const stateSearchError = ref('');
const isSearchingState = ref(false);
const latitude = ref('');
const longitude = ref('');
const coordinateError = ref('');
const selectedCountry = computed(() => countries.find(country => country.countryShortCode === selectedCountryCode.value) || null);
const availableRegions = computed(() => selectedCountry.value?.regions || []);
let map = null;
let areaPolygons = [];
let draftMarkers = [];
let draftShape = null;
let coordinateMarker = null;
let infoWindow = null;
let mapClickListener = null;
let mounted = false;
let initializing = false;

function copyAreas(value) {
    return (value || []).map(area => ({
        name: area.name,
        coordinates: area.coordinates.map(point => [Number(point[0]), Number(point[1])]),
    }));
}

function drawAreas() {
    areaPolygons.forEach(polygon => polygon.setMap(null));
    areaPolygons = [];
    if (!map) return;

    areas.value.forEach(area => {
        const path = area.coordinates.map(([lat, lng]) => ({ lat, lng }));
        const polygon = new window.google.maps.Polygon({
            map,
            paths: path,
            clickable: false,
            strokeColor: '#16a875',
            strokeOpacity: 0.9,
            strokeWeight: 2,
            fillColor: '#16a875',
            fillOpacity: 0.16,
        });
        areaPolygons.push(polygon);
    });
}

function drawDraft() {
    draftMarkers.forEach(marker => marker.setMap(null));
    draftMarkers = [];
    draftShape?.setMap(null);
    draftShape = null;
    if (!map) return;

    points.value.forEach(([lat, lng]) => {
        draftMarkers.push(new window.google.maps.Marker({
            map,
            position: { lat, lng },
            clickable: false,
            icon: {
                path: window.google.maps.SymbolPath.CIRCLE,
                scale: 5,
                fillColor: '#f0a83a',
                fillOpacity: 1,
                strokeColor: '#ffffff',
                strokeWeight: 2,
            },
        }));
    });

    if (points.value.length > 1) {
        const path = points.value.map(([lat, lng]) => ({ lat, lng }));
        const shapeOptions = {
            map,
            clickable: false,
            strokeColor: '#f0a83a',
            strokeOpacity: 0.9,
            strokeWeight: 2,
        };
        draftShape = points.value.length > 2
            ? new window.google.maps.Polygon({
                ...shapeOptions,
                paths: path,
                fillColor: '#f0a83a',
                fillOpacity: 0.12,
            })
            : new window.google.maps.Polyline({ ...shapeOptions, path });
    }
}

function beginDrawing() {
    if (!mapReady.value) {
        formError.value = 'Wait for the Google map to load before drawing an area.';
        return;
    }

    if (!areaName.value.trim()) {
        formError.value = 'Enter a name for this service area first.';
        return;
    }

    formError.value = '';
    points.value = [];
    isDrawing.value = true;
    drawDraft();
}

function finishDrawing() {
    const distinctPoints = new Set(points.value.map(point => point.map(value => value.toFixed(7)).join(',')));
    if (distinctPoints.size < 3) {
        formError.value = 'Add at least three different points to finish the boundary.';
        return;
    }

    areas.value.push({
        name: areaName.value.trim(),
        coordinates: points.value.map(point => [...point]),
    });
    areaName.value = '';
    points.value = [];
    isDrawing.value = false;
    formError.value = '';
    drawAreas();
    drawDraft();
}

function cancelDrawing() {
    isDrawing.value = false;
    areaName.value = '';
    points.value = [];
    formError.value = '';
    drawDraft();
}

function redrawArea(index) {
    const [area] = areas.value.splice(index, 1);
    areaName.value = area.name;
    points.value = copyAreas([area])[0].coordinates;
    isDrawing.value = true;
    formError.value = '';
    drawAreas();
    drawDraft();
}

function removeArea(index) {
    areas.value.splice(index, 1);
    drawAreas();
}

function handleMapClick(event) {
    if (!isDrawing.value || !event.latLng) return;
    points.value.push([
        Number(event.latLng.lat().toFixed(7)),
        Number(event.latLng.lng().toFixed(7)),
    ]);
    formError.value = '';
    drawDraft();
}

function saveAreas() {
    if (isDrawing.value) {
        formError.value = 'Finish or cancel the boundary before saving.';
        return;
    }

    emit('save', copyAreas(areas.value));
}

function zoomToCoordinates() {
    const latitudeInput = String(latitude.value).trim();
    const longitudeInput = String(longitude.value).trim();

    if (latitudeInput === '' || longitudeInput === '') {
        coordinateError.value = 'Enter both latitude and longitude.';
        return;
    }

    const lat = Number(latitudeInput);
    const lng = Number(longitudeInput);

    if (!Number.isFinite(lat) || lat < -90 || lat > 90 || !Number.isFinite(lng) || lng < -180 || lng > 180) {
        coordinateError.value = 'Enter a valid latitude (-90 to 90) and longitude (-180 to 180).';
        return;
    }

    coordinateError.value = '';
    if (!map) {
        coordinateError.value = 'Google map is not ready yet.';
        return;
    }

    coordinateMarker?.setMap(null);
    coordinateMarker = new window.google.maps.Marker({
        map,
        position: { lat, lng },
        title: 'Selected location',
        icon: {
            path: window.google.maps.SymbolPath.CIRCLE,
            scale: 8,
            color: '#1685ff',
            fillColor: '#1685ff',
            fillOpacity: 1,
            strokeColor: '#ffffff',
            strokeWeight: 2,
        },
    });
    infoWindow?.setContent(document.createTextNode('Selected location'));
    infoWindow?.open({ map, anchor: coordinateMarker });
    map.setCenter({ lat, lng });
    map.setZoom(17);
}

function handleCountryChange() {
    selectedRegionName.value = '';
    stateSearchError.value = '';
}

async function zoomToSelectedRegion() {
    stateSearchError.value = '';

    if (!selectedCountry.value) {
        stateSearchError.value = 'Select a country.';
        return;
    }

    const region = availableRegions.value.find(item => item.name === selectedRegionName.value);
    if (!region) {
        stateSearchError.value = 'Select a state, province, or region.';
        return;
    }

    if (!mapReady.value || !map) {
        stateSearchError.value = 'Google map is not ready yet.';
        return;
    }

    if (isDrawing.value) {
        stateSearchError.value = 'Finish or cancel the current boundary before searching for another state.';
        return;
    }

    isSearchingState.value = true;

    try {
        const geocoder = new window.google.maps.Geocoder();
        const { results } = await geocoder.geocode({
            address: `${region.name}, ${selectedCountry.value.countryName}`,
            componentRestrictions: { country: selectedCountry.value.countryShortCode.toLowerCase() },
        });
        const stateResult = results.find(result => result.types.includes('administrative_area_level_1'));

        if (!stateResult) {
            stateSearchError.value = 'Google Maps could not find that region in the selected country.';
            return;
        }

        const resultCountry = stateResult.address_components.find(component => component.types.includes('country'));
        if (resultCountry?.short_name?.toUpperCase() !== selectedCountry.value.countryShortCode) {
            stateSearchError.value = 'Google Maps returned a region outside the selected country.';
            return;
        }

        const viewport = stateResult.geometry?.viewport || stateResult.geometry?.bounds;
        if (!viewport) {
            stateSearchError.value = 'Google Maps did not return a map boundary for that state.';
            return;
        }

        coordinateMarker?.setMap(null);
        coordinateMarker = null;
        infoWindow?.close();
        latitude.value = '';
        longitude.value = '';
        coordinateError.value = '';
        map.fitBounds(viewport, 24);
    } catch (error) {
        const status = String(typeof error === 'string' ? error : error?.message || '');
        if (status.includes('REQUEST_DENIED')) {
            stateSearchError.value = 'State search was denied. Enable the Geocoding API and allow it for the browser key.';
        } else if (status.includes('OVER_QUERY_LIMIT') || status.includes('OVER_DAILY_LIMIT')) {
            stateSearchError.value = 'State search is temporarily over its Google Maps usage limit. Try again later.';
        } else if (status.includes('ZERO_RESULTS')) {
            stateSearchError.value = 'Google Maps could not find that region in the selected country.';
        } else {
            stateSearchError.value = 'Region search failed. Check your connection and try again.';
        }
    } finally {
        isSearchingState.value = false;
    }
}

function resetMapView() {
    if (!map) return;
    coordinateMarker?.setMap(null);
    coordinateMarker = null;
    infoWindow?.close();
    latitude.value = '';
    longitude.value = '';
    coordinateError.value = '';

    if (areas.value.length) {
        const bounds = new window.google.maps.LatLngBounds();
        areas.value.forEach(area => {
            area.coordinates.forEach(([lat, lng]) => bounds.extend({ lat, lng }));
        });
        map.fitBounds(bounds, 24);
        return;
    }

    const center = Array.isArray(props.mapCenter) && props.mapCenter.length === 2
        ? { lat: Number(props.mapCenter[0]), lng: Number(props.mapCenter[1]) }
        : { lat: 0, lng: 0 };
    map.setCenter(center);
    map.setZoom(center.lat === 0 && center.lng === 0 ? 2 : 12);
}

watch(() => props.areas, value => {
    areas.value = copyAreas(value);
    drawAreas();
}, { deep: true, immediate: true });

function handleAuthenticationFailure() {
    mapError.value = 'Google Maps rejected the browser key. Check billing, enabled APIs, and allowed website origins.';
    mapReady.value = false;
}

async function initializeMap() {
    if (map || initializing || !mapElement.value) return;

    const center = Array.isArray(props.mapCenter) && props.mapCenter.length === 2
        ? { lat: Number(props.mapCenter[0]), lng: Number(props.mapCenter[1]) }
        : { lat: 0, lng: 0 };

    initializing = true;
    mapError.value = '';
    window.removeEventListener('pikit-google-maps-auth-failure', handleAuthenticationFailure);
    window.addEventListener('pikit-google-maps-auth-failure', handleAuthenticationFailure);
    try {
        const { maps } = await loadGoogleMapsLibraries(['maps']);
        if (!mounted || !mapElement.value) return;

        map = new maps.Map(mapElement.value, {
            center,
            zoom: center.lat === 0 && center.lng === 0 ? 2 : 12,
            mapTypeControl: true,
            mapTypeControlOptions: {
                style: window.google.maps.MapTypeControlStyle.DROPDOWN_MENU,
                mapTypeIds: ['roadmap', 'satellite', 'hybrid', 'terrain'],
            },
            streetViewControl: false,
            fullscreenControl: false,
            clickableIcons: false,
        });
        infoWindow = new maps.InfoWindow();
        mapClickListener = map.addListener('click', handleMapClick);
        mapReady.value = true;
        drawAreas();
        if (areas.value.length) resetMapView();
    } catch (error) {
        mapError.value = error instanceof Error ? error.message : 'Google Maps could not be loaded.';
        mapClickListener?.remove();
        areaPolygons.forEach(polygon => polygon.setMap(null));
        draftMarkers.forEach(marker => marker.setMap(null));
        draftShape?.setMap(null);
        coordinateMarker?.setMap(null);
        infoWindow?.close();
        map = null;
        mapClickListener = null;
        areaPolygons = [];
        draftMarkers = [];
        draftShape = null;
        coordinateMarker = null;
        infoWindow = null;
        mapReady.value = false;
    } finally {
        initializing = false;
    }
}

onMounted(() => {
    mounted = true;
    initializeMap();
});

onBeforeUnmount(() => {
    mounted = false;
    window.removeEventListener('pikit-google-maps-auth-failure', handleAuthenticationFailure);
    mapClickListener?.remove();
    areaPolygons.forEach(polygon => polygon.setMap(null));
    draftMarkers.forEach(marker => marker.setMap(null));
    draftShape?.setMap(null);
    coordinateMarker?.setMap(null);
    infoWindow?.close();
    map = null;
    mapReady.value = false;
});
</script>

<template>
    <section class="page-stack">
        <div class="page-heading-row">
            <div>
                <p class="admin-kicker">Destination coverage</p>
                <h1>Service areas</h1>
                <p class="admin-muted">Draw the approved delivery boundaries. Pins on a boundary count as inside; quotes outside all areas are rejected.</p>
            </div>
        </div>

        <div class="service-area-layout">
            <article class="admin-card service-area-map-card">
                <div class="section-heading">
                    <div>
                        <h2>{{ isDrawing ? 'Draw boundary' : 'Coverage map' }}</h2>
                        <p class="admin-muted">{{ isDrawing ? 'Click the map to add boundary points.' : 'Existing boundaries are shown in green.' }}</p>
                    </div>
                    <span v-if="isDrawing" class="admin-badge admin-badge-warning">{{ points.length }} points</span>
                </div>
                <form class="map-state-search" @submit.prevent="zoomToSelectedRegion">
                    <label class="modal-field">
                        <span class="field-label">Country</span>
                        <select v-model="selectedCountryCode" class="admin-input" :disabled="isDrawing || isSearchingState" @change="handleCountryChange">
                            <option v-for="country in countries" :key="country.countryShortCode" :value="country.countryShortCode">
                                {{ country.countryName }}
                            </option>
                        </select>
                    </label>
                    <label class="modal-field">
                        <span class="field-label">State / province / region</span>
                        <select v-model="selectedRegionName" class="admin-input" :disabled="!availableRegions.length || isDrawing || isSearchingState">
                            <option value="">Select a region</option>
                            <option v-for="region in availableRegions" :key="region.shortCode || region.name" :value="region.name">
                                {{ region.name }}
                            </option>
                        </select>
                    </label>
                    <button class="admin-button" type="submit" :disabled="!mapReady || !selectedRegionName || isDrawing || isSearchingState">
                        {{ isSearchingState ? 'Searching…' : 'Zoom to region' }}
                    </button>
                </form>
                <p v-if="stateSearchError" class="error-banner service-area-error" role="alert">{{ stateSearchError }}</p>
                <p v-if="!availableRegions.length" class="admin-muted service-area-state-hint">No state or region options are listed for this country. You can still zoom by coordinates.</p>
                <p v-else class="admin-muted service-area-state-hint">After zooming in, draw only the approved delivery boundary inside the selected region.</p>
                <form class="map-location-search" @submit.prevent="zoomToCoordinates">
                    <label class="modal-field">
                        <span class="field-label">Latitude</span>
                        <input v-model="latitude" class="admin-input" type="number" min="-90" max="90" step="any" inputmode="decimal" placeholder="8.8471">
                    </label>
                    <label class="modal-field">
                        <span class="field-label">Longitude</span>
                        <input v-model="longitude" class="admin-input" type="number" min="-180" max="180" step="any" inputmode="decimal" placeholder="7.8735">
                    </label>
                    <button class="admin-button" type="submit">Zoom to location</button>
                    <button class="admin-button" type="button" @click="resetMapView">Reset view</button>
                </form>
                <p v-if="coordinateError" class="error-banner service-area-error" role="alert">{{ coordinateError }}</p>
                <p class="admin-muted service-area-coordinate-hint">Enter a house’s GPS coordinates to zoom in. No address geocoder is used; Google Maps may incur usage charges.</p>
                <div ref="mapElement" class="service-area-map" :class="{ 'service-area-map-drawing': isDrawing }" aria-label="Map for drawing delivery area boundaries"></div>
                <p v-if="mapError" class="error-banner service-area-error" role="alert">{{ mapError }} <button class="text-link" type="button" @click="initializeMap">Retry map</button></p>
                <div v-if="isDrawing" class="service-area-drawing-actions">
                    <button class="admin-button admin-button-primary" :disabled="points.length < 3" @click="finishDrawing">Finish boundary</button>
                    <button class="admin-button" @click="cancelDrawing">Cancel</button>
                </div>
                <p class="admin-muted service-area-map-hint">Click at least three points around an area. The boundary closes between the last point and the first.</p>
            </article>

            <article class="admin-card service-area-list-card">
                <div class="section-heading">
                    <div><h2>Configured areas</h2><p class="admin-muted">{{ areas.length }} {{ areas.length === 1 ? 'area' : 'areas' }} configured</p></div>
                </div>

                <div v-if="!areas.length" class="service-area-empty">
                    <strong>No service areas configured</strong>
                    <p class="admin-muted">Customer quotes and new delivery requests remain unavailable until an area is saved.</p>
                </div>
                <ul v-else class="service-area-list">
                    <li v-for="(area, index) in areas" :key="`${area.name}-${index}`">
                        <div>
                            <strong>{{ area.name }}</strong>
                            <small>{{ area.coordinates.length }} boundary points</small>
                        </div>
                        <div class="service-area-row-actions">
                            <button class="table-action" :disabled="isDrawing" @click="redrawArea(index)">Redraw</button>
                            <button class="table-action service-area-remove" :disabled="isDrawing" @click="removeArea(index)">Remove</button>
                        </div>
                    </li>
                </ul>

                <form class="service-area-form" @submit.prevent="beginDrawing">
                    <label class="modal-field">
                        <span class="field-label">New area name</span>
                        <input v-model="areaName" class="admin-input" type="text" maxlength="80" :disabled="isDrawing" placeholder="e.g. Central Keffi">
                    </label>
                    <button v-if="!isDrawing" class="admin-button" type="submit" :disabled="!mapReady">＋ Draw new area</button>
                </form>

                <p v-if="formError" class="error-banner service-area-error" role="alert">{{ formError }}</p>
                <button class="admin-button admin-button-primary service-area-save" :disabled="saving || isDrawing" @click="saveAreas">
                    {{ saving ? 'Saving…' : 'Save service areas' }}
                </button>
            </article>
        </div>
    </section>
</template>

<style scoped>
.service-area-layout { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(18rem, .75fr); gap: 1rem; }
.service-area-map-card, .service-area-list-card { min-width: 0; padding: 1.2rem; }
.service-area-map { width: 100%; min-height: 34rem; overflow: hidden; border: 1px solid var(--admin-border); border-radius: .75rem; background: var(--admin-bg); }
.service-area-map-drawing { cursor: crosshair; }
.map-state-search { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; align-items: flex-end; gap: .55rem; margin-bottom: .35rem; }
.map-state-search .modal-field { display: grid; gap: .35rem; }
.map-state-search .field-label { font-size: .68rem; }
.map-state-search .admin-input { min-height: 2.45rem; }
.service-area-state-hint { margin: 0 0 .65rem; font-size: .7rem; }
.service-area-map-hint { margin: .7rem 0 0; font-size: .73rem; }
.map-location-search { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .55rem; margin-bottom: .65rem; }
.map-location-search .modal-field { display: grid; width: min(100%, 10rem); gap: .35rem; }
.map-location-search .field-label { font-size: .68rem; }
.map-location-search .admin-input { min-height: 2.45rem; }
.service-area-coordinate-hint { margin: 0 0 .65rem; font-size: .7rem; }
.service-area-drawing-actions { display: flex; gap: .55rem; margin-top: .8rem; }
.service-area-list { display: grid; gap: .55rem; margin: 0; padding: 0; list-style: none; }
.service-area-list li { display: flex; align-items: center; justify-content: space-between; gap: .7rem; border: 1px solid var(--admin-border); border-radius: .65rem; padding: .7rem; }
.service-area-list li strong, .service-area-list li small { display: block; }
.service-area-list li strong { font-size: .82rem; }
.service-area-list li small { margin-top: .2rem; color: var(--admin-muted); font-size: .68rem; }
.service-area-row-actions { display: flex; align-items: center; gap: .55rem; }
.service-area-row-actions button { padding: 0; }
.service-area-remove { color: var(--admin-danger); }
.service-area-empty { border: 1px dashed var(--admin-border); border-radius: .65rem; padding: 1rem; }
.service-area-empty strong { font-size: .82rem; }
.service-area-empty p { margin: .35rem 0 0; font-size: .72rem; line-height: 1.5; }
.service-area-form { display: grid; gap: .7rem; margin-top: 1rem; }
.service-area-form .modal-field { display: grid; gap: .5rem; }
.service-area-error { margin: .8rem 0 0; }
.service-area-save { width: 100%; margin-top: .8rem; }
@media (max-width: 1050px) {
    .service-area-layout { grid-template-columns: 1fr; }
    .service-area-map { min-height: 28rem; }
}
@media (max-width: 520px) {
    .map-state-search { grid-template-columns: 1fr; }
    .map-state-search .admin-button { width: 100%; }
    .map-location-search .modal-field { flex: 1 1 calc(50% - .55rem); }
    .map-location-search .admin-button { flex: 1 1 auto; }
}
</style>
