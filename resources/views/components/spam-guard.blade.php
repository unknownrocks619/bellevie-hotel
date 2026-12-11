{{-- Hidden anti-spam fields for public forms: a honeypot only robots fill in, and the time the form was shown (App\Services\SpamDetector). --}}
<div aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;">
    <label>Leave this field empty<input type="text" name="{{ \App\Services\SpamDetector::HONEYPOT }}" value="" tabindex="-1" autocomplete="off"></label>
</div>
<input type="hidden" name="{{ \App\Services\SpamDetector::STAMP }}" value="{{ \App\Services\SpamDetector::stamp() }}">
