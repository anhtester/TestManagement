/*
  Ghép cảnh, thẻ chữ, giọng đọc và nhạc thành một file. Mỗi khung hình chỉ nén đúng một lần, khung giao diện
  đặt đúng 1:1, không phóng thu.
*/
const { execFile } = require('node:child_process');
const { createHash } = require('node:crypto');
const { SIZE, ROOT, calm, ff, fs, join, pool, read, resolve, run, seconds, spoken } = require('./util.cjs');
const { cards } = require('./cards.cjs');
const { gpu } = require('./gpu.cjs');
const { preset } = require('./voice.cjs');

const { fps: FPS, frame: F } = SIZE;
const FADE = 36; // số khung của một lần chuyển cảnh: 0,6 giây
const LEAD = 0.75; // lời đọc vào sau khi cảnh hiện
const TAIL = 0.95;
const VOICE = -16.7; // LUFS của riêng giọng đọc, mọi giọng đều về mức này
const RGB = 'scale=out_color_matrix=bt709:out_range=tv'; // ảnh RGB sang màu chuẩn HD, thiếu là màu bị xỉn
const TAGS = ['-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-color_range', 'tv'];

const loudness = (file) => new Promise((ok, no) => {
  calm(execFile('ffmpeg', ['-hide_banner', '-i', file, '-af', 'ebur128=framelog=quiet', '-f', 'null', '-'], (error, _, log) => (error ? no(error) : ok(Number(log.match(/I:\s+(-?[\d.]+) LUFS/g).pop().match(/-?[\d.]+/)[0])))));
});

/** Độ dài từng đoạn: đủ cho lời đọc, và cảnh không bị ép nhanh chậm quá 0,9 đến 1,3 lần */
function plan(video, v) {
  const clips = spoken(video).map(({ id, say }) => {
    const card = id.startsWith('_');
    const file = v && v.kieu !== 'khong' && say ? v.file(id) : null;
    const talk = file ? seconds(file) : 0;
    const need = talk ? LEAD + talk + TAIL + (id === '_out' ? 1.6 : 0) : card ? 4 : 3;
    if (card) return { id, card, file, talk, len: need };
    const list = join(video.rec, id, 'list.txt');
    if (!fs.existsSync(list)) throw new Error(`Chưa quay cảnh ${id}: node tools/video/video.cjs quay ${video.id} ${id}`);
    const film = [...read(list).matchAll(/^duration ([\d.]+)/gm)].reduce((n, m) => n + Number(m[1]), 0);
    const pace = talk ? Math.min(1.3, Math.max(0.9, need / film)) : 1;

    return { id, card, file, talk, film, pace, len: Math.max(need, film * pace) };
  });

  let at = 0;
  clips.forEach((c, i) => {
    c.frames = Math.round(c.len * FPS);
    c.from = at;
    at += c.frames - (i < clips.length - 1 ? FADE : 0);
  });

  return { clips, frames: at };
}

