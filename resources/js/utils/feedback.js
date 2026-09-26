let ctx = null;

function audio() {
    if (!ctx) {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return null;
        ctx = new AC();
    }
    if (ctx.state === 'suspended') ctx.resume();
    return ctx;
}

function tone(freq, start, duration, type = 'sine', volume = 0.15) {
    const a = audio();
    if (!a) return;
    const osc = a.createOscillator();
    const gain = a.createGain();
    osc.type = type;
    osc.frequency.value = freq;
    gain.gain.setValueAtTime(volume, a.currentTime + start);
    gain.gain.exponentialRampToValueAtTime(0.0001, a.currentTime + start + duration);
    osc.connect(gain).connect(a.destination);
    osc.start(a.currentTime + start);
    osc.stop(a.currentTime + start + duration + 0.02);
}

/** Short high beep + tiny vibration for a successful scan. */
export function beepOk() {
    tone(1650, 0, 0.09, 'square', 0.08);
    navigator.vibrate?.(40);
}

/** Low double buzz for errors (unknown barcode etc). */
export function beepError() {
    tone(220, 0, 0.14, 'sawtooth', 0.12);
    tone(180, 0.18, 0.2, 'sawtooth', 0.12);
    navigator.vibrate?.([80, 60, 80]);
}

export function chime() {
    tone(880, 0, 0.12);
    tone(1320, 0.12, 0.2);
}
