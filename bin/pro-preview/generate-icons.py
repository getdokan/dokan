"""Draws the animated module icons. Usage: python3 generate.py <output folder>

The square and its main shape stay still. Only a small inner part moves, then rests. It plays four times and stops.
"""
import math, os, sys

OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)

BASE = '.m{animation:m 4s ease-in-out 4 both;transform-box:fill-box;transform-origin:center}'
STILL = '@media (prefers-reduced-motion:reduce){*{animation:none!important}}'


def save(name, bg, body, css, size=320):
    svg = (f'<svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" viewBox="0 0 {size} {size}" fill="none">'
           f'<style>{BASE}{css}{STILL}</style>' + (f'<rect width="{size}" height="{size}" fill="{bg}"/>' if bg else '') + body + '</svg>')
    open(f'{OUT}/{name}.svg', 'w').write(svg)
    print(name, len(svg))


# The truck leans forward and its speed lines stretch.
O, B = '#fe710d', '#fcbab7'
save('delivery-time', B,
     '<g class="m">'
     f'<path d="M84 78h104a12 12 0 0 1 12 12v128H84a13 13 0 0 1-13-13V91a13 13 0 0 1 13-13z" fill="{O}"/>'
     f'<path d="M210 121h32a12 12 0 0 1 10 5l25 36a12 12 0 0 1 2 7v37a12 12 0 0 1-12 12h-57zM210 138v27h46l-17-24a7 7 0 0 0-6-3z" fill="{O}" fill-rule="evenodd"/>'
     f'<g fill="{B}"><rect x="60" y="107" width="57" height="13" rx="6.5"/><rect x="60" y="138" width="43" height="14" rx="7"/><rect x="60" y="169" width="51" height="13" rx="6.5"/></g>'
     f'<g fill="{O}"><g class="l"><rect x="51" y="120" width="70" height="18" rx="9"/></g><g class="l"><rect x="41" y="152" width="70" height="17" rx="8.5"/></g></g>'
     f'<g fill="{O}"><circle cx="120" cy="219" r="25"/><circle cx="235" cy="219" r="25"/></g><g fill="{B}"><circle cx="120" cy="219" r="11"/><circle cx="235" cy="219" r="11"/></g></g>',
     '@keyframes m{0%,30%,to{transform:none}10%{transform:translateX(9px)}20%{transform:translateX(-3px)}}'
     '.l{animation:l 4s ease-in-out 4 both;transform-box:fill-box;transform-origin:right}@keyframes l{0%,30%,to{transform:none}10%{transform:scaleX(1.25)}20%{transform:scaleX(.85)}}')

# The three lines of the E slide out one after another.
bar = lambda y, d: f'<rect class="m" style="animation-delay:{d}s" x="152" y="{y}" width="52" height="17" fill="#eddbcf"/>'
save('elementor', '#eddbcf', '<circle cx="160" cy="159" r="85" fill="#ed01ee"/><rect x="118" y="117" width="18" height="86" fill="#eddbcf"/>' + bar(117, .3) + bar(151, .42) + bar(185, .54),
     '.m{transform-origin:left}@keyframes m{0%,24%,to{transform:none}10%{transform:scaleX(.3)}}')

# One arrow goes down while the other goes up.
save('export-import', '#c6e7ff', '<g fill="#007afe"><g class="m"><rect x="115" y="91" width="13" height="112" rx="6.5"/><path d="M96 191h51c6 0 8 6 4 10l-24 26a8 8 0 0 1-11 0l-24-26c-4-4-2-10 4-10z"/></g>'
     '<g class="m u"><rect x="190" y="118" width="13" height="112" rx="6.5"/><path d="M171 129h52c6 0 8-6 4-10l-24-26a8 8 0 0 0-11 0l-24 26c-4 4-3 10 3 10z"/></g></g>',
     '.m{animation-delay:.6s}@keyframes m{0%,32%,to{transform:none}12%{transform:translateY(16px)}22%{transform:translateY(-5px)}}.u{animation-name:u}@keyframes u{0%,32%,to{transform:none}12%{transform:translateY(-16px)}22%{transform:translateY(5px)}}')