async function build(video, { voice: name, out = join(ROOT, 'dist', `testmanagement-${video.id}.mp4`), light = false } = {}) {
  const started = Date.now();
  const lap = (what) => console.log(`  ${Math.round((Date.now() - started) / 1000)} giây: ${what}`);
  const v = preset(video, name);
  if (v.kieu !== 'khong') {
    const missing = v.missing();
    if (missing.length) throw new Error(`Giọng ${v.ten} còn thiếu hoặc đã đổi lời ở: ${missing.map((s) => s.id).join(', ')}. Chạy: node tools/video/video.cjs giong ${video.id} --giong ${v.id}`);
  }

  const { clips, frames } = plan(video, v);
  const { dir: art, caption } = await cards(video);
  const seg = join(video.dir, 'seg');
  const drawn = join(video.dir, 'da-ve'); // phần đã vẽ: sửa một cảnh thì chỉ vẽ lại cảnh đó và cảnh ngay trước
  fs.rmSync(seg, { recursive: true, force: true });
  [seg, drawn].forEach((d) => fs.mkdirSync(d, { recursive: true }));
  const g = await gpu();
  const codec = [...g.best, '-pix_fmt', 'yuv420p', '-g', String(FPS * 2), '-r', String(FPS), ...TAGS];
  lap('thẻ chữ');

  /**
   * Đầu vào và bộ lọc vẽ một đoạn, kết quả nằm trên GPU. Bộ ghép của GPU không nhận ảnh trong suốt, nên góc bo và chữ được
   * trộn trước bằng CPU trên đúng phần nhỏ của chúng; ảnh đứng yên chỉ nạp một lần, khung cuối tự giữ lại.
   */
  const draw = (c, n, out) => {
    const k = (x) => `${out}${x}`;
    const png = (...names) => names.flatMap((name) => ['-i', join(art, `${name}.png`)]);
    const still = (count = -1) => `loop=loop=${count}:size=1,setpts=N/${FPS}/TB,fps=${FPS}`;
    /** Chữ hiện dần và trượt lên trong hơn một giây rồi đứng yên */
    const text = (under, i, from, to) => `[${n + i}]${RGB},format=yuva420p,${still(150)},fade=in:st=${from}:d=0.7:alpha=1[${k(`t${i}`)}];[${under}][${k(`t${i}`)}]overlay=0:'36*pow(max(0,1-(t-${from})/0.9),3)':shortest=1[${to}]`;
    if (c.card) {
      return {
        inputs: png('plain', `${c.id}1`, `${c.id}2`), count: 3,
        graph: `[${n}]${RGB},format=yuv420p,${still(150)}[${k('b')}];${text(k('b'), 1, 0.3, k('x'))};${text(k('x'), 2, 1.1, k('y'))};[${k('y')}]format=yuv420p${g.up},tpad=stop_mode=clone:stop=-1`,
      };
    }

    return {
      inputs: ['-f', 'concat', '-safe', '0', '-i', join(video.rec, c.id, 'list.txt'), ...png('back', 'top', 'bottom', `c_${c.id}`)], count: 5,
      graph: `[${n}]setpts=PTS*${c.pace.toFixed(5)},scale=${F.width}:${F.height}:flags=lanczos:in_color_matrix=bt601:in_range=pc:out_color_matrix=bt709:out_range=tv,format=yuv420p,setsar=1[${k('r')}];`
        + `[${n + 2}]${RGB},format=yuva420p[${k('p')}];[${n + 3}]${RGB},format=yuva420p[${k('q')}];[${k('r')}][${k('p')}]overlay=0:0[${k('s')}];[${k('s')}][${k('q')}]overlay=0:${F.height - 32},format=yuv420p${g.up},fps=${FPS},tpad=stop_mode=clone:stop=-1[${k('v')}];`
        + `[${n + 1}]${RGB},format=yuv420p,split[${k('b0')}][${k('b1')}];[${k('b0')}]null${g.up},${still()}[${k('b')}];`
        + `[${k('b1')}]crop=${F.width}:${SIZE.height - caption.y}:${caption.x}:${caption.y},${still(150)}[${k('u')}];${text(k('u'), 4, 0.35, k('w'))};[${k('w')}]format=yuv420p${g.up},tpad=stop_mode=clone:stop=-1[${k('c')}];`
        + `[${k('b')}][${k('v')}]${g.over(F.x, F.y)}[${k('1')}];[${k('1')}][${k('c')}]${g.over(caption.x, caption.y)}`,
    };
  };
  /** Một phần của video: cảnh i từ sau chỗ chuyển trước, kèm luôn chỗ chuyển sang cảnh sau. Nén đúng một lần. */
  const pieces = [];
  let reused = clips.length;
  const render = async (c, i) => {
    const next = clips[i + 1];
    const skip = i ? FADE : 0;
    const length = c.frames - skip;
    const one = draw(c, 0, 'a');
    const two = next && draw(next, one.count, 'b');
    const cut = (from, to) => `trim=start_frame=${from}:end_frame=${to},setpts=PTS-STARTPTS,fps=${FPS},settb=1/${FPS}`;
    const graph = `${one.graph},${cut(skip, c.frames)}[A];${two ? `${two.graph},${cut(0, FADE)}[B];[A][B]${g.fade}=transition=fade:duration=${FADE / FPS}:offset=${((length - FADE) / FPS).toFixed(5)},${g.down}setsar=1` : `[A]${g.down}setsar=1,fade=out:st=${(length / FPS - 1.2).toFixed(3)}:d=1.2`}${i ? '' : ',fade=in:st=0:d=0.6'},format=yuv420p[v]`;

    const inputs = [...one.inputs, ...(two?.inputs ?? [])];
    const key = createHash('sha1').update(JSON.stringify([graph, length, codec]));
    // ảnh thẻ chữ và danh sách khung hình (có thời lượng từng khung) đổi thì khoá đổi
    inputs.filter((f) => fs.existsSync(f)).forEach((f) => key.update(fs.readFileSync(f)));
    const file = join(drawn, `${key.digest('hex').slice(0, 16)}.mp4`);
    pieces[i] = file;
    if (fs.existsSync(file)) return;
    reused--;
    await ff([...g.device, ...inputs, '-filter_complex', graph, '-map', '[v]', '-frames:v', String(length), ...codec, `${file}.dang-ve.mp4`]);
    fs.renameSync(`${file}.dang-ve.mp4`, file);
  };
  const picture = pool(2, clips.map((c, i) => () => render(c, i))).then(() => {
    fs.readdirSync(drawn).filter((f) => !pieces.includes(join(drawn, f))).forEach((f) => fs.rmSync(join(drawn, f)));
    lap(`hình (dùng lại ${reused}/${clips.length} phần)`);
  });

  const total = frames / FPS;
  const sound = (async () => {
    const talks = clips.filter((c) => c.file);
    const inputs = [];
    let graph = '';
    if (talks.length) {
      const list = join(seg, 'voice.txt');
      fs.writeFileSync(list, talks.map((c) => `file '${c.file.replace(/\\/g, '/')}'\n`).join(''));
      await ff(['-f', 'concat', '-safe', '0', '-i', list, join(seg, 'voice.wav')]);
      const gain = VOICE - await loudness(join(seg, 'voice.wav'));
      talks.forEach((c, i) => {
        inputs.push('-i', c.file);
        graph += `[${i}]afade=in:d=0.03,afade=out:st=${(c.talk - 0.08).toFixed(3)}:d=0.08,adelay=${Math.round((c.from / FPS + LEAD) * 1000)}:all=1[d${i}];`;
      });
      graph += `${talks.map((_, i) => `[d${i}]`).join('')}amix=inputs=${talks.length}:normalize=0:duration=longest,volume=${gain.toFixed(2)}dB,apad=whole_dur=${total.toFixed(3)},aformat=channel_layouts=stereo`;
    }
    let tune = null;
    if (video.music !== false) {
      tune = typeof video.music === 'string' ? resolve(video.music) : join(seg, 'music.wav');
      if (typeof video.music !== 'string') await run(process.execPath, [join(__dirname, 'music.cjs'), total.toFixed(2), tune]);
      inputs.push('-stream_loop', '-1', '-i', tune);
    }
    const end = `alimiter=limit=0.84:level=0,afade=in:d=0.4,afade=out:st=${(total - 3).toFixed(2)}:d=3[a]`;
    const n = talks.length;
    if (n && tune) graph += `,asplit[vo][sc];[${n}]aresample=48000,volume=-9dB[m];[m][sc]sidechaincompress=threshold=0.03:ratio=5:attack=120:release=900[low];[vo][low]amix=inputs=2:normalize=0:duration=first,${end}`;
    else if (n) graph += `,${end}`;
    else if (tune) graph = `[0]aresample=48000,volume=-5dB,${end}`;
    else return false;
    await ff([...g.device, ...inputs, '-filter_complex', graph, '-map', '[a]', '-c:a', 'aac', '-b:a', '224k', '-t', total.toFixed(3), join(seg, 'audio.m4a')]);

    return true;
  })();
  const [, hasSound] = await Promise.all([picture, sound]);
  lap('âm thanh');

  fs.writeFileSync(join(seg, 'all.txt'), pieces.map((f) => `file '${f.replace(/\\/g, '/')}'\n`).join(''));
  fs.mkdirSync(join(ROOT, 'dist'), { recursive: true });
  await ff(['-f', 'concat', '-safe', '0', '-i', join(seg, 'all.txt'), ...(hasSound ? ['-i', join(seg, 'audio.m4a'), '-map', '1:a'] : []), '-map', '0:v', '-c', 'copy', '-movflags', '+faststart', '-metadata', `title=${video.title}`, join(seg, 'xong.mp4')]);
  try {
    fs.copyFileSync(join(seg, 'xong.mp4'), out);
  } catch (e) {
    throw new Error(`Không ghi được ${out} (${e.code}): đóng trình phát đang mở video rồi chạy lại, phần hình đã vẽ được dùng lại.`);
  }
  fs.writeFileSync(join(video.dir, 'timing.json'), JSON.stringify({ out, voice: v.id, frames, clips: clips.map((c) => ({ ...c, start: c.from / FPS })) }, null, 1));
  subtitles(video, clips, out);
  fs.rmSync(seg, { recursive: true, force: true });
  lap(`${out} · ${Math.floor(total / 60)} phút ${Math.round(total % 60)} giây · ${(fs.statSync(out).size / 1e6).toFixed(0)} MB`);
  if (light) await lighter(out);
}

