<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Foydalanuvchining natijalari. Vaqtinchalik bo'lim uchun jadval ochilmaydi: har kimga bitta yopiq fayl.
 * `avtotest:import` o'chiradigan papkadan tashqarida turadi.
 */
class AvtotestStats
{
    private const EXAMS_KEPT = 50;

    /** @return array{questions: array<string, array{0: int, 1: int}>, exams: list<array<string, mixed>>} */
    public function get(int $userId): array
    {
        return (json_decode((string) Storage::disk('local')->get($this->path($userId)), true) ?: [])
            + ['questions' => [], 'exams' => []];
    }

    public function answer(int $userId, string $questionId, bool $right): void
    {
        $stats = $this->get($userId);
        $counts = $stats['questions'][$questionId] ?? [0, 0];
        $counts[$right ? 0 : 1]++;
        $stats['questions'][$questionId] = $counts;
        $this->put($userId, $stats);
    }

    public function exam(int $userId, int $right, int $total): void
    {
        $stats = $this->get($userId);
        array_unshift($stats['exams'], [
            'at' => now()->timestamp, 'right' => $right, 'total' => $total,
            'passed' => AvtotestBank::passed($right, $total),
        ]);
        $stats['exams'] = array_slice($stats['exams'], 0, self::EXAMS_KEPT);
        $this->put($userId, $stats);
    }

    public function reset(int $userId): void
    {
        Storage::disk('local')->delete($this->path($userId));
    }

    private function put(int $userId, array $stats): void
    {
        Storage::disk('local')->put($this->path($userId), json_encode($stats));
    }

    private function path(int $userId): string
    {
        return "avtotest-stats/{$userId}.json";
    }
}
