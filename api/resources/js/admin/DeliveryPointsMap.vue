<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { loadGoogleMapsLibraries } from './googleMapsLoader';

const props = defineProps({
    title: { type: String, default: 'Delivery points' },
    description: { type: String, default: '' },
    points: { type: Array, default: () => [] },
    referencePoints: { type: Array, default: () => [] },
    emptyMessage: { type: String, default: 'No saved map coordinates are available.' },
    compact: { type: Boolean, default: false },
    editable: { type: Boolean, default: false },
    draggablePoints: { type: Boolean, default: false },
    draggablePointId: { type: [String, Number], default: '' },
    preferMapCenter: { type: Boolean, default: false },
    editablePoint: { type: Object, default: null },
    mapCenter: { type: Array, default: () => [] },
});

const emit = defineEmits(['point-change']);
const mapElement = ref(null);
const mapError = ref('');

function normalizePoint(point) {
    if (!point) return null;

    const lat = point.lat === null || point.lat === undefined || point.lat === '' ? NaN : Number(point.lat);
    const lng = point.lng === null || point.lng === undefined || point.lng === '' ? NaN : Number(point.lng);

    if (!Number.isFinite(lat) || lat < -90 || lat > 90 || !Number.isFinite(lng) || lng < -180 || lng > 180) {
        return null;
    }

    return {
        ...point,
        lat,
        lng,
        name: String(point.name || point.address_text || 'Unnamed delivery point'),
    };
}

function pointSubtitle(point) {
    if (point.subtitle) return String(point.subtitle);
    return [point.address_text, point.city, point.state]
        .filter(value => value !== null && value !== undefined && String(value).trim() !== '')
        .map(value => String(value).trim())
        .join(' · ');
}

function pointIdentity(point, index) {
    const name = String(point.name || '').trim().toLowerCase();
    if (name) return `name:${name}`;
    if (point.color_key !== null && point.color_key !== undefined) return String(point.color_key);
    if (point.id !== null && point.id !== undefined) return `id:${point.id}`;
    return `${pointSubtitle(point)}|${index}`;
}

const markerPalette = [
    '#d73027',
    '#4575b4',
    '#1a9850',
    '#984ea3',
    '#fdae61',
    '#00a6ca',
    '#e7298a',
    '#66a61e',
    '#a6761d',
    '#1b9e77',
    '#7570b3',
    '#e6ab02',
];

function hashIndex(value) {
    let hash = 0;
    for (const character of value) hash = (hash * 31 + character.charCodeAt(0)) >>> 0;
    return hash % markerPalette.length;
}

function colorPoints(points) {
    const identities = points.map((point, index) => ({
        identity: pointIdentity(point, index),
        point,
    }));
    const usedColors = new Set();
    const colorsByIdentity = new Map();

    identities
        .slice()
        .sort((left, right) => left.identity.localeCompare(right.identity))
        .forEach(({ identity }) => {
            const firstColorIndex = hashIndex(identity);
            let color = '';
            for (let offset = 0; offset < markerPalette.length; offset += 1) {
                const colorIndex = (firstColorIndex + offset) % markerPalette.length;
                if (!usedColors.has(markerPalette[colorIndex])) {
                    color = markerPalette[colorIndex];
                    break;
                }
            }
            if (!color) {
                let hue = hashIndex(identity) * 30;
                color = `hsl(${hue}, 72%, 40%)`;
                while (usedColors.has(color)) {
                    hue = (hue + 137) % 360;
                    color = `hsl(${hue}, 72%, 40%)`;
                }
            }
            usedColors.add(color);
            colorsByIdentity.set(identity, color);
        });

    return identities.map(({ identity, point }) => ({
        ...point,
        markerColor: colorsByIdentity.get(identity) || markerPalette[hashIndex(identity)],
        markerIdentity: identity,
    }));
}

function normalizeCenter(center) {
    if (!Array.isArray(center) || center.length < 2) return null;
    const lat = Number(center[0]);
    const lng = Number(center[1]);
    if (!Number.isFinite(lat) || lat < -90 || lat > 90 || !Number.isFinite(lng) || lng < -180 || lng > 180) {
        return null;
    }
    return [lat, lng];
}

