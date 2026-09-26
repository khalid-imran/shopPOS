import { reactive, watch } from 'vue';
import { storage } from '@/utils/device';

/**
 * Web Bluetooth link to a BLE thermal printer. Printer choice is per device
 * (localStorage), since each counter tablet pairs with its own printer.
 *
 * Web Bluetooth only exposes GATT services that are listed up front, so we list
 * the services used by common ESC/POS BLE printers; a custom UUID can be added
 * in Settings → Printer for anything else.
 */
export const KNOWN_SERVICES = [
    '000018f0-0000-1000-8000-00805f9b34fb', // most 58/80 mm BLE printers (write: 2af1)
    'e7810a71-73ae-499d-8c15-faa9aef0c3f2', // Xprinter / Rongta family
    '49535343-fe7d-4ae5-8fa9-9fafd205e455', // ISSC / Microchip transparent UART
    '0000ff00-0000-1000-8000-00805f9b34fb',
    '0000ffe0-0000-1000-8000-00805f9b34fb', // HM-10 style modules
    '0000fff0-0000-1000-8000-00805f9b34fb',
    '0000ae30-0000-1000-8000-00805f9b34fb',
    '0000af30-0000-1000-8000-00805f9b34fb',
    '0000fee7-0000-1000-8000-00805f9b34fb',
    '6e400001-b5a3-f393-e0a9-e50e24dcca9e', // Nordic UART
];

const saved = storage.get('sk_printer', {});

export const printerSettings = reactive({
    method: saved.method ?? 'browser', // 'browser' | 'bluetooth'
    width: saved.width ?? '58mm', // '58mm' | '80mm'
    mode: saved.mode ?? 'auto', // 'auto' | 'text' | 'image'
    chunkSize: saved.chunkSize ?? 100,
    customService: saved.customService ?? '',
    cut: saved.cut ?? true,
    device: saved.device ?? null, // { id, name }
});

watch(printerSettings, (v) => storage.set('sk_printer', { ...v }), { deep: true });

export const printerState = reactive({
    supported: typeof navigator !== 'undefined' && 'bluetooth' in navigator,
    connected: false,
    connecting: false,
    printing: false,
    error: '',
});

let device = null;
let characteristic = null;
let queue = Promise.resolve();

function services() {
    const custom = printerSettings.customService.trim().toLowerCase();
    return custom ? [...KNOWN_SERVICES, custom] : KNOWN_SERVICES;
}

function onDisconnected() {
    characteristic = null;
    printerState.connected = false;
}

function remember(d) {
    if (device && device !== d) device.removeEventListener('gattserverdisconnected', onDisconnected);
    device = d;
    device.addEventListener('gattserverdisconnected', onDisconnected);
    printerSettings.device = { id: d.id, name: d.name || 'Bluetooth printer' };
}

/** Show the browser's device chooser. Must be called from a click/tap. */
export async function pairPrinter() {
    if (!printerState.supported) throw new Error('unsupported');
    const chosen = await navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: services() });
    remember(chosen);
    characteristic = null;
    await connect();
    printerSettings.method = 'bluetooth';
    return printerSettings.device;
}

export async function forgetPrinter() {
    try {
        if (device?.gatt?.connected) device.gatt.disconnect();
        await device?.forget?.();
    } catch {
        /* ignore */
    }
    device = null;
    characteristic = null;
    printerState.connected = false;
    printerSettings.device = null;
    printerSettings.method = 'browser';
}

/** A previously permitted printer, without a user gesture (Chrome's getDevices). */
async function rememberedDevice() {
    if (device) return device;
    if (!printerSettings.device || !navigator.bluetooth?.getDevices) return null;
    const devices = await navigator.bluetooth.getDevices();
    const found = devices.find((d) => d.id === printerSettings.device.id);
    if (found) remember(found);
    return found ?? null;
}

async function waitForAdvertisement(d, ms = 6000) {
    if (!d.watchAdvertisements) return;
    const ctrl = new AbortController();
    await new Promise((resolve) => {
        const timer = setTimeout(resolve, ms);
        d.addEventListener('advertisementreceived', () => {
            clearTimeout(timer);
            resolve();
        }, { once: true });
        d.watchAdvertisements({ signal: ctrl.signal }).catch(resolve);
    });
    ctrl.abort();
}

export async function connect() {
    if (characteristic && device?.gatt?.connected) return;
    printerState.connecting = true;
    printerState.error = '';
    try {
        const d = await rememberedDevice();
        if (!d) throw new Error('not_paired');

        let server;
        try {
            server = await d.gatt.connect();
        } catch {
            // Remembered devices often need to be "seen" advertising before connect() succeeds.
            await waitForAdvertisement(d);
            server = await d.gatt.connect();
        }

        characteristic = await findWritable(server);
        printerState.connected = true;
    } catch (e) {
        printerState.connected = false;
        printerState.error = e?.message || String(e);
        throw e;
    } finally {
        printerState.connecting = false;
    }
}

async function findWritable(server) {
    const found = [];
    for (const uuid of services()) {
        try {
            found.push(await server.getPrimaryService(uuid));
        } catch {
            /* this printer does not have that service */
        }
    }
    for (const service of found) {
        const chars = await service.getCharacteristics();
        const writable = chars.find((c) => c.properties.writeWithoutResponse) || chars.find((c) => c.properties.write);
        if (writable) return writable;
    }
    throw new Error('no_writable_characteristic');
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function writeAll(bytes) {
    const size = Math.max(20, Number(printerSettings.chunkSize) || 100);
    const noResponse = characteristic.properties.writeWithoutResponse && characteristic.writeValueWithoutResponse;
    for (let i = 0; i < bytes.length; i += size) {
        const chunk = bytes.slice(i, i + size);
        if (noResponse) {
            await characteristic.writeValueWithoutResponse(chunk);
            await sleep(12); // pace it: cheap printers drop data if flooded
        } else if (characteristic.writeValueWithResponse) {
            await characteristic.writeValueWithResponse(chunk);
        } else {
            await characteristic.writeValue(chunk);
        }
    }
}

/** Send raw ESC/POS bytes. Jobs are queued so two receipts never interleave. */
export function sendToPrinter(bytes) {
    const job = queue.then(async () => {
        printerState.printing = true;
        try {
            await connect();
            try {
                await writeAll(bytes);
            } catch {
                // Link dropped mid-job (printer slept): reconnect once and resend.
                characteristic = null;
                await connect();
                await writeAll(bytes);
            }
        } finally {
            printerState.printing = false;
        }
    });
    queue = job.catch(() => {});
    return job;
}

export function usesBluetooth() {
    return printerSettings.method === 'bluetooth' && printerState.supported && !!printerSettings.device;
}