# The pin hops on the map.
G, GB = '#01c16e', '#c9ffde'
PIN = 'M159 62a63 63 0 0 1 63 63c0 34-32 71-55 95a11 11 0 0 1-16 0c-23-24-55-61-55-95a63 63 0 0 1 63-63z'
save('geolocation', GB, f'<path d="M96 183h127a10 10 0 0 1 9 6l23 56a9 9 0 0 1-9 12H72a9 9 0 0 1-8-12l23-56a10 10 0 0 1 9-6z" fill="{G}"/>'
     f'<g class="m"><path d="{PIN}" fill="{G}" stroke="{GB}" stroke-width="26" stroke-linejoin="round" paint-order="stroke"/><circle cx="159" cy="125" r="23" fill="{GB}"/></g>',
     '.m{transform-origin:bottom;animation-delay:.2s}@keyframes m{0%,34%,to{transform:none}10%{transform:translateY(-20px)}20%{transform:translateY(0) scaleY(.96)}27%{transform:translateY(-6px)}}')

# The two bubbles talk in turn.
C, CB = '#07a5da', '#ccf3ff'
save('live-chat', CB, f'<g class="m b"><path d="M187 122a56 56 0 0 1 49 78l5 28a8 8 0 0 1-9 9l-22-5a56 56 0 0 1-78-31" fill="{CB}" stroke="{C}" stroke-width="13" stroke-linejoin="round" stroke-linecap="round"/></g>'
     f'<g class="m"><path d="M134 78a63 63 0 1 1-24 121l-26 5a11 11 0 0 1-13-13l6-26A63 63 0 0 1 134 78z" fill="{C}"/></g>',
     '.m{transform-origin:20% 90%}.b{transform-origin:90% 95%;animation-delay:.6s}@keyframes m{0%,26%,to{transform:none}10%{transform:scale(1.09)}18%{transform:scale(.98)}}')

# The glass looks around.
L = '#28c163'
save('live-search', '#c9ffde', f'<g class="m"><circle cx="146" cy="148" r="63" stroke="{L}" stroke-width="13"/><circle cx="146" cy="148" r="44" fill="{L}"/><path d="M194 197l41 40" stroke="{L}" stroke-width="14" stroke-linecap="round"/></g>',
     '.m{animation-delay:.4s}@keyframes m{0%,40%,to{transform:none}10%{transform:translate(-12px,-8px)}20%{transform:translate(10px,-10px)}30%{transform:translate(6px,8px)}}')

# The line on the plan card fills again, like a renewal.
save('vendor-subscription', '#c9ffde', '<rect x="50" y="78" width="222" height="166" rx="26" fill="#28c163"/><rect x="71" y="103" width="163" height="22" rx="4" fill="#7fdca3"/><rect class="m" x="71" y="103" width="163" height="22" rx="4" fill="#e4ffef"/>',
     '.m{transform-origin:left;animation-delay:.3s}@keyframes m{0%{transform:none}8%{transform:scaleX(0)}34%,to{transform:none}}')

# The gear turns and the head tilts, as if listening.
N, NB = '#007afe', '#c6e7ff'
teeth = ''.join(f'<rect x="208" y="179" width="22" height="20" rx="5" transform="rotate({a} 219 226)"/>' for a in range(0, 360, 45))
save('vendor-support', NB,
     f'<path d="M52 216c0-32 22-55 51-59 8 21 59 21 68 0 30 4 51 27 51 59v26H67a15 15 0 0 1-15-15z" fill="{N}"/>'
     f'<g class="h"><path d="M137 66c22 0 37 16 37 40 0 29-16 55-37 55s-37-26-37-55c0-24 15-40 37-40z" fill="{N}"/>'
     f'<path d="M85 98a52 48 0 0 1 104 0" stroke="{N}" stroke-width="9"/><rect x="75" y="96" width="20" height="43" rx="6" fill="{N}"/><rect x="180" y="96" width="20" height="43" rx="6" fill="{N}"/>'
     f'<path d="M94 132l24 9h15" stroke="{NB}" stroke-width="24" stroke-linecap="round" stroke-linejoin="round"/><path d="M90 134l26 8h15" stroke="{N}" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/></g>'
     f'<circle cx="219" cy="226" r="59" fill="{NB}"/><g class="m"><g fill="{N}">{teeth}</g><circle cx="219" cy="226" r="27" stroke="{N}" stroke-width="18"/></g>',
     '.m{animation-delay:.5s}@keyframes m{0%{transform:none}38%,to{transform:rotate(180deg)}}'
     '.h{animation:h 4s ease-in-out 4 both;animation-delay:.5s;transform-origin:137px 160px}@keyframes h{0%,38%,to{transform:none}12%{transform:rotate(-7deg)}26%{transform:rotate(5deg)}}')

