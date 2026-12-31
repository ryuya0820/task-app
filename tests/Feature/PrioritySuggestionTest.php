<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PrioritySuggestionTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/tasks/priority-suggestion';

    protected function setUp(): void
    {
        parent::setUp();

        // 本物のOllamaには送らない
        Http::preventStrayRequests();
        config(['services.ollama' => ['url' => 'http://ollama.test:11434', 'model' => 'test-model']]);
        $this->actingAs(User::factory()->create());
    }

    private function fakeAnswer(mixed $content): void
    {
        Http::fake(['ollama.test:11434/api/chat' => Http::response(['message' => ['content' => $content]])]);
    }

    public function test_priority_and_reason_are_returned_without_saving(): void
    {
        $this->fakeAnswer('{"priority":"high","reason":"期限が今日のため。"}');

        $this->postJson(self::PATH, ['title' => '買い物', 'description' => '', 'due_date' => ''])
            ->assertOk()
            ->assertExactJson(['priority' => 'high', 'reason' => '期限が今日のため。']);

        $this->assertDatabaseEmpty('tasks');
    }

    public function test_task_and_todays_date_in_japan_are_sent_to_ollama(): void
    {
        // UTCではまだ1月1日だが、日本では1月2日
        $this->travelTo('2026-01-01 15:30:00');
        $this->fakeAnswer('{"priority":"low","reason":"急がないため。"}');

        $this->postJson(self::PATH, ['title' => '買い物', 'description' => '牛乳を買う', 'due_date' => '2026-02-03'])
            ->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['model'] === 'test-model'
            && $request['think'] === false
            && $request['stream'] === false
            && $request['format']['properties']['priority']['enum'] === ['high', 'medium', 'low']
            && str_contains($request['messages'][0]['content'], '今日は2026-01-02です')
            && $request['messages'][1]['content'] === "タイトル: 買い物\n説明: 牛乳を買う\n期限: 2026-02-03");
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInputs')]
    public function test_ollama_is_not_called_with_invalid_input(array $input, string $field): void
    {
        Http::fake();

        $this->postJson(self::PATH, [...['title' => '買い物'], ...$input])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'title is empty' => [['title' => ''], 'title'],
            'title is too long' => [['title' => str_repeat('あ', 256)], 'title'],
            'description is too long' => [['description' => str_repeat('あ', 1001)], 'description'],
            'due date is not a date' => [['due_date' => 'abc'], 'due_date'],
        ];
    }

    #[DataProvider('unexpectedAnswers')]
    public function test_unexpected_answer_is_an_error(mixed $content): void
    {
        $this->fakeAnswer($content);

        $this->assertSuggestionFails();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unexpectedAnswers(): array
    {
        return [
            'no content' => [null],
            'not json' => ['高です'],
            'cut off' => ['{"priority":"high","rea'],
            'json but not an object' => ['"high"'],
            'unknown priority' => ['{"priority":"urgent","reason":"急ぐため。"}'],
            'priority is not a string' => ['{"priority":["high"],"reason":"急ぐため。"}'],
            'no reason' => ['{"priority":"high"}'],
            'empty reason' => ['{"priority":"high","reason":""}'],
        ];
    }

    public function test_error_response_from_ollama_is_an_error(): void
    {
        Http::fake(['*' => Http::response(['error' => 'model not found'], 404)]);

        $this->assertSuggestionFails();
    }

    public function test_stopped_or_slow_ollama_is_an_error(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->assertSuggestionFails();
    }

    private function assertSuggestionFails(): void
    {
        $this->postJson(self::PATH, ['title' => '買い物'])
            ->assertStatus(502)
            ->assertExactJson(['message' => 'AIの提案を受け取れませんでした。']);
    }

    public function test_guest_cannot_get_a_suggestion(): void
    {
        Http::fake();
        $this->app['auth']->logout();

        $this->postJson(self::PATH, ['title' => '買い物'])->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_suggestion_is_not_available_without_url(): void
    {
        Http::fake();
        config(['services.ollama.url' => null]);

        $this->postJson(self::PATH, ['title' => '買い物'])->assertNotFound();

        Http::assertNothingSent();
    }

    #[DataProvider('urls')]
    public function test_pages_know_whether_a_suggestion_is_available(?string $url, bool $available): void
    {
        config(['services.ollama.url' => $url]);
        $task = Task::factory()->for(auth()->user())->create();

        foreach (['/tasks/create', "/tasks/{$task->id}/edit"] as $path) {
            $this->get($path)->assertInertia(fn (Assert $page) => $page->where('canSuggestPriority', $available));
        }
    }

    /**
     * @return array<string, array{?string, bool}>
     */
    public static function urls(): array
    {
        return [
            'set' => ['http://ollama.test:11434', true],
            'not set' => [null, false],
            'empty' => ['', false],
        ];
    }
}
