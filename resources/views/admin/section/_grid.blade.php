{{-- A grid of pages to choose from. $cards: [url, icon, title, about?, badge?, badge_color?, badge_title?] --}}
<style>
    .sg { display:grid; gap:16px; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); }
    .sg a { position:relative; display:block; padding:20px; background:#fff; border:1px solid #CBD2DA; border-radius:12px; box-shadow:0 1px 3px rgba(13,27,42,.06); color:#0D1B2A; text-decoration:none; }
    .sg a:hover, .sg a:focus-visible { border-color:var(--admin-gold); box-shadow:0 6px 18px rgba(13,27,42,.10); }
    .sg i { font-size:26px; color:var(--admin-gold); }
    .sg .t { margin-top:10px; font-size:15px; font-weight:700; }
    .sg .d { margin-top:4px; font-size:13px; line-height:1.5; color:#64748B; }
    .sg .n { position:absolute; top:14px; right:14px; min-width:22px; padding:2px 7px; border-radius:11px; font-size:12px; font-weight:700; text-align:center; color:#fff; }
</style>
<div class="sg">
    @foreach($cards as $c)
        <a class="sg-card" href="{{ $c['url'] }}">
            <i class="bi {{ $c['icon'] }}" aria-hidden="true"></i>
            @if($c['badge'] ?? null)<span class="n" style="background:{{ $c['badge_color'] }}" title="{{ $c['badge_title'] }}">{{ $c['badge'] }}</span>@endif
            <div class="t">{{ $c['title'] }}</div>
            @if($c['about'] ?? null)<div class="d">{{ $c['about'] }}</div>@endif
        </a>
    @endforeach
</div>
