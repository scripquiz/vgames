<?php

namespace App\Models;

use Database\Factories\SlidePictureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A square picture for Slide Puzzle. Live rounds rotate through the active
 * pictures (a round's `puzzle_id` holds the picture id); practice lists them
 * all. `image` is a path on the public disk.
 */
#[Fillable(['title', 'image', 'reference', 'verse_en', 'reference_ta', 'verse_ta', 'active'])]
class SlidePicture extends Model
{
    /** @use HasFactory<SlidePictureFactory> */
    use HasFactory;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function imageUrl(): string
    {
        return Storage::disk('public')->url($this->image);
    }

    /**
     * What the game needs to show this picture and its verse.
     *
     * @return array{id: int, title: string, image: string, reference: ?string, verse_en: ?string, reference_ta: ?string, verse_ta: ?string}
     */
    public function toGameArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'image' => $this->imageUrl(),
            'reference' => $this->reference,
            'verse_en' => $this->verse_en,
            'reference_ta' => $this->reference_ta,
            'verse_ta' => $this->verse_ta,
        ];
    }

    /**
     * The active pictures for Practice, oldest first.
     *
     * @return list<array{id: int, title: string, image: string, reference: ?string, verse_en: ?string, reference_ta: ?string, verse_ta: ?string}>
     */
    public static function practiceList(): array
    {
        return static::query()->where('active', true)->orderBy('id')->get()
            ->map(fn (SlidePicture $picture): array => $picture->toGameArray())
            ->all();
    }

    /**
     * Ids of the pictures live rounds may use.
     *
     * @return list<int>
     */
    public static function activeIds(): array
    {
        return static::query()->where('active', true)->orderBy('id')->pluck('id')->all();
    }
}
