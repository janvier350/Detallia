<?php if ((int) date('n') === 12): ?>
<!-- Decorado navideño (diciembre): Santa en trineo + nevada. Solo visual. -->
<style>
    .xmas-snow { position: fixed; inset: 0; pointer-events: none; z-index: 1; overflow: hidden; }
    .xmas-snow span {
        position: absolute; top: -10px; color: #cfe3ff; line-height: 1;
        text-shadow: 0 0 3px rgba(0,0,0,.12); opacity: .7;
        animation: xmas-fall linear infinite;
    }
    @keyframes xmas-fall {
        0%   { transform: translateY(-10px) translateX(0) rotate(0deg); opacity: 0; }
        10%  { opacity: .7; }
        100% { transform: translateY(105vh) translateX(40px) rotate(360deg); opacity: .15; }
    }
    .xmas-santa { position: fixed; top: 10%; left: -240px; width: 170px; height: auto; z-index: 2; pointer-events: none; animation: xmas-sleigh 26s linear infinite; }
    @keyframes xmas-sleigh {
        0%   { transform: translateX(0) translateY(0); }
        25%  { transform: translateX(32vw) translateY(-16px); }
        50%  { transform: translateX(60vw) translateY(8px); }
        75%  { transform: translateX(90vw) translateY(-12px); }
        100% { transform: translateX(130vw) translateY(0); }
    }
</style>

<div class="xmas-snow" aria-hidden="true">
    <?php
    $xflakes = ['❄', '❅', '❆', '•'];
    for ($xi = 0; $xi < 14; $xi++) {
        $xleft = rand(0, 99);
        $xdur  = rand(90, 180) / 10;
        $xdelay = rand(0, 140) / 10;
        $xsize = rand(16, 32);
        $xop   = rand(40, 80) / 100;
        $xfl   = $xflakes[array_rand($xflakes)];
        echo '<span style="left:' . $xleft . '%;animation-duration:' . $xdur . 's;animation-delay:' . $xdelay . 's;font-size:' . $xsize . 'px;opacity:' . $xop . ';">' . $xfl . '</span>';
    }
    ?>
</div>

<svg class="xmas-santa" viewBox="0 0 200 100" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <g>
        <path d="M168 40 l-5 -10 M168 40 l5 -10 M172 40 l-4 -9 M176 40 l4 -9" stroke="#6d4c41" stroke-width="2" fill="none" stroke-linecap="round"/>
        <ellipse cx="150" cy="58" rx="20" ry="11" fill="#8d6e63"/>
        <circle cx="172" cy="48" r="8" fill="#8d6e63"/>
        <circle cx="179" cy="49" r="3" fill="#e53935"/>
        <circle cx="170" cy="45" r="1.5" fill="#3e2723"/>
        <rect x="136" y="66" width="3" height="12" rx="1.5" fill="#6d4c41"/>
        <rect x="148" y="66" width="3" height="12" rx="1.5" fill="#6d4c41"/>
        <rect x="158" y="66" width="3" height="12" rx="1.5" fill="#6d4c41"/>
    </g>
    <path d="M95 50 Q120 44 150 50" stroke="#5d4037" stroke-width="1.5" fill="none"/>
    <path d="M18 72 Q14 50 44 50 L92 50 Q98 72 90 78 L30 78 Q18 78 18 72 Z" fill="#c62828"/>
    <path d="M12 82 Q10 70 24 70 L96 70 Q104 70 100 80" stroke="#b71c1c" stroke-width="4" fill="none" stroke-linecap="round"/>
    <rect x="26" y="56" width="52" height="8" rx="3" fill="#ffd54f"/>
    <path d="M44 50 Q42 30 56 30 Q70 30 68 50 Z" fill="#e53935"/>
    <circle cx="56" cy="26" r="7" fill="#ffe0b2"/>
    <path d="M50 28 Q56 38 62 28 Q60 33 56 34 Q52 33 50 28 Z" fill="#fdfdfd"/>
    <path d="M49 20 Q56 10 64 20 Z" fill="#e53935"/>
    <rect x="48" y="19" width="16" height="3" rx="1.5" fill="#fdfdfd"/>
    <circle cx="64" cy="19" r="2.5" fill="#fdfdfd"/>
    <circle cx="58" cy="25" r="1.3" fill="#3e2723"/>
</svg>
<?php endif; ?>
