<?php

return [
    /*
     * Door cards: the reader program on the hotel's front-desk PC (tools/doorcards-reader) sends what BTLock's database says about the
     * key cards, and this server compares it with the Daily Sheet. Off on a local computer by default, so a developer's copy never
     * accepts data from, or hands out anything to, the hotel's real reader. DOORCARDS_ENABLED=true turns it on locally.
     */
    'enabled' => filter_var(env('DOORCARDS_ENABLED', env('APP_ENV', 'production') !== 'local'), FILTER_VALIDATE_BOOLEAN),

    /* How often the reader is asked to look at BTLock (seconds, 30 to 300). */
    'interval_seconds' => 60,
];
