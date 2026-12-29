#!/usr/bin/env node
/*
  Tạo video giới thiệu và hướng dẫn của TestManagement. Kịch bản ở tools/video/kich-ban/, cách làm ở skill tao-video.
    node tools/video/video.cjs                      xem các kịch bản và giọng đọc
    node tools/video/video.cjs up [--moi]           dựng bản sao app để quay (--moi: chép lại mã và dữ liệu)
    node tools/video/video.cjs quay <video> [cảnh…] quay cả video hoặc vài cảnh
    node tools/video/video.cjs giong <video> [--giong <tên>] [--nhap <file|link>] [--canh <cảnh>]
    node tools/video/video.cjs ghep <video> [--giong <tên>] [--nhe]   ghép ra dist/, --nhe thêm bản dưới 30 MB
    node tools/video/video.cjs kiem <video>         kiểm video đã ghép, có soi viền
    node tools/video/video.cjs down                 dọn bản sao app
  Cần: Chrome, Playwright cài toàn máy, ffmpeg, MySQL đang chạy, VS Code (cảnh terminal). Thư mục làm việc: ../tm-video (TM_VIDEO_DIR).
*/
const { WORK, fs, join, read, script } = require('./lib/util.cjs');

const [command, ...rest] = process.argv.slice(2);
const names = [];
const flags = {};
for (let i = 0; i < rest.length; i++) {
  if (!rest[i].startsWith('--')) names.push(rest[i]);
  else if (['--giong', '--nhap', '--canh'].includes(rest[i])) flags[rest[i].slice(2)] = rest[++i];
  else flags[rest[i].slice(2)] = true;
}

function list() {
  const dir = join(__dirname, 'kich-ban');
  const { 'mac-dinh': usual, giong } = JSON.parse(read(join(__dirname, 'giong-doc.json')));
  console.log('Kịch bản:');
  fs.readdirSync(dir).filter((f) => f.endsWith('.cjs')).forEach((f) => {
    const v = script(f.slice(0, -4));
    console.log(`  ${v.id.padEnd(24)} ${v.type === 'huong-dan' ? 'hướng dẫn' : 'giới thiệu'}, ${v.scenes.length} cảnh · ${v.title}`);
  });
  console.log('Giọng đọc:');
  Object.entries(giong).forEach(([id, g]) => console.log(`  ${id.padEnd(24)} ${g.ten}${id === usual ? ' · mặc định' : ''}`));
  console.log(`Thư mục làm việc: ${WORK}`);
}

const commands = {
  up: () => require('./lib/sandbox.cjs').up({ fresh: Boolean(flags.moi) }),
  down: () => require('./lib/sandbox.cjs').down(),
  quay: () => require('./lib/record.cjs').record(script(names[0]), names.slice(1)),
  giong: () => require('./lib/voice.cjs').voice(script(names[0]), { name: flags.giong, file: flags.nhap, scene: flags.canh }),
  ghep: () => require('./lib/build.cjs').build(script(names[0]), { voice: flags.giong, light: Boolean(flags.nhe) }),
  kiem: () => require('./lib/check.cjs').check(script(names[0])),
};

(async () => {
  if (!command) return list();
  if (!commands[command]) throw new Error(`Không có lệnh "${command}". Xem đầu file tools/video/video.cjs.`);
  await commands[command]();
})().then(() => process.exit(0), (error) => {
  console.error(`✗ ${error.message}`);
  process.exit(1);
});
