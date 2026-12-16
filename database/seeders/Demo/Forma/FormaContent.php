<?php

namespace Database\Seeders\Demo\Forma;

/**
 * Copy of the Forma set in Polish and English. The brand, the people and the
 * projects are made up.
 */
final class FormaContent
{
    /**
     * In catalog order.
     *
     * @var array<string, array<string, array{name: string, slug: string, description: string}>>
     */
    public const array SERVICES = [
        'design' => [
            'pl' => ['name' => 'Projekt wnętrza', 'slug' => 'projekt-wnetrza', 'description' => 'Układ, materiały, oświetlenie i rysunki dla wykonawców. Zaczynamy od tego, jak mieszkasz dziś, a kończymy na dokumentacji, z której da się budować bez domysłów.'],
            'en' => ['name' => 'Interior design', 'slug' => 'interior-design', 'description' => 'Layout, materials, lighting and drawings for the contractors. We start with how you live today and end with documents that can be built from without guessing.'],
        ],
        'supervision' => [
            'pl' => ['name' => 'Nadzór nad realizacją', 'slug' => 'nadzor-nad-realizacja', 'description' => 'Jesteśmy na budowie wtedy, gdy zapadają decyzje. Sprawdzamy wymiary, odbieramy etapy i odpowiadamy ekipie, zanim pytanie zatrzyma prace.'],
            'en' => ['name' => 'Site supervision', 'slug' => 'site-supervision', 'description' => 'We are on site when decisions are made. We check dimensions, sign off each stage and answer the crew before a question stops the work.'],
        ],
        'furniture' => [
            'pl' => ['name' => 'Meble na wymiar', 'slug' => 'meble-na-wymiar', 'description' => 'Rysujemy zabudowy i pojedyncze meble, a potem prowadzimy je przez stolarnię: od próbki forniru do montażu.'],
            'en' => ['name' => 'Bespoke furniture', 'slug' => 'bespoke-furniture', 'description' => 'We draw built-ins and single pieces, then see them through the joinery: from a veneer sample to fitting.'],
        ],
        'consultation' => [
            'pl' => ['name' => 'Konsultacja', 'slug' => 'konsultacja', 'description' => 'Dwugodzinne spotkanie nad rzutem mieszkania, także przed zakupem. Wychodzisz ze szkicem układu i listą rzeczy do sprawdzenia.'],
            'en' => ['name' => 'Consultation', 'slug' => 'consultation', 'description' => 'Two hours over the floor plan of your home, also before you buy it. You leave with a sketched layout and a list of things to check.'],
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
                        ['Układ', 'Parter działa jak jedna przestrzeń z trzema miejscami: do gotowania, do jedzenia i do bycia razem. Dzieli je wysokość sufitu i materiał podłogi, nie ściany.'],
                        ['Materiały', 'Jasny dąb, kamień i jeden kolor: ciemna zieleń zabudowy kuchennej, dobrana do świerków za oknem w pochmurny dzień.'],
                    ],
                ],
                'en' => [
                    'name' => 'House by the forest, 186 m²',
                    'slug' => 'house-by-the-forest',
                    'lead' => 'A family of four wanted a home where the forest is part of the living room. We moved the kitchen deeper into the plan and gave the whole garden wall to daylight.',
                    'parameters' => ['Location' => 'Near Kraków', 'Floor area' => '186 m²', 'Year' => '2025', 'Scope' => 'Design, supervision, bespoke furniture'],
                    'sections' => [
                        ['Layout', 'The ground floor is one space with three places: to cook, to eat and to be together. Ceiling height and flooring separate them, not walls.'],
                        ['Materials', 'Pale oak, stone and a single colour: the dark green of the kitchen, matched to the spruces outside on an overcast day.'],
                    ],
                ],
            ],
        ],
        'tenement' => [
            'images' => 'tenement',
            'services' => ['design', 'supervision'],
            'versions' => [
                'pl' => [
                    'name' => 'Mieszkanie w kamienicy, 94 m²',
                    'slug' => 'mieszkanie-w-kamienicy',
                    'lead' => 'Sto lat historii i trzy remonty, które ją zakryły. Zaczęliśmy od odkrywek, a dopiero potem od projektu.',
                    'parameters' => ['Lokalizacja' => 'Łódź', 'Powierzchnia' => '94 m²', 'Rok' => '2024', 'Zakres' => 'Projekt, nadzór'],
                    'sections' => [
                        ['Co zostało', 'Parkiet, skrzydłowe drzwi i sztukateria w dwóch pokojach. Ubytki uzupełniliśmy tak, żeby było widać, co jest nowe.'],
                        ['Co doszło', 'Łazienka w miejscu dawnej spiżarni i szafy w kolorze ścian, które porządkują amfiladę zamiast z nią walczyć.'],
                    ],
                ],
                'en' => [
                    'name' => 'Tenement apartment, 94 m²',
                    'slug' => 'tenement-apartment',
                    'lead' => 'A hundred years of history and three renovations that covered it up. We started by uncovering it and only then began to draw.',
                    'parameters' => ['Location' => 'Łódź', 'Floor area' => '94 m²', 'Year' => '2024', 'Scope' => 'Design, supervision'],
                    'sections' => [
                        ['What stayed', 'The parquet, the double doors and the stucco in two rooms. We filled the gaps so that you can tell what is new.'],
                        ['What we added', 'A bathroom in the former pantry, and wardrobes in the colour of the walls that calm the row of rooms instead of fighting it.'],
                    ],
                ],
            ],
        ],
        'mezzanine' => [
            'images' => 'mezzanine',
            'services' => ['design', 'furniture'],
            'versions' => [
                'pl' => [
                    'name' => 'Kawalerka z antresolą, 38 m²',
                    'slug' => 'kawalerka-z-antresola',
                    'lead' => 'Jedno pomieszczenie, cztery metry wysokości i właścicielka, która pracuje w domu. Miejsce znaleźliśmy w górze.',
                    'parameters' => ['Lokalizacja' => 'Wrocław', 'Powierzchnia' => '38 m² i 9 m² antresoli', 'Rok' => '2025', 'Zakres' => 'Projekt, meble na wymiar'],
                    'sections' => [
                        ['Jeden mebel', 'Schody, szafa, półki i kuchnia to jedna zabudowa. Każdy stopień jest szufladą, a pod antresolą mieści się cała kuchnia.'],
                        ['Dzień i wieczór', 'Stół przy oknie jest biurkiem do siedemnastej. Potem się składa i robi miejsce dla gości.'],
                    ],
                ],
                'en' => [
                    'name' => 'Studio flat with a mezzanine, 38 m²',
                    'slug' => 'studio-flat-with-a-mezzanine',
                    'lead' => 'One room, four metres of height and an owner who works from home. We found the missing space above her head.',
                    'parameters' => ['Location' => 'Wrocław', 'Floor area' => '38 m² plus a 9 m² mezzanine', 'Year' => '2025', 'Scope' => 'Design, bespoke furniture'],
                    'sections' => [
                        ['One piece of furniture', 'Stairs, wardrobe, shelves and kitchen are a single built-in. Every step is a drawer and the whole kitchen fits under the mezzanine.'],
                        ['Day and evening', 'The table by the window is a desk until five. Then it folds away and makes room for guests.'],
                    ],
                ],
            ],
        ],
        'ceramics' => [
            'images' => 'ceramics',
            'services' => ['design', 'furniture', 'supervision'],
            'versions' => [
                'pl' => [
                    'name' => 'Sklep z ceramiką, 62 m²',
                    'slug' => 'sklep-z-ceramika',
                    'lead' => 'Właściciele chcieli, żeby klienci brali naczynia do ręki. Zamiast gablot zaprojektowaliśmy jeden długi stół.',
                    'parameters' => ['Lokalizacja' => 'Poznań', 'Powierzchnia' => '62 m²', 'Rok' => '2024', 'Zakres' => 'Projekt, meble na wymiar, nadzór'],
                    'sections' => [
                        ['Światło', 'Szkliwo widać dopiero z boku, dlatego lampy wiszą nisko, a witryna pozostaje pusta. Popołudniowe słońce robi resztę.'],
                        ['Zaplecze', 'Stanowisko do pakowania ma tę samą wysokość co stół w sklepie. Naczynie jedzie po blacie, nikt go nie podnosi.'],
                    ],
                ],
                'en' => [
                    'name' => 'Ceramics shop, 62 m²',
                    'slug' => 'ceramics-shop',
                    'lead' => 'The owners wanted customers to pick the pieces up. Instead of display cases we designed one long table.',
                    'parameters' => ['Location' => 'Poznań', 'Floor area' => '62 m²', 'Year' => '2024', 'Scope' => 'Design, bespoke furniture, supervision'],
                    'sections' => [
                        ['Light', 'Glaze shows only from the side, so the lamps hang low and the shop window stays empty. The afternoon sun does the rest.'],
                        ['Back of house', 'The packing table is level with the one in the shop. A bowl slides along the top and nobody has to lift it.'],
                    ],
                ],
            ],
        ],
    ];
}
