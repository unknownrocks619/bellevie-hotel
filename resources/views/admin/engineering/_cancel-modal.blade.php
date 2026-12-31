{{-- "Cancel the report": opened by any [data-eng-cancel="<url>"] button. --}}
<div class="modal fade" id="engCancel" tabindex="-1" aria-labelledby="engCancelTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="">
            @csrf
            <div class="modal-header"><h2 class="modal-title h6" id="engCancelTitle">Cancel the report</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <label class="l" for="cancel_reason">Why is it cancelled?</label>
                <input class="form-control" id="cancel_reason" name="reason" maxlength="255" required placeholder="Reported twice, nothing wrong…">
                <div class="hint">It stays in the history. A room it blocked is freed.</div>
            </div>
            <div class="modal-footer"><button class="iv-btn" type="button" data-bs-dismiss="modal">Keep it</button><button class="iv-btn iv-btn-danger" type="submit">Cancel the report</button></div>
        </form>
    </div>
</div>
