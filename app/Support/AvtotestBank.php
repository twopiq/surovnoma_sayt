<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Avtotest savollari. Baza repozitoriyga kirmaydi (repo ochiq): `php artisan avtotest:import` uni
 * `storage/app/private/avtotest` ga ko'chiradi. Vaqtinchalik bo'lim — bazaga jadval qo'shilmaydi.
 */
class AvtotestBank
{
    public const DIR = 'avtotest';
    public const EXAM_QUESTIONS = 20;
    public const EXAM_MINUTES = 25;
    public const EXAM_MAX_MISTAKES = 2;

    private ?Collection $questions = null;

    /** Savollar `id` bo'yicha; baza import qilinmagan bo'lsa bo'sh. */
    public function all(): Collection
    {
        return $this->questions ??= collect(json_decode((string) Storage::disk('local')->get(self::DIR.'/savollar.json'), true) ?: [])
            ->filter(fn (array $q): bool => $q['active'] ?? true)
            ->keyBy('id');
    }

    /** Joriy sayt tilidagi matn; tarjima bo'lmasa o'zbekchasi. */
    public static function text(?array $value): string
    {
        return (string) (($value[app()->getLocale()] ?? '') ?: ($value['uz'] ?? ''));
    }

    /** O'tilgan bo'lish uchun to'g'ri javoblar soni imtihon qoidasiga mos kelishi kerak. */
    public static function passed(int $right, int $total): bool
    {
        return $total - $right <= self::EXAM_MAX_MISTAKES;
    }
}
