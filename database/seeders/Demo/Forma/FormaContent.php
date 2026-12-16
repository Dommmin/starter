<?php

namespace Database\Seeders\Demo\Forma;

/**
 * Copy of the Forma set in Polish and English. The brand, the people and the
 * projects are made up.
 */
final class FormaContent
{
    /**
     * In catalog order; `cover` is the photo above the description.
     *
     * @var array<string, array{cover: string, versions: array<string, array{name: string, slug: string, description: string, seo_description: string}>}>
     */
    public const array SERVICES = [
        'design' => [
            'cover' => 'forest-c',
            'versions' => [
                'pl' => [
                    'name' => 'Projekt wnętrza',
                    'slug' => 'projekt-wnetrza',
                    'description' => 'Zaczynamy od tego, jak mieszkasz dziś: gdzie lądują zakupy, kto wstaje pierwszy i czego nie ma gdzie schować. Potem rysujemy dwa warianty układu i razem wybieramy jeden. Do niego dobieramy materiały, kolory i oświetlenie, a próbki oglądasz u siebie, w swoim świetle. Na koniec dostajesz rysunki dla wykonawców i listę zakupów, z których da się budować bez domysłów.',
                    'seo_description' => 'Układ, materiały, oświetlenie i rysunki dla wykonawców. Dwa warianty do wyboru i dokumentacja, z której da się budować bez domysłów.',
                ],
                'en' => [
                    'name' => 'Interior design',
                    'slug' => 'interior-design',
                    'description' => 'We start with how you live today: where the shopping lands, who gets up first and what has no place to go. Then we draw two layouts and choose one together. We match materials, colours and lighting to it, and you look at the samples at home, in your own light. You end up with drawings for the contractors and a shopping list that can be built from without guessing.',
                    'seo_description' => 'Layout, materials, lighting and drawings for the contractors. Two layouts to choose from and documents that can be built from without guessing.',
                ],
            ],
        ],
        'supervision' => [
            'cover' => 'old-house-c',
            'versions' => [
                'pl' => [
                    'name' => 'Nadzór nad realizacją',
                    'slug' => 'nadzor-nad-realizacja',
                    'description' => 'Przyjeżdżamy na budowę wtedy, gdy zapadają decyzje: przed tynkami, przed płytkami i przed montażem mebli. Sprawdzamy wymiary, zgodność z rysunkami i to, czego później nie będzie już widać. Na pytania ekipy odpowiadamy, zanim zatrzymają prace. Po każdej wizycie dostajesz krótką notatkę ze zdjęciami: co zrobione, co do poprawki i kto to poprawia.',
                    'seo_description' => 'Jesteśmy na budowie, gdy zapadają decyzje. Sprawdzamy wymiary, odbieramy etapy i po każdej wizycie wysyłamy notatkę ze zdjęciami.',
                ],
                'en' => [
                    'name' => 'Site supervision',
                    'slug' => 'site-supervision',
                    'description' => 'We come to the site when decisions are made: before plastering, before tiling and before the furniture goes in. We check the dimensions, the work against the drawings and everything that will soon be covered up. The crew gets its answers before a question stops the work. After each visit you receive a short note with photos: what is done, what needs fixing and who will fix it.',
                    'seo_description' => 'We are on site when decisions are made. We check dimensions, sign off each stage and send you a note with photos after every visit.',
                ],
            ],
        ],
        'furniture' => [
            'cover' => 'mezzanine-c',
            'versions' => [
                'pl' => [
                    'name' => 'Meble na wymiar',
                    'slug' => 'meble-na-wymiar',
                    'description' => 'Rysujemy to, czego nie da się kupić w odpowiednim wymiarze: kuchnie, szafy, schody, regały i pojedyncze stoły. Najpierw pytamy, co ma się w środku zmieścić, a dopiero potem wybieramy fornir i uchwyty. Rysunki prowadzimy przez stolarnię, a próbkę wykończenia oglądasz, zanim ruszy produkcja. W dniu montażu jesteśmy na miejscu.',
                    'seo_description' => 'Kuchnie, szafy, schody i pojedyncze meble. Rysujemy je, prowadzimy przez stolarnię i jesteśmy na miejscu w dniu montażu.',
                ],
                'en' => [
                    'name' => 'Bespoke furniture',
                    'slug' => 'bespoke-furniture',
                    'description' => 'We draw what you cannot buy in the right size: kitchens, wardrobes, stairs, shelving and single tables. First we ask what has to fit inside, and only then choose the veneer and the handles. We see the drawings through the joinery, and you approve a sample of the finish before production starts. On the day of fitting we are there.',
                    'seo_description' => 'Kitchens, wardrobes, stairs and single pieces. We draw them, see them through the joinery and are there on the day of fitting.',
                ],
            ],
        ],
        'consultation' => [
            'cover' => 'studio',
            'versions' => [
                'pl' => [
                    'name' => 'Konsultacja',
                    'slug' => 'konsultacja',
                    'description' => 'Dwie godziny nad rzutem mieszkania, najlepiej przed zakupem albo przed pierwszą rozmową z ekipą, kiedy zmiany jeszcze nic nie kosztują. Sprawdzamy, gdzie zmieści się stół, czy kuchnia wystarczy na co dzień i o które ściany trzeba zapytać konstruktora. Wychodzisz ze szkicem układu, listą rzeczy do sprawdzenia i odpowiedzią, czy w ogóle potrzebujesz pełnego projektu.',
                    'seo_description' => 'Dwie godziny nad rzutem mieszkania, także przed zakupem. Wychodzisz ze szkicem układu i listą rzeczy do sprawdzenia.',
                ],
                'en' => [
                    'name' => 'Consultation',
                    'slug' => 'consultation',
                    'description' => 'Two hours over the floor plan, ideally before you buy the place or talk to a contractor, while changes still cost nothing. We check where the table will fit, whether the kitchen is enough for every day and which walls to ask a structural engineer about. You leave with a sketched layout, a list of things to check and an answer to whether you need a full design at all.',
                    'seo_description' => 'Two hours over your floor plan, also before you buy. You leave with a sketched layout and a list of things to check.',
                ],
            ],
        ],
    ];

