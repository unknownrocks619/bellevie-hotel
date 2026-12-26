{{--
    The links of the current sidebar section in the top bar, on every page of that section (included by
    layouts/admin.blade.php). Lists: App\Support\AdminNav (Inventory and Client Sheet: InventoryNav, SheetNav).
    Scrolls sideways when the window is narrow.
--}}
@php $__tn = App\Support\AdminNav::current(auth()->user()); @endphp
@if($__tn)
<style>
    .tn-nav{display:flex;gap:2px;margin-left:.25rem;padding-left:.25rem;overflow-x:auto;scrollbar-width:none;min-width:0;align-self:stretch;align-items:stretch}
    .tn-nav::-webkit-scrollbar{display:none}
    .tn-nav a{display:flex;align-items:center;gap:.35rem;padding:0 .55rem;white-space:nowrap;color:#475569;text-decoration:none;font-size:.8125rem;font-weight:500;border-bottom:2px solid transparent;margin-bottom:-1px}
    .tn-nav a:hover{color:#0D1B2A;background:#f8fafc}
    .tn-nav a.on{color:#0D1B2A;border-bottom-color:#C9A227;font-weight:600}
    .tn-nav a:focus-visible{outline:2px solid #C9A227;outline-offset:-2px}
    .tn-nav i{font-size:.875rem;color:#94a3b8}
    .tn-nav a.on i{color:#C9A227}
    .tn-nav .b{font-size:.65rem;line-height:1;padding:.15rem .35rem;border-radius:999px;color:#fff;font-weight:600}
    @media (max-width:1400px){.tn-nav a{padding:0 .45rem}.tn-nav i{display:none}}
</style>
<nav class="tn-nav" aria-label="{{ $__tn['section'] }}">
    @foreach($__tn['links'] as [$url, $active, $icon, $label, $title, $badge, $badgeTitle, $badgeColor])
        <a href="{{ $url }}" class="{{ $active ? 'on' : '' }}" @if($active) aria-current="page" @endif title="{{ $title }}">
            <i class="bi {{ $icon }}" aria-hidden="true"></i>{{ $label }}
            @if($badge)<span class="b" style="background:{{ $badgeColor }}" title="{{ $badgeTitle }}">{{ $badge }}</span>@endif
        </a>
    @endforeach
</nav>
<script>document.querySelector('.tn-nav a.on')?.scrollIntoView({block: 'nearest', inline: 'nearest'});</script>
@endif
