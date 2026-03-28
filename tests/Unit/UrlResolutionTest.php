<?php

use App\Services\AiProviderUrlResolver;

it('rewrites local ollama urls to host docker internal when running in sail', function () {
    expect(AiProviderUrlResolver::resolveOllamaUrl('http://localhost:11434', true))
        ->toBe('http://host.docker.internal:11434');

    expect(AiProviderUrlResolver::resolveOllamaUrl('http://127.0.0.1:11434/api/chat', true))
        ->toBe('http://host.docker.internal:11434/api/chat');
});

it('leaves non local or non sail urls unchanged', function () {
    expect(AiProviderUrlResolver::resolveOllamaUrl('http://localhost:11434', false))
        ->toBe('http://localhost:11434');

    expect(AiProviderUrlResolver::resolveOllamaUrl('http://ollama:11434', true))
        ->toBe('http://ollama:11434');
});
