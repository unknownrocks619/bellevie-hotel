<?php

namespace Database\Seeders\DocsDemo;

use App\Models\Amenity;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Support\Str;

/** Website rooms: room types, amenities and rooms with inline pictures. */
class Catalog
{
    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $amenities = [];
        foreach ([
            'Free Wi-Fi' => 'bi-wifi', 'Air conditioning' => 'bi-snow', 'Flat-screen TV' => 'bi-tv', 'Minibar' => 'bi-cup-straw',
            'In-room safe' => 'bi-safe', 'Balcony' => 'bi-door-open', 'Work desk' => 'bi-briefcase', 'Bathtub' => 'bi-droplet',
            'Coffee maker' => 'bi-cup-hot', 'Breakfast included' => 'bi-egg-fried',
        ] as $name => $icon) {
            $amenities[$name] = Amenity::create(['name' => $name, 'icon' => $icon, 'is_active' => true]);
        }
        Amenity::create(['name' => 'Rooftop pool (closed for works)', 'icon' => 'bi-water', 'is_active' => false]);

        $types = [];
        foreach ([
            'std' => ['Standard Room', 'A comfortable room with everything a short stay needs.', 2, 1],
            'dlx' => ['Deluxe Room', 'More space, a better view and a work corner.', 2, 2],
            'suite' => ['Executive Suite', 'A separate sitting room for longer or business stays.', 3, 2],
            'fam' => ['Family Apartment', 'Two bedrooms and a kitchenette for families.', 4, 3],
        ] as $key => [$name, $text, $adults, $children]) {
            $types[$key] = RoomType::create(['name' => $name, 'slug' => Str::slug($name), 'description' => $text, 'max_adults' => $adults, 'max_children' => $children, 'is_active' => true]);
        }
        $this->demo->keep('roomTypes', $types);

        $rooms = [];
        $base = ['Free Wi-Fi', 'Air conditioning', 'Flat-screen TV', 'Work desk'];
        $list = [
            // key, number, name, type, price, size, bed, view, featured, vat included, active
            ['101', 'Standard Garden Room', 'std', 80, 240, 'Queen', 'Garden', true, false, true],
            ['102', 'Standard Courtyard Room', 'std', 80, 230, 'Queen', 'Courtyard', false, false, true],
            ['103', 'Standard Twin Room', 'std', 85, 250, 'Twin', 'Courtyard', false, false, true],
            ['104', 'Standard Quiet Room', 'std', 75, 220, 'Double', 'Garden', false, true, true],
            ['201', 'Deluxe Balcony Room', 'dlx', 120, 320, 'King', 'Garden', true, false, true],
            ['202', 'Deluxe Lake View Room', 'dlx', 135, 330, 'King', 'Lake', true, false, true],
            ['203', 'Deluxe Corner Room', 'dlx', 125, 340, 'King', 'City', false, false, true],
            ['204', 'Deluxe Business Room', 'dlx', 130, 320, 'Queen', 'City', false, true, true],
            ['301', 'Executive Suite', 'suite', 220, 520, 'King', 'Lake', true, false, true],
            ['302', 'Family Apartment', 'fam', 180, 610, 'King + Twin', 'Garden', false, false, true],
            ['303', 'Panorama Suite', 'suite', 320, 700, 'King', 'Lake', false, false, true],
            ['105', 'Standard Annexe Room', 'std', 70, 200, 'Single', 'Courtyard', false, false, false],
        ];
        $colors = ['#2f5d50', '#6b4f3a', '#1f4e79', '#7a3b4a'];
        foreach ($list as $i => [$number, $name, $type, $price, $size, $bed, $view, $featured, $vat, $active]) {
            $color = $colors[$i % 4];
            $room = Room::create([
                'room_type_id' => $types[$type]->id, 'name' => $name, 'slug' => Str::slug($name), 'room_number' => $number,
                'description' => $name . ': an invented room of the demo hotel, with a ' . strtolower($bed) . ' bed and a ' . strtolower($view) . ' view.',
                'content' => '<p>This description is demonstration text.</p>',
                'price_per_night' => $price, 'weekend_price' => $price + 15, 'price_includes_vat' => $vat, 'size_sqft' => $size,
                'max_adults' => $types[$type]->max_adults, 'max_children' => $types[$type]->max_children, 'bed_type' => $bed, 'floor' => (int) $number[0],
                'view_type' => $view, 'featured_image' => $this->demo->tiny($color), 'is_featured' => $featured, 'show_price' => true, 'is_active' => $active, 'sort_order' => $i + 1,
            ]);
            $this->demo->attach($room, $this->demo->image('Room ' . $number . ' · ' . $name, $color));
            $room->forceFill(['featured_image' => $this->demo->tiny($color)])->save();

            $extra = match ($type) {
                'std' => ['Coffee maker'],
                'dlx' => ['Coffee maker', 'Minibar', 'In-room safe', 'Balcony'],
                'suite' => ['Coffee maker', 'Minibar', 'In-room safe', 'Balcony', 'Bathtub', 'Breakfast included'],
                default => ['Coffee maker', 'In-room safe', 'Bathtub', 'Breakfast included'],
            };
            $room->amenities()->sync(array_map(fn ($n) => $amenities[$n]->id, [...$base, ...$extra]));
            $rooms[$number] = $room;
        }
        $this->demo->keep('rooms', $rooms);
    }
}
