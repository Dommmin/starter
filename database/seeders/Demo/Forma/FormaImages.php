<?php

namespace Database\Seeders\Demo\Forma;

/**
 * Photos of the Forma set: file name, size of the placeholder shown until the
 * photo is delivered, and alt text. Shot list: docs/foundation/23.
 */
final class FormaImages
{
    private const array LANDSCAPE = [960, 640];

    private const array PORTRAIT = [640, 800];

    /**
     * Key => [number in the UUID, size, colour, alt in Polish, alt in English].
     *
     * @var array<string, array{0: int, 1: array{0: int, 1: int}, 2: string, 3: string, 4: string}>
     */
    private const array SHOTS = [
        'hero' => [1, self::LANDSCAPE, '3d4f47', 'Jadalnia z czarnym stołem i oknami na las', 'Dining area with a black table and windows facing the forest'],
        'forest-cover' => [2, self::LANDSCAPE, '52645b', 'Parter domu: stół, dwie kanapy i kominek w jednym wnętrzu', 'Ground floor with the table, two sofas and the fireplace in one room'],
        'forest-a' => [3, self::PORTRAIT, '6d7d74', 'Kominek w porannym słońcu i szachy na stoliku', 'Fireplace in the morning sun and a chess set on the table'],
        'forest-b' => [4, self::PORTRAIT, '85938b', 'Stół przy oknie na las i miedziane kinkiety', 'Table by the forest window and copper wall lamps'],
        'forest-c' => [5, self::LANDSCAPE, '44564d', 'Salon z beżową kanapą, kominkiem i tapetą w brzozy', 'Living room with a beige sofa, a fireplace and birch wallpaper'],
        'old-house-cover' => [6, self::LANDSCAPE, '7a7468', 'Salon starego domu z kamiennym kominkiem i schodami', 'Living room of an old house with a stone fireplace and stairs'],
        'old-house-a' => [7, self::PORTRAIT, '948d80', 'Widok z korytarza na sypialnię i deski podłogi', 'View from the hallway into the bedroom over the old floorboards'],
        'old-house-b' => [8, self::PORTRAIT, 'a8a296', 'Biała kuchnia otwarta po dach, z drewnianą belką', 'White kitchen open to the roof with a timber beam'],
        'old-house-c' => [9, self::LANDSCAPE, '69645a', 'Jadalnia z drewnianym stołem i widokiem na dolinę', 'Dining room with a wooden table and a view over the valley'],
        'mezzanine-cover' => [10, self::LANDSCAPE, '5b6670', 'Wnętrze domku pod skośnym dachem z jasną kanapą i roślinami', 'Cabin interior under a steep roof with a pale sofa and plants'],
        'mezzanine-a' => [11, self::PORTRAIT, '74808b', 'Strome drewniane schody na antresolę', 'Steep wooden stairs to the mezzanine'],
        'mezzanine-b' => [12, self::PORTRAIT, '8d98a2', 'Kuchnia pod skosem z oknami dachowymi nad blatem', 'Kitchen under the slope with roof windows above the worktop'],
        'mezzanine-c' => [13, self::LANDSCAPE, '4a545d', 'Drewniane stopnie, a za nimi stół i krzesła', 'Wooden steps with a table and chairs behind them'],
        'photo-studio-cover' => [14, self::LANDSCAPE, '8a7f74', 'Studio fotograficzne z antresolą i papierowymi lampami', 'Photo studio with a mezzanine and paper lanterns'],
        'photo-studio-a' => [15, self::PORTRAIT, 'a1968a', 'Dwa jasne fotele przed zasłoną', 'Two pale armchairs in front of a curtain'],
        'photo-studio-b' => [16, self::PORTRAIT, 'b5aba0', 'Półki z rekwizytami nad siedziskami', 'Shelves of props above the benches'],
        'photo-studio-c' => [17, self::LANDSCAPE, '756b61', 'Krzesła, lampa i lustro przy betonowej ścianie', 'Chairs, a lamp and a mirror against a concrete wall'],
        'studio' => [18, self::LANDSCAPE, '596159', 'Próbki kamienia, metalu i tkanin na stole', 'Samples of stone, metal and fabric on a table'],
    ];

    /**
     * @return array<string, array{uuid: string, file: string, width: int, height: int, color: string, alt: array<string, string>}>
     */
    public static function all(): array
    {
        $images = [];

        foreach (self::SHOTS as $key => [$number, $size, $color, $polish, $english]) {
            $images[$key] = [
                'uuid' => sprintf('f0000000-0000-4000-a000-%012d', $number),
                // The file is named after the key: `forest-cover.jpg`.
                'file' => "{$key}.jpg",
                'width' => $size[0],
                'height' => $size[1],
                'color' => $color,
                'alt' => ['pl' => $polish, 'en' => $english],
            ];
        }

        return $images;
    }
}
