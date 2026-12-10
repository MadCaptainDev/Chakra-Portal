{{--
    A proposal read as a full-screen slide deck (Proposal::FORMAT_DECK) --
    the Riya design: the cover, then one slide per section, alternating dark
    and light, with arrows / swipe / keys to move and a scroll view.

    The interactive blocks (problem picker, packages, compare, payment plan,
    decision) share one piece of state -- the package the client picks -- so
    choosing a package lights up its column, its payment plan and the
    decision message wherever they are in the deck.

    $mode: 'public' (the client's p/{token} link: a Comment button on every
    slide) or 'admin' (staff preview, no comment form).
--}}
@php
    use App\Support\ProposalBlocks;

    $mode ??= 'admin';
    $threads ??= collect();
    $token ??= null;

    $sections = $proposal->normalizedSections();
    $cover = collect($sections)->firstWhere('type', 'cover')['data'] ?? null;
    $body = array_values(array_filter($sections, fn ($s) => $s['type'] === 'section'));
    $packages = ProposalBlocks::packagesOf($sections);
    $studioLogo = $proposal->studioLogoPath($settings);
    $clientLogo = $proposal->clientLogoPath();
    $clientName = ($cover['client_name'] ?? '') ?: ($proposal->client?->name ?? '');
    $deckBlocks = ['stats', 'video', 'problems', 'tabs', 'packages', 'compare', 'payment_plan', 'checklist', 'cards', 'paragraph', 'list', 'callout'];

    $deckState = [
        'packages' => array_map(fn ($p) => [
            'name' => $p['name'], 'price' => $p['price'], 'delivery' => $p['delivery'], 'maintenance' => $p['maintenance'],
        ], $packages),
        'client' => $clientName,
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ ($cover['title'] ?? '') ?: $proposal->title }} — Proposal</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap">
@vite('resources/css/proposal.css')
<style>
:root{--b50:#F2F9FC;--b100:#E4F2F7;--b200:#ABDAE7;--b300:#8ACCE0;--b400:#67BCD4;--b500:#4FA9C4;--b600:#3D8CA6;--b800:#284250;--b900:#132A38;--bg:#F9FAFB;--card:#fff;--ink:#111827;--body:#374151;--muted:#6B7280;--line:#E5E7EB;--tint:#F2F9FC;--ok:#16A34A;--odm:rgba(228,242,247,.72);--font:'Poppins',ui-sans-serif,system-ui,-apple-system,'Segoe UI',sans-serif}
*{box-sizing:border-box}html{scroll-behavior:smooth}
body{margin:0;background:var(--bg);color:var(--body);font-family:var(--font);line-height:1.5;-webkit-font-smoothing:antialiased;overflow-x:hidden}
h1,h2,h3,p{margin:0}button{font:inherit;color:inherit;cursor:pointer}
.sl{position:relative;overflow:hidden;min-height:100vh;padding:80px 16px 96px;display:flex;align-items:center}
.sl>.w{position:relative;max-width:1080px;width:100%;margin:0 auto}
.dk{background:var(--b900);color:#fff}
.wm{position:absolute;right:-90px;bottom:-60px;width:420px;opacity:.05;pointer-events:none}
.eb{font-size:11px;font-weight:600;letter-spacing:.25em;text-transform:uppercase;color:var(--b600);margin-bottom:12px}.dk .eb{color:var(--b300)}
.h{font-weight:700;font-size:clamp(28px,4.2vw,44px);line-height:1.15;letter-spacing:-.025em;color:var(--ink);max-width:22ch}.dk .h{color:#fff}
.h em,.cv h1 em{font-style:normal;color:var(--b500)}.dk .h em,.cv h1 em{color:var(--b400)}
.lede{margin-top:14px;max-width:640px;font-size:clamp(15px,1.6vw,17px);color:var(--muted)}.dk .lede{color:var(--odm)}
.card{background:var(--card);color:var(--body);border-radius:12px;box-shadow:0 0 0 1px rgba(17,24,39,.06),0 1px 2px rgba(0,0,0,.05)}
.sm{font-size:13px;color:var(--muted)}.dk .sm{color:var(--odm)}
.blk{margin-top:28px}
.btn{display:inline-flex;align-items:center;gap:8px;min-height:44px;background:var(--b500);color:#fff;border:0;border-radius:6px;padding:0 20px;font-weight:600;font-size:12px;letter-spacing:.1em;text-transform:uppercase;text-decoration:none;transition:background .15s}
.btn:hover{background:var(--b600)}.btn.gh{background:transparent;border:1px solid currentColor;color:inherit}
/* cover */
.cv{background:var(--b900);color:#fff;padding:72px 16px}
.cv .logo{height:64px;width:auto;display:block;margin-bottom:40px}
.cv .clogo{height:56px;width:auto;display:block;margin:0 0 18px;background:#fff;border-radius:10px;padding:6px}
.cv h1{font-weight:800;font-size:clamp(40px,7vw,76px);line-height:1.05;letter-spacing:-.025em;max-width:16ch}
.cv .sub{margin-top:20px;max-width:620px;font-size:clamp(15px,1.8vw,18px);color:rgba(228,242,247,.75)}
.cv .meta{margin-top:32px;font-size:13px;color:rgba(228,242,247,.7)}.cv .meta b{color:#fff}
/* stats */
.st{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}
.st div{background:var(--card);border-radius:12px;padding:22px;box-shadow:0 0 0 1px rgba(17,24,39,.06)}
.dk .st div{background:var(--b800);box-shadow:0 0 0 1px rgba(255,255,255,.08)}
.st b{display:block;font-size:clamp(30px,4vw,40px);font-weight:800;color:var(--ink);line-height:1.1;letter-spacing:-.02em}.dk .st b{color:#fff}
.st span{font-size:13px;color:var(--muted)}.dk .st span{color:var(--odm)}
/* video */
.vd{max-width:860px}.vd.portrait{max-width:380px}.vd.square{max-width:560px}
.vd .fr{position:relative;border-radius:14px;overflow:hidden;background:#000;box-shadow:0 20px 50px -24px rgba(0,0,0,.6);aspect-ratio:16/9}
.vd.portrait .fr{aspect-ratio:9/16}.vd.square .fr{aspect-ratio:1/1}
.vd video,.vd iframe{position:absolute;inset:0;width:100%;height:100%;border:0;object-fit:contain;background:#000}
.vd .cap{margin-top:10px}.vd .ti{font-weight:600;color:var(--ink)}.dk .vd .ti{color:#fff}
/* problems */
.pains{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
.pain{text-align:left;border:0;padding:20px;display:flex;flex-direction:column;gap:8px;transition:box-shadow .15s,transform .15s;min-width:0}
.pain:hover{transform:translateY(-2px)}
.pain .n{display:grid;place-items:center;width:36px;height:36px;border-radius:50%;background:var(--tint);color:var(--b600);font-weight:700;font-size:14px}
.pain h3{font-size:16px;font-weight:600;color:var(--ink);line-height:1.3}.pain p{font-size:13.5px;color:var(--muted)}
.pain .fx{display:none;font-size:13.5px;color:var(--body);border-top:1px solid var(--line);padding-top:10px;margin-top:4px}
.pain .tg{margin-top:auto;font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--b600)}
.pain[aria-pressed=true]{box-shadow:0 0 0 2px var(--b500)}.pain[aria-pressed=true] .fx{display:block}.pain[aria-pressed=true] .tg{color:var(--ok)}
.reco{margin-top:18px;padding:14px 18px;border-radius:12px;background:var(--tint);border:1px dashed var(--b500);color:var(--ink);font-size:15px;display:none}.reco.on{display:block}
/* tabs */
.mods{display:grid;grid-template-columns:minmax(0,.85fr) minmax(0,1.3fr);gap:clamp(16px,3vw,40px);align-items:start}
.ml{display:flex;flex-direction:column}
.ml button{display:flex;gap:14px;align-items:baseline;text-align:left;background:none;border:0;border-bottom:1px solid var(--line);padding:12px 8px;color:var(--muted);font-size:16px}
.dk .ml button{border-bottom-color:rgba(255,255,255,.1);color:var(--odm)}
.ml button i{font-style:normal;color:var(--b500);font-size:12px;font-weight:600;width:26px}
.ml button[aria-selected=true]{color:var(--ink);background:var(--tint);border-radius:8px}.dk .ml button[aria-selected=true]{color:#fff;background:rgba(255,255,255,.06)}
.md{background:var(--card);border-radius:12px;padding:clamp(20px,3vw,34px);box-shadow:0 0 0 1px rgba(17,24,39,.06)}
.dk .md{background:var(--b800);box-shadow:0 0 0 1px rgba(103,188,212,.25)}
.md h3{font-size:clamp(22px,2.8vw,30px);font-weight:700;color:var(--ink)}.dk .md h3{color:#fff}
.md p{margin-top:10px;font-size:16px}.dk .md p{color:rgba(228,242,247,.88)}
.md .pk{margin-top:20px;padding-top:14px;border-top:1px solid var(--line);font-size:13px;color:var(--muted)}.dk .md .pk{border-top-color:rgba(255,255,255,.1);color:var(--odm)}
.mp{display:none}.mp.on{display:block}
@media(max-width:820px){.mods{grid-template-columns:1fr}}
/* packages */
.pks{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:14px}
.pkg{position:relative;text-align:left;border:0;padding:26px;display:flex;flex-direction:column;gap:8px;min-width:0;transition:box-shadow .15s,transform .15s}
.pkg:hover{transform:translateY(-3px)}.pkg[aria-pressed=true]{box-shadow:0 0 0 2px var(--b500),0 20px 40px -24px rgba(19,42,56,.6)}
.pkg .no{font-size:11px;font-weight:700;letter-spacing:.18em;color:var(--b600)}
.pkg h3{font-size:26px;font-weight:700;color:var(--ink);letter-spacing:-.02em}
.pkg .tl{font-size:14px;color:var(--muted)}.pkg .pr{font-size:28px;font-weight:800;color:var(--ink);letter-spacing:-.02em;margin-top:6px}
.pkg .dl{font-size:13px;color:var(--muted)}.pkg .mt{font-size:12.5px;color:var(--body);background:var(--tint);border-radius:8px;padding:8px 10px}
.pkg ul{margin:6px 0 0;padding:0;list-style:none;display:grid;gap:6px;font-size:13.5px;color:var(--body)}
.pkg li{display:flex;gap:8px}.pkg li::before{content:"✓";color:var(--ok);font-weight:700}
.pkg .pick{margin-top:auto;padding-top:14px;border-top:1px solid var(--line);font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--b600)}
.pkg[aria-pressed=true] .pick{color:var(--ok)}
.pkg .bd{position:absolute;top:14px;right:14px;background:var(--b400);color:var(--b900);font-size:11px;font-weight:700;border-radius:999px;padding:4px 10px;display:none}.pkg.rec .bd{display:block}
/* compare */
.cw{overflow:auto;border-radius:12px}
.cmp{width:100%;border-collapse:collapse;font-size:14px;min-width:560px;background:var(--card);color:var(--body)}
.dk .cmp{background:var(--b800);color:#fff}
.cmp th,.cmp td{padding:12px 16px;text-align:center;border-bottom:1px solid var(--line)}.dk .cmp th,.dk .cmp td{border-bottom-color:rgba(255,255,255,.08)}
.cmp th:first-child,.cmp td:first-child{text-align:left;font-weight:600}
.cmp thead th{background:var(--tint);color:var(--b600);font-size:12px;letter-spacing:.08em;text-transform:uppercase}.dk .cmp thead th{background:var(--b900);color:var(--b300)}
.cmp .y{color:var(--ok);font-weight:700}.dk .cmp .y{color:#4ADE80}.cmp .x{opacity:.35}
.cmp tr:last-child td{border-bottom:0}.cmp .hl{background:rgba(103,188,212,.16)}
.diff .cmp tr.same{display:none}
/* payment plan */
.plan{display:grid;grid-template-columns:1fr 1fr;gap:clamp(16px,3vw,32px);align-items:start}
.plan .card{padding:clamp(18px,3vw,28px)}.plan h3{font-size:18px;font-weight:600;color:var(--ink);margin-bottom:14px}
.pp{display:grid;gap:12px}.pp .r{display:grid;grid-template-columns:1fr auto;gap:4px 12px;font-size:15px}
.pp .r b{font-weight:700;color:var(--ink)}.pp .r i{grid-column:1/-1;height:6px;border-radius:3px;background:var(--b400);display:block}
.mn{margin-top:16px;padding-top:14px;border-top:1px solid var(--line);font-size:13px;color:var(--muted)}.mn b{display:block;font-size:20px;color:var(--ink)}
.ms{display:grid;gap:8px}.ms div{background:var(--tint);border-radius:10px;padding:12px 14px}
.ms small{display:block;font-size:11px;font-weight:700;letter-spacing:.14em;color:var(--b600);text-transform:uppercase}
.ms b{color:var(--ink);font-weight:600}.ms span{display:block;font-size:13.5px;color:var(--muted);margin-top:2px}
.pbox{display:none}.pbox.on{display:block}
@media(max-width:820px){.plan{grid-template-columns:1fr}}
/* cards on slides */
.cds{display:grid;grid-template-columns:repeat(var(--c,3),minmax(0,1fr));gap:14px}
.cds>div{background:var(--card);border-radius:12px;padding:22px;box-shadow:0 0 0 1px rgba(17,24,39,.06)}
.dk .cds>div{background:var(--b800);box-shadow:0 0 0 1px rgba(103,188,212,.2)}
.cds h3{font-size:17px;font-weight:600;color:var(--b600);margin-bottom:8px}.dk .cds h3{color:var(--b200)}
.cds p{font-size:14.5px}.dk .cds p{color:rgba(228,242,247,.85)}
.cds .big{display:block;font-size:clamp(26px,3.4vw,36px);font-weight:800;color:var(--ink)}.dk .cds .big{color:#fff}
@media(max-width:820px){.cds{grid-template-columns:1fr}}
.tx p{max-width:720px;font-size:16px;margin-top:10px}.dk .tx p{color:rgba(228,242,247,.88)}
.tx ul,.tx ol{max-width:720px;display:grid;gap:6px;padding-left:20px}
.co{max-width:760px;padding:16px 20px;border-radius:12px;background:var(--tint);border-left:4px solid var(--b500);color:var(--ink)}.dk .co{background:rgba(103,188,212,.12);color:#fff}
.cp-ok{color:var(--ok)}.cp-warn{color:#D97706}
/* checklist + decision */
.steps{display:grid;gap:10px;max-width:720px}
.steps label{display:flex;gap:14px;align-items:flex-start;padding:16px 18px;cursor:pointer;font-size:16px;color:var(--body)}
.steps input{margin-top:5px;accent-color:#3D8CA6;width:18px;height:18px}.steps b{color:var(--b600);margin-right:4px}
.cta{margin-top:26px;display:flex;flex-wrap:wrap;gap:12px;align-items:center}
.done{margin-top:18px;max-width:720px;background:var(--b900);color:#fff;border-radius:12px;padding:20px 22px;display:none}.done.on{display:block}
.done pre{white-space:pre-wrap;font:14px/1.5 var(--font);margin:10px 0 14px;color:rgba(228,242,247,.88)}
/* anything else: the document's own block, on a white card */
.legacy{background:#fff;color:#111827;border-radius:12px;padding:22px;max-width:900px}
/* deck mode */
.dnav{display:none}
html.deck body{overflow:hidden;height:100vh}
html.deck .slide{position:fixed;inset:0;min-height:0;overflow-y:auto;opacity:0;visibility:hidden;transition:opacity .3s,visibility .3s}
html.deck .slide.cur{opacity:1;visibility:visible;z-index:2}
html.deck .dnav{display:flex;position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:20;align-items:center;gap:6px;background:rgba(19,42,56,.92);backdrop-filter:blur(8px);border-radius:999px;padding:6px 8px;box-shadow:0 10px 30px -10px rgba(0,0,0,.5)}
.dnav button{border:0;background:none;color:#fff;min-width:38px;height:38px;border-radius:999px;font-size:16px}.dnav button:hover{background:rgba(255,255,255,.1)}
.dnav .dots{display:flex;gap:5px;padding:0 6px}.dnav .dots i{width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.3);cursor:pointer}
.dnav .dots i.on{background:var(--b400);width:22px;border-radius:4px}
.dnav .cnt{font-size:12px;color:rgba(228,242,247,.7);padding:0 6px;min-width:44px;text-align:center}
@media(max-width:560px){.dnav .dots{display:none}}
/* comments */
.cm-open{position:fixed;right:16px;bottom:16px;z-index:21;border:0;border-radius:999px;background:var(--b400);color:var(--b900);font-weight:700;font-size:13px;padding:10px 16px;box-shadow:0 10px 30px -10px rgba(0,0,0,.5)}
.cm{position:fixed;right:16px;bottom:70px;z-index:22;width:min(380px,calc(100vw - 32px));max-height:70vh;overflow:auto;background:#fff;color:#111827;border-radius:14px;padding:18px;box-shadow:0 20px 60px -20px rgba(0,0,0,.6);display:none}
.cm.on{display:block}.cm h4{margin:0 0 8px;font-size:15px}
.cm .th{border-top:1px solid var(--line);padding:8px 0;font-size:13.5px}.cm .th .re{margin:6px 0 0 12px;color:var(--muted)}
.cm input,.cm textarea{width:100%;border:1px solid var(--line);border-radius:8px;padding:8px 10px;font:inherit;font-size:14px;margin-top:6px}
.cm textarea{min-height:90px}.cm .hp{position:absolute;left:-9999px}
.flash{position:fixed;top:14px;left:50%;transform:translateX(-50%);z-index:30;background:#065F46;color:#fff;border-radius:10px;padding:10px 16px;font-size:14px}
.bar{position:fixed;top:12px;right:12px;z-index:21;display:flex;gap:8px}
.bar a{font-size:12px;font-weight:600;color:#fff;background:rgba(19,42,56,.85);border-radius:999px;padding:8px 14px;text-decoration:none}
@media print{html.deck body{overflow:visible;height:auto}html.deck .slide{position:static;opacity:1;visibility:visible;page-break-after:always}.dnav,.cm-open,.cm,.bar{display:none!important}}
</style>
</head>
<body>

@if (session('status'))
    <div class="flash" role="status">{{ session('status') }}</div>
@endif

<div class="bar">
    @isset($pdfUrl)<a href="{{ $pdfUrl }}">Download PDF</a>@endisset
    @isset($backUrl)<a href="{{ $backUrl }}">← Back to the portal</a>@endisset
</div>

{{-- Cover --}}
<header class="slide sl cv" data-key="{{ collect($sections)->firstWhere('type', 'cover')['key'] ?? 'cover' }}" data-label="Cover">
    @if ($studioLogo)<img src="{{ asset($studioLogo) }}" alt="" class="wm" style="right:-80px;top:-40px;bottom:auto;width:min(520px,80vw);opacity:.06">@endif
    <div class="w">
        @if ($studioLogo)<img src="{{ asset($studioLogo) }}" alt="{{ $cover['prepared_by'] ?? 'Chakra Productions' }}" class="logo">@endif
        <p class="eb">{{ $cover['eyebrow'] ?? 'Proposal' }}@if ($clientName !== '') · {{ ($cover['prepared_for_label'] ?? '') ?: 'Prepared for' }} {{ $clientName }}@endif</p>
        @if ($clientLogo)<img src="{{ asset($clientLogo) }}" alt="{{ $clientName }}" class="clogo">@endif
        <h1>{!! ProposalBlocks::headline(($cover['title'] ?? '') ?: $proposal->title) !!}</h1>
        @if (($cover['subtitle'] ?? '') !== '')<p class="sub">{{ $cover['subtitle'] }}</p>@endif
        <p class="meta">
            @if (($cover['date_label'] ?? '') !== '')Issued <b>{{ $cover['date_label'] }}</b>@endif
            @if ($proposal->valid_until) · Valid until <b>{{ $proposal->valid_until->format('j M Y') }}</b>@endif
            @if (($cover['prepared_by'] ?? '') !== '') · {{ $cover['prepared_by'] }}@endif
        </p>
    </div>
</header>

@foreach ($body as $n => $section)
    @php
        $d = $section['data'];
        $dark = $d['theme'] === 'dark' || ($d['theme'] === 'auto' && $n % 2 === 0);
        $eyebrow = trim($d['number'].($d['number'] !== '' && $d['title'] !== '' && $d['headline'] !== '' ? ' · ' : ' ').($d['headline'] !== '' ? $d['title'] : ''));
        $heading = $d['headline'] !== '' ? $d['headline'] : $d['title'];
    @endphp
    <section class="slide sl {{ $dark ? 'dk' : '' }}" id="section-{{ $section['key'] }}" data-key="{{ $section['key'] }}"
             data-label="{{ trim($d['number'].' '.$d['title']) ?: 'Slide '.($n + 2) }}">
        @if ($dark && $studioLogo)<img class="wm" src="{{ asset($studioLogo) }}" alt="">@endif
        <div class="w">
            @if ($eyebrow !== '')<p class="eb">{{ $eyebrow }}</p>@endif
            @if ($heading !== '')<h2 class="h">{!! ProposalBlocks::headline($heading) !!}</h2>@endif
            @if ($d['lede'] !== '')<p class="lede">{!! ProposalBlocks::inline($d['lede']) !!}</p>@endif

            @foreach ($d['blocks'] as $block)
                <div class="blk">
                    @if (in_array($block['type'], $deckBlocks, true))
                        @include('proposals.deck.'.$block['type'], ['block' => $block, 'packages' => $packages, 'dark' => $dark])
                    @else
                        <div class="legacy cp-doc" style="padding:22px">@include('proposals.blocks.'.$block['type'], ['block' => $block, 'packages' => $packages])</div>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
@endforeach

<nav class="dnav" aria-label="Slides"><button id="prev" aria-label="Previous slide">←</button><span class="dots" id="dots"></span><span class="cnt" id="cnt"></span><button id="nxt" aria-label="Next slide">→</button><button id="mode" aria-label="Switch between slides and scroll view" title="Scroll view">☰</button></nav>

@if ($mode === 'public' && $token)
    @php
        $byKey = $threads->map(fn ($thread) => $thread->map(fn ($c) => [
            'name' => $c->author_name ?? 'Chakra team',
            'body' => $c->body,
            'replies' => $c->replies->map(fn ($r) => ['name' => $r->user_id ? 'Chakra team' : ($r->author_name ?? ''), 'body' => $r->body])->values(),
        ])->values());
    @endphp
    <button class="cm-open" id="cmOpen" type="button">💬 Comment on this slide</button>
    <div class="cm" id="cm" role="dialog" aria-label="Comment on this slide">
        <h4 id="cmTitle">Comment</h4>
        <div id="cmThreads"></div>
        <form method="POST" action="{{ route('proposals.public.comment', $token) }}">
            <input type="hidden" name="section_key" id="cmKey" value="">
            <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
            <input type="text" name="author_name" required maxlength="120" placeholder="Your name">
            <input type="email" name="author_email" maxlength="190" placeholder="Email (optional)">
            <textarea name="body" required maxlength="5000" placeholder="A question, a change, an idea…"></textarea>
            <div class="cta" style="margin-top:10px"><button class="btn" type="submit">Send to the team</button></div>
        </form>
    </div>
    <script>window.__deckThreads = @json($byKey);</script>
@endif

<script>window.__deck = @json($deckState);</script>
<script>
(function(){
var $=function(s,r){return(r||document).querySelector(s)},$$=function(s,r){return[].slice.call((r||document).querySelectorAll(s))};
var D=window.__deck||{packages:[]},root=document.documentElement;
/* slides */
var slides=$$(".slide"),i=0;root.classList.add("deck");
$("#dots").innerHTML=slides.map(function(_,k){return'<i data-k="'+k+'"></i>'}).join("");
function go(k){i=Math.max(0,Math.min(slides.length-1,k));slides.forEach(function(s,n){s.classList.toggle("cur",n===i)});$$("#dots i").forEach(function(d,n){d.classList.toggle("on",n===i)});$("#cnt").textContent=(i+1)+" / "+slides.length;slides[i].scrollTop=0;history.replaceState(null,"","#"+(i+1));$$("video").forEach(function(v){if(!slides[i].contains(v))v.pause()});syncComments()}
var hs=(location.hash||"").slice(1),start=0;
if(/^section-/.test(hs)){slides.forEach(function(s,n){if("section-"+s.dataset.key===hs)start=n})}else{var h=parseInt(hs,10);if(h>0)start=h-1}
$("#prev").onclick=function(){go(i-1)};$("#nxt").onclick=function(){go(i+1)};
$("#dots").onclick=function(e){if(e.target.dataset.k)go(+e.target.dataset.k)};
$("#mode").onclick=function(){root.classList.toggle("deck");if(!root.classList.contains("deck"))slides[i].scrollIntoView();else go(i)};
document.addEventListener("keydown",function(e){if(!root.classList.contains("deck")||/INPUT|TEXTAREA|SELECT/.test(e.target.tagName))return;if(["ArrowRight","PageDown"," "].indexOf(e.key)>-1){e.preventDefault();go(i+1)}if(["ArrowLeft","PageUp"].indexOf(e.key)>-1){e.preventDefault();go(i-1)}});
var tx=null;document.addEventListener("touchstart",function(e){tx=e.touches[0].clientX},{passive:true});
document.addEventListener("touchend",function(e){if(tx===null||!root.classList.contains("deck")||e.target.closest(".cw,.cm,video,iframe"))return;var d=e.changedTouches[0].clientX-tx;if(Math.abs(d)>60)go(i+(d<0?1:-1));tx=null},{passive:true});
/* shared state: the chosen package */
var sel=0,rec=0;
function slideOf(sel){for(var n=0;n<slides.length;n++){if($(sel,slides[n]))return n}return -1}
function pick(n){sel=n;var P=D.packages[n-1]||{};
 $$(".pkg").forEach(function(p){var on=+p.dataset.n===n;p.setAttribute("aria-pressed",on);$(".pick",p).textContent=on?"✓ Selected":"Choose this package"});
 $$(".cmp [data-c]").forEach(function(c){c.classList.toggle("hl",+c.dataset.c===n)});
 $$(".pbox").forEach(function(b){b.classList.toggle("on",+b.dataset.plan===n)});
 $$(".planlede").forEach(function(x){x.textContent="Package 0"+n+", "+P.name+(P.delivery?": "+P.delivery:"")+(P.maintenance?", then "+P.maintenance:"")+"."});
 $$(".decide").forEach(function(b){b.textContent=(b.dataset.label||"Go ahead with {package}").replace("{package}","Package 0"+n+", "+P.name)});
 $$(".dh").forEach(function(x){x.textContent=[P.price,P.maintenance].filter(Boolean).join(" · ")})}
document.addEventListener("click",function(e){
 var b;
 if(b=e.target.closest(".pkg")){pick(+b.dataset.n);return}
 if(b=e.target.closest(".pain")){b.setAttribute("aria-pressed",b.getAttribute("aria-pressed")!=="true");var wrap=b.closest(".pains-w"),on=$$(".pain[aria-pressed=true]",wrap),r=$(".reco",wrap);
  rec=on.reduce(function(m,x){return Math.max(m,+x.dataset.k||0)},0);
  if(!on.length||!rec||!D.packages[rec-1]){r.classList.toggle("on",on.length>0);r.innerHTML=on.length?"You marked <b>"+on.length+" of "+$$(".pain",wrap).length+"</b>.":""}
  else{r.classList.add("on");r.innerHTML="You marked <b>"+on.length+" of "+$$(".pain",wrap).length+"</b>. That points to <b>Package 0"+rec+", "+esc(D.packages[rec-1].name)+"</b>."}
  $$(".pkg").forEach(function(p){p.classList.toggle("rec",+p.dataset.n===rec)});return}
 if(b=e.target.closest(".ml button")){var m=+b.dataset.m,w=b.closest(".mods");$$(".ml button",w).forEach(function(x,n){x.setAttribute("aria-selected",n===m)});$$(".mp",w).forEach(function(x,n){x.classList.toggle("on",n===m)});return}
 if(b=e.target.closest(".decide")){if(!sel){var k=slideOf(".pkg");if(k>-1)go(k);return}var w=b.closest(".dec"),P=D.packages[sel-1],marked=$$(".pain[aria-pressed=true] h3").map(function(x){return x.textContent});
  var tpl=(w.dataset.message||"").replace(/\\n/g,"\n")||"Hi Chakra team, we would like to go ahead with {package} ({price}, {delivery}){maintenance_line}.{problems_line}\n— {client}";
  var msg=tpl.replace("{package}","Package 0"+sel+", "+P.name).replace("{price}",P.price).replace("{delivery}",P.delivery).replace("{maintenance}",P.maintenance)
   .replace("{maintenance_line}",P.maintenance?" with "+P.maintenance.replace(/^\+\s*/,""):"").replace("{problems_line}",marked.length?"\nWhat we want fixed first: "+marked.join("; ")+".":"")
   .replace("{problems}",marked.join("; ")).replace("{client}",w.dataset.signoff||D.client||"");
  $(".dm",w).textContent=msg;$(".wa",w).href="https://wa.me/"+(w.dataset.phone||"")+"?text="+encodeURIComponent(msg);$(".done",w).classList.add("on");return}
 if(b=e.target.closest(".copy")){var t=$(".dm",b.closest(".dec")).textContent;try{navigator.clipboard.writeText(t).then(function(){b.textContent="Copied ✓"})}catch(x){b.textContent="Select the text above to copy"}}
});
$$(".diffonly").forEach(function(c){c.onchange=function(){c.closest(".blk").querySelector(".cw").classList.toggle("diff",c.checked)}});
/* GST */
var inr=function(n){return"₹"+Math.round(n).toLocaleString("en-IN")};
function amts(){$$(".gst").forEach(function(g){var k=g.checked?1+(+g.dataset.rate)/100:1;$$("[data-amt]",g.closest(".blk")).forEach(function(b){var p=b.dataset.amt.split("-").map(Number);b.textContent=(p.length>1?inr(p[0]*k)+"–"+inr(p[1]*k):inr(p[0]*k))+(b.dataset.sfx||"")})})}
$$(".gst").forEach(function(g){g.onchange=amts});amts();
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]})}
/* comments */
var cm=$("#cm");
function syncComments(){if(!cm)return;var s=slides[i];$("#cmKey").value=s.dataset.key;$("#cmTitle").textContent="Comment on: "+s.dataset.label;
 var th=(window.__deckThreads||{})[s.dataset.key]||[];$("#cmThreads").innerHTML=th.map(function(t){return'<div class="th"><b>'+esc(t.name)+'</b><br>'+esc(t.body)+t.replies.map(function(r){return'<div class="re"><b>'+esc(r.name)+'</b> '+esc(r.body)+'</div>'}).join("")+'</div>'}).join("")}
if(cm){$("#cmOpen").onclick=function(){cm.classList.toggle("on");syncComments()}}
go(start);
var auto=$(".pkg[data-default]");if(auto)pick(+auto.dataset.n);
})();
</script>
</body>
</html>
