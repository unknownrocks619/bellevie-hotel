{{-- The photos of one job ($job with photos loaded). $labelled: say which were taken before and after the work. --}}
@if($job->photos->isNotEmpty() && auth()->user()->canRoute('admin.engineering.jobs.photos.show'))
    <div class="eng-pics">
        @foreach($job->photos as $photo)
            <figure>
                <a class="eng-th" href="{{ route('admin.engineering.jobs.photos.show', [$job, $photo]) }}" target="_blank" rel="noopener" title="{{ $photo->original_name }}">
                    @if(in_array(strtolower((string) $photo->format), ['jpg', 'jpeg', 'png', 'webp'], true))
                        <img src="{{ route('admin.engineering.jobs.photos.show', [$job, $photo]) }}" alt="{{ $photo->original_name }}" loading="lazy">
                    @else
                        {{ strtoupper($photo->format ?: 'photo') }}
                    @endif
                </a>
                @if($labelled ?? false)<figcaption>{{ $photo->stage === 'finish' ? 'after' : 'reported' }}</figcaption>@endif
            </figure>
        @endforeach
    </div>
@endif
