{{--
    Select2 (the layout's jQuery plus the library) and the look of the Daily Sheet's search pickers: a closed box like the other form controls and
    a dropdown with a search field and bold building / floor headings. Include once per page; used by the Split dialog's room picker.
    A picker is made with  $(select).select2({ selectionCssClass: 'sx-s2 sx-s2-sm', dropdownCssClass: 'sx-s2-drop', dropdownParent: $(modal) … }).
--}}
@once
@push('page_styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>
.select2-container--default .select2-selection--single.sx-s2 { height:38px; border:1px solid #B8C0CA; border-radius:.375rem; display:flex; align-items:center; background:#fff; }
.select2-container--default .sx-s2.sx-s2-sm { height:32px; }
.select2-container--default .sx-s2 .select2-selection__rendered { line-height:36px; padding-left:12px; padding-right:34px; color:#0D1B2A; font-size:.9rem; }
.select2-container--default .sx-s2.sx-s2-sm .select2-selection__rendered { line-height:30px; font-size:.84rem; }
.select2-container--default .sx-s2 .select2-selection__placeholder { color:#556070; }
.select2-container--default .sx-s2 .select2-selection__arrow { height:36px; right:6px; }
.select2-container--default .sx-s2.sx-s2-sm .select2-selection__arrow { height:30px; }
.select2-container--default.select2-container--focus .sx-s2, .select2-container--default.select2-container--open .sx-s2 { border-color:#C9A227; box-shadow:0 0 0 3px rgba(201,162,39,.22); }
.select2-container--default.select2-container--disabled .sx-s2 { background:#F1F3F5; opacity:.7; }
.sx-s2-drop { border-color:#B8C0CA !important; border-radius:.5rem !important; box-shadow:0 10px 28px rgba(16,24,40,.18); overflow:hidden; }
.sx-s2-drop .select2-search--dropdown { padding:8px; border-bottom:1px solid #DDE2E8; }
.sx-s2-drop .select2-search__field { height:34px; border:1px solid #B8C0CA !important; border-radius:8px; padding:0 10px; outline:none; font-size:.88rem; }
.sx-s2-drop .select2-search__field:focus { border-color:#C9A227 !important; }
.sx-s2-drop .select2-results__options { max-height:300px; }
.sx-s2-drop .select2-results__group { background:#EEF1F4; color:#0D1B2A; font-size:.72rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; padding:7px 12px; border-top:1px solid #DDE2E8; position:sticky; top:0; z-index:1; }
.sx-s2-drop .select2-results__option { padding:8px 12px 8px 20px; font-size:.86rem; }
.sx-s2-drop .select2-results__option--highlighted.select2-results__option--selectable { background:#0D1B2A !important; color:#fff; }
.sx-s2-drop .sx-opt { display:flex; align-items:baseline; gap:8px; }
.sx-s2-drop .sx-opt b { font-weight:700; white-space:nowrap; }
.sx-s2-drop .sx-opt .g { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.sx-s2-drop .sx-opt .o { margin-left:auto; font-weight:700; font-variant-numeric:tabular-nums; color:#B91C1C; white-space:nowrap; }
.sx-s2-drop .select2-results__option--highlighted .sx-opt .o { color:#FCA5A5; }
</style>
@endpush
@push('page_script')
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
@endpush
@endonce