/** Phụ đề .srt cạnh video: từng câu, chia thời gian theo số chữ */
function subtitles(video, clips, out) {
  const stamp = (t) => new Date(t * 1000).toISOString().slice(11, 23).replace('.', ',');
  const lines = clips.filter((c) => c.talk).flatMap((c) => {
    const text = spoken(video).find((s) => s.id === c.id).say.match(/[^.!?]+[.!?]+/g) ?? [];
    const size = text.reduce((n, s) => n + s.trim().length, 0);
    let at = c.from / FPS + LEAD;

    return text.map((s) => {
      const from = at;
      at += c.talk * s.trim().length / size;

      return `${stamp(from)} --> ${stamp(at - 0.05)}\n${s.trim()}\n`;
    });
  });
  if (lines.length) fs.writeFileSync(out.replace(/\.mp4$/, '.srt'), lines.map((l, i) => `${i + 1}\n${l}`).join('\n'));
}

/** Bản dưới 30 MB để gửi và xem trên điện thoại; bản chính vẫn là bản 4K */
async function lighter(file) {
  const out = file.replace(/\.mp4$/, '-nhe.mp4');
  const rate = Math.min(2500, Math.floor(27.5 * 8192 / seconds(file)) - 100);
  const g = await gpu();
  await ff([...g.device, '-hwaccel', 'auto', '-i', file, '-vf', `fps=30,${g.half}`, ...g.small, '-b:v', `${rate}k`, '-maxrate', `${rate * 3}k`, '-bufsize', `${rate * 6}k`, '-pix_fmt', 'yuv420p', ...TAGS, '-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart', out]);
  console.log(`  Bản nhẹ: ${out} · ${(fs.statSync(out).size / 1e6).toFixed(0)} MB`);
}

module.exports = { build, lighter };
