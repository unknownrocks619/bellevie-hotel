{{-- Website journey tab, fetched by admin.leads.tab-journey. --}}
<div class="ld-card">
    <div class="ld-card-h"><h3><i class="bi bi-signpost-split"></i>Website journey</h3></div>
    <div class="ld-card-b">
        <div class="lx-sub mb-3">
            Came from <b>{{ $vs->source_label }}</b>@if($vs->channel_detail !== '—') ({{ $vs->channel_detail }})@endif
            on {{ $vs->device_type }} / {{ $vs->browser }} · {{ $vs->page_views }} pages · {{ $vs->duration_label }}
            @canroute('admin.analytics.sessions.show')· <a href="{{ route('admin.analytics.sessions.show', $vs) }}" style="color:var(--lx-gold700);">Full session</a>@endcanroute
        </div>
        <ol class="mb-0 ps-3" style="font-size:.84rem;">
            @foreach($vs->pageViews->take(15) as $pv)
                <li class="mb-1"><code>{{ $pv->path }}</code> <span class="lx-muted lx-small">{{ $pv->viewed_at->format('H:i:s') }}</span></li>
            @endforeach
        </ol>
    </div>
</div>
