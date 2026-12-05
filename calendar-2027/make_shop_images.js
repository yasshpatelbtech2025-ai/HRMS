// Usage: render the PDF pages first, then run this with Playwright available:
//   pdftoppm -r 200 -png you_pretend_to_see_life_clearly_yearly_2027.pdf RENDERS/p
//   (detail shots also need RENDERS/crop-fri.png and RENDERS/crop-oct24.png: 400-dpi crops of the Feb and Oct grids)
//   node make_shop_images.js RENDERS shop-images
// Renders square product images (2048x2048) for a Shopify listing from the calendar page renders.
const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');

const HI = process.argv[2];          // folder with p-01.png .. p-25.png (200 dpi) + crops
const OUT = process.argv[3];
const pg = n => 'file://' + path.join(HI, `p-${String(n).padStart(2, '0')}.png`);

const NOISE = `url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='300' height='300'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='2' stitchTiles='stitch'/><feColorMatrix values='0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 .055 0'/></filter><rect width='100%' height='100%' filter='url(%23n)'/></svg>")`;

const base = (bg, body, extraCss = '') => `<!doctype html><html><head><meta charset="utf-8"><style>
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:1024px;height:1024px;overflow:hidden}
body{position:relative;font-family:Inter,sans-serif;background:${bg}}
body::after{content:"";position:absolute;inset:0;background:${NOISE};pointer-events:none;z-index:50}
.page{position:absolute;background-size:cover;background-position:center;border-radius:1.5px}
.flat{box-shadow:0 1px 1px rgba(0,0,0,.25),0 10px 18px -6px rgba(0,0,0,.35),0 30px 60px -20px rgba(0,0,0,.35)}
/* table-top tent calendar */
.stage{position:absolute;perspective:2400px}
.tent{position:absolute;left:0;top:0;transform-style:preserve-3d}
.face{position:absolute;left:0;top:0;transform-origin:50% 0;backface-visibility:hidden;background-size:cover;background-position:center}
.face.front::after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(255,255,255,.07),rgba(255,255,255,0) 35%,rgba(0,0,0,.18));}
.face.back{background:linear-gradient(180deg,#2b2b2b,#141414 70%,#0c0c0c);backface-visibility:visible}
.face.front{box-shadow:inset 0 -3px 0 rgba(255,255,255,.08)}
.wire{position:absolute;left:0;right:0;top:-9px;height:20px;display:flex;justify-content:center;gap:5.5px;transform:translateZ(1px)}
.wire i{display:block;width:6px;height:20px;border-radius:3.5px;border:2.2px solid #c8c8c8;border-top-color:#f2f2f2;border-bottom-color:#8a8a8a;box-shadow:0 1px 1.5px rgba(0,0,0,.45)}
.wire i:nth-child(2n){margin-right:3px}
.hole{position:absolute;left:0;right:0;top:4px;height:6px;display:flex;justify-content:center;gap:5.5px}
.shadow{position:absolute;border-radius:50%;filter:blur(22px)}
.cap{position:absolute;color:#1d1d1d;letter-spacing:.02em}
${extraCss}
</style></head><body>${body}</body></html>`;

