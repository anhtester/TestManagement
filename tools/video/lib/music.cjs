/* Nhạc nền tự tạo, không lấy từ nguồn nào nên không vướng bản quyền: pad ấm, piano điện thưa, bass nhẹ, vang dài.
   node music.cjs <số giây> <file.wav> */
const { writeFileSync } = require('node:fs');

const SR = 44100;
const TAU = 2 * Math.PI;
const PROG = [[41, [57, 60, 64, 67]], [36, [55, 59, 64, 67]], [38, [57, 60, 65, 69]], [43, [55, 60, 62, 69]], [45, [55, 60, 64, 71]], [41, [57, 60, 64, 69]], [36, [55, 60, 64, 74]], [43, [55, 59, 62, 69]]];
const PATTERNS = [[0, 2, 1, 3, 2], [0, 1, 2, 3, 1], [1, 2, 3, 2, 0]];
const MELODY = [[0, 79], [2, 76], [1, 74], [2.5, 72], [0, 76], [1.5, 79], [3, 81], [2, 74]];
const freq = (note) => 440 * 2 ** ((note - 69) / 12);

function music(duration, out) {
  const N = Math.floor(duration * SR);
  const [L, R, sendL, sendR] = Array.from({ length: 4 }, () => new Float32Array(N));
  let seed = 7;
  const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
  const add = (at, len, wave, pan, send) => {
    const from = Math.floor(at * SR);
    const gl = Math.cos((pan + 1) * Math.PI / 4);
    const gr = Math.sin((pan + 1) * Math.PI / 4);
    for (let i = Math.max(0, -from); i < Math.floor(len * SR) && from + i < N; i++) {
      const v = wave(i / SR);
      L[from + i] += v * gl * (1 - send * 0.4);
      R[from + i] += v * gr * (1 - send * 0.4);
      sendL[from + i] += v * gl * send;
      sendR[from + i] += v * gr * send;
    }
  };
  const pad = (at, note, len, gain, pan) => [-0.06, 0.05].forEach((d) => {
    const w = TAU * freq(note + d);
    const phase = rnd() * TAU;
    const lfo = 0.15 + rnd() * 0.15;
    add(at, len + 2.6, (x) => {
      const env = Math.min(1, x / 1.8) ** 1.5 * (x > len ? Math.max(0, 1 - (x - len) / 2.6) ** 2 : 1);
      const b = 0.55 + 0.45 * Math.sin(TAU * lfo * x + phase);

      return gain * env * (Math.sin(w * x + phase) + 0.32 * b * Math.sin(2 * w * x + phase) + 0.12 * b * Math.sin(3 * w * x) + 0.05 * b * Math.sin(4 * w * x));
    }, pan + d * 6, 0.55);
  });
  const piano = (at, note, gain, pan) => {
    const w = TAU * freq(note);
    add(at, 3.2, (x) => gain * Math.min(1, x / 0.006) * Math.exp(-x * 1.7) * (x > 2.8 ? (3.2 - x) / 0.4 : 1) * (Math.sin(w * x + 0.9 * Math.exp(-x * 5) * Math.sin(w * x)) + 0.18 * Math.exp(-x * 3) * Math.sin(2 * w * x) + 0.06 * Math.exp(-x * 14) * Math.sin(7 * w * x)), pan, 0.5);
  };
  const bass = (at, note, len, gain) => {
    const w = TAU * freq(note);
    add(at, len, (x) => gain * Math.min(1, x / 0.05) * Math.min(1, (len - x) / 0.3) * Math.exp(-x * 0.25) * (Math.sin(w * x) + 0.22 * Math.sin(2 * w * x)), 0, 0.05);
  };
  const bell = (at, note, gain, pan) => {
    const w = TAU * freq(note);
    add(at, 4.5, (x) => gain * Math.min(1, x / 0.01) * Math.exp(-x * 1.1) * Math.min(1, (4.5 - x) / 0.5) * (Math.sin(w * x) + 0.25 * Math.exp(-x * 2) * Math.sin(2.01 * w * x)), pan, 0.85);
  };

  const beat = 60 / 70;
  const bar = beat * 4;
  const bars = Math.ceil(duration / bar);
  for (let b = 0; b < bars; b++) {
    const at = b * bar;
    const [root, chord] = PROG[b % 8];
    const left = bars - b;
    chord.forEach((note, i) => pad(at - 0.4, note, bar, 0.045, (i - 1.5) * 0.35));
    if (b >= 2 && left > 1) {
      bass(at, root, bar * 0.62, 0.17);
      if (b % 2) bass(at + beat * 2.5, root + (b % 4 === 3 ? 7 : 0), beat * 1.4, 0.1);
    }
    if (b >= 1) {
      [0, 1, 1.5, 2.5, 3].forEach((on, i) => {
        if ((b < 3 && i > 2) || (i && rnd() < 0.14)) return;
        piano(at + on * beat + (rnd() - 0.5) * 0.016, chord[PATTERNS[b % 3][i]] + (i === 3 && b % 4 === 2 ? 12 : 0), (i ? 0.075 : 0.095) * (0.8 + 0.35 * rnd()), i % 2 ? 0.35 : -0.35);
      });
    }
    if (b >= 4 && left > 2 && b % 2 === 0) {
      const [on, note] = MELODY[(b / 2) % 8];
      bell(at + on * beat, note, 0.05, 0.25);
      if (b % 4 === 2) bell(at + (on + 1) * beat, note - (b % 8 === 2 ? 3 : 2), 0.036, -0.25);
    }
  }

  // vang kiểu Freeverb
  const reverb = (input, spread) => {
    const combs = [1557, 1617, 1491, 1422, 1277, 1356, 1188, 1116].map((n) => ({ b: new Float32Array(n + spread), i: 0, s: 0 }));
    const passes = [556, 441, 341, 225].map((n) => ({ b: new Float32Array(n + spread), i: 0 }));
    const wet = new Float32Array(N);
    for (let n = 0; n < N; n++) {
      const x = input[n] * 0.03;
      let y = 0;
      for (const c of combs) {
        const v = c.b[c.i];
        c.s = v * 0.62 + c.s * 0.38;
        c.b[c.i] = x + c.s * 0.885;
        if (++c.i >= c.b.length) c.i = 0;
        y += v;
      }
      for (const a of passes) {
        const v = a.b[a.i];
        const z = v - y;
        a.b[a.i] = y + v * 0.5;
        if (++a.i >= a.b.length) a.i = 0;
        y = z;
      }
      wet[n] = y;
    }

    return wet;
  };
  const [wetL, wetR] = [reverb(sendL, 0), reverb(sendR, 23)];
  const k = 1 - Math.exp(-TAU * 5200 / SR);
  let [peak, lowL, lowR] = [0, 0, 0];
  for (let n = 0; n < N; n++) {
    lowL += k * (L[n] + wetL[n] * 2.2 - lowL);
    lowR += k * (R[n] + wetR[n] * 2.2 - lowR);
    const fade = Math.min(1, n / SR / 2.5) * Math.min(1, Math.max(0, (duration - n / SR) / 5));
    L[n] = Math.tanh(lowL * 1.2) * fade;
    R[n] = Math.tanh(lowR * 1.2) * fade;
    peak = Math.max(peak, Math.abs(L[n]), Math.abs(R[n]));
  }

  const gain = 0.85 / peak * 32767;
  const wav = Buffer.alloc(44 + N * 4);
  wav.write('RIFF');
  wav.writeUInt32LE(36 + N * 4, 4);
  wav.write('WAVEfmt ', 8);
  wav.writeUInt32LE(16, 16);
  wav.writeUInt16LE(1, 20);
  wav.writeUInt16LE(2, 22);
  wav.writeUInt32LE(SR, 24);
  wav.writeUInt32LE(SR * 4, 28);
  wav.writeUInt16LE(4, 32);
  wav.writeUInt16LE(16, 34);
  wav.write('data', 36);
  wav.writeUInt32LE(N * 4, 40);
  for (let n = 0; n < N; n++) {
    wav.writeInt16LE(L[n] * gain | 0, 44 + n * 4);
    wav.writeInt16LE(R[n] * gain | 0, 46 + n * 4);
  }
  writeFileSync(out, wav);
}

music(Number(process.argv[2]), process.argv[3]);
