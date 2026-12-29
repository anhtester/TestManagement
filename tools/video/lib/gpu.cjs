/*
  Xử lý video phải chạy bằng GPU (người dùng yêu cầu 30-12-2026, trên mọi máy). Tự nhận GPU của máy: nén bằng bộ nén của
  NVIDIA, Intel, AMD hoặc Mac; ghép khung hình bằng Vulkan. Không có thì mới dùng CPU, và báo rõ.
*/
const { execFileSync } = require('node:child_process');
const { ff } = require('./util.cjs');

const ENCODERS = [
  { name: 'h264_nvenc', of: 'NVIDIA', best: ['-preset', 'p5', '-tune', 'hq', '-rc', 'vbr', '-cq', '21', '-b:v', '0', '-spatial-aq', '1', '-bf', '0'], small: ['-preset', 'p7', '-tune', 'hq', '-rc', 'vbr', '-multipass', 'fullres', '-spatial-aq', '1'] },
  { name: 'h264_qsv', of: 'Intel', best: ['-preset', 'slow', '-global_quality', '20', '-bf', '0'], small: ['-preset', 'veryslow'] },
  { name: 'h264_amf', of: 'AMD', best: ['-quality', 'quality', '-rc', 'cqp', '-qp_i', '19', '-qp_p', '20'], small: ['-quality', 'quality', '-rc', 'vbr_peak'] },
  { name: 'h264_videotoolbox', of: 'Mac', best: ['-q:v', '80'], small: [] },
];
const CPU = { name: 'libx264', of: 'CPU', best: ['-preset', 'veryfast', '-crf', '16', '-bf', '0'], small: ['-preset', 'medium', '-tune', 'animation'] };
const VULKAN = ['-init_hw_device', 'vulkan=vk', '-filter_hw_device', 'vk'];

let found = null;

async function gpu() {
  if (found) return found;
  const works = (args) => ff(args).then(() => true, () => false);
  const known = execFileSync('ffmpeg', ['-hide_banner', '-encoders'], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
  let encoder = CPU;
  for (const e of ENCODERS) {
    // có tên trong ffmpeg chưa chắc máy có: thử nén thật vài khung 4K
    if (known.includes(e.name) && await works(['-f', 'lavfi', '-i', 'color=s=3840x2160:r=60:d=0.2', '-pix_fmt', 'yuv420p', '-c:v', e.name, ...e.best, '-f', 'null', '-'])) {
      encoder = e;
      break;
    }
  }
  const vulkan = await works([...VULKAN, '-f', 'lavfi', '-i', 'color=s=3840x2160:r=60:d=0.2', '-filter_complex', '[0]format=yuv420p,split[a][b];[a]hwupload[x];[b]crop=640:64,hwupload[y];[x][y]overlay_vulkan=0:0,hwdownload,format=yuv420p[v]', '-map', '[v]', '-f', 'null', '-']);
  console.log(`  GPU: nén ${encoder === CPU ? 'bằng CPU' : `bằng ${encoder.name} (${encoder.of})`}, ghép khung ${vulkan ? 'bằng Vulkan' : 'bằng CPU'}`);
  if (encoder === CPU || !vulkan) console.log('  ! Có khâu phải chạy bằng CPU: máy không có GPU phù hợp, hoặc driver, ffmpeg thiếu hỗ trợ. Cài driver mới và bản ffmpeg đầy đủ rồi chạy lại.');

  found = {
    vulkan, best: ['-c:v', encoder.name, ...encoder.best], small: ['-c:v', encoder.name, ...encoder.small],
    device: vulkan ? VULKAN : [],
    up: vulkan ? ',hwupload' : '', // đưa khung hình lên GPU
    down: vulkan ? 'hwdownload,format=yuv420p,' : '',
    over: (x, y) => (vulkan ? `overlay_vulkan=${x}:${y}` : `overlay=${x}:${y}`),
    fade: vulkan ? 'xfade_vulkan' : 'xfade',
    half: vulkan ? 'format=yuv420p,hwupload,scale_vulkan=1920:1080,hwdownload,format=yuv420p' : 'scale=1920:1080:flags=lanczos',
  };

  return found;
}

module.exports = { gpu };
