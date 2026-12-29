/*
  Kiểm video đã ghép: khổ hình, thời lượng, khung đen, độ to, và soi viền. Soi viền: lấy khung cuối của từng cảnh lúc quay đặt
  cạnh đúng khung đó trong video, đếm xem các nét mảnh, nhạt (viền ô, viền thẻ) còn giữ được bao nhiêu phần độ đậm.
*/
const { execFile, execFileSync } = require('node:child_process');
const { SIZE, calm, ff, fs, join, pool, read } = require('./util.cjs');

const { frame: F, fps } = SIZE;
const KEEP = 0.95; // thu nhỏ rồi phóng lại một lần đã còn 0,90

const gray = (args) => new Promise((ok, no) => {
  calm(execFile('ffmpeg', ['-hide_banner', '-v', 'error', ...args, '-frames:v', '1', '-f', 'rawvideo', '-pix_fmt', 'gray', '-'], { encoding: 'buffer', maxBuffer: 1e9 }, (error, out) => (error ? no(error) : ok(out))));
});
const log = (args) => new Promise((ok, no) => {
  calm(execFile('ffmpeg', ['-hide_banner', ...args, '-f', 'null', '-'], { maxBuffer: 1e8 }, (error, _, text) => (error ? no(error) : ok(text))));
});

/** Phần độ đậm còn lại của nét nhạt: 1 là y nguyên bản quay */
function kept(raw, video) {
  const W = F.width;
  let [was, now, points] = [0, 0, 0];
  for (let y = 40; y < F.height - 40; y += 2) {
    for (let x = 40; x < W - 40; x++) {
      const i = y * W + x;
      // nét ngang hoặc dọc mảnh, nhạt: tối hơn cả hai bên từ 5 đến 45 mức
      for (const d of [3, 3 * W]) {
        const deep = Math.min(raw[i - d], raw[i + d]) - raw[i];
        if (deep < 5 || deep > 45) continue;
        was += deep;
        now += Math.max(0, Math.min(video[i - d], video[i + d]) - video[i]);
        points++;
      }
    }
  }

  return { share: was ? now / was : 1, points };
}

async function check(video) {
  const timing = JSON.parse(read(join(video.dir, 'timing.json')));
  const { out, clips, frames } = timing;
  const bad = [];
  const info = JSON.parse(execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'stream=codec_type,width,height,r_frame_rate,nb_frames,color_space:format=duration', '-of', 'json', out], { encoding: 'utf8' }));
  const film = info.streams.find((s) => s.codec_type === 'video');
  if (film.width !== SIZE.width || film.height !== SIZE.height || film.r_frame_rate !== `${fps}/1`) bad.push(`khổ hình ${film.width}×${film.height}, ${film.r_frame_rate}`);
  if (Number(film.nb_frames) !== frames) bad.push(`số khung ${film.nb_frames}, đúng ra ${frames}`);
  console.log(`  ${film.width}×${film.height}, ${fps} khung/giây, ${Number(info.format.duration).toFixed(1)} giây, màu ${film.color_space}`);

  const sheet = join(video.dir, 'kiem');
  fs.rmSync(sheet, { recursive: true, force: true });
  fs.mkdirSync(sheet);
  const edges = [];
  const looks = pool(4, clips.map((c, n) => async () => {
    const at = (c.frames - (n < clips.length - 1 ? 42 : 90) + c.from) / fps;
    const seek = ['-ss', at.toFixed(3), '-i', out];
    await ff([...seek, '-frames:v', '1', '-vf', 'scale=960:-2:flags=lanczos', join(sheet, `${String(n).padStart(2, '0')}.png`)]);
    if (c.card) return;
    const last = read(join(video.rec, c.id, 'list.txt')).match(/^file (.+)$/gm).at(-1).slice(5);
    // cùng một hệ màu rồi mới so
    const [raw, now] = await Promise.all([gray(['-i', join(video.rec, c.id, last), '-vf', `scale=${F.width}:${F.height}:in_range=pc:out_range=pc`]), gray([...seek, '-vf', `crop=${F.width}:${F.height}:${F.x}:${F.y},scale=in_range=tv:out_range=pc`])]);
    const { share, points } = kept(raw, now);
    if (points > 400) edges.push([c.id, share]);
  }));
  const [dark, loud] = await Promise.all([log(['-hwaccel', 'auto', '-i', out, '-an', '-vf', 'fps=10,scale=320:-2:flags=fast_bilinear,blackdetect=d=0.2:pix_th=0.08']), log(['-i', out, '-vn', '-af', 'ebur128=peak=true:framelog=quiet']).catch(() => ''), looks]);

  const black = [...dark.matchAll(/black_start:([\d.]+)/g)].map((m) => Number(m[1])).filter((t) => t > 0.5 && t < frames / fps - 1.5);
  if (black.length) bad.push(`khung đen ở giây ${black.join(', ')}`);
  const [lufs, peak] = [loud.match(/I:\s+(-?[\d.]+) LUFS/g)?.pop(), loud.match(/Peak:\s+(-?[\d.]+) dBFS/)?.[1]];
  if (lufs) console.log(`  Âm thanh ${lufs.replace(/I:\s+/, '')}, đỉnh ${peak} dBFS`);
  if (Number(peak) > -1) bad.push(`âm thanh gần vỡ (${peak} dBFS)`);
  edges.sort((a, b) => a[1] - b[1]);
  const weak = edges.filter(([, share]) => share < KEEP);
  if (edges.length) console.log(`  Viền mảnh giữ được ${Math.round(edges.reduce((n, [, s]) => n + s, 0) / edges.length * 100)}% độ đậm so với lúc quay, thấp nhất ${Math.round(edges[0][1] * 100)}% (${edges[0][0]})`);
  if (weak.length) bad.push(`viền bị nhạt ở: ${weak.map(([id, s]) => `${id} ${Math.round(s * 100)}%`).join(', ')}`);

  const cols = 4;
  await ff(['-framerate', '1', '-i', join(sheet, '%02d.png'), '-vf', `scale=640:-2,tile=${cols}x${Math.ceil(clips.length / cols)}`, '-frames:v', '1', join(video.dir, 'kiem.png')]);
  console.log(`  Ảnh từng cảnh để xem lại: ${join(video.dir, 'kiem.png')}`);
  if (bad.length) throw new Error(`Chưa đạt: ${bad.join(' · ')}`);
  console.log('✓ Đạt');
}

module.exports = { check, kept };
