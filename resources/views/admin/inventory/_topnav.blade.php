{{--
    Inventory links in the top bar, on every inventory page (included by layouts/admin.blade.php),
    so moving between inventory pages doesn't need the long sidebar. Same list as the sidebar:
    App\Support\InventoryNav. Scrolls sideways when the window is narrow.
--}}
@php $__ivLinks = App\Support\InventoryNav::linksFor(auth()->user()); @endphp
@if(count($__ivLinks) > 1)
<style>
    .iv-topnav{display:flex;gap:2px;margin-left:auto;padding-left:1.5rem;overflow-x:auto;scrollbar-width:none;min-width:0;align-self:stretch;align-items:stretch}
    .iv-topnav::-webkit-scrollbar{display:none}
    .iv-topnav a{display:flex;align-items:center;gap:.4rem;padding:0 .7rem;white-space:nowrap;color:#475569;text-decoration:none;font-size:.875rem;font-weight:500;border-bottom:2px solid transparent;margin-bottom:-1px}
    .iv-topnav a:hover{color:#0D1B2A;background:#f8fafc}
    .iv-topnav a.on{color:#0D1B2A;border-bottom-color:#C9A227;font-weight:600}
    .iv-topnav a:focus-visible{outline:2px solid #C9A227;outline-offset:-2px}
    .iv-topnav i{font-size:1rem;color:#94a3b8}
    .iv-topnav a.on i{color:#C9A227}
    .iv-topnav .b{font-size:.7rem;line-height:1;padding:.2rem .4rem;border-radius:999px;color:#fff;font-weight:600}
    @media (max-width:1400px){.iv-topnav a{padding:0 .5rem}.iv-topnav i{display:none}}
</style>
<nav class="iv-topnav" aria-label="Inventory">
    @foreach($__ivLinks as $l)
        <a href="{{ $l['url'] }}" class="{{ $l['active'] ? 'on' : '' }}" @if($l['active']) aria-current="page" @endif title="{{ $l['label'] }}">
            <i class="bi {{ $l['icon'] }}" aria-hidden="true"></i>{{ $l['short'] }}
            @if($l['badge'])<span class="b" style="background:{{ $l['badge_color'] }}" title="{{ $l['badge_title'] }}">{{ $l['badge'] }}</span>@endif
        </a>
    @endforeach
</nav>
<script>document.querySelector('.iv-topnav a.on')?.scrollIntoView({block: 'nearest', inline: 'nearest'});</script>
@endif
