<?php

use App\Ai\Agents\TrainingAssistantReplyAgent;
use App\Ai\Agents\TrainingInterpretationAgent;
use App\Models\Message;
use App\Models\TrainingExample;
use App\Services\Training\RetrieveSimilarTrainingExamplesService;
use App\Services\Training\TrainingAssistantReplyService;
use App\Services\Training\TrainingInterpretationService;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Providers\OpenAiProvider;
use Mockery\MockInterface;

it('interprets a rough transcript through the laravel ai sdk with openai', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.embeddings.default_limit', 5);

    TrainingInterpretationAgent::fake(['Laracon']);

    $similarExample = new TrainingExample;
    $similarExample->setRelation('message', new Message([
        'raw_transcript' => 'lara con',
        'interpreted_text' => 'Laracon',
        'content' => 'Laracon EU',
    ]));

    $this->mock(RetrieveSimilarTrainingExamplesService::class, function (MockInterface $mock) use ($similarExample): void {
        $mock->shouldReceive('search')
            ->once()
            ->withArgs(function (
                string $query,
                int $limit,
                ?float $minSimilarity = null,
                ?int $languageId = null,
                ?array $utteranceEmbedding = null,
            ): bool {
                return $query === "Raw transcript:\nlara con\n\nSession subject:\nLaravel conferences\n\nContext hints:\nContext profile id: 42"
                    && $limit === 5
                    && $minSimilarity === null
                    && $languageId === null
                    && $utteranceEmbedding === null;
            })
            ->andReturn(new Collection([$similarExample]));
    });

    $result = app(TrainingInterpretationService::class)->interpret(
        'lara con',
        [],
        'Laravel conferences',
        ['Context profile id: 42'],
    );

    expect($result['interpreted_text'])->toBe('Laracon');
    expect($result['raw_response'])->toMatchArray([
        'provider' => 'openai',
        'model' => 'gpt-4.1-mini',
    ]);

    TrainingInterpretationAgent::assertPrompted(function (AgentPrompt $prompt) {
        return $prompt->provider instanceof OpenAiProvider
            && $prompt->model === 'gpt-4.1-mini'
            && $prompt->prompt === implode("\n\n", [
                'Use the similar corrected examples below as guidance. Preserve full meaning and sentence structure when the transcript is already clear. Do not invent details, summarize, shorten, compress, or reduce the text to keywords or fragments. Prefer exact technical terms only when the transcript is supported by those prior corrections. If unsure, stay close to the transcript.',
                'Similar corrected examples:',
                implode("\n", [
                    'Example 1',
                    'Raw transcript: lara con',
                    'Previous interpreted text: Laracon',
                    'Trusted meaning: Laracon EU',
                ]),
                "Current raw transcript:\nlara con",
            ]);
    });
});

it('keeps a clear transcript unchanged and tells the agent to avoid summarizing', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');

    TrainingInterpretationAgent::fake(['Hi, my name is Andy. I am a Laravel developer.']);

    $this->mock(RetrieveSimilarTrainingExamplesService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('search')
            ->once()
            ->andReturn(new Collection);
    });

    $result = app(TrainingInterpretationService::class)->interpret('Hi, my name is Andy. I am a Laravel developer.');

    expect($result['interpreted_text'])->toBe('Hi, my name is Andy. I am a Laravel developer.');

    TrainingInterpretationAgent::assertPrompted(function (AgentPrompt $prompt) {
        $instructions = (string) $prompt->agent->instructions();

        return str_contains($instructions, 'You are not a summarizer.')
            && str_contains($instructions, 'If the transcript is already clear and grammatical, return it unchanged.')
            && str_contains($instructions, 'Do not shorten, summarize, compress, or extract only keywords, names, or fragments.')
            && str_contains($instructions, 'Input: "Hi, my name is Andy. I am a Laravel developer."')
            && str_contains($instructions, 'Output: "Andy"')
            && str_contains($instructions, 'Output: "Hi, my name is Andy. I am a Laravel developer."')
            && $prompt->prompt === 'Hi, my name is Andy. I am a Laravel developer.';
    });
});

it('allows minimal repair for a rough transcript without collapsing it to a keyword', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');

    TrainingInterpretationAgent::fake(['Hi, my name is Andy. I am a Laravel developer.']);

    $this->mock(RetrieveSimilarTrainingExamplesService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('search')
            ->once()
            ->andReturn(new Collection);
    });

    $result = app(TrainingInterpretationService::class)->interpret('hi my name andy i am laravel developer');

    expect($result['interpreted_text'])->toBe('Hi, my name is Andy. I am a Laravel developer.');
    expect($result['interpreted_text'])->not->toBe('Andy');
});

