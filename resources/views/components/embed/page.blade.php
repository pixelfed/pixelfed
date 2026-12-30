@props(['title', 'theme' => 'auto'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $theme === 'dark', 'light' => $theme === 'light'])>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $title }}</title>
<base target="_blank">
<style>
:root{--bg:#fff;--ink:#111113;--mute:#6e6e73;--line:#e5e5ea;--tile:#f5f5f7;--accent:#0066cc;--btn:#111113;--btn-ink:#fff}
@media (prefers-color-scheme:dark){:root:not(.light){--bg:#1c1c1e;--ink:#f5f5f7;--mute:#a1a1a6;--line:#2c2c2e;--tile:#2c2c2e;--accent:#4da3ff;--btn:#f5f5f7;--btn-ink:#111113}}
:root.dark{--bg:#1c1c1e;--ink:#f5f5f7;--mute:#a1a1a6;--line:#2c2c2e;--tile:#2c2c2e;--accent:#4da3ff;--btn:#f5f5f7;--btn-ink:#111113}
*,::before,::after{box-sizing:border-box}
html,body{margin:0;padding:0;background:transparent}
body{color:var(--ink);font:14px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,Roboto,Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased}
a{color:inherit;text-decoration:none}
svg{display:block;flex-shrink:0}
.card{width:100%;max-width:540px;margin:0 auto;overflow:hidden;border:1px solid var(--line);border-radius:16px;background:var(--bg)}
.head{display:flex;align-items:center;gap:10px;padding:12px 12px 12px 14px}
.avatar{width:36px;height:36px;flex-shrink:0;border-radius:50%;object-fit:cover;background:var(--tile)}
.who{display:flex;flex-direction:column;min-width:0;flex:1;line-height:1.3}
.name,.handle{overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.name{font-weight:600}
.handle{font-size:12.5px;color:var(--mute)}
.btn{display:inline-flex;align-items:center;justify-content:center;height:32px;padding:0 14px;flex-shrink:0;border-radius:999px;background:var(--btn);color:var(--btn-ink);font-size:13px;font-weight:600}
.btn.soft{background:var(--tile);color:var(--ink)}
.media{position:relative;display:block;width:100%;overflow:hidden;background:var(--tile)}
.media img{display:block;width:100%;height:100%;object-fit:cover}
.slides{display:flex;height:100%;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none}
.slides::-webkit-scrollbar{display:none}
.slide{flex:0 0 100%;height:100%;scroll-snap-align:start}
.badge{position:absolute;padding:3px 9px;border-radius:999px;background:rgba(17,17,19,.6);color:#fff;font-size:12px;font-weight:600}
.arrow{position:absolute;top:50%;width:32px;height:32px;margin-top:-16px;display:flex;align-items:center;justify-content:center;padding:0;border:0;border-radius:50%;background:rgba(255,255,255,.92);color:#111113;box-shadow:0 2px 8px rgba(0,0,0,.18);cursor:pointer}
.arrow[hidden]{display:none}
.prev{left:12px}.next{right:12px}
.dots{position:absolute;left:0;right:0;bottom:12px;display:flex;justify-content:center;gap:5px}
.dot{width:6px;height:6px;border-radius:50%;background:rgba(255,255,255,.5)}
.dot.on{background:#fff}
.play{position:absolute;left:50%;top:50%;width:64px;height:64px;margin:-32px 0 0 -32px;display:flex;align-items:center;justify-content:center;border-radius:50%;background:rgba(17,17,19,.55);color:#fff}
.bar{display:flex;align-items:center;gap:16px;padding:12px 14px 4px;font-size:13.5px;font-weight:600}
.stat{display:inline-flex;align-items:center;gap:6px}
.view{margin-left:auto;color:var(--accent);font-weight:600}
.caption{margin:4px 14px 0;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;overflow-wrap:anywhere}
.caption b{font-weight:600}
.time{display:block;margin:8px 14px 14px;font-size:12px;color:var(--mute)}
.foot{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 14px;font-size:13px}
.foot .muted{color:var(--mute)}
.profile{display:flex;flex-direction:column;gap:12px;padding:18px 16px 16px}
.top{display:flex;align-items:center;gap:14px}
.top .avatar{width:64px;height:64px}
.top .name{font-size:19px;font-weight:700;letter-spacing:-.02em}
.counts{margin-top:4px;font-size:13px}
.counts span{color:var(--mute)}
.counts b{font-weight:600}
.bio{margin:0;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;overflow-wrap:anywhere}
.actions{display:flex;gap:8px}
.actions .btn{flex:1;height:36px;font-size:14px}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:2px}
.tile{position:relative;display:block;aspect-ratio:1;overflow:hidden;background:var(--tile)}
.tile img{display:block;width:100%;height:100%;object-fit:cover}
.tile svg{position:absolute;top:8px;right:8px;color:#fff;filter:drop-shadow(0 1px 2px rgba(0,0,0,.5))}
.empty{padding:28px 16px;text-align:center;color:var(--mute)}
.gone{display:flex;flex-direction:column;align-items:center;gap:8px;padding:40px 28px 32px;text-align:center}
.gone .icon{width:52px;height:52px;margin-bottom:6px;display:flex;align-items:center;justify-content:center;border-radius:50%;background:var(--tile)}
.gone b{font-size:16px;font-weight:600}
.gone p{margin:0;color:var(--mute)}
.gone a{margin-top:10px;font-size:13px;font-weight:600;color:var(--accent)}
:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.vh{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
</style>
</head>
<body>
{{ $slot }}
<script>
(function () {
    var legacy = null;
    var card = document.querySelector('.card');
    function send() {
        if (window.parent === window || !card) {
            return;
        }
        var height = Math.ceil(card.getBoundingClientRect().height);
        window.parent.postMessage({ type: 'pixelfed:embed', height: height }, '*');
        if (legacy !== null) {
            window.parent.postMessage({ type: 'setHeight', id: legacy, height: height }, '*');
        }
    }
    window.addEventListener('message', function (event) {
        var data = event.data || {};
        if (event.source === window.parent && data.type === 'setHeight') {
            legacy = data.id;
            send();
        }
    });
    if (card && 'ResizeObserver' in window) {
        new ResizeObserver(send).observe(card);
    }
    window.addEventListener('load', send);
    send();
    document.querySelectorAll('[data-slides]').forEach(function (root) {
        var track = root.querySelector('.slides');
        var prev = root.querySelector('.prev');
        var next = root.querySelector('.next');
        var counter = root.querySelector('.count');
        var dots = root.querySelectorAll('.dot');
        var total = track.children.length;
        function index() {
            return Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
        }
        function update() {
            var current = index();
            prev.hidden = current === 0;
            next.hidden = current >= total - 1;
            counter.textContent = (current + 1) + ' / ' + total;
            dots.forEach(function (dot, i) {
                dot.classList.toggle('on', i === current);
            });
        }
        function go(step) {
            track.scrollTo({ left: (index() + step) * track.clientWidth, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
        prev.addEventListener('click', function () { go(-1); });
        next.addEventListener('click', function () { go(1); });
        track.addEventListener('scroll', update, { passive: true });
        update();
    });
})();
</script>
</body>
</html>