const mappedPoints = computed(() => props.points.map(normalizePoint).filter(Boolean));
const coloredMappedPoints = computed(() => colorPoints(mappedPoints.value));
const referenceMappedPoints = computed(() => props.referencePoints
    .map(normalizePoint)
    .filter(Boolean)
    .map(point => ({ ...point, isReferencePoint: true })));
const pointsWithoutCoordinates = computed(() => props.points
    .filter(point => !normalizePoint(point))
    .map(point => String(point.name || point.address_text || 'Unnamed delivery point')));
const editablePoint = computed(() => props.editable ? normalizePoint(props.editablePoint) : null);
const editableMapCenter = computed(() => normalizeCenter(props.mapCenter));
const displayedPoints = computed(() => props.editable
    ? colorPoints([...(editablePoint.value ? [editablePoint.value] : []), ...referenceMappedPoints.value])
    : coloredMappedPoints.value);
const hasMap = computed(() => displayedPoints.value.length > 0
    || (props.editable && Boolean(editablePoint.value || editableMapCenter.value)));

let map = null;
let infoWindow = null;
let markers = [];
let mapClickListener = null;
let mounted = false;
let initializing = false;

function textNode(tagName, text) {
    const node = document.createElement(tagName);
    node.textContent = text;
    return node;
}