// Tent calendar: two boards meeting at a wire-o apex; front shows `img`.
function tent({ img, x, y, w, lean = 21, rotY = -22, rotZ = 0, shadow = 'rgba(0,0,0,.45)', back = null }) {
  const h = Math.round(w * 576 / 792);
  const loops = Math.floor((w - 40) / 13);
  const rad = lean * Math.PI / 180, D = 2 * h * Math.sin(rad), Hs = h * Math.cos(rad);
  const sideX = rotY < 0 ? w : 0;   // the side that turns toward the camera
  const side = `<div class="face side" style="left:${sideX - D / 2}px;width:${D}px;height:${Hs}px;transform-origin:50% 0;transform:rotateY(90deg);clip-path:polygon(50% 0,100% 100%,0 100%);background:linear-gradient(${rotY < 0 ? 90 : 270}deg,#070707,#1d1d1d 55%,#2a2a2a);backface-visibility:visible"></div>`;
  const wire = '<i></i>'.repeat(loops);
    return `
  <div class="shadow amb" style="background:${shadow}"></div><div class="shadow contact" style="background:${shadow}"></div>
  <div class="stage" style="left:${x}px;top:${y}px;width:${w}px;height:${h}px;perspective-origin:50% 30%">
    <div class="tent" style="width:${w}px;height:${h}px;transform:rotateY(${rotY}deg) rotateZ(${rotZ}deg)">
      <div class="face back" style="width:${w}px;height:${h}px;transform:rotateY(180deg) rotateX(${lean}deg);${back ? `background-image:url(${back});background-size:cover;filter:brightness(.55)` : ''}"></div>
      ${side}
      <div class="face front" style="width:${w}px;height:${h}px;transform:rotateX(${lean}deg);background-image:url(${img})"></div>
      <div class="face" style="top:-12px;width:${w}px;height:34px;transform-origin:50% 12px;transform:rotateX(${lean}deg) translateZ(1.5px)">
        <div class="hole" style="top:16px">${'<b style="display:block;width:6px;height:6px;border-radius:50%;background:#000;opacity:.9"></b>'.repeat(loops)}</div>
        <div class="wire" style="top:3px">${wire}</div>
      </div>
    </div>
  </div>`;
}

const STONE = 'radial-gradient(120% 90% at 50% 30%,#efede9 0%,#dedad4 55%,#cbc6be 100%)';
const RED = 'radial-gradient(120% 90% at 50% 30%,#d3222a 0%,#b8141b 55%,#8f0d12 100%)';
const INK = 'radial-gradient(120% 90% at 50% 25%,#2a2a2a 0%,#141414 60%,#070707 100%)';

