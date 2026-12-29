/*
  Giọng đọc, không gắn với nhà cung cấp nào. Mỗi đoạn lời là một file riêng: <video>/voice/<giọng>/<cảnh>.wav, nên đổi một câu
  chỉ đọc lại câu đó, đổi giọng thì giọng cũ vẫn còn. Giọng khai ở giong-doc.json, có ba kiểu:
    file   người hoặc agent tạo âm thanh ở đâu cũng được rồi nhập bằng "giong --nhap <file hoặc link>"
    lenh   một lệnh đọc file chữ và ghi ra file âm thanh (CLI của bất kỳ nhà cung cấp nào)
    khong  không có giọng
*/
const { createHash } = require('node:crypto');
const { execFile } = require('node:child_process');
const { ff, fs, join, pool, read, resolve, run, seconds, spoken } = require('./util.cjs');

const CONFIG = join(__dirname, '../giong-doc.json');
const hash = (text) => createHash('sha1').update(text.trim()).digest('hex').slice(0, 12);

function preset(video, name) {
  const { 'mac-dinh': usual, giong } = JSON.parse(read(CONFIG));
  const id = name ?? video.voice ?? usual;
  if (!giong[id]) throw new Error(`Không có giọng "${id}". Đang có: ${Object.keys(giong).join(', ')}. Khai thêm ở tools/video/giong-doc.json.`);
  const dir = join(video.dir, 'voice', id);
  const list = join(dir, 'da-doc.json');
  const done = () => (fs.existsSync(list) ? JSON.parse(read(list)) : {});

  return {
    id, dir, ...giong[id], done,
    file: (scene) => join(dir, `${scene}.wav`),
    save: (values) => fs.writeFileSync(list, JSON.stringify({ ...done(), ...values }, null, 1)),
    /** Đoạn chưa đọc, hoặc lời đã đổi sau khi đọc */
    missing: () => spoken(video).filter((s) => s.say && (!fs.existsSync(join(dir, `${s.id}.wav`)) || done()[s.id] !== hash(s.say))),
  };
}

/** Cắt im lặng hai đầu, về cùng một định dạng */
const clean = (from, to, cut = []) => ff([...cut, '-i', from, '-af', 'silenceremove=start_periods=1:start_threshold=-45dB:start_silence=0.06,areverse,silenceremove=start_periods=1:start_threshold=-45dB:start_silence=0.12,areverse', '-ar', '48000', '-ac', '1', to]);

/** Khoảng lặng trong một file: [bắt đầu, kết thúc] */
const silences = (file) => new Promise((ok, no) => {
  execFile('ffmpeg', ['-hide_banner', '-i', file, '-af', 'silencedetect=n=-42dB:d=0.35', '-f', 'null', '-'], { maxBuffer: 1e8 }, (error, _, log) => {
    if (error) return no(error);
    ok([...log.matchAll(/silence_start: ([\d.-]+)[\s\S]*?silence_end: ([\d.]+)/g)].map((m) => [Number(m[1]), Number(m[2])]));
  });
});

/** Một file dài đọc nhiều đoạn: cắt ở các quãng nghỉ dài nhất */
async function cutInto(file, parts, v) {
  const total = seconds(file);
  const gaps = (await silences(file)).filter(([a, b]) => a > 0.2 && b < total - 0.2).map(([a, b]) => ({ a, b, n: b - a })).sort((x, y) => y.n - x.n);
  const cuts = gaps.slice(0, parts.length - 1);
  const [last, next] = [cuts.at(-1)?.n ?? 9, gaps[parts.length - 1]?.n ?? 0];
  if (cuts.length < parts.length - 1 || last < next * 1.2) throw new Error(`Không tách chắc chắn được ${parts.length} đoạn: quãng nghỉ giữa hai đoạn (${last.toFixed(2)} giây) phải dài hơn hẳn quãng nghỉ trong câu (${next.toFixed(2)} giây). Tạo lại với quãng nghỉ dài hơn, hoặc nhập từng đoạn bằng --canh.`);
  cuts.sort((x, y) => x.a - y.a);
  const spans = parts.map((p, i) => ({ ...p, a: i ? cuts[i - 1].b : 0, b: i < cuts.length ? cuts[i].a : total }));

  // đoạn dài chữ mà đọc quá nhanh hay quá chậm so với các đoạn khác: thường là cắt nhầm chỗ
  const speed = spans.map((s) => s.say.length / (s.b - s.a));
  const usual = [...speed].sort((x, y) => x - y)[Math.floor(speed.length / 2)];
  const odd = spans.filter((s, i) => speed[i] > usual * 1.8 || speed[i] < usual * 0.5);
  if (odd.length) throw new Error(`Độ dài không khớp lời đọc ở: ${odd.map((s) => s.id).join(', ')}. Có thể file đọc thiếu hoặc thừa đoạn.`);

  await pool(6, spans.map((s) => () => clean(file, v.file(s.id), ['-ss', String(Math.max(0, s.a - 0.1)), '-to', String(Math.min(total, s.b + 0.15))])));
}

