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

    private const array SQUARE = [640, 640];

    /**
     * Key => [number in the UUID, size, colour, alt in Polish, alt in English].
     *
     * @var array<string, array{0: int, 1: array{0: int, 1: int}, 2: string, 3: string, 4: string}>
     */
    private const array SHOTS = [
        'hero' => [1, self::LANDSCAPE, '3d4f47', 'Salon z przeszkloną ścianą i widokiem na las', 'Living room with a glazed wall facing the forest'],
        'forest-cover' => [2, self::LANDSCAPE, '52645b', 'Jadalnia z dębowym stołem przy oknie na ogród', 'Dining area with an oak table by the garden window'],
        'forest-a' => [3, self::PORTRAIT, '6d7d74', 'Schody z jasnego dębu z metalową balustradą', 'Pale oak staircase with a metal balustrade'],
        'forest-b' => [4, self::PORTRAIT, '85938b', 'Narożnik do czytania z fotelem i lampą', 'Reading corner with an armchair and a lamp'],
        'forest-c' => [5, self::LANDSCAPE, '44564d', 'Kuchnia z ciemnozieloną zabudową i kamiennym blatem', 'Kitchen with dark green cabinets and a stone worktop'],
        'tenement-cover' => [6, self::LANDSCAPE, '7a7468', 'Pokój dzienny w kamienicy z wysokimi oknami i sztukaterią', 'Tenement living room with tall windows and stucco'],
        'tenement-a' => [7, self::PORTRAIT, '948d80', 'Przejście między pokojami w amfiladzie', 'Doorways lined up between the rooms'],
        'tenement-b' => [8, self::PORTRAIT, 'a8a296', 'Odnowiony parkiet i próg z mosiądzu', 'Restored parquet with a brass threshold'],
        'tenement-c' => [9, self::LANDSCAPE, '69645a', 'Sypialnia z zabudową w kolorze ścian', 'Bedroom with wardrobes in the colour of the walls'],
        'mezzanine-cover' => [10, self::LANDSCAPE, '5b6670', 'Kawalerka z antresolą nad częścią kuchenną', 'Studio flat with a mezzanine above the kitchen'],
        'mezzanine-a' => [11, self::PORTRAIT, '74808b', 'Schody na antresolę z szufladami w stopniach', 'Stairs to the mezzanine with drawers in the steps'],
        'mezzanine-b' => [12, self::PORTRAIT, '8d98a2', 'Składany stół przy oknie', 'Folding table by the window'],
        'mezzanine-c' => [13, self::LANDSCAPE, '4a545d', 'Miejsce do spania na antresoli pod oknem dachowym', 'Sleeping area on the mezzanine under a skylight'],
        'ceramics-cover' => [14, self::LANDSCAPE, '8a7f74', 'Wnętrze sklepu z ceramiką z długim stołem ekspozycyjnym', 'Ceramics shop interior with a long display table'],
        'ceramics-a' => [15, self::PORTRAIT, 'a1968a', 'Półki z misami w świetle z witryny', 'Shelves of bowls in the light of the shop window'],
        'ceramics-b' => [16, self::PORTRAIT, 'b5aba0', 'Lada z forniru i lampa nad kasą', 'Veneer counter with a lamp above the till'],
        'ceramics-c' => [17, self::LANDSCAPE, '756b61', 'Stanowisko do pakowania na zapleczu sklepu', 'Packing table at the back of the shop'],
        'studio' => [18, self::LANDSCAPE, '596159', 'Stół w pracowni z próbkami drewna, kamienia i tkanin', 'Studio table with samples of wood, stone and fabric'],
        'team-lena' => [19, self::SQUARE, '66726b', 'Portret Leny Modrzyk', 'Portrait of Lena Modrzyk'],
        'team-igor' => [20, self::SQUARE, '727d77', 'Portret Igora Sadlika', 'Portrait of Igor Sadlik'],
        'team-hanna' => [21, self::SQUARE, '7e8983', 'Portret Hanny Wirskiej', 'Portrait of Hanna Wirska'],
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