const scenes = {
  '01-hero': base(STONE, tent({ img: pg(1), x: 160, y: 240, w: 700, rotY: -30, lean: 24 })),

  '02-january-spread': base(STONE, `
    <div class="page flat" style="left:70px;top:78px;width:580px;height:422px;background-image:url(${pg(3)});transform:rotate(-2.5deg)"></div>
    <div class="page flat" style="left:376px;top:528px;width:580px;height:422px;background-image:url(${pg(2)});transform:rotate(2deg)"></div>
    <div class="cap" style="left:74px;top:600px;width:260px;font-size:21px;font-weight:600;line-height:1.35">Every month:</div>
    <div class="cap" style="left:74px;top:632px;width:270px;font-size:18px;color:#4a4a4a;line-height:1.5">a title page with its own handwritten line, then the date grid.</div>`),

  '03-october': base(RED, tent({ img: pg(21), x: 164, y: 240, w: 700, rotY: 30, lean: 24, shadow: 'rgba(50,0,0,.75)' })),

  '04-all-months': base(STONE, (() => {
    const W = 286, H = Math.round(W * 576 / 792), gx = 26, gy = 26;
    const x0 = (1024 - 3 * W - 2 * gx) / 2, y0 = 110;
    let s = `<div class="cap" style="left:${x0}px;top:52px;font-size:20px;font-weight:600;letter-spacing:.14em">12 MONTHS · 2027</div>`;
    for (let m = 0; m < 12; m++) {
      const c = m % 3, r = Math.floor(m / 3);
      s += `<div class="page flat" style="left:${x0 + c * (W + gx)}px;top:${y0 + r * (H + gy)}px;width:${W}px;height:${H}px;background-image:url(${pg(2 * m + 3)})"></div>`;
    }
    return s;
  })()),

  '05-all-grids': base(STONE, (() => {
    const W = 286, H = Math.round(W * 576 / 792), gx = 26, gy = 26;
    const x0 = (1024 - 3 * W - 2 * gx) / 2, y0 = 110;
    const names = ['JAN','FEB','MAR','APR','MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC'];
    let s = `<div class="cap" style="left:${x0}px;top:52px;font-size:20px;font-weight:600;letter-spacing:.14em">EVERY DATE OF 2027</div>`;
    for (let m = 0; m < 12; m++) {
      const c = m % 3, r = Math.floor(m / 3);
      const L = x0 + c * (W + gx), T = y0 + r * (H + gy);
      s += `<div class="page flat" style="left:${L}px;top:${T}px;width:${W}px;height:${H}px;background-image:url(${pg(2 * m + 2)})"></div>
            <div class="cap" style="left:${L + 8}px;top:${T + 6}px;font-size:10px;font-weight:600;letter-spacing:.12em;color:${m === 9 ? '#111' : '#9a9a9a'}">${names[m]}</div>`;
    }
    return s;
  })()),

  '06-detail-friday': base(INK, `
    <div class="page" style="left:-60px;top:-60px;width:1144px;height:1144px;background-image:url(file://${path.join(HI, 'crop-fri.png')});transform:rotate(-6deg)"></div>`),

  '07-detail-october-24': base(RED, `
    <div class="page" style="left:-50px;top:-50px;width:1124px;height:1124px;background-image:url(file://${path.join(HI, 'crop-oct24.png')});transform:rotate(4deg)"></div>`),

  '08-size-and-specs': base(STONE, `
    <div class="page flat" style="left:182px;top:170px;width:660px;height:480px;background-image:url(${pg(2)})"></div>
    <div style="position:absolute;left:182px;top:128px;width:660px;height:1px;background:#3a3a3a"></div>
    <div style="position:absolute;left:182px;top:120px;width:1px;height:17px;background:#3a3a3a"></div>
    <div style="position:absolute;left:841px;top:120px;width:1px;height:17px;background:#3a3a3a"></div>
    <div class="cap" style="left:182px;width:660px;top:96px;text-align:center;font-size:15px;font-weight:500;background:none"><span style="background:#e9e7e3;padding:0 10px">11 in · 27.9 cm</span></div>
    <div style="position:absolute;left:878px;top:170px;width:1px;height:480px;background:#3a3a3a"></div>
    <div style="position:absolute;left:870px;top:170px;width:17px;height:1px;background:#3a3a3a"></div>
    <div style="position:absolute;left:870px;top:649px;width:17px;height:1px;background:#3a3a3a"></div>
    <div class="cap" style="left:892px;top:398px;font-size:15px;font-weight:500;line-height:1.35">8 in<br>20.3 cm</div>
    <div class="cap" style="left:182px;top:720px;font-size:34px;font-weight:600;letter-spacing:-.01em">you pretend to see life clearly, yearly</div>
    <div class="cap" style="left:182px;top:774px;font-size:19px;color:#4a4a4a;line-height:1.7">2027 table-top calendar · landscape<br>25 pages: cover + 12 month title pages + 12 date grids<br>Week starts Sunday · Fridays in red · October in red</div>`),
};

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1024, height: 1024 }, deviceScaleFactor: 2 });
  fs.mkdirSync(OUT, { recursive: true });
  for (const [name, html] of Object.entries(scenes)) {
    const f = path.join(__dirname, name + '.html');
    fs.writeFileSync(f, html);
    await page.goto('file://' + f);
    await page.evaluate(() => document.fonts.ready);
    await page.evaluate(() => {
      const f = document.querySelector('.face.front'), b = document.querySelector('.face.back');
      if (!f) return;
      const r = f.getBoundingClientRect(), q = b.getBoundingClientRect();
      const L = Math.min(r.left, q.left), R = Math.max(r.right, q.right), B = r.bottom;
      const amb = document.querySelector('.amb'), con = document.querySelector('.contact');
      Object.assign(amb.style, {left: (L - 30) + 'px', width: (R - L + 60) + 'px', top: (B - 70) + 'px', height: '110px', opacity: .55, filter: 'blur(30px)'});
      Object.assign(con.style, {left: (r.left + 10) + 'px', width: (r.width - 20) + 'px', top: (B - 12) + 'px', height: '22px', opacity: .8, filter: 'blur(8px)', borderRadius: '50%'});
    });
    await page.waitForTimeout(150);
    await page.screenshot({ path: path.join(OUT, name + '.png') });
    console.log('rendered', name);
  }
  await browser.close();
})();
