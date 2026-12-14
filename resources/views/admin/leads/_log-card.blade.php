{{-- Log an activity (note / call / email / meeting / WhatsApp, with files and a follow-up date). Lives on the Overview tab, under the enquiry card; the timeline is on the Activity tab. --}}
@php use App\Models\LeadActivity; @endphp
@canroute('admin.leads.activity')
<div class="ld-card" id="ld-log">
    <div class="ld-card-h"><h3><i class="bi bi-journal-plus"></i>Log an activity</h3><span class="ld-sm">Shows on the Activity tab</span></div>
    <div class="ld-card-b">
        <form action="{{ route('admin.leads.activity', $lead) }}" method="POST" class="ld-composer" id="ldComposer" enctype="multipart/form-data" data-max-files="{{ \App\Services\LeadFiles::MAX_FILES }}" data-max-mb="{{ \App\Services\LeadFiles::MAX_KB / 1024 }}">
            @csrf
            <div class="types" role="radiogroup" aria-label="Activity type">
                @foreach(LeadActivity::LOGGABLE as $t)
                    <input type="radio" class="lx-chip-radio" name="type" id="act_{{ $t }}" value="{{ $t }}" @checked($t === 'call')>
                    <label for="act_{{ $t }}"><i class="bi {{ LeadActivity::TYPES[$t]['icon'] }}"></i>{{ \Illuminate\Support\Str::before(LeadActivity::TYPES[$t]['label'], ' /') }}</label>
                @endforeach
            </div>
            <textarea name="body" id="ldBody" placeholder="What was discussed? What did they decide?" required aria-label="Activity notes">{{ old('body') }}</textarea>
            <div class="ld-files" id="ldFiles" hidden></div>
            <div class="bar">
                <input type="file" name="files[]" id="ldFileInput" multiple accept=".jpg,.jpeg,.png,.webp,.heic,.heif,.pdf,image/*,application/pdf" hidden>
                <button type="button" class="lx-btn sm" id="ldAttach" title="Photos or PDFs, up to {{ \App\Services\LeadFiles::MAX_FILES }} files of {{ \App\Services\LeadFiles::MAX_KB / 1024 }} MB. Kept private."><i class="bi bi-paperclip"></i>Attach files</button>
                @if($lead->isOpen())
                    <span class="lx-muted lx-small">Follow up</span>
                    @foreach(['Tomorrow' => now()->addDay()->setTime(10, 0), '3 days' => now()->addDays(3)->setTime(10, 0), '1 week' => now()->addWeek()->setTime(10, 0)] as $label => $when)
                        <button type="button" class="lx-btn sm" data-follow="{{ $when->format('Y-m-d\TH:i') }}">{{ $label }}</button>
                    @endforeach
                    <input type="datetime-local" name="next_follow_up_at" id="nextFu" aria-label="Next follow-up" style="flex:1 1 150px;">
                @endif
                <button class="lx-btn sm gold ms-auto">Log</button>
            </div>
        </form>
    </div>
</div>
@endcanroute
