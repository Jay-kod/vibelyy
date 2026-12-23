<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { loadGoogleMapsLibraries } from './googleMapsLoader';

const props = defineProps({
    overview: { type: Object, default: () => ({ status: 'not_configured', areas: [] }) },
    mapCenter: { type: Array, default: null },
});

const emit = defineEmits(['manage']);
const mapElement = ref(null);
const areas = computed(() => props.overview?.areas || []);
const hasAreas = computed(() => props.overview?.status === 'configured' && areas.value.length > 0);
let map = null;
let infoWindow = null;
let polygons = [];
let mounted = false;
let initializing = false;

function drawAreas() {
    if (!map) return;
    polygons.forEach(polygon => polygon.setMap(null));
    polygons = [];
    const bounds = new window.google.maps.LatLngBounds();

    areas.value.forEach(area => {
        const path = area.coordinates.map(([lat, lng]) => ({ lat: Number(lat), lng: Number(lng) }));
        const polygon = new window.google.maps.Polygon({
            map,
            paths: path,
            strokeColor: '#16a875',
            strokeOpacity: 0.9,
            strokeWeight: 2,
            fillColor: '#16a875',
            fillOpacity: 0.18,
        });
        polygon.addListener('click', event => {
            infoWindow.setContent(document.createTextNode(area.name));
            infoWindow.setPosition(event.latLng);
            infoWindow.open({ map });
        });
        polygons.push(polygon);
        path.forEach(point => bounds.extend(point));
    });

    if (polygons.length) {
        map.fitBounds(bounds, 18);
        window.google.maps.event.addListenerOnce(map, 'bounds_changed', () => {
            if (map && map.getZoom() > 13) map.setZoom(13);
        });
    }
}

watch(() => props.overview?.areas, drawAreas, { deep: true });

async function initializeMap() {
    if (map || initializing || !hasAreas.value || !mapElement.value) return;

    const center = Array.isArray(props.mapCenter) && props.mapCenter.length === 2
        ? { lat: Number(props.mapCenter[0]), lng: Number(props.mapCenter[1]) }
        : { lat: 0, lng: 0 };

    initializing = true;
    mapError.value = '';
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
            zoomControl: false,
            streetViewControl: false,
            fullscreenControl: false,
            scaleControl: false,
            rotateControl: false,
            cameraControl: false,
            gestureHandling: 'none',
            clickableIcons: false,
        });
        infoWindow = new maps.InfoWindow();
        drawAreas();
    } catch (error) {
        mapError.value = error instanceof Error ? error.message : 'Google Maps could not be loaded.';
    } finally {
        initializing = false;
    }
}

watch(hasAreas, async visible => {
    if (!visible) {
        polygons.forEach(polygon => polygon.setMap(null));
        polygons = [];
        infoWindow?.close();
        infoWindow = null;
        map = null;
        return;
    }

    await initializeMap();
});

onMounted(() => {
    mounted = true;
    initializeMap();
});

onBeforeUnmount(() => {
    mounted = false;
    polygons.forEach(polygon => polygon.setMap(null));
    polygons = [];
    infoWindow?.close();
    infoWindow = null;
    map = null;
});
</script>

<template>
    <section class="admin-card service-area-overview">
        <div class="section-heading">
            <div>
                <h2>Delivery service area</h2>
                <p class="admin-muted">Confirmed destination pins must fall inside an approved boundary.</p>
            </div>
            <button type="button" class="text-link" @click="emit('manage')">Manage areas <span>→</span></button>
        </div>

        <div v-if="hasAreas" class="service-area-overview-content">
            <div ref="mapElement" class="service-area-preview-map" role="img" aria-label="Preview of configured delivery service areas"></div>
            <p v-if="mapError" class="service-area-overview-error" role="alert">{{ mapError }}</p>
            <ul class="service-area-overview-list">
                <li v-for="area in areas" :key="area.name">
                    <span class="service-area-dot"></span>
                    <strong>{{ area.name }}</strong>
                </li>
            </ul>
        </div>
        <div v-else class="service-area-overview-empty" :class="{ 'service-area-overview-invalid': overview?.status === 'invalid' }">
            <strong>{{ overview?.status === 'invalid' ? 'Service-area configuration needs attention' : 'No service areas configured' }}</strong>
            <p class="admin-muted">{{ overview?.message || 'Delivery quotes are unavailable until an approved area is added.' }}</p>
        </div>
    </section>
</template>

<style scoped>
.service-area-overview { min-width: 0; padding: 1.2rem; }
.service-area-overview-content { display: grid; grid-template-columns: minmax(0, 1fr) minmax(12rem, .45fr); gap: 1rem; align-items: start; }
.service-area-preview-map { min-height: 16rem; overflow: hidden; border: 1px solid var(--admin-border); border-radius: .7rem; background: var(--admin-bg); }
.service-area-overview-list { display: grid; gap: .55rem; margin: 0; padding: 0; list-style: none; }
.service-area-overview-list li { display: flex; align-items: center; gap: .55rem; border: 1px solid var(--admin-border); border-radius: .55rem; padding: .65rem .7rem; }
.service-area-overview-list strong { font-size: .78rem; }
.service-area-dot { width: .55rem; height: .55rem; flex: 0 0 auto; border-radius: 50%; background: #16a875; }
.service-area-overview-empty { border: 1px dashed var(--admin-border); border-radius: .65rem; padding: 1rem; }
.service-area-overview-empty strong { font-size: .84rem; }
.service-area-overview-empty p { margin: .35rem 0 0; font-size: .75rem; line-height: 1.5; }
.service-area-overview-error { grid-column: 1 / -1; margin: 0; color: var(--admin-danger); font-size: .75rem; }
.service-area-overview-invalid { border-color: color-mix(in srgb, var(--admin-danger) 50%, var(--admin-border)); }
@media (max-width: 760px) {
    .service-area-overview-content { grid-template-columns: 1fr; }
    .service-area-preview-map { min-height: 13rem; }
}
</style>
