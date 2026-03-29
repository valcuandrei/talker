<?php

use App\MessageRole;
use App\Models\Language;
use App\Models\Message;
use App\Models\Session;
use App\Models\TrainingExample;
use App\SessionMode;

it('lists training sessions with summary metadata', function () {
    $language = Language::factory()->english()->create();

    $session = Session::factory()->create([
        'mode' => SessionMode::Training,
        'subject' => 'Laravel',
        'language_id' => $language->id,
    ]);

    $userMessage = Message::factory()->for($session)->corrected()->create([
        'role' => MessageRole::User,
        'language_id' => $language->id,
        'content' => 'Laracon EU',
        'raw_transcript' => 'lara con you',
        'interpreted_text' => 'Laracon Europe',
    ]);
    TrainingExample::factory()->for($userMessage, 'message')->create([
        'language_id' => $language->id,
    ]);
    Message::factory()->assistant()->for($session)->repliesTo($userMessage)->create([
        'language_id' => $language->id,
        'content' => 'What did you like most?',
    ]);

    $response = $this->getJson('/api/training/sessions');

    $response
        ->assertOk()
        ->assertJsonPath('data.0.id', $session->id)
        ->assertJsonPath('data.0.subject', 'Laravel')
        ->assertJsonPath('data.0.language.code', 'en')
        ->assertJsonPath('data.0.turns_count', 1)
        ->assertJsonPath('data.0.saved_examples_count', 1)
        ->assertJsonPath('data.0.last_message_preview', 'What did you like most?');
});

it('shows a training session with its turns for continuation', function () {
    $language = Language::factory()->romanian()->create();

    $session = Session::factory()->create([
        'mode' => SessionMode::Training,
        'subject' => 'Laravel conferences',
        'language_id' => $language->id,
    ]);

    $userMessage = Message::factory()->for($session)->corrected()->create([
        'role' => MessageRole::User,
        'language_id' => $language->id,
        'content' => 'Laracon EU',
        'raw_transcript' => 'lara con you',
        'interpreted_text' => 'Laracon Europe',
    ]);
    TrainingExample::factory()->for($userMessage, 'message')->create([
        'language_id' => $language->id,
        'metadata' => [
            'transcript_confidence' => 0.88,
        ],
    ]);
    $assistantMessage = Message::factory()->assistant()->for($session)->repliesTo($userMessage)->create([
        'language_id' => $language->id,
        'content' => 'What did you enjoy most?',
    ]);

    $response = $this->getJson("/api/training/sessions/{$session->id}");

    $response
        ->assertOk()
        ->assertJsonPath('data.id', $session->id)
        ->assertJsonPath('data.subject', 'Laravel conferences')
        ->assertJsonPath('data.language.code', 'ro')
        ->assertJsonPath('data.turns.0.user_message_id', $userMessage->id)
        ->assertJsonPath('data.turns.0.language.code', 'ro')
        ->assertJsonPath('data.turns.0.assistant_message_id', $assistantMessage->id)
        ->assertJsonPath('data.turns.0.raw_transcript', 'lara con you')
        ->assertJsonPath('data.turns.0.interpreted_text', 'Laracon Europe')
        ->assertJsonPath('data.turns.0.correction', 'Laracon EU')
        ->assertJsonPath('data.turns.0.assistant_reply', 'What did you enjoy most?')
        ->assertJsonPath('data.turns.0.is_saved', true)
        ->assertJsonPath('data.turns.0.transcript_confidence', 0.88);
});

it('updates a training session subject and language', function () {
    $english = Language::factory()->english()->create();
    $romanian = Language::factory()->romanian()->create();

    $session = Session::factory()->create([
        'mode' => SessionMode::Training,
        'subject' => 'Laravel',
        'language_id' => $english->id,
    ]);

    $response = $this->patchJson("/api/training/sessions/{$session->id}", [
        'subject' => 'Laravel conferences',
        'language_id' => $romanian->id,
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('data.subject', 'Laravel conferences')
        ->assertJsonPath('data.language.code', 'ro');

    expect($session->fresh()?->subject)->toBe('Laravel conferences');
    expect($session->fresh()?->language_id)->toBe($romanian->id);
});

it('deletes a training session', function () {
    $session = Session::factory()->create([
        'mode' => SessionMode::Training,
    ]);

    $response = $this->deleteJson("/api/training/sessions/{$session->id}");

    $response
        ->assertOk()
        ->assertJsonPath('data.deleted_session_id', $session->id);

    $this->assertModelMissing($session);
});
