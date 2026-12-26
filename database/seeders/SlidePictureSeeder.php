<?php

namespace Database\Seeders;

use App\Models\SlidePicture;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Loads the starter Slide Puzzle pictures from slide-puzzle-images/ onto the
 * public disk and creates a row for each. Safe to run again.
 */
class SlidePictureSeeder extends Seeder
{
    /**
     * @var list<array{file: string, title: string, reference: string, verse_en: string, reference_ta: string, verse_ta: string}>
     */
    private const PICTURES = [
        [
            'file' => 'abraham.jpg',
            'title' => 'Abraham',
            'reference' => 'Genesis 15:6',
            'verse_en' => 'And he believed in the LORD; and he counted it to him for righteousness.',
            'reference_ta' => 'ஆதியாகமம் 15:6',
            'verse_ta' => 'அவன் கர்த்தரை விசுவாசித்தான், அதை அவர் அவனுக்கு நீதியாக எண்ணினார்.',
        ],
        [
            'file' => 'eve.jpg',
            'title' => 'Eve',
            'reference' => 'Genesis 3:20',
            'verse_en' => "And Adam called his wife's name Eve; because she was the mother of all living.",
            'reference_ta' => 'ஆதியாகமம் 3:20',
            'verse_ta' => 'ஆதாம் தன் மனைவிக்கு ஏவாள் என்று பேரிட்டான்; ஏனென்றால், அவள் ஜீவனுள்ளோருக்கெல்லாம் தாயானவள்.',
        ],
        [
            'file' => 'moses.jpg',
            'title' => 'Moses',
            'reference' => 'Exodus 14:14',
            'verse_en' => 'The LORD shall fight for you, and ye shall hold your peace.',
            'reference_ta' => 'யாத்திராகமம் 14:14',
            'verse_ta' => 'கர்த்தர் உங்களுக்காக யுத்தம்பண்ணுவார்; நீங்கள் சும்மாயிருப்பீர்கள்.',
        ],
        [
            'file' => 'rebekah.jpg',
            'title' => 'Rebekah',
            'reference' => 'Genesis 24:58',
            'verse_en' => 'And they called Rebekah, and said unto her, Wilt thou go with this man? And she said, I will go.',
            'reference_ta' => 'ஆதியாகமம் 24:58',
            'verse_ta' => 'ரெபெக்காளை அழைத்து: இந்த மனுஷனோடேகூடப் போகிறாயா என்று அவளைக் கேட்டார்கள்; போகிறேன் என்றாள்.',
        ],
        [
            'file' => 'samson.jpg',
            'title' => 'Samson',
            'reference' => 'Judges 16:28',
            'verse_en' => 'O Lord GOD, remember me, I pray thee, and strengthen me, I pray thee, only this once, O God.',
            'reference_ta' => 'நியாயாதிபதிகள் 16:28',
            'verse_ta' => 'கர்த்தராகிய ஆண்டவரே, என்னை நினைத்தருளும்; தேவனே, இந்த ஒருவிசை மாத்திரம் என்னைப் பலப்படுத்தும்.',
        ],
        [
            'file' => 'tabernacle.jpg',
            'title' => 'The Tabernacle',
            'reference' => 'Exodus 25:8',
            'verse_en' => 'And let them make me a sanctuary; that I may dwell among them.',
            'reference_ta' => 'யாத்திராகமம் 25:8',
            'verse_ta' => 'அவர்கள் நடுவிலே நான் வாசம்பண்ணும்படிக்கு, எனக்கு ஒரு பரிசுத்த ஸ்தலத்தை உண்டாக்குவார்களாக.',
        ],
    ];

    /**
     * Copy each picture to the public disk if needed and upsert its row.
     */
    public function run(): void
    {
        $disk = Storage::disk('public');

        foreach (self::PICTURES as $picture) {
            $source = base_path('slide-puzzle-images/'.$picture['file']);
            $path = 'slide-pictures/'.$picture['file'];

            if (! $disk->exists($path)) {
                if (! File::exists($source)) {
                    $this->command?->warn("Skipped {$picture['file']}: not found in slide-puzzle-images/.");

                    continue;
                }
                $disk->put($path, File::get($source));
            }

            SlidePicture::query()->updateOrCreate(
                ['image' => $path],
                collect($picture)->except('file')->all(),
            );
        }
    }
}