function markerIcon(point) {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="26" height="34" viewBox="0 0 26 34"><path d="M13 1C6.4 1 1 6.4 1 13c0 8.3 12 20 12 20s12-11.7 12-20C25 6.4 19.6 1 13 1Z" fill="${point.markerColor}" stroke="#fff" stroke-width="2"/><circle cx="13" cy="13" r="4" fill="#fff"/></svg>`;

    return {
        url: `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`,
        scaledSize: new window.google.maps.Size(26, 34),
        anchor: new window.google.maps.Point(13, 32),
    };
}

function markerPopup(point) {
    const popup = document.createElement('div');
    popup.appendChild(textNode('strong', point.name));
    const subtitle = pointSubtitle(point);
    if (subtitle) popup.appendChild(textNode('div', subtitle));
    if (point.is_active !== undefined && point.is_active !== null) {
        popup.appendChild(textNode('div', point.is_active === false || point.is_active === 0 ? 'Inactive' : 'Active'));
    }

    return popup;
}

function emitPointChange(lat, lng, point = null) {
    const change = {
        lat: Number(lat.toFixed(7)),
        lng: Number(lng.toFixed(7)),
    };
    if (props.draggablePoints && point?.id !== null && point?.id !== undefined) {
        change.id = point.id;
    }
    emit('point-change', change);
}

function drawMarkers(preserveViewport = false) {
    if (!map || !infoWindow) return;

    markers.forEach(marker => marker.setMap(null));
    markers = [];
    const focusedPoint = props.draggablePoints && props.draggablePointId !== ''
        ? displayedPoints.value.find(point => String(point.id) === String(props.draggablePointId))
        : null;
    displayedPoints.value.forEach(point => {
        const isInactive = point.is_active === false || point.is_active === 0;
        const isFocusedPoint = focusedPoint && String(point.id) === String(props.draggablePointId);
        const canDrag = !point.isReferencePoint && (props.editable || isFocusedPoint);
        const marker = new window.google.maps.Marker({
            map,
            position: { lat: point.lat, lng: point.lng },
            draggable: canDrag,
            icon: markerIcon(point),
            opacity: isInactive ? 0.55 : 1,
            title: point.name,
            zIndex: isFocusedPoint ? 1000 : undefined,
        });
        if (canDrag) {
            marker.addListener('dragend', event => {
                emitPointChange(event.latLng.lat(), event.latLng.lng(), point);
            });
        }
        marker.addListener('click', () => {
            infoWindow.setContent(markerPopup(point));
            infoWindow.open({ map, anchor: marker });
        });
        markers.push(marker);
    });

    if (props.editable) {
        if (props.preferMapCenter && editableMapCenter.value) {
            map.setCenter({ lat: editableMapCenter.value[0], lng: editableMapCenter.value[1] });
            map.setZoom(15);
        } else {
            const point = editablePoint.value || displayedPoints.value[0];
            if (point) {
                map.setCenter({ lat: point.lat, lng: point.lng });
                map.setZoom(15);
            }
        }
        return;
    }

    if (props.draggablePoints) {
        if (focusedPoint) {
            map.setCenter({ lat: focusedPoint.lat, lng: focusedPoint.lng });
            map.setZoom(16);
        }
        return;
    }

    if (preserveViewport) return;

    if (displayedPoints.value.length === 1) {
        const [point] = displayedPoints.value;
        map.setCenter({ lat: point.lat, lng: point.lng });
        map.setZoom(15);
        return;
    }

    if (displayedPoints.value.length > 1) {
        const bounds = new window.google.maps.LatLngBounds();
        displayedPoints.value.forEach(point => bounds.extend({ lat: point.lat, lng: point.lng }));
        map.fitBounds(bounds, 32);
        window.google.maps.event.addListenerOnce(map, 'bounds_changed', () => {
            if (map && map.getZoom() > 14) map.setZoom(14);
        });
    }
}

function placeEditablePoint(event) {
    if (props.editable && event.latLng) emitPointChange(event.latLng.lat(), event.latLng.lng());
}

function handleAuthenticationFailure() {
    mapError.value = 'Google Maps rejected the browser key. Check billing, enabled APIs, and allowed website origins.';
}

async function initializeMap() {
    if (map || initializing || !mapElement.value || !hasMap.value) return;

    const preferredCenter = props.editable && props.preferMapCenter ? editableMapCenter.value : null;
    const firstPoint = props.editable ? editablePoint.value || displayedPoints.value[0] : displayedPoints.value[0];
    const center = preferredCenter
        ? { lat: preferredCenter[0], lng: preferredCenter[1] }
        : firstPoint
        ? { lat: firstPoint.lat, lng: firstPoint.lng }
        : editableMapCenter.value
            ? { lat: editableMapCenter.value[0], lng: editableMapCenter.value[1] }
            : null;
    if (!center) return;

    initializing = true;
    mapError.value = '';
    window.removeEventListener('pikit-google-maps-auth-failure', handleAuthenticationFailure);
    window.addEventListener('pikit-google-maps-auth-failure', handleAuthenticationFailure);
    try {
        const { maps } = await loadGoogleMapsLibraries(['maps']);
        if (!mounted || !mapElement.value) return;

        map = new maps.Map(mapElement.value, {
            center,
            zoom: 15,
            scrollwheel: false,
            streetViewControl: false,
            fullscreenControl: false,
            mapTypeControl: true,
            mapTypeControlOptions: {
                style: window.google.maps.MapTypeControlStyle.DROPDOWN_MENU,
                mapTypeIds: ['roadmap', 'satellite', 'hybrid', 'terrain'],
            },
            clickableIcons: false,
        });
        infoWindow = new maps.InfoWindow();
        mapClickListener = map.addListener('click', placeEditablePoint);
        drawMarkers();
        await nextTick();
    } catch (error) {
        mapError.value = error instanceof Error ? error.message : 'Google Maps could not be loaded.';
        mapClickListener?.remove();
        markers.forEach(marker => marker.setMap(null));
        infoWindow?.close();
        map = null;
        mapClickListener = null;
        markers = [];
        infoWindow = null;
    } finally {
        initializing = false;
    }
}

watch(() => [props.points, props.referencePoints, props.editable, props.draggablePoints, props.draggablePointId, props.preferMapCenter, props.editablePoint, props.mapCenter], async () => {
    if (!map && hasMap.value) {
        await nextTick();
        initializeMap();
        return;
    }
    drawMarkers(props.draggablePoints);
}, { deep: true });

onMounted(() => {
    mounted = true;
    initializeMap();
});

onBeforeUnmount(() => {
    mounted = false;
    window.removeEventListener('pikit-google-maps-auth-failure', handleAuthenticationFailure);
    mapClickListener?.remove();
    markers.forEach(marker => marker.setMap(null));
    infoWindow?.close();
    map = null;
    infoWindow = null;
    markers = [];
    mapClickListener = null;
});
</script>

<template>
    <section class="admin-card delivery-points-card">
        <div class="section-heading">
            <div>
                <h2>{{ title }}</h2>
                <p v-if="description" class="admin-muted">{{ description }}</p>
            </div>
            <div class="delivery-points-header-actions">
                <slot name="actions"></slot>
                <span v-if="displayedPoints.length" class="admin-badge admin-badge-success">
                    {{ displayedPoints.length }} mapped
                </span>
                <span v-else-if="editable" class="admin-badge">Pin not set</span>
            </div>
        </div>

        <div v-if="hasMap" ref="mapElement" class="delivery-points-map" :class="{ 'delivery-points-map-compact': compact, 'delivery-points-map-editable': editable }" :role="editable || draggablePoints ? 'region' : 'img'" :aria-label="editable ? `${title}. Click to place or drag the pin.` : (draggablePoints ? `${title}. Select a depot to focus its pin before editing.` : `${title} with named map markers`)"></div>
        <div v-else class="delivery-points-map-empty">
            <strong>{{ editable ? 'Map starting point unavailable' : 'Map location unavailable' }}</strong>
            <p>{{ editable ? 'Enter valid latitude and longitude above, or save a depot with coordinates to use as a map starting point.' : emptyMessage }}</p>
        </div>

        <slot name="notice"></slot>
        <p v-if="editable" class="delivery-points-map-hint">Click the map to place the pin, then drag it to refine the location. Coordinates are saved only when you submit this form.</p>
        <p v-else-if="draggablePoints" class="delivery-points-map-hint">Select a depot to zoom in; only its pin can be moved. Drag it to stage the new coordinates, then choose Save locations to confirm.</p>
        <button v-if="mapError" class="admin-button delivery-points-map-retry" type="button" @click="initializeMap">Retry map</button>
        <ul v-if="!editable && coloredMappedPoints.length" class="delivery-points-legend" aria-label="Map location colors">
            <li v-for="point in coloredMappedPoints" :key="point.markerIdentity">
                <span class="delivery-points-legend-dot" :style="{ '--marker-color': point.markerColor }"></span>
                <span>{{ point.name }}</span>
            </li>
        </ul>
        <p v-if="mapError" class="delivery-points-map-error" role="alert">{{ mapError }}</p>
        <p v-if="!editable && pointsWithoutCoordinates.length" class="delivery-points-map-warning">
            <strong>Not shown on map:</strong> {{ pointsWithoutCoordinates.join(', ') }}. Add valid coordinates to each point to map it.
        </p>
    </section>
</template>

<style scoped>
.delivery-points-card { min-width: 0; padding: 1.1rem; }
.delivery-points-header-actions { display: flex; align-items: center; justify-content: flex-end; gap: .55rem; flex-wrap: wrap; }
.delivery-points-map-actions { display: flex; align-items: center; justify-content: flex-end; gap: .45rem; flex-wrap: wrap; }
.delivery-points-map { height: 20rem; overflow: hidden; border: 1px solid var(--admin-border); border-radius: .7rem; background: var(--admin-bg); }
.delivery-points-map-compact { height: 13rem; }
.delivery-points-map-editable { cursor: crosshair; }
.delivery-points-map-empty { border: 1px dashed var(--admin-border); border-radius: .7rem; padding: 1rem; }
.delivery-points-map-empty strong { font-size: .84rem; }
.delivery-points-map-empty p { margin: .35rem 0 0; font-size: .75rem; line-height: 1.5; color: var(--admin-muted); }
.delivery-points-map-hint,.delivery-points-map-error,.delivery-points-map-warning { margin: .7rem 0 0; color: var(--admin-muted); font-size: .75rem; line-height: 1.5; }
.delivery-points-map-error { color: var(--admin-danger); }
.delivery-points-map-warning strong { color: var(--admin-text); }
.delivery-points-legend { display: flex; max-height: 6rem; flex-wrap: wrap; gap: .45rem .8rem; overflow-y: auto; margin: .8rem 0 0; padding: 0 .25rem 0 0; list-style: none; }
.delivery-points-legend li { display: inline-flex; align-items: center; gap: .4rem; color: var(--admin-muted); font-size: .72rem; }
.delivery-points-legend-dot { width: .68rem; height: .68rem; flex: 0 0 auto; border: 1px solid rgb(255 255 255 / 75%); border-radius: 50%; background: var(--marker-color); }
.delivery-points-map-retry { margin-top: .55rem; }
</style>
