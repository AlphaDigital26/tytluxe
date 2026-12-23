{{-- One description of the company, on every page. Search engines and AI
     answer engines join it to every other schema block through its @id, so
     "Take Your Trip", "TYT Luxe", "tytluxe" and the other spellings all
     point at this one business. Keep the names and contact details here in
     step with the Google Business Profile and social profiles. --}}
@php
    $orgSchema = [
        '@context' => 'https://schema.org',
        '@type' => ['TravelAgency', 'Organization'],
        '@id' => 'https://tytluxe.in/#organization',
        'name' => 'Take Your Trip',
        'alternateName' => [
            'TYT Luxe', 'TYTLuxe', 'tytluxe', 'tyt luxe', 'tytluxe.in',
            'Take Your Trip Luxe', 'TakeYourTrip', 'Take Your Trip (TYT Luxe)', 'TYT',
        ],
        'legalName' => $company['legal_name'],
        'url' => 'https://tytluxe.in/',
        'logo' => [
            '@type' => 'ImageObject',
            'url' => asset('assets/images/tyt-logo.png'),
        ],
        'image' => asset('assets/images/og-image.jpg'),
        'description' => 'Take Your Trip (TYT Luxe) is a luxury travel company in Surat, India. Book handpicked luxury hotels, flights, cruises and holiday packages online, or plan a personalised trip with a travel expert on WhatsApp.',
        'slogan' => 'Experience Travel the Right Way',
        'foundingDate' => '2020',
        'founder' => [
            ['@type' => 'Person', 'name' => 'Kartik Singhal', 'jobTitle' => 'Founder'],
        ],
        'employee' => [
            ['@type' => 'Person', 'name' => 'Neha Singhal', 'jobTitle' => 'CEO'],
        ],
        'telephone' => $company['phone_tel'],
        'email' => $company['email'],
        'vatID' => $company['gstin'],
        'priceRange' => '₹₹₹',
        'currenciesAccepted' => 'INR',
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => 'Cabin No 9, 4th Floor, Surana Supremus, Near Safal Square, Vesu',
            'addressLocality' => 'Surat',
            'addressRegion' => 'Gujarat',
            'postalCode' => '395007',
            'addressCountry' => 'IN',
        ],
        'areaServed' => ['@type' => 'Country', 'name' => 'India'],
        'knowsAbout' => ['Luxury hotels', 'Flight booking', 'Holiday packages', 'Honeymoon trips', 'Cruises', 'Group tours'],
        'contactPoint' => [
            [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'telephone' => $company['phone_tel'],
                'email' => $company['email'],
                'areaServed' => 'IN',
            ],
        ],
        'openingHoursSpecification' => [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'opens' => '10:00',
            'closes' => '19:00',
        ],
        'sameAs' => [
            'https://www.instagram.com/tytluxe_/',
            'https://www.facebook.com/profile.php?id=61589456826795',
        ],
    ];
@endphp
<script type="application/ld+json">{!! json_encode($orgSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
