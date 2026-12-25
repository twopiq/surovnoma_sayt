<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** "Avtotest" bo'limi faqat `can_access_avtotest` belgilangan akkauntga ochiq. */
class AvtotestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    private function user(bool $access = true): User
    {
        $user = User::query()->where('email', 'executor@rtt.local')->firstOrFail();
        $user->forceFill(['can_access_avtotest' => $access])->save();

        return $user;
    }

    private function bank(int $count = 25): void
    {
        $questions = array_map(fn (int $i): array => [
            'id' => "s-{$i}", 'ticket' => 1 + intdiv($i, 20),
            'topic' => ['uz' => "Yo'l belgilari"], 'text' => ['uz' => "Savol {$i}"],
            'explanation' => ['uz' => 'Izoh matni'],
            'choices' => [
                ['text' => ['uz' => 'To\'g\'ri'], 'correct' => true],
                ['text' => ['uz' => 'Xato'], 'why_wrong' => ['uz' => 'Sababi shu']],
            ],
        ], range(0, $count - 1));

        Storage::disk('local')->put('avtotest/savollar.json', json_encode($questions));
    }

    public function test_section_is_closed_without_the_flag(): void
    {
        $this->bank();
        $this->get(route('avtotest.index'))->assertRedirect(route('login'));

        $user = $this->user(false);
        $this->actingAs($user)->get(route('avtotest.index'))->assertForbidden();
        $this->actingAs($user)->post(route('avtotest.start'), ['mode' => 'exam'])->assertForbidden();
        $this->actingAs($user)->get(route('avtotest.image', 'a.jpg'))->assertForbidden();
        $this->actingAs($user)->get(route('profile.edit'))->assertDontSee(route('avtotest.index'));
    }

    public function test_exam_hides_answers_until_the_end_and_counts_the_result(): void
    {
        $this->bank();
        $this->actingAs($this->user());

        $this->get(route('avtotest.index'))->assertOk()->assertSee('Imtihonni boshlash');
        $this->post(route('avtotest.start'), ['mode' => 'exam'])->assertRedirect(route('avtotest.attempt'));
        $this->assertCount(20, session('avtotest.ids'));

        foreach (range(1, 20) as $number) {
            // Uchta xato — imtihondan o'tilmaydi.
            $this->post(route('avtotest.answer'), ['q' => $number, 'choice' => $number <= 3 ? 1 : 0])
                ->assertRedirect(route('avtotest.attempt'));
            if ($number < 20) {
                $this->get(route('avtotest.attempt', ['q' => $number]))->assertDontSee('Izoh matni');
            }
        }

        $this->get(route('avtotest.result'))->assertOk()->assertSee('17 / 20')
            ->assertSee("Imtihondan o'tmadingiz.")->assertSee('Sababi shu');
    }

    public function test_exam_closes_when_time_is_over(): void
    {
        $this->bank();
        $this->actingAs($this->user());
        $this->post(route('avtotest.start'), ['mode' => 'exam']);

        $this->travel(26)->minutes();
        $this->post(route('avtotest.answer'), ['q' => 1, 'choice' => 0]);

        $this->assertSame([], session('avtotest.answers'));
        $this->get(route('avtotest.result'))->assertOk()->assertSee('0 / 20');
    }

    public function test_practice_explains_a_wrong_answer(): void
    {
        $this->bank(3);
        $this->actingAs($this->user());
        $this->post(route('avtotest.start'), ['mode' => 'topic', 'value' => 's-0']);
        $this->post(route('avtotest.answer'), ['q' => 1, 'choice' => 1])->assertRedirect(route('avtotest.attempt', ['q' => 1]));

        $this->get(route('avtotest.attempt', ['q' => 1]))->assertOk()->assertSee('Sababi shu')->assertSee('Izoh matni');
    }

    public function test_numbers_show_wrong_answers_and_statistics_can_be_reset(): void
    {
        $this->bank(3);
        $user = $this->user();
        $this->actingAs($user);
        $this->post(route('avtotest.start'), ['mode' => 'topic', 'value' => 's-0']);
        $this->post(route('avtotest.answer'), ['q' => 1, 'choice' => 1]);
        $this->post(route('avtotest.answer'), ['q' => 2, 'choice' => 0]);

        $this->get(route('avtotest.attempt', ['q' => 2]))->assertSee('class="wrong"', false)->assertSee('class="right current"', false);
        $this->get(route('avtotest.stats'))->assertOk()->assertSee("To'g'ri: 1, xato: 1")->assertSee("Yo'l belgilari");

        $this->delete(route('avtotest.stats.reset'))->assertRedirect(route('avtotest.stats'));
        $this->get(route('avtotest.stats'))->assertSee("Hali natija yo'q.");
    }

    public function test_exam_is_recorded_once(): void
    {
        $this->bank();
        $this->actingAs($this->user());
        $this->post(route('avtotest.start'), ['mode' => 'exam']);
        $this->post(route('avtotest.answer'), ['q' => 1, 'choice' => 1]);
        // Imtihonda xato javob rangi bilan oshkor qilinmaydi.
        $this->get(route('avtotest.attempt'))->assertDontSee('class="wrong', false)->assertSee('class="done"', false);

        $this->travel(26)->minutes();
        $this->get(route('avtotest.result'));
        $this->get(route('avtotest.result'));

        $this->assertCount(1, app(\App\Support\AvtotestStats::class)->get($this->user()->id)['exams']);
    }

    public function test_import_checks_the_bank_and_access_command_grants(): void
    {
        $folder = sys_get_temp_dir().'/avtotest-'.uniqid();
        mkdir("{$folder}/rasmlar", 0777, true);
        file_put_contents("{$folder}/rasmlar/a.jpg", 'jpg');
        $question = ['id' => 'a', 'image' => 'rasmlar/a.jpg', 'choices' => [['correct' => true], []]];
        file_put_contents("{$folder}/savollar.json", json_encode([$question]));

        $this->artisan('avtotest:import', ['folder' => $folder])->assertSuccessful();
        Storage::disk('local')->assertExists(['avtotest/savollar.json', 'avtotest/rasmlar/a.jpg']);

        file_put_contents("{$folder}/savollar.json", json_encode([['id' => 'b', 'choices' => [[], []]]]));
        $this->artisan('avtotest:import', ['folder' => $folder])->assertFailed();
        Storage::disk('local')->assertExists('avtotest/rasmlar/a.jpg');

        $user = $this->user(false);
        $this->artisan('avtotest:access', ['login' => $user->email])->assertSuccessful();
        $this->assertTrue($user->fresh()->canAccessAvtotest());
        $this->actingAs($user->fresh())->get(route('avtotest.image', 'a.jpg'))->assertOk();
    }
}
