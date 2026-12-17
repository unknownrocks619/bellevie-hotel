{{-- The tiles of some rooms (one building's slice), for the Live cards grid's AJAX calls (DoorCardController@grid). Needs: $rows, $roomRoute. --}}
@foreach($rows as $r)
    @include('admin.sheet._door-grid-tile', ['r' => $r, 'roomRoute' => $roomRoute])
@endforeach