async function voice(video, { name, file, scene } = {}) {
  const v = preset(video, name);
  if (v.kieu === 'khong') return console.log('Video này không có giọng đọc.');
  fs.mkdirSync(v.dir, { recursive: true });
  const marks = (parts) => v.save(Object.fromEntries(parts.map((p) => [p.id, hash(p.say)])));

  if (file) {
    const waiting = join(v.dir, 'can-doc.json');
    const ids = scene ? [scene] : fs.existsSync(waiting) ? JSON.parse(read(waiting)) : spoken(video).filter((s) => s.say).map((s) => s.id);
    const parts = ids.map((id) => spoken(video).find((s) => s.id === id && s.say) ?? (() => { throw new Error(`Không có lời đọc cho cảnh ${id}`); })());
    let source = resolve(file);
    if (/^https?:/.test(file)) {
      source = join(v.dir, 'tai-ve.audio');
      const res = await fetch(file);
      if (!res.ok) throw new Error(`Tải âm thanh: máy chủ trả ${res.status}`);
      fs.writeFileSync(source, Buffer.from(await res.arrayBuffer()));
    }
    parts.length === 1 ? await clean(source, v.file(parts[0].id)) : await cutInto(source, parts, v);
    marks(parts);
    fs.rmSync(waiting, { force: true });
    console.log(`✓ Đã nhập ${parts.length} đoạn giọng ${v.ten}`);
  }

  const missing = v.missing();
  if (!missing.length) return console.log(`✓ Giọng ${v.ten}: đủ ${spoken(video).filter((s) => s.say).length} đoạn`);

  if (v.kieu === 'lenh') {
    await pool(3, missing.map((s) => async () => {
      const [text, raw] = [join(v.dir, `${s.id}.txt`), join(v.dir, `${s.id}.raw.wav`)];
      fs.writeFileSync(text, s.say);
      const fill = (a) => a.replace('{van-ban}', text).replace('{ra}', raw).replace('{cong-cu}', join(__dirname, '..'));
      await run(v.lenh[0], v.lenh.slice(1).map(fill));
      await clean(raw, v.file(s.id));
      [text, raw].forEach((f) => fs.rmSync(f));
      marks([s]);
    }));

    return console.log(`✓ Giọng ${v.ten}: đã đọc ${missing.length} đoạn`);
  }

  const text = join(v.dir, 'can-doc.txt');
  fs.writeFileSync(text, missing.map((s) => s.say).join('\n'));
  fs.writeFileSync(join(v.dir, 'can-doc.json'), JSON.stringify(missing.map((s) => s.id)));
  console.log(`Cần đọc ${missing.length} đoạn, ${missing.reduce((n, s) => n + s.say.length, 0)} ký tự, giọng ${v.ten}.\nLời đọc: ${text}\n${v['cach-tao']}${v['tham-so'] ? `\nTham số: ${JSON.stringify(v['tham-so'])}` : ''}\nXong thì: node tools/video/video.cjs giong ${video.id} --giong ${v.id} --nhap <file hoặc link>`);
}

module.exports = { preset, voice };