it('keeps the interpretation prompt clean when retrieval finds no similar examples', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');

    TrainingInterpretationAgent::fake(['Laracon']);

    $this->mock(RetrieveSimilarTrainingExamplesService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('search')
            ->once()
            ->andReturn(new Collection);
    });

    $result = app(TrainingInterpretationService::class)->interpret('lara con');

    expect($result['interpreted_text'])->toBe('Laracon');

    TrainingInterpretationAgent::assertPrompted(function (AgentPrompt $prompt) {
        return $prompt->prompt === 'lara con';
    });
});

it('falls back to the raw transcript when interpretation fails', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');

    TrainingInterpretationAgent::fake(fn () => throw new RuntimeException('OpenAI timed out.'));

    $this->mock(RetrieveSimilarTrainingExamplesService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('search')
            ->once()
            ->andReturn(new Collection);
    });

    $result = app(TrainingInterpretationService::class)->interpret('lara con');

    expect($result['interpreted_text'])->toBe('lara con');
    expect($result['raw_response'])->toMatchArray([
        'provider' => 'openai',
        'model' => 'gpt-4.1-mini',
        'fallback' => true,
        'source' => 'raw_transcript',
        'text' => 'lara con',
        'error' => 'OpenAI timed out.',
    ]);
});

it('continues interpretation without retrieval examples when retrieval fails', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');

    TrainingInterpretationAgent::fake(['Laracon']);

    $this->mock(RetrieveSimilarTrainingExamplesService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('search')
            ->once()
            ->andThrow(new RuntimeException('Embeddings are temporarily unavailable.'));
    });

    $result = app(TrainingInterpretationService::class)->interpret('lara con');

    expect($result['interpreted_text'])->toBe('Laracon');
    expect($result['raw_response']['retrieval_skipped'])->toBeTrue();
    expect($result['raw_response']['retrieval_skip_reason'])->toBe('retrieval_failure');

    TrainingInterpretationAgent::assertPrompted(function (AgentPrompt $prompt) {
        return $prompt->prompt === 'lara con';
    });
});

it('uses the corrected user meaning for a conversational reply through the laravel ai sdk', function () {
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    TrainingAssistantReplyAgent::fake(['Laracon Europe sounds great. Are you planning to attend?']);

    $result = app(TrainingAssistantReplyService::class)->reply(
        rawTranscript: 'lara con you rope',
        interpretedText: 'Laracon Europe',
        userCorrection: 'Laracon EU',
    );

    expect($result['assistant_reply'])->toBe('Laracon Europe sounds great. Are you planning to attend?');
    expect($result['raw_response'])->toMatchArray([
        'provider' => 'openai',
        'model' => 'gpt-4.1-mini',
        'input_source' => 'user_correction',
    ]);

    TrainingAssistantReplyAgent::assertPrompted(function (AgentPrompt $prompt) {
        return $prompt->provider instanceof OpenAiProvider
            && $prompt->model === 'gpt-4.1-mini'
            && $prompt->prompt === 'Laracon EU';
    });
});

it('uses interpreted text over the raw transcript when no correction is available', function () {
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    TrainingAssistantReplyAgent::fake(['Pest is great for testing.']);

    $result = app(TrainingAssistantReplyService::class)->reply(
        rawTranscript: 'pest e two e',
        interpretedText: 'Pest',
    );

    expect($result['assistant_reply'])->toBe('Pest is great for testing.');
    expect($result['raw_response']['input_source'])->toBe('interpreted_text');

    TrainingAssistantReplyAgent::assertPrompted(function (AgentPrompt $prompt) {
        return $prompt->prompt === 'Pest';
    });
});

it('uses a conservative raw transcript prompt when no better user meaning is available', function () {
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    TrainingAssistantReplyAgent::fake(['Could you clarify what you mean by that?']);

    $result = app(TrainingAssistantReplyService::class)->reply(
        rawTranscript: 'lara con',
    );

    expect($result['assistant_reply'])->toBe('Could you clarify what you mean by that?');
    expect($result['raw_response']['input_source'])->toBe('raw_transcript');

    TrainingAssistantReplyAgent::assertPrompted(function (AgentPrompt $prompt) {
        return $prompt->contains('The only available user input is the raw transcript.')
            && $prompt->contains("User message:\nlara con");
    });
});

it('returns a safe fallback reply when openai reply generation fails', function () {
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    TrainingAssistantReplyAgent::fake(fn () => throw new RuntimeException('OpenAI reply failed.'));

    $result = app(TrainingAssistantReplyService::class)->reply(
        rawTranscript: 'lara con',
        interpretedText: 'Laracon',
    );

    expect($result['assistant_reply'])->toBe('I want to make sure I understood you correctly. Could you say that another way or add a bit more detail?');
    expect($result['raw_response'])->toMatchArray([
        'provider' => 'openai',
        'model' => 'gpt-4.1-mini',
        'input_source' => 'interpreted_text',
        'fallback' => true,
        'error' => 'OpenAI reply failed.',
        'text' => 'I want to make sure I understood you correctly. Could you say that another way or add a bit more detail?',
    ]);
});
