<?php

namespace Database\Seeders\DocsDemo;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\ConferenceInquiry;
use App\Models\ConferencePage;
use App\Models\Event;
use App\Models\Faq;
use App\Models\Gallery;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\RestaurantMenuCategory;
use App\Models\RestaurantMenuItem;
use App\Models\RestaurantPage;
use App\Models\Setting;
use App\Models\Testimonial;
use Illuminate\Support\Str;

/** The public website's content: blog, pages, gallery, testimonials, FAQ, events, restaurant, conference, menus and home page. */
class Website
{
    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $d = $this->demo;
        $d->at(-40, '09:00', fn () => $d->as($d->get('owner'), function () {
            $this->blog();
            $this->pages();
            $this->gallery();
            $this->testimonialsAndFaq();
            $this->events();
            $this->restaurant();
            $this->conference();
            $this->menus();
            $this->builders();
        }));
        $this->inquiries();
    }

    private function blog(): void
    {
        $d = $this->demo;
        $cats = [];
        foreach (['Hotel news' => 'What is happening at the demo hotel.', 'Local guide' => 'Ideas for a day out.', 'Food & drink' => 'From our kitchen.'] as $name => $text) {
            $cats[$name] = BlogCategory::create(['name' => $name, 'slug' => Str::slug($name), 'description' => $text, 'is_active' => true]);
        }
        BlogCategory::create(['name' => 'Archive (hidden)', 'slug' => 'archive-hidden', 'is_active' => false]);
        $posts = [
            ['Our new garden terrace is open', 'Hotel news', 'published', -20, true, 214, '#2f5d50'],
            ['Five sample walks near the hotel', 'Local guide', 'published', -34, false, 133, '#1f4e79'],
            ['What the chef cooks in the rainy season', 'Food & drink', 'published', -12, false, 87, '#7a3b4a'],
            ['Conference season: what is new', 'Hotel news', 'published', -3, true, 41, '#6b4f3a'],
            ['A draft about the pool works', 'Hotel news', 'draft', null, false, 0, '#555555'],
            ['Last year\'s holiday menu', 'Food & drink', 'archived', -360, false, 512, '#444444'],
        ];
        foreach ($posts as $i => [$title, $cat, $status, $published, $featured, $views, $color]) {
            $post = BlogPost::create([
                'user_id' => $d->get('owner')->id, 'blog_category_id' => $cats[$cat]->id, 'title' => $title, 'slug' => Str::slug($title),
                'excerpt' => 'A short invented summary of "' . $title . '" for the demo website.',
                'content' => '<p>This is demonstration text for the article <strong>' . e($title) . '</strong>.</p><p>It has two paragraphs so the list and the editor look like a real article.</p>',
                'featured_image' => $d->tiny($color), 'status' => $status, 'published_at' => $published === null ? null : $d->moment($published, '08:00'),
                'views' => $views, 'is_featured' => $featured,
            ]);
            $d->attach($post, $d->image('Blog · ' . $title, $color));
            $post->forceFill(['featured_image' => $d->tiny($color)])->save();
        }
    }

    private function pages(): void
    {
        $text = fn (string $t) => '<h2>' . $t . '</h2><p>This page is invented demonstration content.</p><ul><li>First point.</li><li>Second point.</li></ul>';
        foreach ([
            ['About us', 'about-us', true, true, 1], ['House rules', 'house-rules', true, true, 2], ['Airport transfers', 'airport-transfers', true, false, 3],
            ['Privacy policy', 'privacy-policy', true, false, 4], ['Summer offer (switched off)', 'summer-offer', false, false, 5],
        ] as [$title, $slug, $active, $nav, $order]) {
            Page::create(['title' => $title, 'slug' => $slug, 'content' => $text($title), 'use_builder' => false, 'is_active' => $active, 'show_in_nav' => $nav, 'sort_order' => $order,
                'meta_title' => $title . ' · Bellevie Demo Hotel', 'meta_description' => 'Demonstration page.']);
        }
        $this->demo->keep('builderPage', Page::create([
            'title' => 'Weddings and celebrations', 'slug' => 'weddings', 'content' => null, 'use_builder' => true, 'is_active' => true, 'show_in_nav' => true, 'sort_order' => 6,
            'builder_data' => [
                ['id' => 'b1', 'type' => 'hero', 'config' => ['title' => 'Celebrate with us', 'subtitle' => 'A fictional page built with the page builder.', 'ctaText' => 'Ask for a proposal', 'ctaUrl' => '/conference', 'overlay' => 40, 'minHeight' => 380, 'textAlign' => 'center', 'backgroundImageUrl' => $this->demo->svg('Celebrations', '#7a3b4a')]],
                ['id' => 'b2', 'type' => 'content', 'config' => ['title' => 'Your day', 'content' => '<p>Garden ceremony, banquet hall and rooms for your guests. Demonstration text.</p>', 'align' => 'center', 'padding' => 'md']],
                ['id' => 'b3', 'type' => 'faq', 'config' => ['title' => 'Questions', 'category' => 'conference']],
            ],
        ]));
    }

    private function gallery(): void
    {
        $d = $this->demo;
        $list = [
            ['Front entrance', 'exterior', '#14304a'], ['Garden terrace', 'exterior', '#2f5d50'], ['Lobby', 'interior', '#6b4f3a'], ['Restaurant at dinner', 'restaurant', '#7a3b4a'],
            ['Breakfast buffet', 'restaurant', '#9a6b2f'], ['Standard room', 'rooms', '#1f4e79'], ['Deluxe balcony', 'rooms', '#2b6777'], ['Executive suite', 'rooms', '#4b3b6b'],
            ['Conference hall', 'events', '#3d4a5c'], ['Banquet set-up', 'events', '#8a5a44'], ['Swimming area (works)', 'exterior', '#557a8a'], ['Old reception', 'interior', '#555555'],
        ];
        foreach ($list as $i => [$title, $category, $color]) {
            $g = Gallery::create(['title' => $title, 'description' => 'Invented picture used for the demo gallery.', 'category' => $category, 'is_active' => $title !== 'Old reception', 'sort_order' => $i + 1]);
            $d->attach($g, $d->image($title, $color), 'primary');
        }
    }

    private function testimonialsAndFaq(): void
    {
        $d = $this->demo;
        $items = [
            ['Alice Sample', 'Guest', 'Demoland', 'Quiet rooms and friendly people. I booked again before leaving.', 5, true, true],
            ['Morgan Example', 'Office Manager', 'Demoland', 'The conference hall was ready early and the lunch was excellent.', 5, true, true],
            ['Noor Placeholder', 'Programme Officer', 'Demoland', 'Clear invoices and a helpful front desk.', 4, true, false],
            ['Jordan Demo', 'Traveller', 'Demoland', 'Comfortable beds. The garden is lovely in the evening.', 4, true, false],
            ['Casey Placeholder', 'Guest', 'Demoland', 'Waiting to be approved by the manager (switched off).', 3, false, false],
        ];
        foreach ($items as $i => [$name, $title, $country, $content, $rating, $active, $featured]) {
            $t = Testimonial::create(['guest_name' => $name, 'guest_title' => $title, 'guest_country' => $country, 'content' => $content, 'rating' => $rating,
                'guest_avatar' => $d->tiny(['#2f5d50', '#1f4e79', '#7a3b4a', '#6b4f3a', '#555555'][$i]), 'is_active' => $active, 'is_featured' => $featured, 'sort_order' => $i + 1]);
            $d->attach($t, $d->image($name, ['#2f5d50', '#1f4e79', '#7a3b4a', '#6b4f3a', '#555555'][$i]), 'avatar');
        }
        $faqs = [
            ['booking', 'What time is check-in?', 'Check-in is from 14:00 and check-out until 11:00.'], ['booking', 'Can I cancel my booking?', 'Yes, until the day before arrival.'],
            ['hotel', 'Is there parking?', 'Free parking is available for guests.'], ['hotel', 'Is breakfast included?', 'Breakfast is included with suites and the family apartment.'],
            ['restaurant', 'Do you have vegetarian dishes?', 'Yes, several on every menu.'], ['conference', 'How many people fit in the hall?', 'Up to 80 in theatre layout.'],
            ['finance', 'Which payment methods are accepted?', 'Cash, card, bank transfer, cheque and mobile money.'], ['general', 'Do you have Wi-Fi?', 'Yes, in every room.'],
        ];
        foreach ($faqs as $i => [$category, $title, $answer]) {
            Faq::create(['title' => $title, 'description' => '<p>' . $answer . ' (Demonstration answer.)</p>', 'category' => $category, 'is_active' => $i !== 7, 'sort_order' => $i + 1]);
        }
    }

    private function events(): void
    {
        $d = $this->demo;
        $events = [
            ['New Year gala dinner', 'event', 5, 19, 'Garden terrace', 120, 45, true, true, '#7a3b4a'],
            ['Live music evening', 'event', 14, 18, 'Restaurant', 60, null, true, false, '#1f4e79'],
            ['Small business conference', 'conference', 30, 9, 'Conference hall', 80, 25, true, true, '#3d4a5c'],
            ['Cooking class', 'event', -10, 10, 'Kitchen', 12, 30, true, false, '#2f5d50'],
            ['Past art fair', 'event', -45, 11, 'Lobby', null, null, false, false, '#555555'],
        ];
        foreach ($events as $i => [$title, $type, $offset, $hour, $venue, $capacity, $price, $active, $featured, $color]) {
            $event = Event::create([
                'title' => $title, 'slug' => Str::slug($title), 'type' => $type, 'excerpt' => 'Invented event: ' . $title . '.', 'description' => '<p>Demonstration description of the event.</p>',
                'starts_at' => $d->day($offset)->setTime($hour, 0), 'ends_at' => $d->day($offset)->setTime($hour + 4, 0), 'venue' => $venue, 'organizer' => 'Bellevie Demo Hotel',
                'capacity' => $capacity, 'price' => $price, 'cta_text' => 'Reserve a place', 'cta_url' => '/contact', 'image_url' => $d->tiny($color),
                'is_active' => $active, 'is_featured' => $featured, 'sort_order' => $i + 1,
            ]);
            $d->attach($event, $d->image('Event · ' . $title, $color));
            $event->forceFill(['image_url' => $d->tiny($color)])->save();
        }
    }

    private function restaurant(): void
    {
        $d = $this->demo;
        $page = RestaurantPage::create([
            'hero_title' => 'The Garden Table', 'hero_subtitle' => 'An invented restaurant for the demo hotel', 'intro_title' => 'Simple food, good company',
            'description' => '<p>Open to hotel guests and visitors. Demonstration text.</p>', 'opening_hours' => "Monday to Friday: 06:30 – 22:30\nSaturday and Sunday: 07:00 – 23:00", 'is_active' => true,
        ]);
        $d->attach($page, $d->image('The Garden Table', '#7a3b4a'));
        $menu = [
            'Starters' => [['Garden salad', 6, ['vegetarian'], false], ['Soup of the day', 5, ['vegetarian'], false], ['Smoked fish plate', 9, [], true]],
            'Main courses' => [['Grilled tilapia', 16, [], true], ['Beef fillet with pepper sauce', 22, [], true], ['Chicken and rice', 13, [], false], ['Vegetable curry', 11, ['vegan'], false]],
            'Desserts' => [['Chocolate tart', 7, ['vegetarian'], false], ['Fruit plate', 5, ['vegan'], false]],
            'Drinks' => [['Fresh juice', 4, ['vegan'], false], ['Demo coffee', 3, [], false]],
        ];
        $sort = 0;
        foreach ($menu as $category => $items) {
            $cat = RestaurantMenuCategory::create(['name' => $category, 'slug' => Str::slug($category), 'description' => $category . ' (demo)', 'sort_order' => ++$sort, 'is_active' => true]);
            foreach ($items as $i => [$name, $price, $tags, $featured]) {
                $item = RestaurantMenuItem::create([
                    'category_id' => $cat->id, 'name' => $name, 'slug' => Str::slug($name), 'description' => 'A sample dish from the demo menu.', 'price' => $price, 'show_price' => true,
                    'dietary_tags' => implode(',', $tags) ?: null, 'image_url' => $d->tiny(['#2f5d50', '#9a6b2f', '#7a3b4a'][$i % 3]), 'is_featured' => $featured,
                    'is_active' => $name !== 'Fruit plate', 'sort_order' => $i + 1,
                ]);
            }
        }
    }

    private function conference(): void
    {
        $d = $this->demo;
        $page = ConferencePage::create([
            'hero_title' => 'Meetings and conferences', 'hero_subtitle' => 'Rooms for 10 to 80 people',
            'description' => '<p>A main hall and two break-out rooms. Demonstration text.</p>', 'capacity_text' => 'Theatre 80 · Classroom 45 · U-shape 30', 'layout_text' => 'Theatre, classroom, U-shape, boardroom and banquet layouts.', 'is_active' => true,
        ]);
        $d->attach($page, $d->image('Conference hall', '#3d4a5c'));
    }

    private function inquiries(): void
    {
        $d = $this->demo;
        foreach ([
            ['Jamie Placeholder', 'Example Training Institute (demo)', 0, 21, 25, 'new', 'We would like the hall for a one-day workshop.', null],
            ['Robin Specimen', 'Placeholder Bank Ltd (demo)', -2, 40, 60, 'new', 'Annual meeting for about sixty people, lunch included.', null],
            ['Noor Placeholder', 'Example NGO Partners (demo)', -9, 12, 45, 'contacted', 'Classroom layout for 45 participants.', 'Sent proforma; see the lead.'],
            ['Kim Testcase', 'Testville Construction (demo)', -30, 5, 15, 'closed', 'Small meeting room for a morning.', 'Booked elsewhere.'],
        ] as $i => [$name, $company, $created, $in, $guests, $status, $message, $notes]) {
            $d->at($created, '10:' . (15 + $i), fn () => ConferenceInquiry::create([
                'name' => $name, 'email' => Str::slug($name, '.') . '@example.test', 'phone' => '+000 000 04' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 'company' => $company,
                'event_date' => $d->date($in), 'guests_count' => $guests, 'message' => $message . ' (Demonstration enquiry.)', 'status' => $status, 'admin_notes' => $notes,
            ]));
        }
    }

    private function menus(): void
    {
        $header = Menu::create(['name' => 'Main menu', 'location' => 'header', 'is_active' => true]);
        $footer = Menu::create(['name' => 'Footer links', 'location' => 'footer', 'is_active' => true]);
        $items = [['Home', '/'], ['Rooms', '/rooms'], ['Restaurant', '/restaurant'], ['Conference', '/conference'], ['Gallery', '/gallery'], ['Contact', '/contact']];
        $parents = [];
        foreach ($items as $i => [$title, $url]) {
            $parents[$title] = MenuItem::create(['menu_id' => $header->id, 'title' => $title, 'url' => $url, 'sort_order' => $i + 1, 'is_active' => true, 'target' => '_self']);
        }
        foreach ([['Standard Room', '/rooms'], ['Executive Suite', '/rooms']] as $i => [$title, $url]) {
            MenuItem::create(['menu_id' => $header->id, 'parent_id' => $parents['Rooms']->id, 'title' => $title, 'url' => $url, 'sort_order' => $i + 1, 'is_active' => true, 'target' => '_self']);
        }
        foreach ([['About us', '/page/about-us'], ['House rules', '/page/house-rules'], ['Privacy policy', '/page/privacy-policy'], ['Blog', '/blog']] as $i => [$title, $url]) {
            MenuItem::create(['menu_id' => $footer->id, 'title' => $title, 'url' => $url, 'sort_order' => $i + 1, 'is_active' => true, 'target' => '_self']);
        }
    }

    private function builders(): void
    {
        $d = $this->demo;
        Setting::set('home_builder_data', json_encode([
            ['id' => 'h1', 'type' => 'hero', 'config' => ['title' => 'Welcome to Bellevie Demo Hotel', 'subtitle' => 'A fictional hotel for the documentation.', 'ctaText' => 'See our rooms', 'ctaUrl' => '/rooms', 'ctaText2' => 'Contact us', 'ctaUrl2' => '/contact', 'overlay' => 45, 'minHeight' => 520, 'textAlign' => 'center', 'backgroundImageUrl' => $d->svg('Bellevie Demo Hotel', '#14304a')]],
            ['id' => 'h2', 'type' => 'about', 'config' => ['label' => 'About', 'title' => 'A calm place to stay', 'content' => '<p>Twelve invented rooms, a garden and a restaurant.</p>', 'imageUrl' => $d->svg('Garden', '#2f5d50'), 'imagePosition' => 'right', 'ctaText' => 'Read more', 'ctaUrl' => '/page/about-us', 'stat1Value' => '12', 'stat1Label' => 'Rooms', 'stat2Value' => '2', 'stat2Label' => 'Buildings', 'stat3Value' => '24/7', 'stat3Label' => 'Front desk']],
            ['id' => 'h3', 'type' => 'why-choose', 'config' => ['title' => 'Why stay with us', 'subtitle' => 'Demonstration content', 'columns' => 3, 'features' => [
                ['icon' => 'bi-wifi', 'title' => 'Fast Wi-Fi', 'desc' => 'Everywhere in the hotel.'], ['icon' => 'bi-cup-hot', 'title' => 'Breakfast', 'desc' => 'From 06:30.'], ['icon' => 'bi-shield-check', 'title' => 'Safe stay', 'desc' => 'Front desk all night.'],
            ]]],
            ['id' => 'h4', 'type' => 'rooms', 'config' => ['title' => 'Our rooms', 'subtitle' => 'Pick what suits you', 'perRow' => 3, 'maxRows' => 1, 'featuredOnly' => true, 'showPrice' => true, 'showDescription' => true, 'btnText' => 'View room', 'btnUrl' => '/rooms']],
            ['id' => 'h5', 'type' => 'testimonials', 'config' => ['title' => 'What guests say', 'count' => 3, 'layout' => 'grid', 'columns' => 3, 'showAvatar' => true, 'showCountry' => true]],
            ['id' => 'h6', 'type' => 'gallery', 'config' => ['title' => 'A look around', 'category' => '', 'count' => 8, 'columns' => 4]],
        ]));
        Setting::set('contact_builder_data', json_encode([
            ['id' => 'c1', 'type' => 'hero', 'config' => ['title' => 'Contact us', 'subtitle' => 'We answer within a day (demo).', 'overlay' => 40, 'minHeight' => 300, 'textAlign' => 'center', 'backgroundImageUrl' => $d->svg('Contact', '#1f4e79')]],
            ['id' => 'c2', 'type' => 'content', 'config' => ['title' => 'Where to find us', 'content' => '<p>1 Example Avenue, Sampleville · +000 000 0100 · hello@demo-hotel.example.test</p>', 'align' => 'center']],
        ]));
    }
}
