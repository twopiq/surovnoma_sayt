<?php

namespace App\Console\Commands;

use App\Support\AvtotestBank;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class AvtotestImportCommand extends Command
{
    protected $signature = 'avtotest:import {folder : savollar.json va rasmlar/ joylashgan papka}';

    protected $description = 'Avtotest savollari va rasmlarini yopiq diskka ko‘chiradi';

    public function handle(): int
    {
        $folder = rtrim($this->argument('folder'), '/\\');
        $questions = json_decode((string) @file_get_contents("{$folder}/savollar.json"), true);

        if (! is_array($questions) || $questions === []) {
            $this->error("{$folder}/savollar.json topilmadi yoki buzilgan.");

            return self::FAILURE;
        }

        // Avval hammasi tekshiriladi: chala baza eskisining ustiga yozilmaydi.
        foreach ($questions as $number => $question) {
            $correct = collect($question['choices'] ?? [])->filter(fn ($c): bool => ! empty($c['correct']))->count();
            $image = $question['image'] ?? null;

            if (empty($question['id']) || $correct !== 1 || ($image && ! is_file("{$folder}/{$image}"))) {
                $this->error(($number + 1).'-savolda xato (id, to‘g‘ri javob yoki rasm). Hech narsa ko‘chirilmadi.');

                return self::FAILURE;
            }
        }

        $disk = Storage::disk('local');
        $disk->deleteDirectory(AvtotestBank::DIR);
        $disk->makeDirectory(AvtotestBank::DIR.'/rasmlar');

        foreach ($questions as $question) {
            if (! empty($question['image'])) {
                File::copy("{$folder}/{$question['image']}", $disk->path(AvtotestBank::DIR.'/rasmlar/'.basename($question['image'])));
            }
        }
        File::copy("{$folder}/savollar.json", $disk->path(AvtotestBank::DIR.'/savollar.json'));

        $this->info(count($questions).' ta savol ko‘chirildi.');

        return self::SUCCESS;
    }
}
