{{-- ============================================================
     CHRISTMAS BRANDING — COMMENT OUT THIS @include AFTER XMAS
     Location: resources/views/pages/home.blade.php
     Line:     @include('partials.christmas')
     ============================================================ --}}

{{-- Snow falling --}}
<div id="xmas-snow" style="position:fixed;inset:0;pointer-events:none;z-index:30"></div>

{{-- Optional festive top ribbon --}}
<div class="xmas-ribbon">
    <span class="xmas-ribbon-text">
        🎄 Season's Greetings from Go-Getter Brand Africa 🎁
    </span>
</div>

<style>
    /* ---------- Snow canvas ---------- */
    #xmas-snow { pointer-events: none; }

    /* ---------- Festive ribbon ---------- */
    .xmas-ribbon {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        z-index: 40;
        background: linear-gradient(90deg, #7f1d1d, #b91c1c, #7f1d1d);
        color: #fff;
        text-align: center;
        padding: 6px 0;
        font-size: 13px;
        font-weight: 700;
        letter-spacing: 0.05em;
        box-shadow: 0 2px 12px rgba(0,0,0,0.4);
    }

    .xmas-ribbon-text { display: inline-block; }

    /* Push page content down so the ribbon doesn't cover the hero */
    body { padding-top: 32px; }

    /* ---------- Subtle red/green glow on headings ---------- */
    .xmas-glow {
        text-shadow: 0 0 18px rgba(220, 38, 38, 0.55),
                     0 0 32px rgba(22, 163, 74, 0.25);
    }
</style>

<script>
(function () {
    const container = document.getElementById('xmas-snow');
    if (!container || container.dataset.init) return;
    container.dataset.init = '1';

    const canvas = document.createElement('canvas');
    canvas.style.cssText = 'position:absolute;inset:0;width:100%;height:100%';
    container.appendChild(canvas);
    const ctx = canvas.getContext('2d');

    let W, H;
    function resize() {
        W = canvas.width  = window.innerWidth;
        H = canvas.height = window.innerHeight;
    }
    resize();
    window.addEventListener('resize', resize);

    const flakes = Array.from({ length: 120 }, () => ({
        x: Math.random() * window.innerWidth,
        y: Math.random() * window.innerHeight,
        r: Math.random() * 2.5 + 0.8,
        speed: Math.random() * 0.8 + 0.4,
        drift: Math.random() * 0.6 - 0.3,
        opacity: Math.random() * 0.5 + 0.4,
    }));

    function draw() {
        ctx.clearRect(0, 0, W, H);
        for (const f of flakes) {
            ctx.beginPath();
            ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
            ctx.fillStyle = `rgba(255,255,255,${f.opacity})`;
            ctx.fill();

            f.y += f.speed;
            f.x += f.drift;

            if (f.y > H + 5) { f.y = -5; f.x = Math.random() * W; }
            if (f.x > W + 5)  f.x = -5;
            if (f.x < -5)     f.x = W + 5;
        }
        requestAnimationFrame(draw);
    }
    draw();
})();
</script>

{{-- ==================== END CHRISTMAS BRANDING ==================== --}}