    /**
     * In catalog order; `images` is the prefix of the four photos.
     *
     * @var array<string, array{images: string, services: list<string>, versions: array<string, array{name: string, slug: string, lead: string, parameters: array<string, string>, sections: array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}}>}>
     */
    public const array PROJECTS = [
        'forest' => [
            'images' => 'forest',
            'services' => ['design', 'supervision', 'furniture'],
            'versions' => [
                'pl' => [
                    'name' => 'Dom pod lasem, 186 m²',
                    'slug' => 'dom-pod-lasem',
                    'lead' => 'Rodzina z dwójką dzieci chciała domu, w którym las jest częścią salonu. Przesunęliśmy kuchnię w głąb, a całą ścianę od ogrodu oddaliśmy światłu.',
                    'parameters' => ['Lokalizacja' => 'Okolice Krakowa', 'Powierzchnia' => '186 m²', 'Rok' => '2025', 'Zakres' => 'Projekt, nadzór, meble na wymiar'],
                    'sections' => [
                        ['Układ', 'Parter działa jak jedna przestrzeń z trzema miejscami: do gotowania, do jedzenia i do bycia razem. Dzielą je stół i dwie kanapy, nie ściany.'],
                        ['Materiały', 'Jasna podłoga, czarne ramy okien i czarny stół. Kolor wnosi las, inny w każdej porze roku.'],
                    ],
                ],
                'en' => [
                    'name' => 'House by the forest, 186 m²',
                    'slug' => 'house-by-the-forest',
                    'lead' => 'A family of four wanted a home where the forest is part of the living room. We moved the kitchen deeper into the plan and gave the whole garden wall to daylight.',
                    'parameters' => ['Location' => 'Near Kraków', 'Floor area' => '186 m²', 'Year' => '2025', 'Scope' => 'Design, supervision, bespoke furniture'],
                    'sections' => [
                        ['Layout', 'The ground floor is one space with three places: to cook, to eat and to be together. The table and two sofas separate them, not walls.'],
                        ['Materials', 'A pale floor, black window frames and a black table. The colour comes from the forest and changes with the season.'],
                    ],
                ],
            ],
        ],
        'old-house' => [
            'images' => 'old-house',
            'services' => ['design', 'supervision'],
            'versions' => [
                'pl' => [
                    'name' => 'Stary dom na wzgórzu, 142 m²',
                    'slug' => 'stary-dom-na-wzgorzu',
                    'lead' => 'Dom po dziadkach, w którym każdy remont coś zakrywał. Najpierw zdjęliśmy trzy warstwy podłóg, a dopiero potem zaczęliśmy rysować.',
                    'parameters' => ['Lokalizacja' => 'Okolice Nowego Sącza', 'Powierzchnia' => '142 m²', 'Rok' => '2024', 'Zakres' => 'Projekt, nadzór'],
                    'sections' => [
                        ['Co zostało', 'Deski podłogowe, kamienny kominek i schody. Ubytki uzupełniliśmy starym drewnem, a ślady po gwoździach zostały na miejscu.'],
                        ['Co doszło', 'Większe okna w jadalni, żeby od stołu było widać całą dolinę, i biała kuchnia otwarta po sam dach.'],
                    ],
                ],
                'en' => [
                    'name' => 'Old house on the hill, 142 m²',
                    'slug' => 'old-house-on-the-hill',
                    'lead' => 'A grandparents’ house where every renovation had covered something up. We took off three layers of flooring first and only then began to draw.',
                    'parameters' => ['Location' => 'Near Nowy Sącz', 'Floor area' => '142 m²', 'Year' => '2024', 'Scope' => 'Design, supervision'],
                    'sections' => [
                        ['What stayed', 'The floorboards, the stone fireplace and the stairs. We filled the gaps with old timber and left the nail marks where they were.'],
                        ['What we added', 'Larger windows in the dining room, so that the table overlooks the whole valley, and a white kitchen open to the roof.'],
                    ],
                ],
            ],
        ],
        'mezzanine' => [
            'images' => 'mezzanine',
            'services' => ['design', 'furniture'],
            'versions' => [
                'pl' => [
                    'name' => 'Domek z antresolą, 58 m²',
                    'slug' => 'domek-z-antresola',
                    'lead' => 'Dach schodzi tu prawie do podłogi i zabiera połowę ścian. Brakujące miejsce znaleźliśmy w górze, pod kalenicą.',
                    'parameters' => ['Lokalizacja' => 'Okolice Wałbrzycha', 'Powierzchnia' => '58 m² i 16 m² antresoli', 'Rok' => '2025', 'Zakres' => 'Projekt, meble na wymiar'],
                    'sections' => [
                        ['Schody', 'Strome stopnie zajmują niewiele podłogi i prowadzą na antresolę z miejscem do czytania. Pod spodem został prześwit, więc z kanapy widać stół.'],
                        ['Kuchnia pod skosem', 'Dolne szafki biegną wzdłuż skosu, a górnych nie ma wcale. Zamiast nich nad blatem są okna dachowe.'],
                    ],
                ],
                'en' => [
                    'name' => 'Cabin with a mezzanine, 58 m²',
                    'slug' => 'cabin-with-a-mezzanine',
                    'lead' => 'The roof comes down almost to the floor and takes away half of the walls. We found the missing space higher up, under the ridge.',
                    'parameters' => ['Location' => 'Near Wałbrzych', 'Floor area' => '58 m² plus a 16 m² mezzanine', 'Year' => '2025', 'Scope' => 'Design, bespoke furniture'],
                    'sections' => [
                        ['Stairs', 'The steep steps take up little floor and lead to a mezzanine with a place to read. They are open underneath, so you can see the table from the sofa.'],
                        ['Kitchen under the slope', 'The base units follow the slope and there are no wall units at all. Roof windows sit above the worktop instead.'],
                    ],
                ],
            ],
        ],
        'photo-studio' => [
            'images' => 'photo-studio',
            'services' => ['design', 'furniture', 'supervision'],
            'versions' => [
                'pl' => [
                    'name' => 'Studio fotograficzne, 210 m²',
                    'slug' => 'studio-fotograficzne',
                    'lead' => 'Halę wynajmuje się na godziny, więc plan zdjęciowy trzeba zmienić w kilka minut. Na dole zostawiliśmy pustkę, a wszystko, co przeszkadza, trafiło na górę.',
                    'parameters' => ['Lokalizacja' => 'Poznań', 'Powierzchnia' => '210 m²', 'Rok' => '2024', 'Zakres' => 'Projekt, meble na wymiar, nadzór'],
                    'sections' => [
                        ['Dół', 'Beton, jasna podłoga i ściany w kilku odcieniach. Żeby zmienić tło, wystarczy przestawić krzesło.'],
                        ['Góra', 'Na antresoli czeka się na swoją kolej i ogląda zdjęcia. Rekwizyty stoją na otwartych półkach, żeby nikt nie szukał ich w kartonach.'],
                    ],
                ],
                'en' => [
                    'name' => 'Photo studio, 210 m²',
                    'slug' => 'photo-studio',
                    'lead' => 'The hall is rented by the hour, so a set has to change within minutes. We left the ground floor empty and moved everything that gets in the way upstairs.',
                    'parameters' => ['Location' => 'Poznań', 'Floor area' => '210 m²', 'Year' => '2024', 'Scope' => 'Design, bespoke furniture, supervision'],
                    'sections' => [
                        ['Downstairs', 'Concrete, a pale floor and walls in several shades. To change the background you only move the chair.'],
                        ['Upstairs', 'The mezzanine is for waiting your turn and looking through the pictures. The props stand on open shelves, so nobody hunts for them in boxes.'],
                    ],
                ],
            ],
        ],
    ];
}