# The tick is drawn again.
pts = []
for i in range(16):
    r = 88 if i % 2 == 0 else 74
    a = math.pi * i / 8
    pts.append((159 + r * math.sin(a), 160 - r * math.cos(a)))
mid = lambda a, b: ((a[0] + b[0]) / 2, (a[1] + b[1]) / 2)
start = mid(pts[-1], pts[0])
badge = f'M{start[0]:.1f} {start[1]:.1f}' + ''.join(f'Q{p[0]:.1f} {p[1]:.1f} {mid(p, pts[(i + 1) % 16])[0]:.1f} {mid(p, pts[(i + 1) % 16])[1]:.1f}' for i, p in enumerate(pts)) + 'z'
save('vendor-verification', NB, f'<path d="{badge}" fill="{N}" stroke="{N}" stroke-width="6" stroke-linejoin="round"/><path class="m" d="M127 166l21 20 43-45" pathLength="1" stroke="{NB}" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"/>',
     '.m{stroke-dasharray:1 1.2;animation-delay:.3s}@keyframes m{0%{stroke-dashoffset:0;opacity:1}6%{stroke-dashoffset:0;opacity:0}7%{stroke-dashoffset:1;opacity:1}28%,to{stroke-dashoffset:0;opacity:1}}')

# A coin drops into the wallet and the flap moves.
save('payouts', None, '<rect width="44" height="44" fill="#ede9fe"/><g transform="translate(10 10)" stroke="#7047eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
     '<circle class="k" cx="11.5" cy="-2" r="3" fill="#7047eb" stroke="none"/><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4M21 16v4a1 1 0 0 1-1 1H5a2 2 0 0 1-2-2V5"/><path class="m" fill="#ede9fe" d="M21 12h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/></g>',
     '@keyframes m{0%,16%,40%,to{transform:none}24%{transform:translateX(-5px)}33%{transform:translateX(1.5px)}}'
     '.k{opacity:0;animation:k 4s ease-in 4 both}@keyframes k{0%{opacity:0;transform:translateY(-6px)}4%{opacity:1;transform:translateY(-4px)}16%{opacity:1;transform:translateY(4px)}19%,to{opacity:0;transform:translateY(5px)}}', 44)

# PayPal's front letter moves a little. The logo itself is not changed.
save('paypal', None, '<rect width="44" height="44" fill="#eaf9ff"/>'
     '<path d="M30.762 15.625v.454c-1.049 5.141-4.343 6.804-8.687 6.804h-2.246c-.449 0-.899.454-1.049.907l-1.498 9.224c0 .302.15.605.599.605h3.894c.449 0 .899-.302.899-.756v-.151l.749-4.687v-.302c0-.454.449-.756.899-.756h.599c3.744 0 6.74-1.512 7.489-6.048.3-1.815.15-3.478-.749-4.536-.15-.302-.449-.605-.899-.756z" fill="#139ad6"/>'
     '<g class="m"><path d="M29.674 11.422c-1.053-1.198-3.009-1.797-5.716-1.797h-7.521c-.451 0-.902.449-1.053.899l-3.008 19.618c0 .449.301.749.602.749h4.663l1.203-7.338v.3c.151-.449.602-.899 1.053-.899h2.256c4.362 0 7.672-1.797 8.725-6.739v-.449c-.151 0-.151 0 0 0 .15-1.947-.151-3.145-1.203-4.343z" fill="#263b80"/>'
     '<path d="M29.58 14.999c-.148 0-.296-.155-.444-.155s-.296 0-.444-.154c-.592-.154-1.185-.154-1.925-.154h-5.776c-.148 0-.296 0-.444.154-.296.154-.444.463-.444.772l-1.185 8.034v.309c.148-.463.592-.927 1.037-.927h2.221c4.295 0 7.553-1.854 8.59-6.952 0-.154 0-.309.148-.463-.296-.154-.444-.309-.741-.309-.444-.155-.444-.155-.592-.155z" fill="#232c65"/></g>',
     '@keyframes m{0%,30%,to{transform:none}10%{transform:translate(-4px,-2.5px)}20%{transform:translate(1px,.5px)}}', 44)
